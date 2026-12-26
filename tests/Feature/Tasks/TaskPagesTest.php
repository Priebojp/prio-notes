<?php

use App\Enums\Priority;
use App\Livewire\Board;
use App\Livewire\Now;
use App\Livewire\Projects;
use App\Livewire\TaskEditor;
use App\Models\Company;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    config(['prio.capacity' => [1 => 1, 2 => 2]]);
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

it('renders the main pages', function () {
    $project = Project::factory()->for($this->user)->create(['company_id' => Company::factory()->for($this->user)]);
    Task::factory()->for($this->user)->for($project)->priority(Priority::P1)->create(['title' => 'Zavolať klientovi']);

    $this->get(route('dashboard'))->assertOk()->assertSee('Zavolať klientovi');
    $this->get(route('board'))->assertOk()->assertSee('Zavolať klientovi');
    $this->get(route('projects.index'))->assertOk()->assertSee($project->name);
    $this->get(route('projects.show', $project))->assertOk()->assertSee('Zavolať klientovi');
});

it('hides other users projects', function () {
    $foreign = Project::factory()->create();

    $this->get(route('projects.show', $foreign))->assertNotFound();
});

it('quick-adds a task', function () {
    Livewire::test(Now::class)
        ->set('quickTitle', 'Poslať faktúru')
        ->set('quickPriority', 2)
        ->call('quickAdd')
        ->assertHasNoErrors();

    expect($this->user->tasks()->first())
        ->title->toBe('Poslať faktúru')
        ->priority->toBe(Priority::P2);
});

it('asks what to demote when quick-adding into a full P1', function () {
    $old = Task::factory()->for($this->user)->priority(Priority::P1)->create(['title' => 'Staré P1']);

    $component = Livewire::test(Now::class)
        ->set('quickTitle', 'Nové P1')
        ->set('quickPriority', 1)
        ->call('quickAdd')
        ->assertSet('conflictPriority', 1)
        ->assertSee('Staré P1');

    $component->set('demoteId', $old->id)->call('resolveConflict')->assertHasNoErrors();

    expect($this->user->tasks()->where('title', 'Nové P1')->first()->priority)->toBe(Priority::P1)
        ->and($old->fresh()->priority)->toBe(Priority::P2);
});

it('requires a choice to resolve a conflict', function () {
    Task::factory()->for($this->user)->priority(Priority::P1)->create();

    Livewire::test(Now::class)
        ->set('quickTitle', 'Nové P1')
        ->set('quickPriority', 1)
        ->call('quickAdd')
        ->call('resolveConflict')
        ->assertHasErrors('demoteId');
});

it('saves a task from the editor', function () {
    $project = Project::factory()->for($this->user)->create(['company_id' => Company::factory()->for($this->user)]);

    Livewire::test(TaskEditor::class)
        ->call('open', projectId: $project->id)
        ->set('title', 'Pripraviť ponuku')
        ->set('dueDate', '2026-11-10')
        ->set('priority', 3)
        ->call('save')
        ->assertHasNoErrors();

    expect($this->user->tasks()->first())
        ->project_id->toBe($project->id)
        ->due_date->toDateString()->toBe('2026-11-10');
});

it('rejects another users project in the editor', function () {
    Livewire::test(TaskEditor::class)
        ->set('title', 'X')
        ->set('projectId', Project::factory()->create()->id)
        ->call('save')
        ->assertHasErrors('projectId');
});

it('cannot touch another users task', function () {
    $foreign = Task::factory()->create();

    Livewire::test(Board::class)->call('complete', $foreign->id)->assertNotFound();

    expect($foreign->fresh()->completed_at)->toBeNull();
});

it('moves a card between columns by drag and drop', function () {
    $task = Task::factory()->for($this->user)->priority(Priority::P3)->create();

    Livewire::test(Board::class)->call('sort', $task->id, 0, '2');

    expect($task->fresh()->priority)->toBe(Priority::P2);
});

it('creates companies and projects', function () {
    Livewire::test(Projects\Index::class)
        ->call('editCompany')
        ->set('companyName', 'Exteco')
        ->call('saveCompany')
        ->assertHasNoErrors();

    $company = $this->user->companies()->first();

    Livewire::test(Projects\Index::class)
        ->call('newProject', $company->id)
        ->set('projectName', 'Web')
        ->call('saveProject')
        ->assertRedirect(route('projects.show', $this->user->projects()->first()));
});

it('moves a task to another priority from its menu', function () {
    $task = Task::factory()->for($this->user)->priority(Priority::Backlog)->create();

    Livewire::test(Board::class)->call('moveTo', $task->id, Priority::P2->value)->assertSet('conflictPriority', null);

    expect($task->fresh()->priority)->toBe(Priority::P2);
});

it('asks what to demote when the menu moves a task into a full P1', function () {
    Task::factory()->for($this->user)->priority(Priority::P1)->create(['title' => 'Staré P1']);
    $task = Task::factory()->for($this->user)->priority(Priority::Backlog)->create();

    Livewire::test(Board::class)
        ->call('moveTo', $task->id, Priority::P1->value)
        ->assertSet('conflictPriority', 1)
        ->assertSee('Staré P1');

    expect($task->fresh()->priority)->toBe(Priority::Backlog);
});

it('deletes a task from its menu, only for its owner', function () {
    $task = Task::factory()->for($this->user)->create();
    $foreign = Task::factory()->create();

    Livewire::test(Board::class)->call('deleteTask', $task->id)->assertHasNoErrors();
    Livewire::test(Board::class)->call('deleteTask', $foreign->id)->assertNotFound();

    expect(Task::find($task->id))->toBeNull()
        ->and(Task::find($foreign->id))->not->toBeNull();
});

it('survives deleting the task that is open in the editor', function () {
    $task = Task::factory()->for($this->user)->create();

    Livewire::test(TaskEditor::class)
        ->call('open', $task->id)
        ->call('delete')
        ->assertSet('taskId', null)
        ->dispatch('tasks-changed')
        ->assertOk();

    expect(Task::find($task->id))->toBeNull();
});

it('opens a new task for the priority of the column it was added in', function () {
    Livewire::test(TaskEditor::class)->call('open', null, null, Priority::P2->value)->assertSet('priority', 2);
    Livewire::test(TaskEditor::class)->call('open', null, null, 99)->assertSet('priority', 3);
});

it('lays the board out with every priority and a way to add into it', function () {
    $this->get(route('board'))->assertOk()
        ->assertSeeInOrder(['Nová úloha do P1', 'Nová úloha do P2', 'Nová úloha do P3', 'Nová úloha do Backlog'])
        ->assertDontSee('wire:confirm');
});
