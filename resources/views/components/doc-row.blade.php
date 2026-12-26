@props(['doc'])

<a href="{{ route('docs.show', $doc) }}" wire:navigate
    {{ $attributes->class('flex items-center gap-3 rounded-lg border border-zinc-200 bg-white px-4 py-3 hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-500') }}>
    <flux:icon name="document-text" variant="mini" class="shrink-0 text-zinc-400" />
    <div class="min-w-0 flex-1">
        <div class="truncate text-sm font-medium">{{ $doc->title }}</div>
        <div class="truncate text-xs text-zinc-500">upravené {{ $doc->updated_at->translatedFormat('j. n. Y') }}</div>
    </div>
    @if ($doc->for_ai)
        <flux:badge size="sm" color="violet" icon="sparkles">pre AI</flux:badge>
    @endif
</a>
