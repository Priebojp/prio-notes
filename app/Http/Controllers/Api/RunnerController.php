<?php

namespace App\Http\Controllers\Api;

use App\Enums\RunStatus;
use App\Http\Controllers\Controller;
use App\Models\TaskRun;
use App\Runs\RunPrompt;
use App\Runs\RunQueue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Used by the runner on the user's machine (runner/prio-runner.php): it asks
 * for the next AI task, runs Claude Code in the project's repository and
 * reports back what happened.
 */
class RunnerController extends Controller
{
    public function __construct(private readonly RunQueue $queue) {}

    public function claim(Request $request): JsonResponse|Response
    {
        $data = $request->validate(['runner' => ['nullable', 'string', 'max:100']]);

        $run = $this->queue->claim($request->user(), $data['runner'] ?? null);

        if ($run === null) {
            return response()->noContent();
        }

        $task = $run->task->load('project.company');
        $branch = $this->queue->branchFor($task);

        return response()->json(['run' => [
            'id' => $run->id,
            'branch' => $branch,
            'resume_session_id' => $this->queue->resumeSessionFor($run),
            'prompt' => RunPrompt::for($run, $branch),
            'task' => ['id' => $task->id, 'title' => $task->title],
            'project' => [
                'name' => $task->project->company->name.' · '.$task->project->name,
                'repo_path' => $task->project->repo_path,
            ],
        ]]);
    }

    public function heartbeat(Request $request, TaskRun $run): Response
    {
        $this->queue->heartbeat($this->owned($request, $run));

        return response()->noContent();
    }

    public function defer(Request $request, TaskRun $run): Response
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $this->queue->defer($this->owned($request, $run), $data['reason']);

        return response()->noContent();
    }

    public function finish(Request $request, TaskRun $run): Response
    {
        $text = ['nullable', 'string', 'max:200000'];

        $data = $request->validate([
            'status' => ['required', Rule::in([RunStatus::Done->value, RunStatus::NeedsInput->value, RunStatus::Failed->value])],
            'summary' => $text,
            'changes' => $text,
            'verification' => $text,
            'next_steps' => $text,
            'question' => $text,
            'deploy_ready' => ['nullable', 'boolean'],
            'deploy_notes' => $text,
            'branch' => ['nullable', 'string', 'max:255'],
            'base_branch' => ['nullable', 'string', 'max:255'],
            'commits' => ['nullable', 'array', 'max:200'],
            'commits.*' => ['string', 'max:500'],
            'session_id' => ['nullable', 'string', 'max:100'],
            'error' => $text,
            'duration_seconds' => ['nullable', 'integer', 'min:0'],
        ]);

        $this->queue->finish($this->owned($request, $run), $data);

        return response()->noContent();
    }

    private function owned(Request $request, TaskRun $run): TaskRun
    {
        abort_unless($run->task->user_id === $request->user()->id, 404);

        return $run;
    }
}
