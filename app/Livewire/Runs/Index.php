<?php

namespace App\Livewire\Runs;

use App\Enums\Assignee;
use App\Enums\RunStatus;
use App\Livewire\Concerns\InteractsWithTasks;
use App\Models\Task;
use App\Models\TaskRun;
use App\Runs\RunQueue;
use App\Services\TimeTracker;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * What Claude Code did on the tasks given to it: results waiting for the
 * user, what is running or queued, and the history.
 *
 * @property-read EloquentCollection<int, TaskRun> $attention
 * @property-read EloquentCollection<int, TaskRun> $active
 * @property-read EloquentCollection<int, Task> $waiting
 * @property-read EloquentCollection<int, Task> $withoutRepo
 * @property-read EloquentCollection<int, TaskRun> $history
 * @property-read array{name: string|null, at: CarbonImmutable}|null $runner
 */
#[Title('AI úlohy')]
class Index extends Component
{
    use InteractsWithTasks;

    /** @var array<int, string> run id => the user's answer or further instruction */
    public array $replies = [];

    /** @return EloquentCollection<int, TaskRun> finished runs the user has not dealt with yet */
    #[Computed]
    public function attention(): EloquentCollection
    {
        return $this->runs()
            ->whereNotIn('status', [RunStatus::Queued, RunStatus::Running])
            ->whereNull('reviewed_at')
            ->latest('finished_at')
            ->get();
    }

    /** @return EloquentCollection<int, TaskRun> */
    #[Computed]
    public function active(): EloquentCollection
    {
        return $this->runs()
            ->whereIn('status', [RunStatus::Queued, RunStatus::Running])
            ->whereHas('task', fn (Builder $task) => $task->whereNull('completed_at')->where('assignee', Assignee::Ai))
            ->orderByRaw('status = ? desc', [RunStatus::Running->value])
            ->orderBy('id')
            ->get();
    }

    /** @return EloquentCollection<int, Task> AI tasks the runner has not picked up yet */
    #[Computed]
    public function waiting(): EloquentCollection
    {
        return $this->queue()->runnableTasks(Auth::user())->doesntHave('runs')
            ->with('project.company')->orderBy('priority')->orderBy('position')->get();
    }

    /** @return EloquentCollection<int, Task> AI tasks that cannot run: no project or no repository folder */
    #[Computed]
    public function withoutRepo(): EloquentCollection
    {
        return Auth::user()->tasks()->open()->where('assignee', Assignee::Ai)
            ->whereNotIn('id', $this->queue()->runnableTasks(Auth::user())->select('tasks.id'))
            ->with('project.company')->orderBy('priority')->orderBy('position')->get();
    }

    /** @return EloquentCollection<int, TaskRun> */
    #[Computed]
    public function history(): EloquentCollection
    {
        return $this->runs()->whereNotNull('reviewed_at')->latest('finished_at')->limit(20)->get();
    }

    /** @return array{name: string|null, at: CarbonImmutable}|null */
    #[Computed]
    public function runner(): ?array
    {
        return $this->queue()->lastSeen(Auth::user());
    }

    /** Run the task again with what the user wrote (an answer to a question, a correction). */
    public function rerun(int $runId): void
    {
        $run = $this->findRun($runId);

        $this->validate(
            ["replies.{$runId}" => [$run->status === RunStatus::NeedsInput ? 'required' : 'nullable', 'string', 'max:20000']],
            ["replies.{$runId}.required" => 'Napíš odpoveď na otázku.'],
        );

        if ($run->task->isDone()) {
            $this->board()->reopen($run->task);
        }
        $run->task->update(['assignee' => Assignee::Ai]);

        $this->queue()->enqueue($run->task, $this->replies[$runId] ?? null);
        $this->queue()->review($run);

        unset($this->replies[$runId]);
        $this->refreshRuns();
        Flux::toast(text: 'Úloha je znova vo fronte.');
    }

    public function review(int $runId): void
    {
        $this->queue()->review($this->findRun($runId));
        $this->refreshRuns();
    }

    /** The result is fine: close the task. */
    public function finishTask(int $runId): void
    {
        $run = $this->findRun($runId);

        if (! $run->task->isDone()) {
            app(TimeTracker::class)->stopTask($run->task);
            $this->board()->complete($run->task);
        }
        $this->queue()->review($run);

        $this->refreshRuns();
        $this->dispatch('tasks-changed');
        Flux::toast(variant: 'success', text: 'Úloha je hotová.');
    }

    /** Take a task back from the AI before the runner starts it. */
    public function takeBack(int $taskId): void
    {
        $this->queue()->withdraw($this->findTask($taskId));

        $this->refreshRuns();
        $this->dispatch('tasks-changed');
    }

    public function refreshRuns(): void
    {
        unset($this->attention, $this->active, $this->waiting, $this->withoutRepo, $this->history, $this->runner);
    }

    public function render(): View
    {
        return view('livewire.runs.index');
    }

    /** @return Builder<TaskRun> */
    private function runs(): Builder
    {
        return TaskRun::query()->forUser(Auth::user())->with('task.project.company');
    }

    private function findRun(int $id): TaskRun
    {
        return TaskRun::query()->forUser(Auth::user())->with('task')->findOrFail($id);
    }

    private function queue(): RunQueue
    {
        return app(RunQueue::class);
    }
}
