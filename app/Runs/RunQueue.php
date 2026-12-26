<?php

namespace App\Runs;

use App\Enums\Assignee;
use App\Enums\RunStatus;
use App\Models\Task;
use App\Models\TaskRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The queue of AI tasks for the runner on the user's machine: which run is
 * next, and every state change of a run.
 */
class RunQueue
{
    /** A running run without a heartbeat for this long is given up on. */
    public const STALE_MINUTES = 10;

    /** Ask for a (further) run of a task, optionally with the user's answer or correction. */
    public function enqueue(Task $task, ?string $instruction = null): TaskRun
    {
        $active = $task->runs()->whereIn('status', [RunStatus::Queued, RunStatus::Running])->latest('id')->first();

        if ($active?->status === RunStatus::Running) {
            throw new LogicException('Úloha práve beží.');
        }

        $run = $active ?? new TaskRun;
        $run->task_id = $task->id;
        if (filled($instruction)) {
            $run->instruction = trim($instruction);
        }
        $run->available_at = null;
        $run->defer_reason = null;
        $run->save();

        return $run;
    }

    /** Hand the next run to the runner and mark it running; null when there is nothing to do. */
    public function claim(User $user, ?string $runner = null): ?TaskRun
    {
        $this->seen($user, $runner);

        return DB::transaction(function () use ($user, $runner) {
            $this->failAbandoned($user, $runner);

            // One run at a time: two tasks in the same repository would step on each other.
            if (TaskRun::query()->forUser($user)->where('status', RunStatus::Running)->exists()) {
                return null;
            }

            // Tasks newly given to the AI get their first run on their own.
            $this->runnableTasks($user)->doesntHave('runs')->get()->each(fn (Task $task) => $this->enqueue($task));

            $run = TaskRun::query()
                ->select('task_runs.*')
                ->join('tasks', 'tasks.id', '=', 'task_runs.task_id')
                ->whereIn('tasks.id', $this->runnableTasks($user)->select('tasks.id'))
                ->where('task_runs.status', RunStatus::Queued)
                ->where(fn (Builder $q) => $q->whereNull('task_runs.available_at')->orWhere('task_runs.available_at', '<=', now()))
                ->orderBy('tasks.priority')
                ->orderBy('tasks.position')
                ->orderBy('task_runs.id')
                ->first();

            $run?->forceFill([
                'status' => RunStatus::Running,
                'runner' => $runner,
                'started_at' => now(),
                'heartbeat_at' => now(),
                'available_at' => null,
                'defer_reason' => null,
            ])->save();

            return $run;
        });
    }

    public function heartbeat(TaskRun $run): void
    {
        $this->mustBeRunning($run);
        $run->forceFill(['heartbeat_at' => now()])->save();
    }

    /** The runner could not start the run now (e.g. the repository has uncommitted changes). */
    public function defer(TaskRun $run, string $reason, int $minutes = 10): void
    {
        $this->mustBeRunning($run);

        $run->forceFill([
            'status' => RunStatus::Queued,
            'started_at' => null,
            'heartbeat_at' => null,
            'available_at' => now()->addMinutes($minutes),
            'defer_reason' => Str::limit($reason, 250),
        ])->save();
    }

    /**
     * Store what Claude Code reported.
     *
     * @param  array<string, mixed>  $report  validated by the API controller
     */
    public function finish(TaskRun $run, array $report): void
    {
        $this->mustBeRunning($run);

        $run->forceFill([
            'status' => RunStatus::from($report['status']),
            'finished_at' => now(),
            'heartbeat_at' => now(),
            'duration_seconds' => $report['duration_seconds'] ?? (int) abs(now()->diffInSeconds($run->started_at)),
            'summary' => $report['summary'] ?? null,
            'changes' => $report['changes'] ?? null,
            'verification' => $report['verification'] ?? null,
            'next_steps' => $report['next_steps'] ?? null,
            'question' => $report['question'] ?? null,
            'deploy_ready' => $report['deploy_ready'] ?? null,
            'deploy_notes' => $report['deploy_notes'] ?? null,
            'branch' => $report['branch'] ?? null,
            'base_branch' => $report['base_branch'] ?? null,
            'commits' => $report['commits'] ?? null,
            'session_id' => $report['session_id'] ?? null,
            'error' => $report['error'] ?? null,
        ])->save();
    }

