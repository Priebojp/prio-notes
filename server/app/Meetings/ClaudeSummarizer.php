<?php

namespace App\Meetings;

use Anthropic\Client;
use App\Ai\ClaudeJson;
use App\Enums\Priority;
use App\Meetings\Contracts\Summarizer;
use App\Models\Meeting;

/**
 * Turns a meeting transcript into minutes and suggested tasks with Claude,
 * using structured outputs so the response always matches the schema.
 */
class ClaudeSummarizer implements Summarizer
{
    private const SYSTEM_PROMPT = <<<'PROMPT'
        You write meeting minutes for a busy professional. The input is either a transcript from
        automatic speech recognition with speaker diarization, or the notes / transcript that
        Google Meet produced for the meeting and the user pasted in. Expect misheard words, missing
        punctuation, speaker labels that may be split or merged, and machine-written notes that
        can be wrong in details. Infer the intended meaning, but never invent facts that are not
        in the input.

        Write every field in the language the meeting was held in (usually Slovak or Czech). Never
        translate into English.

        Fields:
        - title: short and specific, at most about 8 words, no date.
        - summary: the minutes in Markdown. Start with a 2-4 sentence overview, then one short
          "### heading" per topic discussed with bullet points. Keep concrete facts: numbers, names,
          prices, dates. No filler, no meta commentary about the recording.
        - decisions: things that were actually agreed, one sentence each.
        - open_questions: unresolved points and things someone still has to find out.
        - action_items: concrete follow-ups that someone committed to or was clearly asked to do.
          Do not create tasks for things that were only mentioned in passing.
          - title: starts with a verb in the imperative, at most about 10 words.
          - notes: the context needed to do the task later, 1-3 sentences.
          - owner: the person's name or role as mentioned, null if unclear.
          - due_date: YYYY-MM-DD only if a deadline was said. Resolve relative expressions such as
            "do piatku" or "budúci týždeň" against the meeting date given below; otherwise null.
          - priority: 1 = urgent and blocking, 2 = important this week, 3 = normal, 4 = someday or
            just an idea. The user's priority 1 list has only three slots, so use 1 only when the
            meeting made the urgency explicit.

        If the input contains no real discussion, return empty lists and say so briefly in the
        summary.
        PROMPT;

    private readonly ClaudeJson $claude;

    public function __construct(?Client $client, string $model, string $effort)
    {
        $this->claude = new ClaudeJson($client, $model, $effort);
    }

    public function summarize(Meeting $meeting): MeetingNotes
    {
        return self::notesFromArray($this->claude->ask(self::SYSTEM_PROMPT, $this->prompt($meeting), self::schema()));
    }

    public function prompt(Meeting $meeting): string
    {
        $project = $meeting->project ? $meeting->project->company->name.' · '.$meeting->project->name : '—';
        $header = <<<TEXT
            Meeting: {$meeting->title}
            Date: {$meeting->held_at->format('Y-m-d')} ({$meeting->held_at->locale('en')->dayName})
            Project: {$project}
            Language: {$this->languageName($meeting->language)}
            TEXT;

        if (empty($meeting->transcript)) {
            return $header."\n\n<pasted_notes>\n".trim((string) $meeting->source_text)."\n</pasted_notes>";
        }

        $speakers = implode(', ', array_values($meeting->speakers ?? []));
        $lines = array_map(
            fn (TranscriptSegment $s) => "[{$s->timestamp()}] {$meeting->speakerName($s->speaker)}: {$s->text}",
            $meeting->segments(),
        );

        return $header."\nSpeakers: {$speakers}\n\n<transcript>\n".implode("\n", $lines)."\n</transcript>";
    }

    /** @return array<string, mixed> */
    public static function schema(): array
    {
        $strings = ['type' => 'array', 'items' => ['type' => 'string']];
        $nullableString = ['type' => ['string', 'null']];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['title', 'summary', 'decisions', 'open_questions', 'action_items'],
            'properties' => [
                'title' => ['type' => 'string'],
                'summary' => ['type' => 'string'],
                'decisions' => $strings,
                'open_questions' => $strings,
                'action_items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['title', 'notes', 'owner', 'due_date', 'priority'],
                        'properties' => [
                            'title' => ['type' => 'string'],
                            'notes' => $nullableString,
                            'owner' => $nullableString,
                            'due_date' => $nullableString,
                            'priority' => ['type' => 'integer', 'enum' => [1, 2, 3, 4]],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** @param  array<string, mixed>  $data */
    public static function notesFromArray(array $data): MeetingNotes
    {
        $strings = fn (mixed $list) => array_values(array_filter(array_map('strval', (array) $list), 'filled'));

        return new MeetingNotes(
            title: trim((string) ($data['title'] ?? '')),
            summary: trim((string) ($data['summary'] ?? '')),
            decisions: $strings($data['decisions'] ?? []),
            openQuestions: $strings($data['open_questions'] ?? []),
            actionItems: array_values(array_map(fn (array $item) => new ActionItemDraft(
                title: trim((string) $item['title']),
                notes: filled($item['notes'] ?? null) ? trim((string) $item['notes']) : null,
                owner: filled($item['owner'] ?? null) ? trim((string) $item['owner']) : null,
                dueDate: ClaudeJson::validDate($item['due_date'] ?? null),
                priority: Priority::tryFrom((int) ($item['priority'] ?? 3)) ?? Priority::P3,
            ), array_filter((array) ($data['action_items'] ?? []), fn ($item) => is_array($item) && filled($item['title'] ?? null)))),
        );
    }

    private function languageName(?string $code): string
    {
        return match ($code) {
            'sk', 'slk' => 'Slovak',
            'cs', 'ces' => 'Czech',
            default => 'detect from the text',
        };
    }
}
