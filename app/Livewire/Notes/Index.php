<?php

namespace App\Livewire\Notes;

use App\Enums\ActionItemStatus;
use App\Models\Note;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * @property-read LengthAwarePaginator<int, Note> $notes
 */
#[Title('Poznámky')]
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    /** Only notes whose task suggestions still wait to be gone through. */
    #[Url(as: 'navrhy')]
    public bool $pendingOnly = false;

    /** /notes?new=1 (the installed app's shortcut) opens a new note straight away. */
    public function mount(): void
    {
        if (request()->boolean('new')) {
            $this->create();
        }
    }

    /** @return LengthAwarePaginator<int, Note> */
    #[Computed]
    public function notes(): LengthAwarePaginator
    {
        $term = trim($this->search);
        $like = '%'.addcslashes($term, '%_\\').'%';

        return Auth::user()->notes()
            ->when($term !== '', fn (Builder $q) => $q->where('body', 'like', $like))
            ->when($this->pendingOnly, fn (Builder $q) => $q->whereHas('suggestions', $this->pending(...)))
            ->withCount([
                'suggestions as pending_count' => $this->pending(...),
                'tasks',
            ])
            ->latest('created_at')
            ->latest('id')
            ->paginate(30);
    }

    /** How many notes still have suggestions to go through: the filter's label. */
    #[Computed]
    public function pendingNotes(): int
    {
        return Auth::user()->notes()->whereHas('suggestions', $this->pending(...))->count();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'pendingOnly'], true)) {
            $this->resetPage();
        }
    }

    /** Opens a fresh note; an untouched empty one is reused instead of piling up. */
    public function create(): void
    {
        $user = Auth::user();

        $note = $user->notes()->whereNull('body')->doesntHave('suggestions')->latest('id')->first();

        if ($note === null) {
            $note = $user->notes()->create();
        } else {
            // The stamp is the moment the user starts writing.
            $note->forceFill(['created_at' => now()])->save();
        }

        $this->redirectRoute('notes.show', $note, navigate: true);
    }

    /** @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query */
    private function pending(Builder $query): void
    {
        $query->where('status', ActionItemStatus::Pending);
    }

    public function render(): View
    {
        return view('livewire.notes.index');
    }
}
