<div>
    <flux:modal name="task-editor" class="w-full md:w-[34rem]">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ $taskId ? 'Upraviť úlohu' : 'Nová úloha' }}</flux:heading>

            <flux:input wire:model="title" label="Názov" required autofocus />

            <flux:select wire:model="projectId" label="Projekt">
                <flux:select.option value="">— bez projektu —</flux:select.option>
                @foreach ($this->projects as $project)
                    <flux:select.option :value="$project->id">{{ $project->company->name }} · {{ $project->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="grid grid-cols-2 gap-4">
                <flux:select wire:model="priority" label="Priorita">
                    @foreach (\App\Enums\Priority::cases() as $case)
                        <flux:select.option :value="$case->value">
                            {{ $case->label() }}{{ $case->capacity() ? ' (max '.$case->capacity().')' : '' }}
                        </flux:select.option>
                    @endforeach
                </flux:select>

                <flux:date-picker wire:model="dueDate" label="Termín" placeholder="Bez termínu" locale="sk-SK" start-day="1" clearable with-today />
            </div>

            <div class="grid grid-cols-2 gap-4">
                <flux:select wire:model.live="assignee" label="Kto to spraví">
                    <flux:select.option value="me">Ja</flux:select.option>
                    <flux:select.option value="ai">AI (Claude Code)</flux:select.option>
                </flux:select>

                <flux:input type="number" wire:model="estimateMinutes" label="Odhad (minúty)" min="1" />
            </div>

            @if ($assignee === 'ai')
                <flux:text class="text-sm">
                    @if ($run = $this->latestRun)
                        Posledný beh: <flux:link :href="route('tasks.show', $taskId)" wire:navigate>{{ $run->status->label() }}</flux:link>
                        @if ($run->finished_at) ({{ $run->finished_at->translatedFormat('j. n. H:i') }}) @endif
                    @else
                        Úlohu si vezme runner na tvojom PC. Projekt musí mať nastavený priečinok repozitára a poznámky by mali stačiť ako zadanie.
                    @endif
                </flux:text>
            @endif

            <flux:textarea wire:model="notes" label="Poznámky" rows="5" description:trailing="Pri úlohe pre AI je toto zadanie, ktoré dostane Claude Code." />

            <div class="flex gap-2">
                @if ($taskId)
                    <x-confirm action="delete" text="Zmazať túto úlohu aj so zapísaným časom?" position="top" align="start">
                        <flux:button type="button" variant="ghost" icon="trash" class="text-red-600! dark:text-red-400!">Zmazať</flux:button>
                    </x-confirm>
                @endif
                <flux:spacer />
                <flux:modal.close>
                    <flux:button type="button" variant="ghost">Zrušiť</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">Uložiť</flux:button>
            </div>
        </form>

        @if ($taskId)
            @php($running = $this->runningEntry?->task_id === $taskId ? $this->runningEntry : null)
            <div class="mt-8 space-y-4 border-t border-zinc-200 pt-6 dark:border-zinc-700">
                <div class="flex items-center gap-3">
                    <flux:heading>Odpracovaný čas</flux:heading>
                    <flux:badge size="sm">{{ \App\Support\Duration::human($this->trackedSeconds) }}{{ $estimateMinutes ? ' / odhad '.\App\Support\Duration::human($estimateMinutes * 60) : '' }}</flux:badge>
                    <flux:spacer />
                    @if ($running)
                        <x-elapsed :since="$running->started_at" class="text-sm text-emerald-600 dark:text-emerald-400" />
                        <flux:button size="sm" variant="primary" color="emerald" icon="stop" wire:click="stopTimer">Stop</flux:button>
                    @else
                        <flux:button size="sm" icon="play" wire:click="startTimer({{ $taskId }})">Spustiť</flux:button>
                    @endif
                </div>

                <form wire:submit="logTime" class="grid grid-cols-[5.5rem_1fr] gap-2 sm:grid-cols-[5.5rem_10rem_1fr_auto]">
                    <flux:input type="number" wire:model="logMinutes" placeholder="min" min="1" aria-label="Minúty" />
                    <flux:date-picker wire:model="logDate" aria-label="Deň" locale="sk-SK" start-day="1" max="today" />
                    <flux:input wire:model="logNote" placeholder="Poznámka (nepovinné)" aria-label="Poznámka" class="col-span-2 sm:col-span-1" />
                    <flux:button type="submit" icon="plus" class="col-span-2 sm:col-span-1">Zapísať</flux:button>
                </form>
                <flux:error name="logMinutes" />
                <flux:error name="logDate" />

                @if ($this->timeEntries->isNotEmpty())
                    <div class="divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                        @foreach ($this->timeEntries as $entry)
                            <div class="flex items-center gap-3 py-1.5" wire:key="entry-{{ $entry->id }}">
                                <span class="w-28 shrink-0 text-zinc-500">{{ $entry->started_at->translatedFormat('j. n. H:i') }}</span>
                                <span class="w-20 shrink-0 tabular-nums">{{ $entry->isRunning() ? 'beží…' : \App\Support\Duration::human($entry->seconds) }}</span>
                                <span class="min-w-0 flex-1 truncate text-zinc-500">{{ $entry->note }}</span>
                                <x-confirm action="deleteEntry({{ $entry->id }})" text="Zmazať tento záznam času?" position="top">
                                    <flux:button type="button" size="xs" variant="ghost" icon="x-mark" aria-label="Zmazať záznam" />
                                </x-confirm>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    </flux:modal>

    @include('livewire.partials.priority-conflict')
</div>
