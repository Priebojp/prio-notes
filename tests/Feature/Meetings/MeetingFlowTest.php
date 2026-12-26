<?php

use App\Enums\ActionItemStatus;
use App\Enums\MeetingStatus;
use App\Enums\Priority;
use App\Livewire\Meetings\Create;
use App\Livewire\Meetings\Index;
use App\Livewire\Meetings\Show;
use App\Meetings\ActionItemDraft;
use App\Meetings\Contracts\Summarizer;
use App\Meetings\MeetingNotes;
use App\Meetings\MissingCredentials;
use App\Models\Company;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    config(['prio.capacity' => [1 => 1, 2 => 3]]);
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    useWorkingSummarizer();
});

function useWorkingSummarizer(): void
{
    app()->instance(Summarizer::class, new class implements Summarizer
    {
        public function summarize(Meeting $meeting): MeetingNotes
        {
            return new MeetingNotes('Ponuka pre klienta', 'Dohodli sme ponuku.', ['Ponuka do piatku.'], [], [
                new ActionItemDraft('Poslať ponuku', 'Klient čaká.', 'Jano', '2026-11-06', Priority::P1),
                new ActionItemDraft('Overiť ceny', null, null, null, Priority::P3),
            ]);
        }
    });
}

function useFailingSummarizer(Throwable $error): void
{
    app()->instance(Summarizer::class, new class($error) implements Summarizer
    {
        public function __construct(private Throwable $error) {}

        public function summarize(Meeting $meeting): MeetingNotes
        {
            throw $this->error;
        }
    });
}

/** A meeting made the way the user makes one: text pasted from Google Meet. */
function pasteMeeting(array $overrides = []): Meeting
{
    try {
        Livewire::test(Create::class)
            ->set('text', "Zhrnutie\nPeter a Jano prebrali ponuku pre klienta. Jano ju pošle do piatku.")
            ->set($overrides)
            ->call('save');
    } catch (RuntimeException) {
        // The sync queue rethrows after the job's failed() hook ran.
    }

    return Meeting::latest('id')->firstOrFail();
}

/** A meeting recorded before recording was removed: transcript, speakers and an audio file. */
function recordedMeeting(User $user, array $attributes = []): Meeting
{
    $meeting = Meeting::factory()->ready()->for($user)->create($attributes);

    $path = "meetings/{$user->id}/{$meeting->id}.webm";
    Storage::disk('local')->put($path, 'audio-bytes');
    $meeting->forceFill(['audio_path' => $path, 'audio_mime' => 'audio/webm'])->save();

    return $meeting;
}

it('turns text pasted from Google Meet into minutes and suggestions', function () {
    $meeting = pasteMeeting();

    expect($meeting->status)->toBe(MeetingStatus::Ready)
        ->and($meeting->title)->toBe('Ponuka pre klienta')
        ->and($meeting->source_text)->toContain('Jano ju pošle do piatku.')
        ->and($meeting->transcript)->toBeNull()
        ->and($meeting->audio_path)->toBeNull()
        ->and($meeting->actionItems()->count())->toBe(2);

    $this->get(route('meetings.show', $meeting))->assertOk()->assertSee('Podklad')->assertSee('Jano ju pošle do piatku.');
});

it('needs some text to make minutes from', function () {
    Livewire::test(Create::class)->call('save')->assertHasErrors('text');
    Livewire::test(Create::class)->set('text', 'krátke')->call('save')->assertHasErrors('text');
});

it('keeps a title the user typed', function () {
    expect(pasteMeeting(['title' => 'Týždenný sync'])->title)->toBe('Týždenný sync');
});

it('marks the meeting failed and can be tried again', function () {
    useFailingSummarizer(new RuntimeException('API nedostupné'));

    $meeting = pasteMeeting();

    expect($meeting->status)->toBe(MeetingStatus::Failed)
        ->and($meeting->error)->toContain('API nedostupné')
        ->and($meeting->source_text)->not->toBeNull();

    useWorkingSummarizer();
    Livewire::test(Show::class, ['meeting' => $meeting])->call('retry');

    expect($meeting->fresh()->status)->toBe(MeetingStatus::Ready)
        ->and($meeting->fresh()->error)->toBeNull()
        ->and($meeting->actionItems()->count())->toBe(2);
});

it('fails right away when the API key is missing', function () {
    useFailingSummarizer(new MissingCredentials('Chýba ANTHROPIC_API_KEY v .env.'));

    $meeting = pasteMeeting();

    expect($meeting->status)->toBe(MeetingStatus::Failed)
        ->and($meeting->error)->toBe('Zápis zlyhal: Chýba ANTHROPIC_API_KEY v .env.');
});

