<?php

namespace App\Livewire\Meetings;

use App\Meetings\MeetingPipeline;
use App\Models\Meeting;
use App\Models\Project;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** A meeting from the notes or transcript that Google Meet wrote, pasted in as text. */
#[Title('Nová porada')]
class Create extends Component
{
    public string $title = '';

    #[Url(as: 'project')]
    public ?int $projectId = null;

    public string $heldAt = '';

    public string $text = '';

    public function mount(): void
    {
        $this->heldAt = now()->format('Y-m-d\TH:i');
    }

    /** @return Collection<int, Project> */
    #[Computed]
    public function projects(): Collection
    {
        return Auth::user()->projects()->active()->with('company')->get()
            ->sortBy(fn (Project $p) => $p->company->name.' '.$p->name);
    }

    public function save(MeetingPipeline $pipeline): void
    {
        $this->validate([
            'text' => ['required', 'string', 'min:20', 'max:500000'],
            'title' => ['nullable', 'string', 'max:255'],
            'projectId' => ['nullable', Rule::exists('projects', 'id')->where('user_id', Auth::id())],
            'heldAt' => ['required', 'date'],
        ], [
            'text.required' => 'Vlož poznámky alebo prepis z Google Meet.',
            'text.min' => 'Text je príliš krátky na zápis.',
        ]);

        $heldAt = Carbon::parse($this->heldAt);

        $meeting = Auth::user()->meetings()->create([
            'title' => filled($this->title) ? $this->title : Meeting::defaultTitle($heldAt),
            'project_id' => $this->projectId,
            'held_at' => $heldAt,
            'source_text' => trim($this->text),
        ]);

        $pipeline->summarize($meeting);

        $this->redirectRoute('meetings.show', $meeting, navigate: true);
    }

    public function render(): View
    {
        return view('livewire.meetings.create');
    }
}
