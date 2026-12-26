<?php

namespace App\Notes;

use Anthropic\Client;
use App\Ai\ClaudeJson;
use App\Enums\ActionItemStatus;
use App\Enums\Assignee;
use App\Enums\Priority;
use App\Models\Note;
use App\Models\NoteSuggestion;
use App\Models\Project;
use App\Notes\Contracts\NoteProcessor;
use Illuminate\Support\Collection;

/**
 * Reads a free-form note (often mixing several projects) and proposes
 * tasks: which project each belongs to and whether Claude Code can do it
 * alone or it needs the user.
 */
class ClaudeNoteProcessor implements NoteProcessor
{
    private const SYSTEM_PROMPT = <<<'PROMPT'
        You turn the working notes of a busy software developer and company owner into tasks.
        The notes are typed quickly during the day: fragments, typos, no diacritics, several
        unrelated topics and several projects in one note. Infer the intended meaning, but never
        invent work that the note does not ask for.

        Write every field in the language of the note (usually Slovak or Czech). Never translate
        into English.

        What becomes a task: something that still has to be done, decided or checked. One task
        per independent piece of work; split a list of unrelated points into separate tasks, keep
        steps of one job together.

        What does not become a task: reference material (commands, logs, addresses, numbers),
        drafts of messages or prompts that were already used, plain facts and thoughts with
        nothing to do. If the note has nothing to do, return an empty list.

        Secrets: notes may contain passwords, tokens, API keys or connection strings. Never copy
        them into a title or notes. If a task needs one, say that it is in the original note.

        Fields of a task:
        - title: starts with a verb in the imperative, at most about 10 words.
        - notes: everything from the note that is needed to do the task later, because whoever
          does it will only see the task and not the note. Keep concrete details word for word:
          names of files, classes, commands, columns, PR numbers, amounts, people. If the note
          already describes the task in a structure (for example Kontext / Čo urobiť / Hotovo
          keď), keep that structure. Null only when the title says it all.
        - project_id: the id of the project the task belongs to, from the list below, or null
          when it is not clear. A line such as "bikeup:" or "# BikeUP", or a project named in
          the text, applies to what follows until another project is named. Otherwise decide
          from the content.
        - assignee: "ai" when an AI coding agent working alone in the project's git repository
          on the user's computer can finish it: changing or fixing code, refactoring, tests,
          migrations, seeders, analysing code or data in the repository, writing documentation
          or a plan. Use "ai" only for a project marked "repository: yes" and only when the note
          says clearly enough what is wanted. "me" for everything that needs the user: decisions,
          payments, phone calls, e-mails, meetings, purchases, work in external systems, manual
          steps on production, and anything too vague to hand over.
        - due_date: YYYY-MM-DD only if the note gives a deadline. Resolve relative expressions
          such as "do piatku" against today's date given below; otherwise null.
        - priority: 1 = urgent and blocking, 2 = important this week, 3 = normal, 4 = someday or
          just an idea. Priority 1 has only three slots, so use it only when the note makes the
          urgency explicit.
        PROMPT;

    private readonly ClaudeJson $claude;

    public function __construct(?Client $client, string $model, string $effort)
    {
        $this->claude = new ClaudeJson($client, $model, $effort);
    }

    public function process(Note $note): array
    {
        $projects = $this->projects($note);

        $data = $this->claude->ask(self::SYSTEM_PROMPT, $this->prompt($note, $projects), self::schema());

        return self::draftsFromArray($data, $projects);
    }

    /** @param  Collection<int, Project>  $projects */
    public function prompt(Note $note, Collection $projects): string
    {
        $projectLines = $projects->map(fn (Project $p) => "- id {$p->id}: {$p->company->name} · {$p->name} (repository: ".($p->hasRepo() ? 'yes' : 'no').')')->implode("\n") ?: '(none)';

        $known = $note->suggestions()
            ->whereIn('status', [ActionItemStatus::Accepted, ActionItemStatus::Dismissed])
            ->orderBy('id')
            ->get()
            ->map(fn (NoteSuggestion $s) => '- '.$s->title)
            ->implode("\n");

        $already = $known === '' ? '' : "\n\nAlready taken from this note earlier, do not suggest these again:\n{$known}";

        return 'Today: '.now()->format('Y-m-d').' ('.now()->englishDayOfWeek.")\n"
            .'Note written: '.$note->created_at->format('Y-m-d H:i')."\n\n"
            ."Projects:\n{$projectLines}{$already}\n\n"
            ."<note>\n".trim((string) $note->body)."\n</note>";
    }

    /** @return array<string, mixed> */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['tasks'],
            'properties' => [
                'tasks' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['title', 'notes', 'project_id', 'assignee', 'due_date', 'priority'],
                        'properties' => [
                            'title' => ['type' => 'string'],
                            'notes' => ['type' => ['string', 'null']],
                            'project_id' => ['type' => ['integer', 'null']],
                            'assignee' => ['type' => 'string', 'enum' => ['ai', 'me']],
                            'due_date' => ['type' => ['string', 'null']],
                            'priority' => ['type' => 'integer', 'enum' => [1, 2, 3, 4]],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Collection<int, Project>  $projects
     * @return list<SuggestionDraft>
     */
    public static function draftsFromArray(array $data, Collection $projects): array
    {
        $items = array_filter((array) ($data['tasks'] ?? []), fn ($item) => is_array($item) && filled($item['title'] ?? null));

        return array_values(array_map(function (array $item) use ($projects) {
            $project = $projects->firstWhere('id', (int) ($item['project_id'] ?? 0));
            $assignee = Assignee::tryFrom((string) ($item['assignee'] ?? '')) ?? Assignee::Me;

            return new SuggestionDraft(
                title: mb_substr(trim((string) $item['title']), 0, 255),
                notes: filled($item['notes'] ?? null) ? trim((string) $item['notes']) : null,
                projectId: $project?->id,
                // The runner can only work where it has a repository.
                assignee: $assignee === Assignee::Ai && $project?->hasRepo() ? Assignee::Ai : Assignee::Me,
                dueDate: ClaudeJson::validDate($item['due_date'] ?? null),
                priority: Priority::tryFrom((int) ($item['priority'] ?? 3)) ?? Priority::P3,
            );
        }, $items));
    }

    /** @return Collection<int, Project> */
    private function projects(Note $note): Collection
    {
        return $note->user->projects()->active()->with('company')->orderBy('id')->get();
    }
}
