<div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
    @if ($editing)
        <form wire:submit="save" class="flex flex-col gap-5">
            <div>
                <flux:text>
                    <flux:link :href="route('docs.index')" wire:navigate variant="subtle">Dokumentácia</flux:link>
                </flux:text>
                <flux:heading size="xl">{{ $document->isUntouched() ? 'Nový dokument' : 'Upraviť dokument' }}</flux:heading>
            </div>

            <flux:input wire:model="title" label="Názov" placeholder="Servery, Nasadenie, Pravidlá pre AI…" required autofocus />

            <flux:select wire:model="projectId" label="Projekt">
                <flux:select.option value="">— všeobecné, bez projektu —</flux:select.option>
                @foreach ($this->projects as $project)
                    <flux:select.option :value="$project->id">{{ $project->company->name }} · {{ $project->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:textarea wire:model="body" label="Text" rows="auto" class="min-h-96 font-mono text-sm"
                description:trailing="Markdown. Príkazy daj do bloku medzi ``` a pri čítaní dostanú tlačidlo na skopírovanie. Heslá a kľúče sem nepíš." />

            <flux:switch wire:model="forAi" label="Pribaliť k zadaniam pre AI"
                description="Claude Code dostane tento dokument s každou úlohou projektu. Dokument bez projektu dostane s každou úlohou, hodí sa na tvoje pravidlá pre AI." />

            <div class="flex gap-2">
                @unless ($document->isUntouched())
                    <x-confirm action="delete" text="Naozaj zmazať tento dokument?" position="top" align="start">
                        <flux:button type="button" variant="ghost" icon="trash" class="text-red-600! dark:text-red-400!">Zmazať</flux:button>
                    </x-confirm>
                @endunless
                <flux:spacer />
                <flux:button type="button" variant="ghost" wire:click="cancel">Zrušiť</flux:button>
                <flux:button type="submit" variant="primary">Uložiť</flux:button>
            </div>
        </form>
    @else
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0 sm:flex-1">
                <flux:text>
                    <flux:link :href="route('docs.index')" wire:navigate variant="subtle">Dokumentácia</flux:link>
                    @if ($document->project)
                        · <flux:link :href="route('projects.show', $document->project)" wire:navigate variant="subtle">{{ $document->project->company->name }} · {{ $document->project->name }}</flux:link>
                    @endif
                </flux:text>
                <flux:heading size="xl" class="break-words">{{ $document->title }}</flux:heading>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-xs text-zinc-500">
                    @if ($document->for_ai)
                        <flux:badge size="sm" color="violet" icon="sparkles">pre AI</flux:badge>
                    @endif
                    <span>upravené {{ $document->updated_at->translatedFormat('j. n. Y H:i') }}</span>
                </div>
            </div>
            <flux:button size="sm" icon="pencil-square" wire:click="edit" class="shrink-0">Upraviť</flux:button>
        </div>

        @if (filled($document->body))
            {{-- The copy buttons are added in the browser, so Livewire must leave this block alone until the text changes. --}}
            <div wire:ignore wire:key="body-{{ $document->updated_at->timestamp }}"
                x-data
                x-init="$el.querySelectorAll('pre').forEach((pre) => {
                    const box = document.createElement('div');
                    box.className = 'relative';
                    pre.before(box);
                    box.appendChild(pre);
                    pre.style.paddingTop = '2.25rem';

                    const button = document.createElement('button');
                    button.type = 'button';
                    button.textContent = 'Kopírovať';
                    button.className = 'absolute end-2 top-2 cursor-pointer rounded-md border border-zinc-300 bg-white px-2 py-0.5 text-xs text-zinc-600 hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700';
                    button.addEventListener('click', async () => {
                        await navigator.clipboard.writeText((pre.querySelector('code') ?? pre).innerText.replace(/\n$/, ''));
                        button.textContent = 'Skopírované';
                        setTimeout(() => button.textContent = 'Kopírovať', 1500);
                    });
                    box.appendChild(button);
                })">
                <x-markdown :text="$document->body" class="[&_h1]:mt-6 [&_h2]:mt-6 [&_h2]:text-base [&_h3]:mt-4 [&_pre]:border [&_pre]:border-zinc-200 dark:[&_pre]:border-zinc-700 dark:[&_pre]:bg-zinc-900 [&_table]:w-full [&_td]:border-t [&_td]:border-zinc-200 [&_td]:py-1 [&_td]:pe-4 dark:[&_td]:border-zinc-700 [&_th]:pe-4 [&_th]:text-start" />
            </div>
        @else
            <flux:text>Dokument je prázdny.</flux:text>
        @endif
    @endif
</div>
