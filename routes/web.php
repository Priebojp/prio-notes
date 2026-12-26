<?php

use App\Http\Controllers\MeetingAudioController;
use App\Livewire\Board;
use App\Livewire\Docs;
use App\Livewire\Meetings;
use App\Livewire\Notes;
use App\Livewire\Now;
use App\Livewire\Projects;
use App\Livewire\Runs;
use App\Livewire\Tasks;
use App\Livewire\TimeReport;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', Now::class)->name('dashboard');
    Route::livewire('priority', Board::class)->name('board');
    Route::livewire('time', TimeReport::class)->name('time');
    Route::livewire('notes', Notes\Index::class)->name('notes.index');
    Route::livewire('notes/{note}', Notes\Show::class)->name('notes.show');
    Route::livewire('docs', Docs\Index::class)->name('docs.index');
    Route::livewire('docs/{document}', Docs\Show::class)->name('docs.show');
    Route::livewire('ai', Runs\Index::class)->name('runs.index');
    Route::livewire('tasks/{task}', Tasks\Show::class)->name('tasks.show');
    Route::livewire('meetings', Meetings\Index::class)->name('meetings.index');
    Route::livewire('meetings/new', Meetings\Create::class)->name('meetings.create');
    Route::livewire('meetings/{meeting}', Meetings\Show::class)->name('meetings.show');
    Route::get('meetings/{meeting}/audio', MeetingAudioController::class)->name('meetings.audio');
    Route::livewire('projects', Projects\Index::class)->name('projects.index');
    Route::livewire('projects/{project}', Projects\Show::class)->name('projects.show');
});

require __DIR__.'/settings.php';
