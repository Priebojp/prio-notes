@php
    use App\Enums\RunStatus;
    use App\Support\Duration;

    $state = $this->state;
    $runs = $this->runs;
    $latest = $runs->first();
    $runnerOnline = $runner && $runner['at']->gt(now()->subMinutes(3));
    $took = fn (?int $seconds) => $seconds === null ? null : ($seconds < 60 ? $seconds.' s' : Duration::human($seconds));
@endphp

<div class="mx-auto flex w-full max-w-5xl flex-col gap-6"
    @if (in_array($state, ['running', 'queued', 'waiting'], true)) wire:poll.10s="refreshRuns" @endif>
    @if ($task === null)
        <flux:text>Úloha už neexistuje. <flux:link :href="route('runs.index')" wire:navigate>Späť na AI úlohy</flux:link></flux:text>
    @else
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0 sm:flex-1">
                <flux:text>
                    <flux:link :href="route('runs.index')" wire:navigate variant="subtle">AI úlohy</flux:link>
                </flux:text>
                <flux:heading size="xl" @class(['break-words', 'text-zinc-400 line-through' => $task->isDone()])>{{ $task->title }}</flux:heading>
                <div class="mt-2 flex flex-wrap items-center gap-1.5">
                    @if ($task->isDone())
                        <flux:badge size="sm" color="green" icon="check">Hotová</flux:badge>
                    @endif
                    @if ($task->isForAi())
                        <flux:badge size="sm" color="violet" icon="sparkles">AI</flux:badge>
                    @endif
                    @if ($latest)
                        <flux:badge size="sm" :color="$latest->status->color()">
                            {{ $latest->status === RunStatus::Done && $latest->reviewed_at === null ? 'Na kontrolu' : $latest->status->label() }}
                        </flux:badge>
                    @endif
                    <flux:badge size="sm" :color="$task->priority->color()">{{ $task->priority->label() }}</flux:badge>
                    @if ($task->due_date)
                        <flux:badge size="sm" :color="$task->isOverdue() ? 'red' : 'zinc'" icon="calendar">{{ $task->due_date->translatedFormat('j. n. Y') }}</flux:badge>
                    @endif
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-2">
                @if ($task->isDone())
                    <flux:button size="sm" variant="ghost" wire:click="reopen({{ $task->id }})">Znovu otvoriť</flux:button>
                @else
                    <flux:button size="sm" variant="ghost" icon="check" wire:click="complete({{ $task->id }})">Hotovo</flux:button>
                @endif
                <flux:button size="sm" icon="pencil-square" x-on:click="$dispatch('edit-task', { id: {{ $task->id }} })">Upraviť</flux:button>
            </div>
        </div>

        <div class="grid items-start gap-6 lg:grid-cols-3">
            <div class="flex min-w-0 flex-col gap-6 lg:col-span-2">
                @switch($state)
                    @case('running')
                        <flux:callout icon="arrow-path" color="amber" heading="Claude Code na úlohe práve pracuje">
                            <flux:callout.text>
                                Od {{ $latest->started_at?->translatedFormat('H:i') }}@if ($latest->runner), runner {{ $latest->runner }}@endif.
                                Výsledok sa tu objaví sám, stránka sa obnovuje.
                            </flux:callout.text>
                        </flux:callout>
                        @break

                    @case('queued')
                        <flux:callout icon="clock" color="zinc" heading="Vo fronte">
                            <flux:callout.text>
                                @if ($latest->defer_reason)
                                    Runner úlohu odložil: {{ $latest->defer_reason }}
                                    @if ($latest->available_at?->isFuture()) Ďalší pokus o {{ $latest->available_at->translatedFormat('H:i') }}. @endif
                                @else
                                    Runner si ju vezme, keď dokončí to, čo má rozrobené.
                                @endif
                            </flux:callout.text>
                            <x-slot name="actions">
                                <flux:button size="sm" wire:click="takeBack({{ $task->id }})">Vziať späť</flux:button>
                            </x-slot>
                        </flux:callout>
                        @break

                    @case('waiting')
                        <flux:callout icon="clock" color="zinc" heading="Čaká na runner">
                            <flux:callout.text>
                                @if ($runnerOnline)
                                    Runner je pripojený a úlohu si vezme pri najbližšej kontrole.
                                @elseif ($runner)
                                    Runner sa naposledy ozval {{ $runner['at']->diffForHumans() }}. Úloha sa spustí, keď ho zapneš.
                                @else
                                    Runner sa ešte nepripojil. Úloha sa spustí, keď ho na svojom počítači zapneš.
                                @endif
                            </flux:callout.text>
                            <x-slot name="actions">
                                <flux:button size="sm" wire:click="takeBack({{ $task->id }})">Vziať späť</flux:button>
                            </x-slot>
                        </flux:callout>
                        @break

                    @case('blocked')
                        <flux:callout icon="exclamation-triangle" color="amber" heading="Nedá sa spustiť">
                            <flux:callout.text>
                                @if ($task->project)
                                    Projekt {{ $task->project->name }} nemá nastavený priečinok repozitára.
                                @else
                                    Úloha nemá projekt, takže runner nevie, v ktorom repozitári má pracovať.
                                @endif
                            </flux:callout.text>
                            <x-slot name="actions">
                                @if ($task->project)
                                    <flux:button size="sm" :href="route('projects.show', $task->project)" wire:navigate>Nastaviť projekt</flux:button>
                                @else
                                    <flux:button size="sm" x-on:click="$dispatch('edit-task', { id: {{ $task->id }} })">Vybrať projekt</flux:button>
                                @endif
                            </x-slot>
                        </flux:callout>
                        @break
                @endswitch

                <section class="space-y-2">
                    <flux:heading size="lg">Zadanie</flux:heading>
                    @if (filled($task->notes))
                        <flux:card><div class="whitespace-pre-line break-words text-sm leading-relaxed">{{ $task->notes }}</div></flux:card>
                    @else
                        <flux:text>
                            Bez poznámok.
                            @if ($task->isForAi()) Claude Code dostane ako zadanie len názov úlohy. @endif
                        </flux:text>
                    @endif
                </section>

                @if ($runs->isNotEmpty() || $task->isForAi())
                    <section class="space-y-3">
                        <flux:heading size="lg">Behy Claude Code @if ($runs->count() > 1) ({{ $runs->count() }}) @endif</flux:heading>

                        @forelse ($runs as $run)
                            @php($isLatest = $loop->first)
                            <flux:card class="space-y-4" wire:key="run-{{ $run->id }}">
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <span class="font-medium">Beh {{ $runs->count() - $loop->index }}</span>
                                    <flux:badge size="sm" :color="$run->status->color()" :icon="$run->status === RunStatus::Running ? 'arrow-path' : null">
                                        {{ $run->status === RunStatus::Done && $run->reviewed_at === null ? 'Na kontrolu' : $run->status->label() }}
                                    </flux:badge>
                                    <span class="text-xs text-zinc-500">
                                        @if ($run->finished_at)
                                            dokončený {{ $run->finished_at->translatedFormat('j. n. Y H:i') }}
                                        @elseif ($run->started_at)
                                            spustený {{ $run->started_at->translatedFormat('j. n. Y H:i') }}
                                        @else
                                            zaradený {{ $run->created_at->translatedFormat('j. n. Y H:i') }}
                                        @endif
                                        @if ($took($run->duration_seconds)) · trvalo {{ $took($run->duration_seconds) }} @endif
                                        @if ($run->runner) · {{ $run->runner }} @endif
                                    </span>
                                </div>

                                <x-run-report :run="$run" />

                                @if ($run->status === RunStatus::Running)
                                    <flux:text class="text-sm">Report príde, keď Claude Code skončí.</flux:text>
                                @endif

                                @if ($isLatest && ! $run->status->isActive())
                                    <div class="space-y-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                                        <flux:textarea wire:model="replies.{{ $run->id }}" rows="2"
                                            :placeholder="$run->status === RunStatus::NeedsInput ? 'Odpoveď na otázku…' : 'Ak treba niečo doplniť alebo opraviť, napíš to sem a spusti znova…'"
                                            aria-label="Odpoveď alebo ďalší pokyn" />
                                        <flux:error name="replies.{{ $run->id }}" />
                                        <div class="flex flex-wrap gap-2">
                                            <flux:button size="sm" icon="arrow-path" wire:click="rerun({{ $run->id }})">
                                                {{ $run->status === RunStatus::NeedsInput ? 'Odpovedať a pokračovať' : 'Spustiť znova' }}
                                            </flux:button>
                                            @if ($run->needsAttention())
                                                <flux:spacer />
                                                <flux:button size="sm" variant="ghost" wire:click="review({{ $run->id }})">Skontrolované, úloha ostáva</flux:button>
                                                @unless ($task->isDone())
                                                    <flux:button size="sm" variant="primary" icon="check" wire:click="finishTask({{ $run->id }})">Úloha je hotová</flux:button>
                                                @endunless
                                            @endif
                                        </div>
                                    </div>
                                @endif
                            </flux:card>
                        @empty
                            <flux:text>Zatiaľ žiadny beh.</flux:text>
                        @endforelse
                    </section>
                @endif
            </div>

            <flux:card class="space-y-3 text-sm">
                <flux:heading>Detaily</flux:heading>
                <dl class="space-y-3">
                    <div>
                        <dt class="text-xs text-zinc-500">Projekt</dt>
                        <dd class="min-w-0 break-words">
                            @if ($task->project)
                                <flux:link :href="route('projects.show', $task->project)" wire:navigate>{{ $task->project->company->name }} · {{ $task->project->name }}</flux:link>
                            @else
                                bez projektu
                            @endif
                        </dd>
                    </div>

                    @if ($task->project?->hasRepo())
                        <div>
                            <dt class="text-xs text-zinc-500">Repozitár</dt>
                            <dd class="min-w-0 break-all font-mono text-xs leading-5">{{ $task->project->repo_path }}</dd>
                        </div>
                    @endif

                    @if ($branch = $runs->firstWhere('branch', '!=', null)?->branch)
                        <div>
                            <dt class="text-xs text-zinc-500">Vetva</dt>
                            <dd class="min-w-0 break-all font-mono text-xs leading-5">{{ $branch }}</dd>
                        </div>
                    @endif

                    <div>
                        <dt class="text-xs text-zinc-500">Kto to spraví</dt>
                        <dd>{{ $task->isForAi() ? 'AI (Claude Code)' : 'Ja' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs text-zinc-500">Priorita</dt>
                        <dd>{{ $task->priority->label() }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs text-zinc-500">Termín</dt>
                        <dd @class(['text-red-600 dark:text-red-400' => $task->isOverdue()])>{{ $task->due_date?->translatedFormat('j. n. Y') ?? 'bez termínu' }}</dd>
                    </div>

                    @if ($task->estimate_minutes)
                        <div>
                            <dt class="text-xs text-zinc-500">Odhad</dt>
                            <dd>{{ Duration::human($task->estimate_minutes * 60) }}</dd>
                        </div>
                    @endif

                    @if ((int) $task->tracked_seconds > 0)
                        <div>
                            <dt class="text-xs text-zinc-500">Odpracované</dt>
                            <dd>{{ Duration::human((int) $task->tracked_seconds) }}</dd>
                        </div>
                    @endif

                    <div>
                        <dt class="text-xs text-zinc-500">Vytvorená</dt>
                        <dd>{{ $task->created_at->translatedFormat('j. n. Y H:i') }}</dd>
                    </div>

                    @if ($task->completed_at)
                        <div>
                            <dt class="text-xs text-zinc-500">Dokončená</dt>
                            <dd>{{ $task->completed_at->translatedFormat('j. n. Y H:i') }}</dd>
                        </div>
                    @endif

                    @if ($task->note)
                        <div>
                            <dt class="text-xs text-zinc-500">Z poznámky</dt>
                            <dd><flux:link :href="route('notes.show', $task->note)" wire:navigate>{{ $task->note->created_at->translatedFormat('j. n. Y H:i') }}</flux:link></dd>
                        </div>
                    @endif

                    @if ($task->meeting)
                        <div>
                            <dt class="text-xs text-zinc-500">Z porady</dt>
                            <dd class="min-w-0 break-words"><flux:link :href="route('meetings.show', $task->meeting)" wire:navigate>{{ $task->meeting->title }}</flux:link></dd>
                        </div>
                    @endif
                </dl>
            </flux:card>
        </div>
    @endif

    @include('livewire.partials.priority-conflict')
</div>
