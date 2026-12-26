<?php

return [

    // Disk with recordings of meetings made before recording was removed.
    // Keep it private (local or s3).
    'disk' => env('MEETINGS_DISK', 'local'),

    // Those recordings are deleted this many days after processing; the
    // transcript and minutes stay. Run by meetings:prune-audio (scheduled).
    'audio_retention_days' => (int) env('MEETINGS_AUDIO_RETENTION_DAYS', 30),

];
