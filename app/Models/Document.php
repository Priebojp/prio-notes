<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A lasting page of documentation: servers, procedures, commands, rules for
 * the AI. Belongs to a project or, without one, is general.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $project_id
 * @property string $title
 * @property string|null $body markdown
 * @property bool $for_ai given to Claude Code with the tasks it applies to
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 */
#[Fillable(['project_id', 'title', 'body', 'for_ai'])]
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    public const UNTITLED = 'Nový dokument';

    protected $attributes = [
        'title' => self::UNTITLED,
        'for_ai' => false,
    ];

    protected function casts(): array
    {
        return [
            'for_ai' => 'boolean',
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

    /** A blank document to write into; an untouched one of the same project is reused instead of piling up. */
    public static function startFor(User $user, ?Project $project = null): self
    {
        $blank = $user->documents()->where('project_id', $project?->id)->whereNull('body')
            ->where('title', self::UNTITLED)->latest('id')->first();

        return $blank ?? $user->documents()->create(['project_id' => $project?->id]);
    }

    /** Just created and never written to. */
    public function isUntouched(): bool
    {
        return blank($this->body) && $this->title === self::UNTITLED;
    }

    /**
     * Documents Claude Code gets with a task: those of the task's project
     * and the user's general ones, both only when marked for the AI.
     *
     * @param  Builder<self>  $query
     */
    public function scopeForAiOn(Builder $query, Task $task): void
    {
        $query->where('user_id', $task->user_id)
            ->where('for_ai', true)
            ->whereNotNull('body')
            ->where(fn (Builder $q) => $q->whereNull('project_id')->when(
                $task->project_id,
                fn (Builder $q) => $q->orWhere('project_id', $task->project_id),
            ))
            ->orderByRaw('project_id is null desc')
            ->orderBy('title');
    }
}
