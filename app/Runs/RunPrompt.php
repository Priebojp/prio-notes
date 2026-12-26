<?php

namespace App\Runs;

use App\Models\Document;
use App\Models\TaskRun;

/**
 * The assignment Claude Code gets for a run. The safety rules (no push, no
 * deploy, stay in the repository) are added by the runner itself, on the
 * user's machine, so they do not depend on this server.
 */
class RunPrompt
{
    /** Documentation is background; past this many characters it is cut so the assignment stays readable. */
    public const DOCS_LIMIT = 40000;

    public static function for(TaskRun $run, string $branch): string
    {
        $task = $run->task;
        $project = $task->project;

        $lines = [
            'Pracuješ na úlohe z aplikácie Prio Notes. Beh sa spustil automaticky a nikto pri ňom nesedí, takže sa počas práce nemáš koho opýtať.',
            '',
            "# Úloha #{$task->id}: {$task->title}",
            '',
            'Projekt: '.($project ? $project->company->name.' · '.$project->name : '—'),
            'Priorita: '.$task->priority->label().($task->due_date ? ', termín '.$task->due_date->format('Y-m-d') : ''),
            '',
            '## Zadanie',
            '',
            filled($task->notes) ? trim($task->notes) : '(Bez ďalšieho popisu, zadaním je názov úlohy.)',
        ];

        $lines = [...$lines, ...self::documentation($run)];

        $previous = $task->runs()->where('id', '<', $run->id)->whereNotNull('finished_at')->oldest('id')->get();

        if ($previous->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '## Predchádzajúce behy tejto úlohy';

            foreach ($previous as $index => $old) {
                $lines[] = '';
                $lines[] = '### Beh '.($index + 1).' ('.$old->finished_at->format('Y-m-d H:i').', stav: '.$old->status->value.')';
                foreach ([
                    'Pokyn používateľa' => $old->instruction,
                    'Zhrnutie' => $old->summary,
                    'Zmeny' => $old->changes,
                    'Overenie' => $old->verification,
                    'Otázka na používateľa' => $old->question,
                    'Chyba' => $old->error,
                    'Vetva' => $old->branch,
                ] as $label => $value) {
                    if (filled($value)) {
                        $lines[] = "**{$label}:** ".trim($value);
                    }
                }
            }
        }

        if (filled($run->instruction)) {
            $lines[] = '';
            $lines[] = '## Nový pokyn od používateľa';
            $lines[] = '';
            $lines[] = trim($run->instruction);
            $lines[] = '';
            $lines[] = 'Toto je reakcia na predchádzajúci beh (odpoveď na otázku alebo oprava). Má prednosť pred pôvodným zadaním tam, kde sa líšia.';
        }

        $lines = [...$lines, '',
            '# Ako pracovať',
            '',
            "- Si v repozitári projektu na vetve `{$branch}`, ktorá patrí tejto úlohe. Svoje zmeny na ňu commitni v malých, zrozumiteľných commitoch.",
            '- Najprv si prečítaj CLAUDE.md a README projektu a drž sa zvyklostí, ktoré v kóde nájdeš.',
            '- Prácu si over: spusti testy, statickú analýzu a formátovanie, ktoré projekt používa, aspoň pre časti, ktorých sa zmena týka.',
            '- Ak je zadanie nejasné tak, že by si musel hádať niečo podstatné, nič nemeň, vráť stav `needs_input` a polož jednu konkrétnu otázku.',
            '- Ak je úloha otázka alebo analýza, kód nemeň a odpoveď napíš do zhrnutia.',
            '- Rob len to, čo je v zadaní. Na ďalšie veci, ktoré si všimneš, upozorni v správe a nerieš ich.',
            '',
            '# Správa na záver',
            '',
            'Výsledok bude čítať človek, ktorý pri práci nebol. Píš po slovensky, v celých vetách a radšej podrobnejšie než stručne: čo si zistil, čo si zmenil a prečo práve takto, čo si overil a s akým výsledkom, a čo ostáva na ňom.',
        ];

        return implode("\n", $lines);
    }

    /**
     * The user's documentation marked for the AI: general documents first,
     * then those of the task's project.
     *
     * @return list<string>
     */
    private static function documentation(TaskRun $run): array
    {
        $documents = Document::query()->forAiOn($run->task)->get();

        if ($documents->isEmpty()) {
            return [];
        }

        $lines = ['',
            '## Dokumentácia a pravidlá od používateľa',
            '',
            'Používateľ si k projektu vedie túto dokumentáciu. Ber ju ako podklad a ako jeho trvalé pokyny; zadanie úlohy má prednosť tam, kde sa líšia.',
        ];
        $left = self::DOCS_LIMIT;

        foreach ($documents as $document) {
            $body = trim((string) $document->body);

            if ($left <= 0) {
                $lines[] = '';
                $lines[] = "(Dokument „{$document->title}“ sa už nezmestil.)";

                continue;
            }
            if (mb_strlen($body) > $left) {
                $body = mb_substr($body, 0, $left)."\n\n(Dokument je skrátený, zvyšok sa nezmestil.)";
            }
            $left -= mb_strlen($body);

            $lines[] = '';
            $lines[] = '<dokument nazov="'.str_replace('"', "'", $document->title).'">';
            $lines[] = $body;
            $lines[] = '</dokument>';
        }

        return $lines;
    }
}
