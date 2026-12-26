<?php

namespace App\Notes;

use App\Enums\Assignee;
use App\Enums\Priority;

/** A task the note processor found in a note. */
final readonly class SuggestionDraft
{
    public function __construct(
        public string $title,
        public ?string $notes,
        public ?int $projectId,
        public Assignee $assignee,
        public ?string $dueDate,
        public Priority $priority,
    ) {}
}
