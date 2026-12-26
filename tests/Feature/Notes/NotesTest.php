<?php

use Anthropic\Client;
use App\Enums\ActionItemStatus;
use App\Enums\Assignee;
use App\Enums\NoteStatus;
use App\Enums\Priority;
use App\Livewire\Notes\Index;
use App\Livewire\Notes\Show;
use App\Meetings\MissingCredentials;
use App\Models\Company;
use App\Models\Note;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notes\ClaudeNoteProcessor;
use App\Notes\Contracts\NoteProcessor;
use App\Notes\SuggestionDraft;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Livewire\Livewire;

beforeEach(function () {
    config(['prio.capacity' => [1 => 1, 2 => 3]]);
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $company = Company::factory()->for($this->user)->create(['name' => 'BikeUP']);
    $this->shop = Project::factory()->for($this->user)->for($company)->create(['name' => 'E-shop', 'repo_path' => '/home/me/bikeup']);
    $this->office = Project::factory()->for($this->user)->for($company)->create(['name' => 'Kancelária']);

    $shop = $this->shop;
    $this->app->instance(NoteProcessor::class, new class($shop) implements NoteProcessor
    {
        public function __construct(private Project $shop) {}

        public function process(Note $note): array
        {
            return [
                new SuggestionDraft('Opraviť export skladu', 'Export časov skladu padá na prázdnom riadku.', $this->shop->id, Assignee::Ai, null, Priority::P2),
                new SuggestionDraft('Zaplatiť faktúru za hosting', null, null, Assignee::Me, '2026-12-30', Priority::P3),
            ];
        }
    });
});

/**
 * @param  array<string, mixed>  $payload
 * @param  array<int, mixed>  $history
 */
function claudeAnswering(array $payload, array &$history): Client
{
    $stack = HandlerStack::create(new MockHandler([
        new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => json_encode($payload), 'citations' => null]],
            'stop_reason' => 'end_turn', 'stop_sequence' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
        ])),
    ]));
    $stack->push(Middleware::history($history));

    return new Client(apiKey: 'test-key', requestOptions: ['transporter' => new GuzzleClient(['handler' => $stack]), 'maxRetries' => 0]);
}

it('opens a new note stamped with the time it was started', function () {
    $this->travelTo('2026-12-26 14:32:00');

    Livewire::test(Index::class)->call('create')->assertRedirect(route('notes.show', Note::firstOrFail()));

    $note = Note::firstOrFail();
    expect($note->created_at->format('Y-m-d H:i'))->toBe('2026-12-26 14:32')
        ->and($note->isEmpty())->toBeTrue();

    // An untouched empty note is reused, with a fresh stamp, instead of piling up.
    $this->travelTo('2026-12-27 09:00:00');
    Livewire::test(Index::class)->call('create');

    expect(Note::count())->toBe(1)
        ->and($note->fresh()->created_at->format('Y-m-d H:i'))->toBe('2026-12-27 09:00');

    $this->get(route('notes.show', $note))->assertOk()->assertSee('27. 12. 2026 09:00');
});

it('opens a new note from the installed app shortcut', function () {
    $this->get('/notes?new=1')->assertRedirect(route('notes.show', Note::firstOrFail()));
});

it('saves the text while typing and names the note by its first line', function () {
    $note = Note::factory()->for($this->user)->create(['body' => null, 'edited_at' => null]);

    Livewire::test(Show::class, ['note' => $note])->set('body', "bikeup: opraviť export\n\nzaplatiť hosting");

    expect($note->fresh()->body)->toBe("bikeup: opraviť export\n\nzaplatiť hosting")
        ->and($note->fresh()->edited_at)->not->toBeNull()
        ->and($note->fresh()->title())->toBe('bikeup: opraviť export');

    Livewire::test(Index::class)->assertSee('bikeup: opraviť export');
});

it('turns a note into suggestions with a project and who does it', function () {
    $note = Note::factory()->for($this->user)->create();

    Livewire::test(Show::class, ['note' => $note])
        ->call('process')
        ->assertSee('Export časov skladu padá na prázdnom riadku.')
        ->assertSee('Vytvoriť všetky (2)');

    $note->refresh();
    [$export, $invoice] = $note->suggestions()->orderBy('id')->get();

    expect($note->status)->toBe(NoteStatus::Ready)
        ->and($note->processed_at)->not->toBeNull()
        ->and($export->project_id)->toBe($this->shop->id)
        ->and($export->assignee)->toBe(Assignee::Ai)
        ->and($invoice->assignee)->toBe(Assignee::Me)
        ->and($invoice->due_date->toDateString())->toBe('2026-12-30');
});

