<?php

namespace App\Livewire;

use App\Enums\Assignee;
use App\Enums\Priority;
use App\Livewire\Concerns\InteractsWithTasks;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskRun;
use App\Models\TimeEntry;
use App\Runs\RunQueue;
use App\Services\TimeTracker;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Create / edit dialog, mounted once in the app layout and opened with the
 * browser event `edit-task` ({ id } to edit; { projectId } and { priority }
 * preselect them for a new task).
 */
class TaskEditor extends Component
{
    use InteractsWithTasks;

    public ?int $taskId = null;

    public string $title = '';

    public string $notes = '';

    public ?int $projectId = null;

    public ?string $dueDate = null;

    public int $priority = 3;

    /** 'me' or 'ai' (Claude Code through the runner) */
    public string $assignee = 'me';

    public ?int $estimateMinutes = null;

    public ?int $logMinutes = null;

    public ?string $logDate = null;

    public string $logNote = '';

    #[On('edit-task')]
    public function open(?int $id = null, ?int $projectId = null, ?int $priority = null): void
    {
        $this->resetValidation();
        $this->reset('taskId', 'title', 'notes', 'projectId', 'dueDate', 'priority', 'assignee', 'estimateMinutes', 'logMinutes', 'logNote');
        $this->logDate = today()->toDateString();
        unset($this->timeEntries, $this->trackedSeconds, $this->latestRun);

        if ($id !== null) {
            $task = $this->findTask($id);
            $this->taskId = $task->id;
            $this->title = $task->title;
            $this->notes = (string) $task->notes;
            $this->projectId = $task->project_id;
            $this->dueDate = $task->due_date?->toDateString();
            $this->priority = $task->priority->value;
            $this->assignee = $task->assignee->value;
            $this->estimateMinutes = $task->estimate_minutes;
        } else {
            $this->projectId = $projectId;
            $this->priority = (Priority::tryFrom((int) $priority) ?? Priority::from($this->priority))->value;
        }

        Flux::modal('task-editor')->show();
    }

    public function save(): void
    {
        $data = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:20000'],
            'projectId' => ['nullable', Rule::exists('projects', 'id')->where('user_id', Auth::id())],
            'dueDate' => ['nullable', 'date'],
            'priority' => ['required', Rule::enum(Priority::class)],
            'assignee' => ['required', Rule::enum(Assignee::class)],
            'estimateMinutes' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        $attributes = [
            'title' => $data['title'],
            'notes' => $data['notes'] ?: null,
            'project_id' => $data['projectId'],
            'assignee' => $data['assignee'],
            'due_date' => $data['dueDate'],
            'estimate_minutes' => $data['estimateMinutes'],
        ];

        if ($this->taskId) {
            $task = $this->findTask($this->taskId);
            $task->update($attributes);

            if (! $task->isForAi()) {
                // Taken back from the AI: nothing queued should start any more.
                app(RunQueue::class)->withdraw($task);
            }
        } else {
            $task = $this->board()->createInBacklog(Auth::user(), $attributes);
        }

        Flux::modal('task-editor')->close();

        $placed = $this->attempt(fn () => $this->board()->place($task, Priority::from($this->priority)));

        $this->dispatch('tasks-changed');
        if ($placed) {
            Flux::toast(variant: 'success', text: 'Úloha uložená.');
        }
    }

    public function delete(): void
    {
        $this->deleteTask((int) $this->taskId);

        // The dialog stays mounted: without this its next render would look the deleted task up.
        $this->reset('taskId');
        unset($this->timeEntries, $this->trackedSeconds, $this->latestRun);

        Flux::modal('task-editor')->close();
    }

    public function logTime(): void
    {
        $this->validate([
            'logMinutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'logDate' => ['required', 'date', 'before_or_equal:today'],
            'logNote' => ['nullable', 'string', 'max:255'],
        ], ['logMinutes.required' => 'Zadaj počet minút.']);

        app(TimeTracker::class)->log(
            $this->findTask($this->taskId),
            $this->logMinutes,
            Carbon::parse($this->logDate),
            $this->logNote ?: null,
        );

        $this->reset('logMinutes', 'logNote');
        $this->dispatch('tasks-changed');
    }

    public function deleteEntry(int $id): void
    {
        $this->findTask($this->taskId)->timeEntries()->findOrFail($id)->delete();
        $this->dispatch('tasks-changed');
        $this->dispatch('timer-changed');
    }

    /** Latest Claude Code run of the task, shown as a status line. */
    #[Computed]
    public function latestRun(): ?TaskRun
    {
        return $this->taskId === null ? null : $this->findTask($this->taskId)->latestRun;
    }

    /** @return EloquentCollection<int, TimeEntry> */
    #[Computed]
    public function timeEntries(): EloquentCollection
    {
        if ($this->taskId === null) {
            return new EloquentCollection;
        }

        return $this->findTask($this->taskId)->timeEntries()->latest('started_at')->limit(30)->get();
    }

    #[Computed]
    public function trackedSeconds(): int
    {
        return $this->taskId === null ? 0 : (int) $this->findTask($this->taskId)->timeEntries()->sum('seconds');
    }

    /** @return Collection<int, Project> */
    #[Computed]
    public function projects(): Collection
    {
        return Auth::user()->projects()->active()->with('company')->get()
            ->sortBy(fn (Project $p) => $p->company->name.' '.$p->name);
    }
}
