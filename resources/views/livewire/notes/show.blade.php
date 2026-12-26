@php
    $status = $note->status;
    $pending = $this->suggestions->where('status', \App\Enums\ActionItemStatus::Pending);
@endphp

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6"
    @if ($status === \App\Enums\NoteStatus::Processing) wire:poll.3s="checkStatus" @endif>

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <flux:text>
                <flux:link :href="route('notes.index')" wire:navigate variant="subtle">Poznámky</flux:link>
            </flux:text>
            <flux:heading size="xl">{{ $note->created_at->translatedFormat('l j. n. Y H:i') }}</flux:heading>
            <flux:text class="mt-1 text-sm">
                <span wire:dirty wire:target="body">Ukladá sa…</span>
                <span wire:dirty.remove wire:target="body">
                    @if ($note->edited_at) Uložené, naposledy upravená {{ $note->edited_at->translatedFormat('j. n. Y H:i') }} @else Vytvorená, zatiaľ prázdna @endif
                </span>
            </flux:text>
        </div>
        <div class="flex shrink-0 items-center gap-3">
            <flux:switch wire:model.live="isPrivate" label="Súkromná" />
            <x-confirm action="delete" text="Zmazať poznámku? Úlohy, ktoré z nej vznikli, zostanú.">
                <flux:button variant="ghost" icon="trash" aria-label="Zmazať poznámku" />
            </x-confirm>
        </div>
    </div>

    <div class="grid items-start gap-6 lg:grid-cols-2">
        <div class="space-y-3">
            <flux:textarea wire:model.live.debounce.800ms="body" rows="auto" aria-label="Text poznámky"
                placeholder="Píš voľne. Projekt naznačíš riadkom ako „bikeup:“, všetko pod ním patrí k nemu."
                class="min-h-96 font-mono text-sm" />
            <flux:error name="body" />

            <div class="flex flex-wrap items-center gap-3">
                @if ($isPrivate)
                    <flux:text class="text-sm">Súkromná poznámka sa do AI neposiela, hodí sa na heslá a kľúče.</flux:text>
                @else
                    <flux:button variant="primary" icon="sparkles" wire:click="process" wire:loading.attr="disabled" wire:target="process"
                        :disabled="$status === \App\Enums\NoteStatus::Processing">
                        {{ $note->processed_at ? 'Spracovať znova' : 'Spracovať na úlohy' }}
                    </flux:button>
                    @if ($note->changedSinceProcessing())
                        <flux:text class="text-sm">Text sa od posledného spracovania zmenil.</flux:text>
                    @elseif ($note->processed_at)
                        <flux:text class="text-sm">Spracované {{ $note->processed_at->translatedFormat('j. n. Y H:i') }}.</flux:text>
                    @endif
                @endif
            </div>
        </div>

        <div class="space-y-3">
            <div class="flex items-center gap-3">
                <flux:heading>Návrhy úloh</flux:heading>
                <flux:spacer />
                @if ($pending->count() > 1)
                    <flux:button size="sm" variant="primary" icon="check" wire:click="acceptAll">Vytvoriť všetky ({{ $pending->count() }})</flux:button>
                @endif
            </div>

            @if ($status === \App\Enums\NoteStatus::Processing)
                <flux:callout icon="arrow-path" color="amber" heading="Spracúva sa…">
                    Trvá to pár sekúnd, návrhy sa zobrazia samy.
                </flux:callout>
            @elseif ($status === \App\Enums\NoteStatus::Failed)
                <flux:callout icon="exclamation-triangle" color="red" heading="Spracovanie zlyhalo">
                    <flux:callout.text>{{ $note->error }}</flux:callout.text>
                </flux:callout>
            @endif

            @forelse ($this->suggestions as $suggestion)
                @if ($suggestion->status === \App\Enums\ActionItemStatus::Pending && isset($items[$suggestion->id]))
                    <flux:card class="space-y-3" wire:key="suggestion-{{ $suggestion->id }}">
                        <flux:input wire:model="items.{{ $suggestion->id }}.title" aria-label="Názov úlohy" />
                        <flux:error name="items.{{ $suggestion->id }}.title" />
                        @if ($suggestion->notes)
                            <flux:text class="whitespace-pre-line text-sm">{{ $suggestion->notes }}</flux:text>
                        @endif
                        <div class="grid gap-2 sm:grid-cols-2">
                            <flux:select wire:model="items.{{ $suggestion->id }}.project_id" size="sm" aria-label="Projekt">
                                <flux:select.option value="">— bez projektu —</flux:select.option>
                                @foreach ($this->projects as $project)
                                    <flux:select.option :value="$project->id">{{ $project->company->name }} · {{ $project->name }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:select wire:model="items.{{ $suggestion->id }}.assignee" size="sm" aria-label="Kto to spraví">
                                <flux:select.option value="me">Spravím ja</flux:select.option>
                                <flux:select.option value="ai">Spraví AI (Claude Code)</flux:select.option>
                            </flux:select>
                            <flux:date-picker wire:model="items.{{ $suggestion->id }}.due_date" size="sm" placeholder="Termín" clearable locale="sk-SK" start-day="1" />
                            <flux:select wire:model="items.{{ $suggestion->id }}.priority" size="sm" aria-label="Priorita">
                                @foreach (\App\Enums\Priority::cases() as $case)
                                    <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                        <div class="flex gap-2">
                            <flux:spacer />
                            <flux:button size="sm" variant="ghost" wire:click="dismiss({{ $suggestion->id }})">Zahodiť</flux:button>
                            <flux:button size="sm" variant="primary" icon="plus" wire:click="accept({{ $suggestion->id }})">Vytvoriť úlohu</flux:button>
                        </div>
                    </flux:card>
                @elseif ($suggestion->status === \App\Enums\ActionItemStatus::Accepted)
                    <div class="flex items-center gap-3 px-1 text-sm" wire:key="suggestion-{{ $suggestion->id }}">
                        <flux:icon name="check-circle" variant="mini" class="text-emerald-500" />
                        @if ($suggestion->task)
                            <button type="button" class="flex-1 cursor-pointer truncate text-start hover:underline"
                                x-on:click="$dispatch('edit-task', { id: {{ $suggestion->task_id }} })">{{ $suggestion->task->title }}</button>
                            @if ($suggestion->task->isForAi())
                                <flux:badge size="sm" color="violet" icon="sparkles">AI</flux:badge>
                            @endif
                            <flux:badge size="sm" :color="$suggestion->task->priority->color()">{{ $suggestion->task->isDone() ? 'hotovo' : $suggestion->task->priority->label() }}</flux:badge>
                        @else
                            <span class="flex-1 truncate text-zinc-500">{{ $suggestion->title }} (úloha zmazaná)</span>
                        @endif
                    </div>
                @else
                    <div class="flex items-center gap-3 px-1 text-sm text-zinc-400" wire:key="suggestion-{{ $suggestion->id }}">
                        <flux:icon name="x-circle" variant="mini" />
                        <span class="flex-1 truncate line-through">{{ $suggestion->title }}</span>
                        <flux:button size="xs" variant="ghost" wire:click="restore({{ $suggestion->id }})">Vrátiť</flux:button>
                    </div>
                @endif
            @empty
                @if ($status !== \App\Enums\NoteStatus::Processing)
                    <flux:text class="text-sm">
                        {{ $note->processed_at ? 'V poznámke sa nenašlo nič, čo treba spraviť.' : 'Po spracovaní sa tu objavia úlohy s navrhnutým projektom a tým, či ich zvládne AI sama.' }}
                    </flux:text>
                @endif
            @endforelse
        </div>
    </div>

    @include('livewire.partials.priority-conflict')
</div>
