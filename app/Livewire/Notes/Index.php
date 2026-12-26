<?php

namespace App\Livewire\Notes;

use App\Enums\ActionItemStatus;
use App\Models\Note;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * @property-read LengthAwarePaginator<int, Note> $notes
 */
#[Title('Poznámky')]
class Index extends Component
{
    use WithPagination;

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
        return Auth::user()->notes()
            ->withCount([
                'suggestions as pending_count' => fn ($q) => $q->where('status', ActionItemStatus::Pending),
                'tasks',
            ])
            ->latest('created_at')
            ->latest('id')
            ->paginate(30);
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

    public function render(): View
    {
        return view('livewire.notes.index');
    }
}
