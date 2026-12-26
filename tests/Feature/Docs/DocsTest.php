<?php

use App\Livewire\Docs\Index;
use App\Livewire\Docs\Show;
use App\Livewire\Projects\Show as ProjectShow;
use App\Models\Company;
use App\Models\Document;
use App\Models\Project;
use App\Models\Task;
use App\Models\TaskRun;
use App\Models\User;
use App\Runs\RunPrompt;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $company = Company::factory()->for($this->user)->create(['name' => 'BikeUP']);
    $this->project = Project::factory()->for($this->user)->for($company)->create(['name' => 'E-shop', 'repo_path' => '/home/me/bikeup']);

    $this->actingAs($this->user);
});

function document(array $attributes = []): Document
{
    return Document::factory()->for(test()->user)->create($attributes);
}

it('starts a document in edit mode and shows it for reading once saved', function () {
    Livewire::test(Index::class)->call('create');

    $document = Document::firstOrFail();
    expect($document->isUntouched())->toBeTrue()->and($document->project_id)->toBeNull();

    Livewire::withQueryParams(['edit' => 1])->test(Show::class, ['document' => $document])
        ->assertSet('editing', true)
        ->assertSet('title', '')
        ->call('save')
        ->assertHasErrors('title')
        ->set('title', 'Nasadenie')
        ->set('body', "## Postup\n\n```\nphp artisan migrate --force\n```")
        ->set('projectId', $this->project->id)
        ->set('forAi', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('editing', false)
        ->assertSee('Nasadenie')
        ->assertSee('<h2>Postup</h2>', false)
        ->assertSee('php artisan migrate --force')
        ->assertSee('pre AI');

    expect($document->fresh())
        ->title->toBe('Nasadenie')
        ->project_id->toBe($this->project->id)
        ->for_ai->toBeTrue();
});

it('opens a document for reading, not for editing', function () {
    $document = document(['project_id' => $this->project->id]);

    $this->get(route('docs.show', $document))->assertOk()
        ->assertSee('Servery')
        ->assertSee('php artisan queue:restart')
        ->assertSee('BikeUP · E-shop')
        ->assertSee('Upraviť')
        ->assertDontSee('Upraviť dokument')
        ->assertDontSee('Pribaliť k zadaniam pre AI');

    Livewire::test(Show::class, ['document' => $document])
        ->call('edit')
        ->assertSet('editing', true)
        ->set('title', 'Rozpísané')
        ->call('cancel')
        ->assertSet('editing', false)
        ->assertSet('title', 'Servery');

    expect($document->fresh()->title)->toBe('Servery');
});

it('does not keep a new document that was never written to', function () {
    $document = Document::startFor($this->user, $this->project);

    expect(Document::startFor($this->user, $this->project)->id)->toBe($document->id);

    Livewire::withQueryParams(['edit' => 1])->test(Show::class, ['document' => $document])
        ->call('cancel')
        ->assertRedirect(route('projects.show', $this->project));

    expect(Document::count())->toBe(0);
});

it('lists documents by project and finds them by text', function () {
    document(['title' => 'Pravidlá pre AI', 'body' => 'Nerob veľké refaktory.']);
    document(['title' => 'Servery', 'body' => 'srv4v3 je produkcia', 'project_id' => $this->project->id]);
    Document::factory()->create(['title' => 'Cudzí dokument']);

    $this->get(route('docs.index'))->assertOk()
        ->assertSeeInOrder(['Všeobecné', 'Pravidlá pre AI', 'BikeUP · E-shop', 'Servery'])
        ->assertDontSee('Cudzí dokument');

    Livewire::test(Index::class)
        ->set('search', 'srv4v3')
        ->assertSee('Servery')
        ->assertDontSee('Pravidlá pre AI')
        ->set('search', '100%')
        ->assertSee('Nič sa nenašlo.');
});

it('shows the documents of a project on its page and starts a new one there', function () {
    document(['title' => 'Nasadenie', 'project_id' => $this->project->id, 'for_ai' => true]);
    document(['title' => 'Všeobecný dokument']);

    $this->get(route('projects.show', $this->project))->assertOk()
        ->assertSee('Nasadenie')
        ->assertDontSee('Všeobecný dokument');

    Livewire::test(ProjectShow::class, ['project' => $this->project])->call('createDocument');

    expect(Document::where('title', Document::UNTITLED)->firstOrFail()->project_id)->toBe($this->project->id);
});

it('hides and protects documents of other users', function () {
    $foreign = Document::factory()->create();

    $this->get(route('docs.show', $foreign))->assertNotFound();

    $mine = document();
    $otherProject = Project::factory()->create();
    Livewire::test(Show::class, ['document' => $mine])
        ->call('edit')
        ->set('projectId', $otherProject->id)
        ->call('save')
        ->assertHasErrors('projectId');
});

it('deletes a document', function () {
    $document = document();

    Livewire::test(Show::class, ['document' => $document])->call('delete')->assertRedirect(route('docs.index'));

    expect(Document::count())->toBe(0);
});

it('gives Claude Code the documents marked for the AI', function () {
    $otherProject = Project::factory()->for($this->user)->for($this->project->company)->create();
    document(['title' => 'Pravidlá pre AI', 'body' => 'Nerob veľké refaktory.', 'for_ai' => true]);
    document(['title' => 'Nasadenie', 'body' => 'Nasadzuje sa cez Forge.', 'for_ai' => true, 'project_id' => $this->project->id]);
    document(['title' => 'Schránky', 'body' => 'Zoznam schránok.', 'project_id' => $this->project->id]);
    document(['title' => 'Iný projekt', 'body' => 'Netýka sa.', 'for_ai' => true, 'project_id' => $otherProject->id]);
    Document::factory()->create(['title' => 'Cudzie', 'body' => 'Cudzie pravidlá.', 'for_ai' => true]);

    $task = Task::factory()->for($this->user)->create(['project_id' => $this->project->id, 'title' => 'Opraviť export']);
    $run = TaskRun::forceCreate(['task_id' => $task->id]);

    $prompt = RunPrompt::for($run, 'ai/task-1-x');

    expect($prompt)
        ->toContain("<dokument nazov=\"Pravidlá pre AI\">\nNerob veľké refaktory.\n</dokument>")
        ->toContain('Nasadzuje sa cez Forge.')
        ->not->toContain('Zoznam schránok.')
        ->not->toContain('Netýka sa.')
        ->not->toContain('Cudzie pravidlá.')
        ->and(strpos($prompt, 'Pravidlá pre AI'))->toBeLessThan(strpos($prompt, 'Nasadzuje sa cez Forge.'))
        ->and(strpos($prompt, '## Zadanie'))->toBeLessThan(strpos($prompt, '## Dokumentácia a pravidlá'));

    // Without a project only the general documents apply.
    $loose = Task::factory()->for($this->user)->create();
    $prompt = RunPrompt::for(TaskRun::forceCreate(['task_id' => $loose->id]), 'ai/task-2-y');

    expect($prompt)->toContain('Nerob veľké refaktory.')->not->toContain('Nasadzuje sa cez Forge.');
});

it('cuts documentation that is too long for the assignment', function () {
    document(['title' => 'A dlhý', 'body' => str_repeat('a', RunPrompt::DOCS_LIMIT + 500), 'for_ai' => true]);
    document(['title' => 'B ďalší', 'body' => 'bbb', 'for_ai' => true]);

    $task = Task::factory()->for($this->user)->create();
    $prompt = RunPrompt::for(TaskRun::forceCreate(['task_id' => $task->id]), 'ai/task-1-x');

    expect($prompt)
        ->toContain('(Dokument je skrátený, zvyšok sa nezmestil.)')
        ->toContain('(Dokument „B ďalší“ sa už nezmestil.)')
        ->and(mb_strlen($prompt))->toBeLessThan(RunPrompt::DOCS_LIMIT + 5000);
});

it('says nothing about documentation when there is none for the AI', function () {
    document(['for_ai' => false]);
    $task = Task::factory()->for($this->user)->create();

    expect(RunPrompt::for(TaskRun::forceCreate(['task_id' => $task->id]), 'ai/task-1-x'))->not->toContain('Dokumentácia a pravidlá');
});
