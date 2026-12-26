<?php

namespace App\Enums;

/** Who does a task: the user, or Claude Code through the local runner. */
enum Assignee: string
{
    case Me = 'me';
    case Ai = 'ai';

    public function label(): string
    {
        return match ($this) {
            self::Me => 'Ja',
            self::Ai => 'AI',
        };
    }
}
