<?php

namespace App\Models;

use App\Enums\RunStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One attempt of Claude Code at a task, executed by the runner on the
 * user's machine. Everything here is written by App\Runs\RunQueue.
 *
 * @property int $id
 * @property int $task_id
 * @property RunStatus $status
 * @property string|null $instruction
 * @property CarbonInterface|null $available_at
 * @property string|null $defer_reason
 * @property string|null $runner
 * @property CarbonInterface|null $started_at
 * @property CarbonInterface|null $heartbeat_at
 * @property CarbonInterface|null $finished_at
 * @property int|null $duration_seconds
 * @property string|null $summary
 * @property string|null $changes
 * @property string|null $verification
 * @property string|null $next_steps
 * @property string|null $question
 * @property bool|null $deploy_ready
 * @property string|null $deploy_notes
 * @property string|null $branch
 * @property string|null $base_branch
 * @property list<string>|null $commits
 * @property string|null $session_id
 * @property string|null $error
 * @property CarbonInterface|null $reviewed_at
 * @property CarbonInterface $created_at
 */
class TaskRun extends Model
{
    protected $attributes = [
        'status' => 'queued',
    ];

    protected function casts(): array
    {
        return [
            'status' => RunStatus::class,
            'available_at' => 'datetime',
            'started_at' => 'datetime',
            'heartbeat_at' => 'datetime',
            'finished_at' => 'datetime',
            'deploy_ready' => 'boolean',
            'commits' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeForUser(Builder $query, User $user): void
    {
        $query->whereHas('task', fn (Builder $task) => $task->where('user_id', $user->id));
    }

    /** Finished one way or another and the user has not looked at it yet. */
    public function needsAttention(): bool
    {
        return ! $this->status->isActive() && $this->reviewed_at === null;
    }
}
