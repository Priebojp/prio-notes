<?php

use App\Enums\Assignee;
use App\Enums\Priority;
use App\Enums\RunStatus;
use App\Livewire\Projects\Show as ProjectShow;
use App\Livewire\Runs\Index;
use App\Livewire\Settings\Runner;
use App\Livewire\TaskEditor;
use App\Livewire\Tasks\Show as TaskShow;
use App\Models\Company;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskRun;
use App\Models\User;
use App\Runs\RunQueue;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

beforeEach(function () {
    config(['prio.capacity' => [1 => 3, 2 => 7]]);
    $this->user = User::factory()->create();
    $company = Company::factory()->for($this->user)->create(['name' => 'BikeUP']);
    $this->project = Project::factory()->for($this->user)->for($company)->create(['name' => 'E-shop', 'repo_path' => '/home/me/bikeup']);

    Sanctum::actingAs($this->user);
});

function aiTask(array $attributes = []): Task
{
    return Task::factory()->for(test()->user)->create($attributes + [
        'project_id' => test()->project->id,
        'assignee' => Assignee::Ai,
        'title' => 'Opraviť export skladu',
        'notes' => 'Export padá na prázdnom riadku.',
    ]);
}

/** Claim the next run the way the runner does and return its id. */
function claimRun(): int
{
    return test()->postJson('/api/runner/claim', ['runner' => 'slimbook'])->assertOk()->json('run.id');
}

it('has nothing for the runner when no task is given to the AI', function () {
    Task::factory()->for($this->user)->create(['project_id' => $this->project->id]);
    aiTask(['project_id' => null]);
    aiTask(['completed_at' => now()]);

    $this->postJson('/api/runner/claim', ['runner' => 'slimbook'])->assertNoContent();

    expect(app(RunQueue::class)->lastSeen($this->user)['name'])->toBe('slimbook');
});

it('hands an AI task to the runner with the assignment and a branch', function () {
    $task = aiTask();

    $response = $this->postJson('/api/runner/claim', ['runner' => 'slimbook'])->assertOk();

    $run = TaskRun::firstOrFail();

    expect($run->status)->toBe(RunStatus::Running)
        ->and($run->runner)->toBe('slimbook')
        ->and($response->json('run.id'))->toBe($run->id)
        ->and($response->json('run.branch'))->toBe("ai/task-{$task->id}-opravit-export-skladu")
        ->and($response->json('run.project.repo_path'))->toBe('/home/me/bikeup')
        ->and($response->json('run.resume_session_id'))->toBeNull()
        ->and($response->json('run.prompt'))
        ->toContain("Úloha #{$task->id}: Opraviť export skladu")
        ->toContain('Export padá na prázdnom riadku.')
        ->toContain('BikeUP · E-shop')
        ->toContain("`ai/task-{$task->id}-opravit-export-skladu`");

    // One at a time: nothing else until this one is reported.
    $this->postJson('/api/runner/claim', ['runner' => 'other-pc'])->assertNoContent();
});

it('takes tasks in priority order', function () {
    aiTask(['title' => 'Niekedy', 'priority' => Priority::Backlog]);
    $urgent = aiTask(['title' => 'Súrne', 'priority' => Priority::P1]);

    $this->postJson('/api/runner/claim')->assertOk()->assertJsonPath('run.task.id', $urgent->id);
});

it('puts a run back when the repository is not ready and retries later', function () {
    aiTask();
    $id = claimRun();

    $this->postJson("/api/runner/runs/{$id}/defer", ['reason' => 'V repozitári sú necommitnuté zmeny.'])->assertNoContent();

    expect(TaskRun::find($id)->status)->toBe(RunStatus::Queued)
        ->and(TaskRun::find($id)->defer_reason)->toBe('V repozitári sú necommitnuté zmeny.');

    $this->postJson('/api/runner/claim')->assertNoContent();

    $this->travel(11)->minutes();
    $this->postJson('/api/runner/claim')->assertOk()->assertJsonPath('run.id', $id);
});

