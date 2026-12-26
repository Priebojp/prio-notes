@php
    $runner = $this->runner;
    $runnerOnline = $runner && $runner['at']->gt(now()->subMinutes(3));
    $busy = $this->active->isNotEmpty() || $this->waiting->isNotEmpty();
@endphp

<div class="mx-auto flex w-full max-w-3xl flex-col gap-8" @if ($busy) wire:poll.10s="refreshRuns" @endif>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">AI úlohy</flux:heading>
            <flux:text class="mt-1">Úlohy označené „AI“ si berie runner na tvojom počítači a púšťa na ne Claude Code. Tu je, čo spravil.</flux:text>
        </div>
        <div class="flex items-center gap-2">
            @if ($runner)
                <flux:badge :color="$runnerOnline ? 'green' : 'zinc'" icon="computer-desktop">
                    {{ $runner['name'] ?: 'runner' }} · {{ $runnerOnline ? 'pripojený' : 'naposledy '.$runner['at']->diffForHumans() }}
                </flux:badge>
            @else
                <flux:badge color="zinc" icon="computer-desktop">runner sa ešte nepripojil</flux:badge>
            @endif
            <flux:button size="sm" variant="ghost" icon="cog-6-tooth" :href="route('runner.edit')" wire:navigate aria-label="Nastavenie runnera" />
        </div>
    </div>

    <section class="flex flex-col gap-3">
        <flux:heading size="lg">Čaká na teba</flux:heading>

        @forelse ($this->attention as $run)
            <flux:card class="space-y-4" wire:key="attention-{{ $run->id }}">
                <div class="flex items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <button type="button" class="cursor-pointer text-start font-medium hover:underline"
                            x-on:click="$dispatch('edit-task', { id: {{ $run->task_id }} })">{{ $run->task->title }}</button>
                        <div class="text-xs text-zinc-500">
                            @if ($run->task->project) {{ $run->task->project->company->name }} · {{ $run->task->project->name }} · @endif
                            {{ $run->finished_at?->translatedFormat('j. n. Y H:i') }}
                            @if ($run->duration_seconds) · trvalo {{ $run->duration_seconds < 60 ? $run->duration_seconds.' s' : \App\Support\Duration::human($run->duration_seconds) }} @endif
                        </div>
                    </div>
                    <flux:badge size="sm" :color="$run->status->color()">{{ $run->status === \App\Enums\RunStatus::Done ? 'Na kontrolu' : $run->status->label() }}</flux:badge>
                </div>

                <x-run-report :run="$run" />

                <div class="space-y-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                    <flux:textarea wire:model="replies.{{ $run->id }}" rows="2"
                        :placeholder="$run->status === \App\Enums\RunStatus::NeedsInput ? 'Odpoveď na otázku…' : 'Ak treba niečo doplniť alebo opraviť, napíš to sem a spusti znova…'"
                        aria-label="Odpoveď alebo ďalší pokyn" />
                    <flux:error name="replies.{{ $run->id }}" />
                    <div class="flex flex-wrap gap-2">
                        <flux:button size="sm" icon="arrow-path" wire:click="rerun({{ $run->id }})">
                            {{ $run->status === \App\Enums\RunStatus::NeedsInput ? 'Odpovedať a pokračovať' : 'Spustiť znova' }}
                        </flux:button>
                        <flux:spacer />
                        <flux:button size="sm" variant="ghost" wire:click="review({{ $run->id }})">Skontrolované, úloha ostáva</flux:button>
                        @unless ($run->task->isDone())
                            <flux:button size="sm" variant="primary" icon="check" wire:click="finishTask({{ $run->id }})">Úloha je hotová</flux:button>
                        @endunless
                    </div>
                </div>
            </flux:card>
        @empty
            <flux:text>Nič nečaká na kontrolu ani na odpoveď.</flux:text>
        @endforelse
    </section>

    @if ($busy)
        <section class="flex flex-col gap-2">
            <flux:heading size="lg">Beží a vo fronte</flux:heading>

            @foreach ($this->active as $run)
                <div class="flex items-center gap-3 rounded-lg border border-zinc-200 bg-white px-3 py-2 dark:border-zinc-700 dark:bg-zinc-900" wire:key="active-{{ $run->id }}">
                    <div class="min-w-0 flex-1">
                        <button type="button" class="block max-w-full cursor-pointer truncate text-start text-sm font-medium hover:underline"
                            x-on:click="$dispatch('edit-task', { id: {{ $run->task_id }} })">{{ $run->task->title }}</button>
                        <div class="truncate text-xs text-zinc-500">
                            @if ($run->task->project) {{ $run->task->project->company->name }} · {{ $run->task->project->name }} @endif
                            @if ($run->status === \App\Enums\RunStatus::Running) · od {{ $run->started_at->translatedFormat('H:i') }} @endif
                            @if ($run->defer_reason) · odložené: {{ $run->defer_reason }} @endif
                        </div>
                    </div>
                    <flux:badge size="sm" :color="$run->status->color()" :icon="$run->status === \App\Enums\RunStatus::Running ? 'arrow-path' : null">{{ $run->status->label() }}</flux:badge>
                    @if ($run->status === \App\Enums\RunStatus::Queued)
                        <flux:button size="xs" variant="ghost" wire:click="takeBack({{ $run->task_id }})">Vziať späť</flux:button>
                    @endif
                </div>
            @endforeach

            @foreach ($this->waiting as $task)
                <div class="flex items-center gap-3 rounded-lg border border-zinc-200 bg-white px-3 py-2 dark:border-zinc-700 dark:bg-zinc-900" wire:key="waiting-{{ $task->id }}">
                    <div class="min-w-0 flex-1">
                        <button type="button" class="block max-w-full cursor-pointer truncate text-start text-sm font-medium hover:underline"
                            x-on:click="$dispatch('edit-task', { id: {{ $task->id }} })">{{ $task->title }}</button>
                        <div class="truncate text-xs text-zinc-500">{{ $task->project->company->name }} · {{ $task->project->name }}</div>
                    </div>
                    <flux:badge size="sm" color="zinc">Čaká na runner</flux:badge>
                    <flux:button size="xs" variant="ghost" wire:click="takeBack({{ $task->id }})">Vziať späť</flux:button>
                </div>
            @endforeach
        </section>
    @endif

    @if ($this->withoutRepo->isNotEmpty())
        <section class="flex flex-col gap-2">
            <flux:heading size="lg">Nedá sa spustiť</flux:heading>
            <flux:text class="text-sm">Tieto úlohy sú označené pre AI, ale ich projekt nemá nastavený priečinok repozitára (Projekt → nastavenia).</flux:text>
            @foreach ($this->withoutRepo as $task)
                <div class="flex items-center gap-3 rounded-lg border border-amber-300 bg-white px-3 py-2 dark:border-amber-700 dark:bg-zinc-900" wire:key="norepo-{{ $task->id }}">
                    <div class="min-w-0 flex-1">
                        <button type="button" class="block max-w-full cursor-pointer truncate text-start text-sm font-medium hover:underline"
                            x-on:click="$dispatch('edit-task', { id: {{ $task->id }} })">{{ $task->title }}</button>
                        <div class="truncate text-xs text-zinc-500">
                            {{ $task->project ? $task->project->company->name.' · '.$task->project->name : 'bez projektu' }}
                        </div>
                    </div>
                    @if ($task->project)
                        <flux:button size="xs" :href="route('projects.show', $task->project)" wire:navigate>Nastaviť projekt</flux:button>
                    @endif
                    <flux:button size="xs" variant="ghost" wire:click="takeBack({{ $task->id }})">Vziať späť</flux:button>
                </div>
            @endforeach
        </section>
    @endif

    @if ($this->history->isNotEmpty())
        <section class="flex flex-col gap-2">
            <flux:heading size="lg">História</flux:heading>
            @foreach ($this->history as $run)
                <details class="rounded-lg border border-zinc-200 bg-white px-3 py-2 dark:border-zinc-700 dark:bg-zinc-900" wire:key="history-{{ $run->id }}">
                    <summary class="flex cursor-pointer items-center gap-3 text-sm">
                        <span class="min-w-0 flex-1 truncate">{{ $run->task->title }}</span>
                        <span class="shrink-0 text-xs text-zinc-500">{{ $run->finished_at?->translatedFormat('j. n. H:i') }}</span>
                        <flux:badge size="sm" :color="$run->status->color()">{{ $run->status->label() }}</flux:badge>
                    </summary>
                    <x-run-report :run="$run" class="mt-4 border-t border-zinc-200 pt-4 dark:border-zinc-700" />
                </details>
            @endforeach
        </section>
    @endif

    @include('livewire.partials.priority-conflict')
</div>
