<?php

use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\MeetingController;
use App\Http\Controllers\Api\NowController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\RunnerController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\TimerController;
use App\Http\Controllers\Api\TokenController;
use Illuminate\Support\Facades\Route;

// JSON API with Sanctum bearer tokens (Settings → Runner). The runner on the user's PC uses
// the runner/* routes; the rest is there for scripts and other clients.
Route::name('api.')->group(function () {
    Route::post('tokens', [TokenController::class, 'store'])->middleware('throttle:6,1')->name('tokens.store');

    Route::middleware('auth:sanctum')->group(function () {
        Route::delete('tokens/current', [TokenController::class, 'destroy'])->name('tokens.destroy');

        Route::get('now', NowController::class)->name('now');
        Route::get('projects', ProjectController::class)->name('projects');

        Route::post('tasks', [TaskController::class, 'store'])->name('tasks.store');
        Route::post('tasks/{task}/place', [TaskController::class, 'place'])->name('tasks.place');
        Route::post('tasks/{task}/complete', [TaskController::class, 'complete'])->name('tasks.complete');
        Route::post('tasks/{task}/reopen', [TaskController::class, 'reopen'])->name('tasks.reopen');

        Route::get('timer', [TimerController::class, 'show'])->name('timer.show');
        Route::post('tasks/{task}/timer', [TimerController::class, 'start'])->name('timer.start');
        Route::delete('timer', [TimerController::class, 'stop'])->name('timer.stop');

        // The runner on the user's PC (runner/prio-runner.php)
        Route::post('runner/claim', [RunnerController::class, 'claim'])->name('runner.claim');
        Route::post('runner/runs/{run}/heartbeat', [RunnerController::class, 'heartbeat'])->name('runner.heartbeat');
        Route::post('runner/runs/{run}/defer', [RunnerController::class, 'defer'])->name('runner.defer');
        Route::post('runner/runs/{run}/finish', [RunnerController::class, 'finish'])->name('runner.finish');

        // Notes and documents prepared outside the app, as one bundle (see App\Import\BundleImporter)
        Route::post('import', ImportController::class)->name('import');

        Route::get('meetings', [MeetingController::class, 'index'])->name('meetings.index');
        Route::get('meetings/{meeting}', [MeetingController::class, 'show'])->name('meetings.show');
    });
});
