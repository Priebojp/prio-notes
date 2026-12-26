<?php

namespace App\Livewire\Tasks;

use App\Livewire\Concerns\InteractsWithTasks;
use App\Livewire\Concerns\ManagesRuns;
use App\Models\Task;
use App\Models\TaskRun;
use App\Runs\RunQueue;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Read-only page of one task: the assignment, where it stands and every run
 * of Claude Code with its report. Editing stays in the task editor dialog.
 *
 * @property-read Task|null $task
 * @property-read EloquentCollection<int, TaskRun> $runs
 * @property-read string $state
 */
class Show extends Component
{
    use InteractsWithTasks, ManagesRuns;

    /** The id, not the model: the task can be deleted in the editor while this page is open. */
    #[Locked]
    public int $taskId;

    public function mount(Task $task): void
    {
        abort_unless($task->user_id === Auth::id(), 404);

        $this->taskId = $task->id;
    }

    #[Computed]
    public function task(): ?Task
    {
        return Auth::user()->tasks()->withTrackedTime()->with('project.company', 'note', 'meeting')->find($this->taskId);
    }

    /** @return EloquentCollection<int, TaskRun> newest first */
    #[Computed]
    public function runs(): EloquentCollection
    {
        return TaskRun::query()->where('task_id', $this->taskId)->forUser(Auth::user())->latest('id')->get();
    }

    /**
     * Where the task stands with the AI: mine, done, running, queued,
     * waiting (for the runner to pick it up), blocked (no repository) or idle.
     */
    #[Computed]
    public function state(): string
    {
        $task = $this->task;
        $latest = $this->runs->first();

        return match (true) {
            $task === null, ! $task->isForAi() => 'mine',
            $task->isDone() => 'done',
            $latest?->status->isActive() => $latest->status->value,
            ! $task->project?->hasRepo() => 'blocked',
            $latest === null => 'waiting',
            default => 'idle',
        };
    }

    /**
     * Replaces the listener of InteractsWithTasks: a component has one
     * listener per event, and this page has more to reload than the timer.
     */
    #[On('tasks-changed')]
    #[On('timer-changed')]
    public function refreshTasks(): void
    {
        unset($this->runningEntry);
        $this->refreshRuns();
    }

    public function refreshRuns(): void
    {
        unset($this->task, $this->runs, $this->state);

        if ($this->task === null) {
            $this->redirectRoute('runs.index', navigate: true);
        }
    }

    public function render(): View
    {
        return view('livewire.tasks.show', [
            'task' => $this->task,
            'runner' => app(RunQueue::class)->lastSeen(Auth::user()),
        ])->title($this->task->title ?? 'Úloha');
    }
}
