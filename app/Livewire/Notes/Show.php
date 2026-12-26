<?php

namespace App\Livewire\Notes;

use App\Enums\ActionItemStatus;
use App\Enums\Assignee;
use App\Enums\NoteStatus;
use App\Enums\Priority;
use App\Jobs\ProcessNote;
use App\Livewire\Concerns\InteractsWithTasks;
use App\Models\Note;
use App\Models\NoteSuggestion;
use App\Models\Project;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * @property-read EloquentCollection<int, NoteSuggestion> $suggestions
 * @property-read Collection<int, Project> $projects
 */
class Show extends Component
{
    use InteractsWithTasks;

    public Note $note;

    public string $body = '';

    public bool $isPrivate = false;

    /** @var array<int, array{title: string, project_id: int|null, assignee: string, due_date: string|null, priority: int}> editable pending suggestions */
    public array $items = [];

    public function mount(Note $note): void
    {
        abort_unless($note->user_id === Auth::id(), 404);

        $this->note = $note;
        $this->body = (string) $note->body;
        $this->isPrivate = $note->is_private;
        $this->fillItems();
    }

    /** Autosave while typing. */
    public function updatedBody(): void
    {
        $this->validate(['body' => ['nullable', 'string', 'max:200000']], ['body.max' => 'Poznámka je príliš dlhá.']);

        $this->note->forceFill(['body' => $this->body === '' ? null : $this->body, 'edited_at' => now()])->save();
    }

    public function updatedIsPrivate(): void
    {
        $this->note->update(['is_private' => $this->isPrivate]);
    }

    public function process(): void
    {
        if ($this->note->is_private) {
            Flux::toast(variant: 'warning', text: 'Súkromná poznámka sa do AI neposiela.');

            return;
        }
        if ($this->note->isEmpty()) {
            Flux::toast(variant: 'warning', text: 'Poznámka je prázdna.');

            return;
        }

        $this->note->forceFill(['status' => NoteStatus::Processing, 'error' => null])->save();
        ProcessNote::dispatch($this->note);

        // With the sync queue the job has already finished.
        $this->note->refresh();
        $this->fillItems();
        unset($this->suggestions);
    }

    /** Polled while the note is being processed. */
    public function checkStatus(): void
    {
        $this->note->refresh();

        if ($this->note->status !== NoteStatus::Processing) {
            $this->fillItems();
            unset($this->suggestions);
        }
    }

    /** @return EloquentCollection<int, NoteSuggestion> */
    #[Computed]
    public function suggestions(): EloquentCollection
    {
        return $this->note->suggestions()->with('task', 'project.company')->orderBy('id')->get();
    }

    /** @return Collection<int, Project> */
    #[Computed]
    public function projects(): Collection
    {
        return Auth::user()->projects()->active()->with('company')->get()
            ->sortBy(fn (Project $p) => $p->company->name.' '.$p->name)->values();
    }

    public function accept(int $id): bool
    {
        $suggestion = $this->note->suggestions()->where('status', ActionItemStatus::Pending)->findOrFail($id);

        $this->validate([
            "items.{$id}.title" => ['required', 'string', 'max:255'],
            "items.{$id}.project_id" => ['nullable', Rule::exists('projects', 'id')->where('user_id', Auth::id())],
            "items.{$id}.assignee" => ['required', Rule::enum(Assignee::class)],
            "items.{$id}.due_date" => ['nullable', 'date'],
            "items.{$id}.priority" => ['required', Rule::enum(Priority::class)],
        ], ["items.{$id}.title.required" => 'Úloha potrebuje názov.']);

        $data = $this->items[$id];
        $projectId = $data['project_id'] ?: null;
        $context = 'Z poznámky z '.$this->note->created_at->translatedFormat('j. n. Y H:i').'.';

        $task = $this->board()->createInBacklog(Auth::user(), [
            'title' => $data['title'],
            'notes' => trim(($suggestion->notes ? $suggestion->notes."\n\n" : '').$context),
            'project_id' => $projectId,
            'note_id' => $this->note->id,
            'assignee' => $data['assignee'],
            'due_date' => $data['due_date'] ?: null,
        ]);

        $suggestion->update([
            'title' => $data['title'],
            'project_id' => $projectId,
            'assignee' => $data['assignee'],
            'due_date' => $data['due_date'] ?: null,
            'priority' => $data['priority'],
            'status' => ActionItemStatus::Accepted,
        ]);
        $suggestion->task()->associate($task)->save();

        unset($this->items[$id], $this->suggestions);

        return $this->attempt(fn () => $this->board()->place($task, Priority::from((int) $data['priority'])));
    }

    /** Accept every pending suggestion; stops at the first full priority to ask what to demote. */
    public function acceptAll(): void
    {
        $created = 0;

        foreach (array_keys($this->items) as $id) {
            $created++;

            if (! $this->accept($id)) {
                return;
            }
        }

        Flux::toast(variant: 'success', text: "Vytvorené úlohy: {$created}.");
    }

    public function dismiss(int $id): void
    {
        $this->note->suggestions()->findOrFail($id)->update(['status' => ActionItemStatus::Dismissed]);
        unset($this->items[$id], $this->suggestions);
    }

    public function restore(int $id): void
    {
        $suggestion = $this->note->suggestions()->where('status', ActionItemStatus::Dismissed)->findOrFail($id);
        $suggestion->update(['status' => ActionItemStatus::Pending]);
        $this->items[$id] = $this->itemForm($suggestion);
        unset($this->suggestions);
    }

    public function delete(): void
    {
        $this->note->delete();

        $this->redirectRoute('notes.index', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.notes.show')->title($this->note->title());
    }

    private function fillItems(): void
    {
        $this->items = $this->note->suggestions()
            ->where('status', ActionItemStatus::Pending)
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (NoteSuggestion $s) => [$s->id => $this->itemForm($s)])
            ->all();
    }

    /** @return array{title: string, project_id: int|null, assignee: string, due_date: string|null, priority: int} */
    private function itemForm(NoteSuggestion $suggestion): array
    {
        return [
            'title' => $suggestion->title,
            'project_id' => $suggestion->project_id,
            'assignee' => $suggestion->assignee->value,
            'due_date' => $suggestion->due_date?->toDateString(),
            'priority' => $suggestion->priority->value,
        ];
    }
}
