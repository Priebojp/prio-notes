<?php

namespace App\Models;

use App\Enums\Assignee;
use App\Enums\Priority;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $project_id
 * @property int|null $meeting_id
 * @property int|null $note_id
 * @property Assignee $assignee
 * @property-read TaskRun|null $latestRun
 * @property string $title
 * @property string|null $notes
 * @property Carbon|null $due_date
 * @property Priority $priority
 * @property int $position
 * @property int|null $estimate_minutes
 * @property Carbon|null $completed_at
 * @property int|string|null $tracked_seconds only with scopeWithTrackedTime()
 */
#[Fillable(['project_id', 'meeting_id', 'note_id', 'title', 'notes', 'assignee', 'due_date', 'estimate_minutes'])]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    /**
     * Priority and position are deliberately not fillable: they may only be
     * changed through App\Services\PriorityBoard, which enforces capacities.
     */
    protected $attributes = [
        'priority' => 4,
        'position' => 0,
        'assignee' => 'me',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'priority' => Priority::class,
            'assignee' => Assignee::class,
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Meeting, $this> */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    /** @return BelongsTo<Note, $this> */
    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }

    /** @return HasMany<TaskRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(TaskRun::class);
    }

    /** @return HasOne<TaskRun, $this> */
    public function latestRun(): HasOne
    {
        return $this->hasOne(TaskRun::class)->latestOfMany();
    }

    /** @return HasMany<TimeEntry, $this> */
    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeWithTrackedTime(Builder $query): void
    {
        $query->withSum('timeEntries as tracked_seconds', 'seconds');
    }

    /** @param  Builder<self>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('completed_at');
    }

    /** @param  Builder<self>  $query */
    public function scopeDone(Builder $query): void
    {
        $query->whereNotNull('completed_at');
    }

    public function isForAi(): bool
    {
        return $this->assignee === Assignee::Ai;
    }

    public function isDone(): bool
    {
        return $this->completed_at !== null;
    }

    public function isOverdue(): bool
    {
        return ! $this->isDone() && $this->due_date?->lt(today());
    }
}
