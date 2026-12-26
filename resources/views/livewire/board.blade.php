<div class="mx-auto flex w-full max-w-7xl flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <flux:heading size="xl">Priority</flux:heading>
            <flux:text class="mt-1">Poradie meníš ťahaním, do inej priority aj cez ponuku úlohy. P1 a P2 majú obmedzený počet miest.</flux:text>
        </div>
        <flux:button icon="plus" x-on:click="$dispatch('edit-task')">Nová úloha</flux:button>
    </div>

    {{-- On a wide screen two rows: P1 with P2, where the work is, then P3 with the backlog. --}}
    <div class="grid gap-4 lg:grid-cols-2">
        @foreach (\App\Enums\Priority::cases() as $priority)
            @php
                $column = $this->columns[$priority->value];
                $capacity = $priority->capacity();
                $full = $capacity !== null && $column->count() >= $capacity;
                $prominent = $capacity !== null;
            @endphp
            <section class="flex flex-col gap-2 rounded-xl border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700/60 dark:bg-zinc-900/50"
                wire:key="column-{{ $priority->value }}">
                <div class="flex items-center gap-2 ps-1">
                    <flux:badge size="sm" :color="$priority->color()">{{ $priority->label() }}</flux:badge>
                    <span @class(['text-sm tabular-nums', $full ? 'font-medium text-zinc-800 dark:text-zinc-100' : 'text-zinc-500 dark:text-zinc-400'])>
                        {{ $column->count() }}{{ $capacity ? ' / '.$capacity : '' }}{{ $full ? ' · plná' : '' }}
                    </span>
                    <flux:spacer />
                    <flux:button size="xs" variant="ghost" icon="plus" aria-label="Nová úloha do {{ $priority->label() }}"
                        x-on:click="$dispatch('edit-task', { priority: {{ $priority->value }} })" />
                </div>

                <div class="relative flex flex-1 flex-col">
                    @if ($column->isEmpty())
                        <div class="pointer-events-none absolute inset-x-0 top-0 flex h-14 items-center justify-center rounded-lg border border-dashed border-zinc-300 px-3 text-center text-sm text-zinc-400 dark:border-zinc-700 dark:text-zinc-500">
                            Prázdne. Pretiahni sem úlohu alebo pridaj novú.
                        </div>
                    @endif

                    <div class="flex min-h-14 flex-1 flex-col gap-2"
                        wire:sort="sort" wire:sort:group="board" wire:sort:group-id="{{ $priority->value }}">
                        @foreach ($column as $task)
                            <x-task-row :task="$task" :running="$this->runningEntry" :show-priority="false" :prominent="$prominent"
                                wire:key="card-{{ $task->id }}" wire:sort:item="{{ $task->id }}" class="cursor-grab select-none active:cursor-grabbing">
                                <flux:button size="xs" variant="ghost" icon="chevron-up" wire:click="moveUp({{ $task->id }})" aria-label="Vyššie"
                                    class="@md:opacity-0 @md:group-hover:opacity-100 @md:group-focus-within:opacity-100" />
                                <flux:button size="xs" variant="ghost" icon="chevron-down" wire:click="moveDown({{ $task->id }})" aria-label="Nižšie"
                                    class="@md:opacity-0 @md:group-hover:opacity-100 @md:group-focus-within:opacity-100" />
                            </x-task-row>
                        @endforeach
                    </div>
                </div>
            </section>
        @endforeach
    </div>

    @include('livewire.partials.priority-conflict')
</div>
