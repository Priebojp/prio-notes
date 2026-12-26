@props(['run'])

{{-- What Claude Code reported for one run. --}}
<div {{ $attributes->class('space-y-4') }}>
    @if ($run->instruction)
        <div>
            <flux:heading size="sm" class="mb-1 text-zinc-500">Tvoj pokyn k tomuto behu</flux:heading>
            <flux:text class="whitespace-pre-line text-sm">{{ $run->instruction }}</flux:text>
        </div>
    @endif

    @if ($run->question)
        <flux:callout icon="question-mark-circle" color="sky" heading="Claude sa pýta">
            <flux:callout.text><x-markdown :text="$run->question" /></flux:callout.text>
        </flux:callout>
    @endif

    @if ($run->error)
        <flux:callout icon="exclamation-triangle" color="red" heading="Chyba">
            <flux:callout.text class="whitespace-pre-line">{{ $run->error }}</flux:callout.text>
        </flux:callout>
    @endif

    @foreach (['Čo sa spravilo' => $run->summary, 'Zmeny' => $run->changes, 'Overenie' => $run->verification, 'Čo treba od teba' => $run->next_steps] as $heading => $text)
        @if (filled($text))
            <div>
                <flux:heading size="sm" class="mb-1 text-zinc-500">{{ $heading }}</flux:heading>
                <x-markdown :text="$text" />
            </div>
        @endif
    @endforeach

    @if ($run->deploy_ready !== null || filled($run->deploy_notes))
        <div>
            <flux:heading size="sm" class="mb-1 flex items-center gap-2 text-zinc-500">
                Nasadenie
                @if ($run->deploy_ready === true)
                    <flux:badge size="sm" color="green">pripravené</flux:badge>
                @elseif ($run->deploy_ready === false)
                    <flux:badge size="sm" color="amber">ešte nie</flux:badge>
                @endif
            </flux:heading>
            @if (filled($run->deploy_notes))
                <x-markdown :text="$run->deploy_notes" />
            @endif
        </div>
    @endif

    @if ($run->branch || ! empty($run->commits))
        <div class="space-y-1 text-sm">
            @if ($run->branch)
                <div class="flex flex-wrap items-center gap-2">
                    <flux:icon name="code-bracket" variant="micro" class="text-zinc-400" />
                    <code class="rounded bg-zinc-100 px-1.5 py-0.5 text-xs dark:bg-zinc-800">{{ $run->branch }}</code>
                    @if ($run->base_branch)
                        <span class="text-xs text-zinc-500">z vetvy {{ $run->base_branch }}</span>
                    @endif
                </div>
            @endif
            @foreach ($run->commits ?? [] as $commit)
                <div class="truncate font-mono text-xs text-zinc-500">{{ $commit }}</div>
            @endforeach
        </div>
    @endif
</div>
