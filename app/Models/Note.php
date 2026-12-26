<?php

namespace App\Models;

use App\Enums\NoteStatus;
use Carbon\CarbonInterface;
use Database\Factories\NoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Free text the user writes during the day; one note may mix several
 * projects. Processing turns it into task suggestions.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $body
 * @property bool $is_private
 * @property NoteStatus $status
 * @property string|null $error
 * @property CarbonInterface|null $edited_at
 * @property CarbonInterface|null $processed_at
 * @property CarbonInterface $created_at
 */
#[Fillable(['body', 'is_private'])]
class Note extends Model
{
    /** @use HasFactory<NoteFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'idle',
        'is_private' => false,
    ];

    protected function casts(): array
    {
        return [
            'is_private' => 'boolean',
            'status' => NoteStatus::class,
            'edited_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<NoteSuggestion, $this> */
    public function suggestions(): HasMany
    {
        return $this->hasMany(NoteSuggestion::class);
    }

    /** @return HasMany<Task, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** First words of the text, like the file names of a desktop notepad. */
    public function title(): string
    {
        $firstLine = Str::of((string) $this->body)->trim()->before("\n")->squish();

        return $firstLine->isEmpty()
            ? 'Poznámka '.$this->created_at->translatedFormat('j. n. Y H:i')
            : (string) $firstLine->limit(70);
    }

    public function isEmpty(): bool
    {
        return blank($this->body);
    }

    public function changedSinceProcessing(): bool
    {
        return $this->processed_at !== null && $this->edited_at?->gt($this->processed_at);
    }

    public function markFailed(string $error): void
    {
        $this->forceFill(['status' => NoteStatus::Failed, 'error' => $error])->save();
    }
}
