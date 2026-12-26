<?php

namespace App\Enums;

enum RunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case NeedsInput = 'needs_input';
    case Done = 'done';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Vo fronte',
            self::Running => 'Beží',
            self::NeedsInput => 'Čaká na odpoveď',
            self::Done => 'Hotovo',
            self::Failed => 'Zlyhalo',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Queued => 'zinc',
            self::Running => 'amber',
            self::NeedsInput => 'sky',
            self::Done => 'green',
            self::Failed => 'red',
        };
    }

    /** Queued or running: the runner still has work to do on it. */
    public function isActive(): bool
    {
        return in_array($this, [self::Queued, self::Running], true);
    }
}
