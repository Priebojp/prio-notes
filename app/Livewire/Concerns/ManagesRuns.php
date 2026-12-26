<?php

namespace App\Livewire\Concerns;

use App\Enums\Assignee;
use App\Enums\RunStatus;
use App\Models\TaskRun;
use App\Runs\RunQueue;
use App\Services\TimeTracker;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;

/**
 * What the user can do with the runs of Claude Code: answer and run again,
 * mark a result as seen, accept it, take a task back.
 *
 * For components that also use InteractsWithTasks.
 */
trait ManagesRuns
{
    /** @var array<int, string> run id => the user's answer or further instruction */
    public array $replies = [];

    /** Forget cached runs after one of the actions below changed them. */
    abstract public function refreshRuns(): void;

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

    protected function findRun(int $id): TaskRun
    {
        return TaskRun::query()->forUser(Auth::user())->with('task')->findOrFail($id);
    }

    protected function queue(): RunQueue
    {
        return app(RunQueue::class);
    }
}
