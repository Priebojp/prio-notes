<?php

namespace App\Livewire\Projects;

use App\Livewire\Concerns\InteractsWithTasks;
use App\Models\Document;
use App\Models\Project;
use App\Models\Task;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

class Show extends Component
{
    use InteractsWithTasks;

    public Project $project;

    public string $name = '';

    /** Folder of the git repository on the PC where the runner works. */
    public string $repoPath = '';

    public function mount(Project $project): void
    {
        abort_unless($project->user_id === Auth::id(), 404);

        $this->project = $project;
        $this->name = $project->name;
        $this->repoPath = (string) $project->repo_path;
    }

    /** @return Collection<int, Task> */
    #[Computed]
    public function openTasks(): Collection
    {
        return $this->project->tasks()->open()->with('project.company', 'latestRun')->withTrackedTime()
            ->orderBy('priority')->orderBy('position')->get();
    }

    /** @return Collection<int, Task> */
    #[Computed]
    public function doneTasks(): Collection
    {
        return $this->project->tasks()->done()->with('project.company', 'latestRun')->withTrackedTime()
            ->latest('completed_at')->limit(20)->get();
    }

    /** @return Collection<int, Document> */
    #[Computed]
    public function documents(): Collection
    {
        return $this->project->documents()->orderBy('title')->get();
    }

    public function createDocument(): void
    {
        $document = Document::startFor(Auth::user(), $this->project);

        $this->redirectRoute('docs.show', ['document' => $document, 'edit' => 1], navigate: true);
    }

    public function rename(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'repoPath' => ['nullable', 'string', 'max:255', 'starts_with:/'],
        ], ['repoPath.starts_with' => 'Zadaj celú cestu od koreňa, napríklad /home/peter/PhpstormProjects/bikeUp.']);

        $this->project->update(['name' => $this->name, 'repo_path' => trim($this->repoPath) ?: null]);

        Flux::modal('project-settings')->close();
    }

    public function toggleArchive(): void
    {
        $this->project->update(['archived_at' => $this->project->archived_at ? null : now()]);

        Flux::modal('project-settings')->close();
    }

    public function render(): View
    {
        return view('livewire.projects.show')->title($this->project->name);
    }
}
