<?php

namespace App\Livewire\Docs;

use App\Models\Document;
use App\Models\Project;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * One page of documentation. Opens for reading; editing is a mode of the
 * same page (?edit=1), which is also where a new document starts.
 *
 * @property-read Collection<int, Project> $projects
 */
class Show extends Component
{
    public Document $document;

    #[Url(as: 'edit')]
    public bool $editing = false;

    public string $title = '';

    public string $body = '';

    public ?int $projectId = null;

    public bool $forAi = false;

    public function mount(Document $document): void
    {
        abort_unless($document->user_id === Auth::id(), 404);

        $this->document = $document;
        $this->fillForm();
    }

    public function edit(): void
    {
        $this->fillForm();
        $this->editing = true;
    }

    public function save(): void
    {
        $data = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:200000'],
            'projectId' => ['nullable', Rule::exists('projects', 'id')->where('user_id', Auth::id())],
            'forAi' => ['boolean'],
        ], ['body.max' => 'Dokument je príliš dlhý.']);

        $this->document->update([
            'title' => $data['title'],
            'body' => $data['body'] === '' ? null : $data['body'],
            'project_id' => $data['projectId'],
            'for_ai' => $data['forAi'],
        ]);

        $this->editing = false;
        Flux::toast(variant: 'success', text: 'Dokument uložený.');
    }

    /** Leave editing; a document that was never written to is not kept. */
    public function cancel(): void
    {
        if ($this->document->isUntouched()) {
            $this->delete();

            return;
        }

        $this->resetValidation();
        $this->fillForm();
        $this->editing = false;
    }

    public function delete(): void
    {
        $project = $this->document->project;
        $this->document->delete();

        $project
            ? $this->redirectRoute('projects.show', $project, navigate: true)
            : $this->redirectRoute('docs.index', navigate: true);
    }

    /** @return Collection<int, Project> */
    #[Computed]
    public function projects(): Collection
    {
        return Auth::user()->projects()->active()->with('company')->get()
            ->sortBy(fn (Project $p) => $p->company->name.' '.$p->name);
    }

    public function render(): View
    {
        return view('livewire.docs.show')->title($this->document->title);
    }

    private function fillForm(): void
    {
        $this->title = $this->document->isUntouched() ? '' : $this->document->title;
        $this->body = (string) $this->document->body;
        $this->projectId = $this->document->project_id;
        $this->forAi = $this->document->for_ai;
    }
}
