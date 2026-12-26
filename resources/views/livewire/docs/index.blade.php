<div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
    <div class="flex items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">Dokumentácia</flux:heading>
            <flux:text class="mt-1">Trvalé stránky k projektom: servery, postupy, príkazy, pravidlá pre AI. Heslá a kľúče sem nepatria.</flux:text>
        </div>
        <flux:button icon="plus" variant="primary" wire:click="create" class="shrink-0">Nový dokument</flux:button>
    </div>

    <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Hľadať v názvoch a texte…" aria-label="Hľadať v dokumentácii" clearable />

    @forelse ($this->groups as $heading => $documents)
        <section class="flex flex-col gap-2" wire:key="group-{{ md5($heading) }}">
            <flux:heading>{{ $heading === '' ? 'Všeobecné' : $heading }}</flux:heading>
            @foreach ($documents as $doc)
                <x-doc-row :doc="$doc" wire:key="doc-{{ $doc->id }}" />
            @endforeach
        </section>
    @empty
        @if (trim($search) !== '')
            <flux:text>Nič sa nenašlo.</flux:text>
        @else
            <flux:callout icon="book-open" heading="Zatiaľ žiadna dokumentácia">
                Dokument patrí k projektu alebo je všeobecný. Príkazy v bloku kódu dostanú tlačidlo na skopírovanie a dokument označený pre AI dostane Claude Code ku každej úlohe projektu.
            </flux:callout>
        @endif
    @endforelse
</div>
