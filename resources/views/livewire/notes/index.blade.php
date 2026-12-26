<div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
    <div class="flex items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">Poznámky</flux:heading>
            <flux:text class="mt-1">Píš, čo ti napadne, aj k viacerým projektom naraz. Z poznámky sa potom spravia návrhy úloh.</flux:text>
        </div>
        <flux:button icon="plus" variant="primary" wire:click="create">Nová poznámka</flux:button>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <div class="min-w-48 flex-1">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Hľadať v poznámkach…" aria-label="Hľadať v poznámkach" clearable />
        </div>
        @if ($this->pendingNotes > 0 || $pendingOnly)
            <flux:button wire:click="$toggle('pendingOnly')" :variant="$pendingOnly ? 'primary' : 'outline'" icon="list-bullet"
                aria-pressed="{{ $pendingOnly ? 'true' : 'false' }}">
                S návrhmi úloh · {{ $this->pendingNotes }}
            </flux:button>
        @endif
    </div>

    <div class="flex flex-col gap-2">
        @forelse ($this->notes as $note)
            <a href="{{ route('notes.show', $note) }}" wire:navigate wire:key="note-{{ $note->id }}"
                class="flex items-center gap-3 rounded-lg border border-zinc-200 bg-white px-4 py-3 hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-500">
                <div class="min-w-0 flex-1">
                    <div @class(['truncate text-sm font-medium', 'text-zinc-400' => $note->isEmpty()])>{{ $note->isEmpty() ? 'Prázdna poznámka' : $note->title() }}</div>
                    <div class="truncate text-xs text-zinc-500">
                        {{ $note->created_at->translatedFormat('j. n. Y H:i') }}
                        @if ($note->tasks_count) · {{ $note->tasks_count }} {{ $note->tasks_count === 1 ? 'úloha' : ($note->tasks_count < 5 ? 'úlohy' : 'úloh') }} @endif
                    </div>
                </div>
                @if ($note->is_private)
                    <flux:badge size="sm" icon="lock-closed">súkromná</flux:badge>
                @endif
                @if ($n = $note->pending_count)
                    <flux:badge size="sm" color="sky">{{ $n }} {{ $n === 1 ? 'návrh úlohy' : ($n < 5 ? 'návrhy úloh' : 'návrhov úloh') }}</flux:badge>
                @elseif ($note->status === \App\Enums\NoteStatus::Processing)
                    <flux:badge size="sm" color="amber" icon="arrow-path">spracúva sa</flux:badge>
                @elseif ($note->status === \App\Enums\NoteStatus::Failed)
                    <flux:badge size="sm" color="red">chyba</flux:badge>
                @elseif ($note->changedSinceProcessing())
                    <flux:badge size="sm" color="amber">zmenená</flux:badge>
                @endif
            </a>
        @empty
            @if (trim($search) !== '' || $pendingOnly)
                <flux:text>Nič sa nenašlo.</flux:text>
            @else
                <flux:callout icon="pencil-square" heading="Zatiaľ žiadne poznámky">
                    Nová poznámka dostane dátum a čas vytvorenia. Projekt môžeš naznačiť riadkom ako „bikeup:" a všetko pod ním sa priradí k nemu.
                </flux:callout>
            @endif
        @endforelse
    </div>

    {{ $this->notes->links() }}
</div>