it('stores the report and shows it to the user', function () {
    $task = aiTask();
    $id = claimRun();

    $this->postJson("/api/runner/runs/{$id}/heartbeat")->assertNoContent();
    $this->postJson("/api/runner/runs/{$id}/finish", [
        'status' => 'done',
        'summary' => "Export už **nepadá** na prázdnom riadku.\n\n- pridaná kontrola",
        'changes' => '- `app/Exports/StockExport.php`: preskočí prázdne riadky',
        'verification' => 'pest: 212 passed',
        'next_steps' => 'Pozri si diff a zlúč vetvu.',
        'deploy_ready' => true,
        'deploy_notes' => 'Bez migrácií.',
        'branch' => "ai/task-{$task->id}-opravit-export-skladu",
        'base_branch' => 'main',
        'commits' => ['abc1234 Skip empty rows in stock export'],
        'session_id' => 'sess-1',
        'duration_seconds' => 95,
    ])->assertNoContent();

    $run = TaskRun::findOrFail($id);
    expect($run->status)->toBe(RunStatus::Done)
        ->and($run->deploy_ready)->toBeTrue()
        ->and($run->commits)->toBe(['abc1234 Skip empty rows in stock export'])
        ->and(app(RunQueue::class)->attentionCount($this->user))->toBe(1);

    // A finished run cannot be reported twice.
    $this->postJson("/api/runner/runs/{$id}/finish", ['status' => 'failed'])->assertConflict();

    $this->actingAs($this->user);
    $this->get(route('runs.index'))->assertOk()
        ->assertSee('Opraviť export skladu')
        ->assertSee('<strong>nepadá</strong>', false)
        ->assertSee('pest: 212 passed')
        ->assertSee('Bez migrácií.')
        ->assertSee('abc1234 Skip empty rows in stock export')
        ->assertSee('slimbook');
    $this->get(route('board'))->assertOk()->assertSee(' · na kontrolu');
});

it('answers a question and continues in the same session and branch', function () {
    $task = aiTask();
    $id = claimRun();
    $this->postJson("/api/runner/runs/{$id}/finish", [
        'status' => 'needs_input',
        'summary' => 'Export má dva formáty.',
        'question' => 'Má sa opraviť CSV, XLSX, alebo oba?',
        'session_id' => 'sess-1',
        'branch' => 'ai/task-custom',
    ])->assertNoContent();

    $page = Livewire::actingAs($this->user)->test(Index::class)->assertSee('Má sa opraviť CSV, XLSX, alebo oba?');

    $page->call('rerun', $id)->assertHasErrors("replies.{$id}");
    $page->set("replies.{$id}", 'Oba.')->call('rerun', $id)->assertHasNoErrors();

    $next = $task->runs()->latest('id')->firstOrFail();
    expect($next->status)->toBe(RunStatus::Queued)
        ->and($next->instruction)->toBe('Oba.')
        ->and(TaskRun::find($id)->reviewed_at)->not->toBeNull();

    $response = $this->postJson('/api/runner/claim', ['runner' => 'slimbook'])->assertOk();

    expect($response->json('run.id'))->toBe($next->id)
        ->and($response->json('run.resume_session_id'))->toBe('sess-1')
        ->and($response->json('run.branch'))->toBe('ai/task-custom')
        ->and($response->json('run.prompt'))
        ->toContain('Predchádzajúce behy tejto úlohy')
        ->toContain('Má sa opraviť CSV, XLSX, alebo oba?')
        ->toContain('Nový pokyn od používateľa')
        ->toContain('Oba.');
});

it('closes the task when the user accepts the result', function () {
    $task = aiTask();
    $id = claimRun();
    $this->postJson("/api/runner/runs/{$id}/finish", ['status' => 'done', 'summary' => 'Hotovo.'])->assertNoContent();

    Livewire::actingAs($this->user)->test(Index::class)->call('finishTask', $id);

    expect($task->fresh()->isDone())->toBeTrue()
        ->and(TaskRun::find($id)->reviewed_at)->not->toBeNull()
        ->and(app(RunQueue::class)->attentionCount($this->user))->toBe(0);

    // A done task is not started again.
    $this->postJson('/api/runner/claim')->assertNoContent();
});

