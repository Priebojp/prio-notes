@props([
    'action',               // the Livewire action to call once confirmed
    'text',                 // what is about to happen, in a sentence
    'label' => 'Zmazať',    // the confirming button
    'position' => 'bottom',
    'align' => 'end',
])

{{--
    Asks "really?" right at the button that was pressed, in place of the
    browser's own dialog at the top of the window. The slot is that button.
--}}
<flux:dropdown :$position :$align {{ $attributes }}>
    {{ $slot }}

    <flux:popover class="flex w-64 max-w-[calc(100vw-2rem)] flex-col gap-3" x-data>
        <p class="text-sm text-zinc-700 dark:text-zinc-200">{{ $text }}</p>
        <div class="flex justify-end gap-2">
            <flux:button type="button" size="sm" variant="ghost" x-on:click="$el.closest('[popover]').hidePopover()">Zrušiť</flux:button>
            <flux:button type="button" size="sm" variant="danger" wire:click="{{ $action }}"
                x-on:click="$el.closest('[popover]').hidePopover()">{{ $label }}</flux:button>
        </div>
    </flux:popover>
</flux:dropdown>