it('creates a task for the AI from an accepted suggestion', function () {
    $note = Note::factory()->for($this->user)->create(['created_at' => '2026-12-26 14:32:00']);
    $page = Livewire::test(Show::class, ['note' => $note])->call('process');
    $export = $note->suggestions()->where('title', 'Opraviť export skladu')->firstOrFail();

    $page->set("items.{$export->id}.title", 'Opraviť export časov skladu')
        ->call('accept', $export->id)
        ->assertHasNoErrors();

    $task = Task::where('title', 'Opraviť export časov skladu')->firstOrFail();

    expect($task->assignee)->toBe(Assignee::Ai)
        ->and($task->project_id)->toBe($this->shop->id)
        ->and($task->note_id)->toBe($note->id)
        ->and($task->priority)->toBe(Priority::P2)
        ->and($task->notes)->toContain('padá na prázdnom riadku')->toContain('Z poznámky z 26. 12. 2026 14:32')
        ->and($export->fresh()->status)->toBe(ActionItemStatus::Accepted)
        ->and($export->fresh()->task_id)->toBe($task->id);
});

it('lets the user change the project and who does it before accepting', function () {
    $note = Note::factory()->for($this->user)->create();
    $page = Livewire::test(Show::class, ['note' => $note])->call('process');
    $invoice = $note->suggestions()->where('title', 'Zaplatiť faktúru za hosting')->firstOrFail();

    $page->set("items.{$invoice->id}.project_id", $this->office->id)
        ->set("items.{$invoice->id}.priority", 4)
        ->call('accept', $invoice->id);

    $task = Task::where('title', 'Zaplatiť faktúru za hosting')->firstOrFail();
    expect($task->project_id)->toBe($this->office->id)
        ->and($task->assignee)->toBe(Assignee::Me)
        ->and($task->priority)->toBe(Priority::Backlog);

    // Someone else's project is refused.
    $foreign = Project::factory()->create();
    $export = $note->suggestions()->where('title', 'Opraviť export skladu')->firstOrFail();
    $page->set("items.{$export->id}.project_id", $foreign->id)->call('accept', $export->id)->assertHasErrors("items.{$export->id}.project_id");
});

it('keeps accepted and dismissed suggestions when the note is processed again', function () {
    $note = Note::factory()->for($this->user)->create();
    $page = Livewire::test(Show::class, ['note' => $note])->call('process');
    [$export, $invoice] = $note->suggestions()->orderBy('id')->get();

    $page->call('accept', $export->id)->call('dismiss', $invoice->id)->call('process');

    // accepted + dismissed stay, the run adds its two pending ones again
    expect($note->suggestions()->count())->toBe(4)
        ->and($note->suggestions()->where('status', ActionItemStatus::Pending)->count())->toBe(2);

    $page->call('restore', $invoice->id)->call('acceptAll');
    expect($note->tasks()->count())->toBe(4);
});

it('never sends a private note to the AI', function () {
    $note = Note::factory()->for($this->user)->create(['body' => 'heslo: tajne123']);

    Livewire::test(Show::class, ['note' => $note])->set('isPrivate', true)->call('process');

    expect($note->fresh()->is_private)->toBeTrue()
        ->and($note->fresh()->status)->toBe(NoteStatus::Idle)
        ->and($note->suggestions()->count())->toBe(0);
});

it('marks the note failed when processing breaks', function () {
    $this->app->instance(NoteProcessor::class, new class implements NoteProcessor
    {
        public function process(Note $note): array
        {
            throw new RuntimeException('API nedostupné');
        }
    });
    $note = Note::factory()->for($this->user)->create();

    try {
        Livewire::test(Show::class, ['note' => $note])->call('process');
    } catch (RuntimeException) {
        // The sync queue rethrows after the job's failed() hook ran.
    }

    expect($note->fresh()->status)->toBe(NoteStatus::Failed)
        ->and($note->fresh()->error)->toContain('API nedostupné');
});

