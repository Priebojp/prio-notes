<?php

namespace App\Import;

use App\Enums\NoteStatus;
use App\Models\Note;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Takes in notes and documents written elsewhere (the user's old text
 * files), prepared outside the app as one bundle. Notes keep their original
 * date and may come with task suggestions that wait for the user like the
 * ones the AI makes. Importing the same bundle twice adds nothing.
 */
class BundleImporter
{
    /**
     * @param  array{notes?: list<array<string, mixed>>, documents?: list<array<string, mixed>>}  $bundle  validated by ImportController
     * @return array{notes: int, suggestions: int, documents: int, skipped: int, unmatched_projects: list<string>}
     */
    public function import(User $user, array $bundle): array
    {
        $projects = $user->projects()->with('company')->get()
            ->keyBy(fn (Project $project) => $this->key($project->company->name.' · '.$project->name));
        $result = ['notes' => 0, 'suggestions' => 0, 'documents' => 0, 'skipped' => 0, 'unmatched_projects' => []];

        $projectId = function (?string $name) use ($projects, &$result): ?int {
            if (blank($name)) {
                return null;
            }
            $project = $projects->get($this->key($name));

            if ($project === null && ! in_array($name, $result['unmatched_projects'], true)) {
                $result['unmatched_projects'][] = $name;
            }

            return $project?->id;
        };

        DB::transaction(function () use ($user, $bundle, $projectId, &$result) {
            foreach ($bundle['notes'] ?? [] as $row) {
                $createdAt = Carbon::parse($row['created_at']);

                if ($user->notes()->where('created_at', $createdAt)->where('body', $row['body'])->exists()) {
                    $result['skipped']++;

                    continue;
                }

                $suggestions = $row['suggestions'] ?? [];
                $note = new Note(['body' => $row['body'], 'is_private' => (bool) ($row['is_private'] ?? false)]);
                $note->forceFill([
                    'user_id' => $user->id,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                    'edited_at' => $createdAt,
                    // Suggestions in the bundle count as the processing of the note.
                    'status' => $suggestions === [] ? NoteStatus::Idle : NoteStatus::Ready,
                    'processed_at' => $suggestions === [] ? null : now(),
                ])->save();
                $result['notes']++;

                foreach ($suggestions as $suggestion) {
                    $note->suggestions()->create([
                        'title' => $suggestion['title'],
                        'notes' => $suggestion['notes'] ?? null,
                        'project_id' => $projectId($suggestion['project'] ?? null),
                        'priority' => $suggestion['priority'] ?? 4,
                        'assignee' => $suggestion['assignee'] ?? 'me',
                        'due_date' => $suggestion['due_date'] ?? null,
                    ]);
                    $result['suggestions']++;
                }
            }

            foreach ($bundle['documents'] ?? [] as $row) {
                $project = $projectId($row['project'] ?? null);

                if ($user->documents()->where('title', $row['title'])->where('project_id', $project)->exists()) {
                    $result['skipped']++;

                    continue;
                }

                $user->documents()->create([
                    'title' => $row['title'],
                    'body' => $row['body'],
                    'project_id' => $project,
                    'for_ai' => (bool) ($row['for_ai'] ?? false),
                ]);
                $result['documents']++;
            }
        });

        return $result;
    }

    /** "BikeUP · E-shop" and "bikeup · e-shop" are the same project. */
    private function key(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
    }
}