it('keeps the task open when the result is only marked as seen', function () {
    $task = aiTask();
    $id = claimRun();
    $this->postJson("/api/runner/runs/{$id}/finish", ['status' => 'failed', 'error' => 'Testy neprešli.'])->assertNoContent();

    Livewire::actingAs($this->user)->test(Index::class)->assertSee('Testy neprešli.')->call('review', $id)->assertSee('História');

    expect($task->fresh()->isDone())->toBeFalse();
    // Not started again on its own; that needs "Spustiť znova".
    $this->postJson('/api/runner/claim')->assertNoContent();
});

it('gives up on a run whose runner went silent', function () {
    aiTask();
    $id = claimRun();

    // The same runner asking for work again means its previous run died with it.
    $this->postJson('/api/runner/claim', ['runner' => 'slimbook'])->assertNoContent();

    $run = TaskRun::find($id);
    expect($run->status)->toBe(RunStatus::Failed)
        ->and($run->error)->toContain('odmlčal');

    // Another machine has to wait for the heartbeat to go stale.
    aiTask(['title' => 'Druhá']);
    $second = claimRun();
    aiTask(['title' => 'Tretia']);
    $this->postJson('/api/runner/claim', ['runner' => 'other-pc'])->assertNoContent();
    $this->travel(RunQueue::STALE_MINUTES + 1)->minutes();
    $this->postJson('/api/runner/claim', ['runner' => 'other-pc'])->assertOk();

    expect(TaskRun::find($second)->status)->toBe(RunStatus::Failed);
});

it('hides other users runs from the runner', function () {
    aiTask();
    $id = claimRun();

    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/runner/runs/{$id}/finish", ['status' => 'done'])->assertNotFound();
    $this->postJson("/api/runner/runs/{$id}/heartbeat")->assertNotFound();
    $this->postJson('/api/runner/claim')->assertNoContent();
});

it('requires a token', function () {
    $this->app['auth']->forgetGuards();

    $this->postJson('/api/runner/claim')->assertUnauthorized();
});

it('lets the user take a queued task back', function () {
    $task = aiTask();
    app(RunQueue::class)->enqueue($task);

    Livewire::actingAs($this->user)->test(Index::class)->assertSee('Vo fronte')->call('takeBack', $task->id);

    expect($task->fresh()->assignee)->toBe(Assignee::Me)
        ->and($task->runs()->count())->toBe(0);
    $this->postJson('/api/runner/claim')->assertNoContent();
});

it('lists AI tasks that cannot run because the project has no repository', function () {
    $this->project->update(['repo_path' => null]);
    aiTask(['title' => 'Bez repozitára']);

    Livewire::actingAs($this->user)->test(Index::class)->assertSee('Nedá sa spustiť')->assertSee('Bez repozitára');
    $this->postJson('/api/runner/claim')->assertNoContent();
});

it('sets who does a task in the task editor', function () {
    $task = Task::factory()->for($this->user)->create(['project_id' => $this->project->id]);

    $editor = Livewire::actingAs($this->user)->test(TaskEditor::class);
    $editor->call('open', $task->id)->assertSet('assignee', 'me')->set('assignee', 'ai')->call('save')->assertHasNoErrors();
    expect($task->fresh()->assignee)->toBe(Assignee::Ai);

    app(RunQueue::class)->enqueue($task);

    // Back to the user: the queued run is dropped.
    $editor->call('open', $task->id)->assertSet('assignee', 'ai')->set('assignee', 'me')->call('save');
    expect($task->fresh()->assignee)->toBe(Assignee::Me)
        ->and($task->runs()->count())->toBe(0);
});

it('stores the repository folder of a project', function () {
    $page = Livewire::actingAs($this->user)->test(ProjectShow::class, ['project' => $this->project]);

    $page->set('repoPath', 'bikeup')->call('rename')->assertHasErrors('repoPath');
    $page->set('repoPath', '/home/me/bikeUp')->call('rename')->assertHasNoErrors();
    expect($this->project->fresh()->repo_path)->toBe('/home/me/bikeUp');

    $page->set('repoPath', '')->call('rename');
    expect($this->project->fresh()->repo_path)->toBeNull();

    $this->getJson('/api/projects')->assertOk()->assertJsonPath('data.0.repo_path', null);
});