it('shows notes only to their owner and deletes them without their tasks', function () {
    $note = Note::factory()->for($this->user)->create();
    $page = Livewire::test(Show::class, ['note' => $note])->call('process');
    $page->call('acceptAll');

    $this->get(route('notes.index'))->assertOk();
    $this->actingAs(User::factory()->create());
    $this->get(route('notes.show', $note))->assertNotFound();

    $this->actingAs($this->user);
    $page->call('delete')->assertRedirect(route('notes.index'));

    expect(Note::count())->toBe(0)
        ->and(Task::count())->toBe(2)
        ->and(Task::first()->note_id)->toBeNull();
});

it('asks Claude with the projects and parses what comes back', function () {
    $this->travelTo('2026-12-26 10:00');
    $note = Note::factory()->for($this->user)->create(['body' => "bikeup: opraviť export\nzaplatiť hosting do stredy"]);
    $note->suggestions()->create(['title' => 'Už vytvorená úloha', 'status' => ActionItemStatus::Accepted]);
    $history = [];

    $drafts = (new ClaudeNoteProcessor(claudeAnswering(['tasks' => [
        ['title' => 'Opraviť export', 'notes' => 'Detail.', 'project_id' => $this->shop->id, 'assignee' => 'ai', 'due_date' => null, 'priority' => 2],
        // no repository: the AI cannot take it
        ['title' => 'Upratať kanceláriu', 'notes' => null, 'project_id' => $this->office->id, 'assignee' => 'ai', 'due_date' => 'streda', 'priority' => 9],
        // a project the user does not have
        ['title' => 'Zaplatiť hosting', 'notes' => null, 'project_id' => 999999, 'assignee' => 'me', 'due_date' => '2026-12-30', 'priority' => 3],
    ]], $history), 'claude-opus-5-5', 'medium'))->process($note);

    expect($drafts)->toHaveCount(3)
        ->and($drafts[0]->assignee)->toBe(Assignee::Ai)
        ->and($drafts[0]->projectId)->toBe($this->shop->id)
        ->and($drafts[1]->assignee)->toBe(Assignee::Me)
        ->and($drafts[1]->dueDate)->toBeNull()
        ->and($drafts[1]->priority)->toBe(Priority::P3)
        ->and($drafts[2]->projectId)->toBeNull()
        ->and($drafts[2]->dueDate)->toBe('2026-12-30');

    $body = json_decode((string) $history[0]['request']->getBody(), true);

    expect($body['output_config']['format']['type'])->toBe('json_schema')
        ->and($body['messages'][0]['content'])
        ->toContain('Today: 2026-12-26 (Saturday)')
        ->toContain("- id {$this->shop->id}: BikeUP · E-shop (repository: yes)")
        ->toContain("- id {$this->office->id}: BikeUP · Kancelária (repository: no)")
        ->toContain('- Už vytvorená úloha')
        ->toContain('zaplatiť hosting do stredy');
});

it('reports a rejected API key clearly', function () {
    $stack = HandlerStack::create(new MockHandler([
        new Response(401, ['Content-Type' => 'application/json'], json_encode([
            'type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key'],
        ])),
    ]));
    $client = new Client(apiKey: 'wrong', requestOptions: ['transporter' => new GuzzleClient(['handler' => $stack]), 'maxRetries' => 0]);

    (new ClaudeNoteProcessor($client, 'claude-opus-5-5', 'medium'))->process(Note::factory()->for($this->user)->create());
})->throws(MissingCredentials::class, 'odmietol API kľúč');

it('finds notes by their text and by waiting suggestions', function () {
    $plain = Note::factory()->for($this->user)->create(['body' => 'kúpiť kávu do kancelárie']);
    $waiting = Note::factory()->for($this->user)->create(['body' => 'export časov skladu']);
    $waiting->suggestions()->create(['title' => 'Export časov skladu']);
    $done = Note::factory()->for($this->user)->create(['body' => 'zavolať kuriérovi']);
    $done->suggestions()->create(['title' => 'Zavolať kuriérovi', 'status' => ActionItemStatus::Dismissed]);

    Livewire::test(Index::class)
        ->assertSet('pendingNotes', 1)
        ->set('search', 'káv')
        ->assertSee('kúpiť kávu')->assertDontSee('export časov')
        ->set('search', '')
        ->set('pendingOnly', true)
        ->assertSee('export časov')->assertDontSee('kúpiť kávu')->assertDontSee('zavolať kuriérovi')
        ->set('search', '100%')
        ->assertSee('Nič sa nenašlo.');
});
