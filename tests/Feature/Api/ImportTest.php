<?php

use App\Enums\ActionItemStatus;
use App\Enums\NoteStatus;
use App\Enums\Priority;
use App\Livewire\Notes\Show;
use App\Models\Company;
use App\Models\Document;
use App\Models\Note;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $company = Company::factory()->for($this->user)->create(['name' => 'BikeUP']);
    $this->project = Project::factory()->for($this->user)->for($company)->create(['name' => 'Hlavny web']);
    Sanctum::actingAs($this->user);

    $this->bundle = [
        'notes' => [
            [
                'created_at' => '2026-09-08T10:15:00+02:00',
                'body' => "opravit aby ceny boli bez dph\nspravit statistiku",
                'suggestions' => [
                    ['title' => 'Opraviť ceny, aby boli bez DPH', 'notes' => 'Z poznámky.', 'project' => 'bikeup · hlavny web'],
                    ['title' => 'Spraviť štatistiku', 'project' => 'Neznámy · Projekt', 'priority' => 2, 'due_date' => '2026-12-31'],
                ],
            ],
            ['created_at' => '2026-05-20T08:00:00+02:00', 'body' => 'Ahoj, koncept mailu.', 'is_private' => true],
        ],
        'documents' => [
            ['title' => 'Príkazy', 'body' => "```\nphp artisan optimize\n```", 'project' => 'BikeUP · Hlavny web', 'for_ai' => true],
            ['title' => 'Všeobecné poznámky', 'body' => 'Text.'],
        ],
    ];
});

it('imports notes with their original date, suggestions and documents', function () {
    $this->postJson('/api/import', $this->bundle)->assertOk()->assertExactJson([
        'notes' => 2, 'suggestions' => 2, 'documents' => 2, 'skipped' => 0, 'unmatched_projects' => ['Neznámy · Projekt'],
    ]);

    $note = Note::where('body', 'like', 'opravit%')->firstOrFail();
    expect($note->user_id)->toBe($this->user->id)
        ->and($note->created_at->timezone('Europe/Bratislava')->format('Y-m-d H:i'))->toBe('2026-09-08 10:15')
        ->and($note->status)->toBe(NoteStatus::Ready)
        ->and($note->changedSinceProcessing())->toBeFalse()
        ->and($note->suggestions()->orderBy('id')->get()->map(fn ($s) => [$s->title, $s->project_id, $s->priority, $s->status])->all())->toBe([
            ['Opraviť ceny, aby boli bez DPH', $this->project->id, Priority::Backlog, ActionItemStatus::Pending],
            ['Spraviť štatistiku', null, Priority::P2, ActionItemStatus::Pending],
        ]);

    $draft = Note::where('body', 'Ahoj, koncept mailu.')->firstOrFail();
    expect($draft->is_private)->toBeTrue()->and($draft->status)->toBe(NoteStatus::Idle)->and($draft->processed_at)->toBeNull();

    expect(Document::where('title', 'Príkazy')->firstOrFail())
        ->project_id->toBe($this->project->id)
        ->for_ai->toBeTrue()
        ->and(Document::where('title', 'Všeobecné poznámky')->firstOrFail()->project_id)->toBeNull();

    // Nothing becomes a task until the user accepts the suggestion.
    expect(Task::count())->toBe(0);

    $this->actingAs($this->user);
    $first = $note->suggestions()->orderBy('id')->firstOrFail();
    Livewire::test(Show::class, ['note' => $note])->assertSee('Vytvoriť všetky (2)')->call('accept', $first->id)->assertHasNoErrors();

    expect(Task::firstOrFail())->title->toBe('Opraviť ceny, aby boli bez DPH')->note_id->toBe($note->id);
});

it('adds nothing when the same bundle is imported again', function () {
    $this->postJson('/api/import', $this->bundle)->assertOk();
    $this->postJson('/api/import', $this->bundle)->assertOk()->assertJson(['notes' => 0, 'suggestions' => 0, 'documents' => 0, 'skipped' => 4]);

    expect(Note::count())->toBe(2)->and(Document::count())->toBe(2);
});

it('rejects a broken bundle without importing a part of it', function () {
    $this->bundle['notes'][1]['body'] = '';

    $this->postJson('/api/import', $this->bundle)->assertUnprocessable()->assertJsonValidationErrors('notes.1.body');

    expect(Note::count())->toBe(0)->and(Document::count())->toBe(0);
});

it('imports only for the owner of the token', function () {
    $this->postJson('/api/import', $this->bundle)->assertOk();

    expect(Note::where('user_id', '!=', $this->user->id)->count())->toBe(0);

    $this->refreshApplication();
    $this->postJson('/api/import', $this->bundle)->assertUnauthorized();
});
