<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">Runner</flux:heading>

    <x-settings.layout heading="Runner (Claude Code)" subheading="Skript na tvojom počítači, ktorý si berie úlohy označené „AI“, púšťa na ne Claude Code v priečinku projektu a zapisuje sem výsledok.">
        <div class="my-6 w-full space-y-8">
            <div class="space-y-2">
                <flux:heading>Stav</flux:heading>
                @if ($runner = $this->runner)
                    <flux:text>
                        {{ $runner['name'] ?: 'Runner' }} sa naposledy ozval {{ $runner['at']->diffForHumans() }}
                        ({{ $runner['at']->translatedFormat('j. n. Y H:i') }}).
                    </flux:text>
                @else
                    <flux:text>Runner sa ešte nepripojil.</flux:text>
                @endif
            </div>

            <div class="space-y-3">
                <flux:heading>Ako ho spustiť</flux:heading>
                <flux:text>Na počítači s Claude Code, v priečinku tohto projektu:</flux:text>
                <pre class="overflow-x-auto rounded-lg bg-zinc-100 p-3 text-xs dark:bg-zinc-900">php runner/prio-runner.php setup   # raz: adresa appky a token
php runner/prio-runner.php         # beží a čaká na úlohy</pre>
                <flux:text class="text-sm">Každému projektu, kde má AI pracovať, nastav priečinok repozitára (Projekt → nastavenia).</flux:text>
            </div>

            <form wire:submit="createToken" class="space-y-3">
                <flux:heading>Nový token</flux:heading>
                <div class="flex items-end gap-2">
                    <div class="flex-1">
                        <flux:input wire:model="name" label="Názov" placeholder="napr. slimbook" />
                    </div>
                    <flux:button type="submit" variant="primary" icon="key">Vytvoriť</flux:button>
                </div>

                @if ($plainToken)
                    <flux:callout icon="key" color="green" heading="Token skopíruj teraz, znova sa už nezobrazí">
                        <flux:callout.text>
                            <flux:input :value="$plainToken" readonly copyable class="font-mono" aria-label="Token" />
                        </flux:callout.text>
                    </flux:callout>
                @endif
            </form>

            <div class="space-y-2">
                <flux:heading>Platné tokeny</flux:heading>
                @forelse ($this->tokens as $token)
                    <div class="flex items-center gap-3 text-sm" wire:key="token-{{ $token->id }}">
                        <span class="min-w-0 flex-1 truncate font-medium">{{ $token->name }}</span>
                        <span class="shrink-0 text-xs text-zinc-500">
                            {{ $token->last_used_at ? 'použitý '.$token->last_used_at->diffForHumans() : 'nepoužitý' }}
                        </span>
                        <x-confirm action="revoke({{ $token->id }})" label="Odobrať token" position="top"
                            text="Odobrať token „{{ $token->name }}“? Zariadenie, ktoré ho používa, sa odpojí.">
                            <flux:button size="xs" variant="ghost">Odobrať</flux:button>
                        </x-confirm>
                    </div>
                @empty
                    <flux:text>Žiadne tokeny.</flux:text>
                @endforelse
            </div>
        </div>
    </x-settings.layout>
</section>
