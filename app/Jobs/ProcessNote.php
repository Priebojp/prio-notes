<?php

namespace App\Jobs;

use App\Enums\ActionItemStatus;
use App\Enums\NoteStatus;
use App\Meetings\MissingCredentials;
use App\Models\Note;
use App\Notes\Contracts\NoteProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/** Note text → task suggestions the user then accepts or dismisses. */
class ProcessNote implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 2;

    public int $backoff = 60;

    public function __construct(public Note $note) {}

    public function handle(NoteProcessor $processor): void
    {
        $note = $this->note;

        if ($note->is_private) {
            $this->fail(new RuntimeException('Súkromná poznámka sa do AI neposiela.'));

            return;
        }

        $note->forceFill(['status' => NoteStatus::Processing, 'error' => null])->save();

        try {
            $drafts = $processor->process($note);
        } catch (MissingCredentials $e) {
            $this->fail($e);

            return;
        }

        DB::transaction(function () use ($note, $drafts) {
            // Re-running replaces suggestions the user has not acted on yet.
            $note->suggestions()->where('status', ActionItemStatus::Pending)->delete();

            foreach ($drafts as $draft) {
                $note->suggestions()->create([
                    'title' => $draft->title,
                    'notes' => $draft->notes,
                    'project_id' => $draft->projectId,
                    'assignee' => $draft->assignee,
                    'due_date' => $draft->dueDate,
                    'priority' => $draft->priority,
                ]);
            }

            $note->forceFill(['status' => NoteStatus::Ready, 'processed_at' => now()])->save();
        });
    }

    public function failed(Throwable $e): void
    {
        $this->note->markFailed('Spracovanie zlyhalo: '.$e->getMessage());
    }
}
