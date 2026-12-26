<?php

namespace App\Notes\Contracts;

use App\Models\Note;
use App\Notes\SuggestionDraft;

interface NoteProcessor
{
    /** @return list<SuggestionDraft> */
    public function process(Note $note): array;
}