    public function review(TaskRun $run): void
    {
        $run->forceFill(['reviewed_at' => now()])->save();
    }

    /** The user takes the task back: nothing more is started for it. */
    public function withdraw(Task $task): void
    {
        $task->runs()->where('status', RunStatus::Queued)->delete();
        $task->update(['assignee' => Assignee::Me]);
    }

    /** Branch for the task: the one an earlier run worked on, or a new name. */
    public function branchFor(Task $task): string
    {
        return $task->runs()->whereNotNull('branch')->latest('id')->value('branch')
            ?? 'ai/task-'.$task->id.'-'.(Str::limit(Str::slug($task->title), 40, '') ?: 'uloha');
    }

    /** Session to continue when the previous run stopped to ask the user something. */
    public function resumeSessionFor(TaskRun $run): ?string
    {
        $previous = $run->task->runs()->where('id', '<', $run->id)->latest('id')->first();

        return $previous?->status === RunStatus::NeedsInput ? $previous->session_id : null;
    }

    /** @return array{name: string|null, at: CarbonImmutable}|null */
    public function lastSeen(User $user): ?array
    {
        $seen = Cache::get($this->seenKey($user));

        return is_array($seen) ? ['name' => $seen['name'] ?? null, 'at' => CarbonImmutable::parse($seen['at'])] : null;
    }

    /** How many finished runs wait for the user to look at them. */
    public function attentionCount(User $user): int
    {
        return TaskRun::query()->forUser($user)
            ->whereNotIn('status', [RunStatus::Queued, RunStatus::Running])
            ->whereNull('reviewed_at')
            ->count();
    }

    /**
     * Open tasks given to the AI in a project that has a repository.
     *
     * @return Builder<Task>
     */
    public function runnableTasks(User $user): Builder
    {
        return Task::query()
            ->where('tasks.user_id', $user->id)
            ->whereNull('tasks.completed_at')
            ->where('tasks.assignee', Assignee::Ai)
            ->whereHas('project', fn (Builder $project) => $project->whereNotNull('repo_path')->where('repo_path', '!=', ''));
    }

    private function seen(User $user, ?string $runner): void
    {
        Cache::forever($this->seenKey($user), ['name' => $runner, 'at' => now()->toIso8601String()]);
    }

    private function seenKey(User $user): string
    {
        return 'runner-seen:'.$user->id;
    }

    /**
     * Runs left "running" by a runner that died: no heartbeat for a while, or
     * the same runner is asking for new work (it does one run at a time).
     */
    private function failAbandoned(User $user, ?string $runner): void
    {
        TaskRun::query()->forUser($user)
            ->where('status', RunStatus::Running)
            ->where(function (Builder $q) use ($runner) {
                $q->where('heartbeat_at', '<', now()->subMinutes(self::STALE_MINUTES));
                if ($runner !== null) {
                    $q->orWhere('runner', $runner);
                }
            })
            ->get()
            ->each(fn (TaskRun $run) => $run->forceFill([
                'status' => RunStatus::Failed,
                'finished_at' => now(),
                'error' => 'Runner sa počas behu odmlčal (vypnutý počítač alebo prerušený skript). Výsledok sa nezapísal; pozri vetvu v repozitári a spusti úlohu znova.',
            ])->save());
    }

    private function mustBeRunning(TaskRun $run): void
    {
        abort_unless($run->status === RunStatus::Running, 409, 'Beh už nie je v stave „beží“.');
    }
}
