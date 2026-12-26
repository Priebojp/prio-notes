<?php

namespace App\Enums;

enum NoteStatus: string
{
    case Idle = 'idle';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';
}