it('turns a suggestion into a task in the chosen priority', function () {
    $company = Company::factory()->for($this->user)->create();
    $project = Project::factory()->for($this->user)->for($company)->create();
    $meeting = pasteMeeting(['projectId' => $project->id]);
    $item = $meeting->actionItems()->where('title', 'Poslať ponuku')->firstOrFail();

    Livewire::test(Show::class, ['meeting' => $meeting])
        ->set("items.{$item->id}.title", 'Poslať ponuku klientovi')
        ->call('accept', $item->id)
        ->assertHasNoErrors();

    $task = Task::where('title', 'Poslať ponuku klientovi')->firstOrFail();

    expect($task->priority)->toBe(Priority::P1)
        ->and($task->project_id)->toBe($project->id)
        ->and($task->meeting_id)->toBe($meeting->id)
        ->and($task->due_date->toDateString())->toBe('2026-11-06')
        ->and($task->notes)->toContain('Klient čaká.')->toContain('Zodpovedný: Jano')
        ->and($item->fresh()->status)->toBe(ActionItemStatus::Accepted)
        ->and($item->fresh()->task_id)->toBe($task->id);
});

it('asks what to demote when a suggestion goes into a full P1', function () {
    Task::factory()->for($this->user)->priority(Priority::P1)->create(['title' => 'Staré P1']);
    $meeting = pasteMeeting();
    $item = $meeting->actionItems()->where('title', 'Poslať ponuku')->firstOrFail();

    Livewire::test(Show::class, ['meeting' => $meeting])
        ->call('accept', $item->id)
        ->assertSet('conflictPriority', 1)
        ->assertSee('Staré P1');

    // The task exists (waiting in backlog) until the user picks what to demote.
    expect(Task::where('title', 'Poslať ponuku')->first()->priority)->toBe(Priority::Backlog);
});

it('creates all suggestions at once and can dismiss and restore', function () {
    $meeting = pasteMeeting();
    [$first, $second] = $meeting->actionItems()->orderBy('id')->get();

    $page = Livewire::test(Show::class, ['meeting' => $meeting])
        ->call('dismiss', $first->id)
        ->call('restore', $first->id)
        ->set("items.{$first->id}.priority", 2)
        ->call('acceptAll');

    expect($meeting->tasks()->pluck('priority', 'title')->map->value->all())
        ->toEqual(['Poslať ponuku' => 2, 'Overiť ceny' => 3]);
    $page->assertSet('items', []);
});

it('renames the speakers of an old recording and re-runs the minutes', function () {
    $meeting = recordedMeeting($this->user);
    $meeting->actionItems()->create(['title' => 'Už prijatá', 'status' => ActionItemStatus::Accepted]);
    $meeting->actionItems()->create(['title' => 'Ešte čaká']);

    Livewire::test(Show::class, ['meeting' => $meeting])
        ->set('speakerNames.speaker_0', 'Peter')
        ->set('speakerNames.speaker_1', 'Jano')
        ->call('saveSpeakers');

    expect($meeting->fresh()->speakers)->toBe(['speaker_0' => 'Peter', 'speaker_1' => 'Jano'])
        // accepted suggestion kept, pending ones replaced by the new run
        ->and($meeting->actionItems()->pluck('title')->all())->toBe(['Už prijatá', 'Poslať ponuku', 'Overiť ceny']);
});

it('shows meetings and their pages only to the owner', function () {
    $meeting = pasteMeeting();
    $recorded = recordedMeeting($this->user);

    $this->get(route('meetings.index'))->assertOk()->assertSee('Ponuka pre klienta');
    $this->get(route('meetings.show', $meeting))->assertOk()->assertSee('Dohodli sme ponuku.');
    $this->get(route('meetings.show', $recorded))->assertOk()->assertSee('Do piatku pošlem ponuku.');
    $this->get(route('meetings.audio', $recorded))->assertOk();
    $this->get(route('meetings.create'))->assertOk();
    Livewire::test(Index::class)->assertSee('2 návrhy úloh');

    $this->actingAs(User::factory()->create());
    $this->get(route('meetings.show', $meeting))->assertNotFound();
    $this->get(route('meetings.audio', $recorded))->assertNotFound();
});

it('deletes a meeting with its recording but keeps created tasks', function () {
    $meeting = recordedMeeting($this->user);
    $item = $meeting->actionItems()->create(['title' => 'Overiť ceny']);
    $path = $meeting->audio_path;

    $page = Livewire::test(Show::class, ['meeting' => $meeting]);
    $page->call('accept', $item->id);
    $page->call('delete')->assertRedirect(route('meetings.index'));

    Storage::disk('local')->assertMissing($path);
    expect(Meeting::count())->toBe(0)
        ->and(Task::where('title', 'Overiť ceny')->first()->meeting_id)->toBeNull();
});

it('prunes old recordings but keeps the transcript', function () {
    $old = recordedMeeting($this->user, ['processed_at' => now()->subDays(31)]);
    $fresh = recordedMeeting($this->user);
    [$oldPath, $freshPath] = [$old->audio_path, $fresh->audio_path];

    $this->artisan('meetings:prune-audio')->assertSuccessful();

    Storage::disk('local')->assertMissing($oldPath);
    Storage::disk('local')->assertExists($freshPath);
    expect($old->fresh()->audio_path)->toBeNull()
        ->and($old->fresh()->audio_deleted_at)->not->toBeNull()
        ->and($old->fresh()->transcript)->not->toBeNull();
});
