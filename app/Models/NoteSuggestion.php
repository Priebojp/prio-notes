<?php

namespace App\Models;

use App\Enums\ActionItemStatus;
use App\Enums\Assignee;
use App\Enums\Priority;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A task the AI found in a note, waiting for the user to accept it.
 *
 * @property int $id
 * @property int $note_id
 * @property int|null $project_id
 * @property string $title
 * @property string|null $notes
 * @property CarbonInterface|null $due_date
 * @property Priority $priority
 * @property Assignee $assignee
 * @property ActionItemStatus $status
 * @property int|null $task_id
 */
#[Fillable(['project_id', 'title', 'notes', 'due_date', 'priority', 'assignee', 'status'])]
class NoteSuggestion extends Model
{
    protected $attributes = [
        'priority' => 3,
        'assignee' => 'me',
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'priority' => Priority::class,
            'assignee' => Assignee::class,
            'status' => ActionItemStatus::class,
        ];
    }

    /** @return BelongsTo<Note, $this> */
    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