it('creates and revokes runner tokens', function () {
    $page = Livewire::actingAs($this->user)->test(Runner::class)->set('name', 'slimbook')->call('createToken');

    $plain = $page->get('plainToken');
    expect($plain)->toBeString()
        ->and($this->user->tokens()->where('name', 'slimbook')->exists())->toBeTrue();
    $page->assertSee('slimbook');

    $page->call('revoke', $this->user->tokens()->firstOrFail()->id);
    expect($this->user->tokens()->count())->toBe(0);
});

it('shows a task on a page of its own instead of opening the editor', function () {
    $task = aiTask(['due_date' => '2026-12-31']);
    $this->actingAs($this->user);

    $this->get(route('runs.index'))->assertOk()
        ->assertSee(route('tasks.show', $task), false)
        ->assertDontSee("edit-task', { id: {$task->id} }", false);

    $this->get(route('tasks.show', $task))->assertOk()
        ->assertSee('Opraviť export skladu')
        ->assertSee('Export padá na prázdnom riadku.')
        ->assertSee('Čaká na runner')
        ->assertSee('/home/me/bikeup')
        ->assertSee('31. 12. 2026')
        ->assertSee('Zatiaľ žiadny beh.')
        ->assertSee('Upraviť');

    $this->actingAs(User::factory()->create());
    $this->get(route('tasks.show', $task))->assertNotFound();
});

it('lists every run of a task with its report on the task page', function () {
    $task = aiTask();
    $first = claimRun();
    $this->postJson("/api/runner/runs/{$first}/finish", ['status' => 'needs_input', 'question' => 'Ktorý export?', 'session_id' => 's1'])->assertNoContent();

    $this->actingAs($this->user);
    Livewire::test(TaskShow::class, ['task' => $task])
        ->assertSet('state', 'idle')
        ->assertSee('Ktorý export?')
        ->call('rerun', $first)
        ->assertHasErrors("replies.{$first}")
        ->set("replies.{$first}", 'Ten skladový.')
        ->call('rerun', $first)
        ->assertHasNoErrors()
        ->assertSet('state', 'queued')
        ->assertSee('Vo fronte');

    Sanctum::actingAs($this->user);
    $second = claimRun();
    $this->postJson("/api/runner/runs/{$second}/finish", [
        'status' => 'done', 'summary' => 'Skladový export opravený.', 'branch' => 'ai/task-1-x', 'commits' => ['abc1234 Fix'],
    ])->assertNoContent();

    $this->actingAs($this->user);
    $page = Livewire::test(TaskShow::class, ['task' => $task])
        ->assertSee(['Beh 2', 'Skladový export opravený.', 'Beh 1', 'Ktorý export?', 'Ten skladový.', 'ai/task-1-x'])
        ->assertSee('Na kontrolu');

    $page->call('finishTask', $second)->assertSet('state', 'done');
    expect($task->fresh()->isDone())->toBeTrue()
        ->and(TaskRun::findOrFail($second)->reviewed_at)->not->toBeNull();
});

it('explains on the task page why a task cannot run or that it is running', function () {
    $this->actingAs($this->user);

    $blocked = aiTask(['project_id' => null]);
    Livewire::test(TaskShow::class, ['task' => $blocked])->assertSet('state', 'blocked')->assertSee('Úloha nemá projekt');

    $mine = Task::factory()->for($this->user)->create(['title' => 'Zavolať klientovi']);
    Livewire::test(TaskShow::class, ['task' => $mine])->assertSet('state', 'mine')->assertDontSee('Behy Claude Code');

    $task = aiTask();
    Sanctum::actingAs($this->user);
    claimRun();
    $this->actingAs($this->user);
    Livewire::test(TaskShow::class, ['task' => $task])->assertSet('state', 'running')->assertSee('práve pracuje')->assertSee('slimbook');
});

it('leaves the task page when the task is deleted in the editor', function () {
    $task = aiTask();
    $this->actingAs($this->user);

    $page = Livewire::test(TaskShow::class, ['task' => $task]);
    $task->delete();

    $page->dispatch('tasks-changed')->assertRedirect(route('runs.index'));
});
