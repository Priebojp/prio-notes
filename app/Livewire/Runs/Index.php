<?php

namespace App\Livewire\Runs;

use App\Enums\Assignee;
use App\Enums\RunStatus;
use App\Livewire\Concerns\InteractsWithTasks;
use App\Livewire\Concerns\ManagesRuns;
use App\Models\Task;
use App\Models\TaskRun;
use Carbon\CarbonImmutable;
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
    use InteractsWithTasks, ManagesRuns;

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
}
