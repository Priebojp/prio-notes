<?php

namespace App\Meetings;

use App\Enums\MeetingStatus;
use App\Jobs\SummarizeMeeting;
use App\Models\Meeting;

/** Queues the text → minutes step. */
class MeetingPipeline
{
    /** Write the AI minutes: for newly pasted text, or again after renaming speakers or a failure. */
    public function summarize(Meeting $meeting): void
    {
        $meeting->forceFill(['status' => MeetingStatus::Summarizing, 'error' => null])->save();

        SummarizeMeeting::dispatch($meeting);
    }
}
