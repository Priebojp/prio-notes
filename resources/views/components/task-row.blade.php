@props(['task', 'showPriority' => true, 'running' => null, 'prominent' => false])

@php
    $due = $task->due_date;
    $dueColor = match (true) {
        $due === null => null,
        $due->lt(today()) => 'red',
        $due->isToday() => 'orange',
        $due->lte(today()->addDays(config('prio.due_soon_days'))) => 'amber',
        default => 'zinc',
    };
    $isRunning = $running?->task_id === $task->id;
    $tracked = (int) ($task->tracked_seconds ?? 0);
    $run = $task->isForAi() ? $task->latestRun : null;
    [$aiLabel, $aiColor] = match (true) {
        ! $task->isForAi() => [null, null],
        $run === null => ['', 'violet'],
        $run->status === \App\Enums\RunStatus::Queued => ['vo fronte', 'violet'],
        $run->status === \App\Enums\RunStatus::Running => ['beží', 'amber'],
        $run->status === \App\Enums\RunStatus::NeedsInput => ['otázka', 'sky'],
        $run->status === \App\Enums\RunStatus::Failed => ['chyba', 'red'],
        $run->reviewed_at === null => ['na kontrolu', 'green'],
        default => ['hotovo', 'zinc'],
    };
    $project = $task->project ? $task->project->company->name.' · '.$task->project->name : null;
@endphp

{{--
    One task. In a wide row everything sits on one line; in a narrow one (a phone,
    a narrow column) the title gets the whole first line and the rest moves under it.
    The page it is used on needs the InteractsWithTasks trait.
--}}
<div {{ $attributes->class([
    'group @container rounded-lg border bg-white dark:bg-zinc-900',
    'border-zinc-200 dark:border-zinc-700' => ! $isRunning,
    'border-emerald-500 dark:border-emerald-500' => $isRunning,
]) }}>
    <div @class(['flex flex-wrap items-center gap-x-3 gap-y-1 px-3', $prominent ? 'py-2.5' : 'py-2'])>
        @if ($task->isDone())
            <flux:checkbox checked wire:click="reopen({{ $task->id }})" aria-label="Znovu otvoriť" />
        @else
            <flux:checkbox wire:click="complete({{ $task->id }})" aria-label="Hotovo" />
        @endif

        <button type="button" class="min-w-0 flex-1 cursor-pointer text-start"
            x-on:click="$dispatch('edit-task', { id: {{ $task->id }} })">
            <div @class([
                'font-medium break-words',
                $prominent ? 'text-[0.9375rem] leading-snug line-clamp-2' : 'text-sm line-clamp-2 @md:line-clamp-1',
                'text-zinc-400 line-through' => $task->isDone(),
            ])>{{ $task->title }}</div>
            @if ($project)
                <div class="hidden truncate text-xs text-zinc-500 @md:block dark:text-zinc-400">{{ $project }}</div>
            @endif
        </button>

        <div class="flex min-w-0 basis-full items-center gap-1.5 ps-[1.875rem] @md:shrink-0 @md:basis-auto @md:ps-0">
            {{-- Only in a narrow row: the project, which also pushes the rest to the right. --}}
            <span class="min-w-0 flex-1 truncate text-xs text-zinc-500 @md:hidden dark:text-zinc-400">{{ $project }}</span>

            @if ($tracked > 0 && ! $isRunning)
                <span class="text-xs tabular-nums text-zinc-500 dark:text-zinc-400" title="Odpracovaný čas">{{ \App\Support\Duration::human($tracked) }}</span>
            @endif
            @if ($aiLabel !== null)
                <a href="{{ route('tasks.show', $task) }}" wire:navigate class="flex" title="Úloha pre AI{{ $aiLabel ? ': '.$aiLabel : '' }}">
                    <flux:badge size="sm" :color="$aiColor" icon="sparkles">AI{{ $aiLabel ? ' · '.$aiLabel : '' }}</flux:badge>
                </a>
            @endif
            @if ($due)
                <flux:badge size="sm" :color="$dueColor" icon="calendar">
                    {{ $due->isToday() ? 'dnes' : ($due->isTomorrow() ? 'zajtra' : $due->translatedFormat('j. n.')) }}
                </flux:badge>
            @endif
            @if ($showPriority)
                <flux:badge size="sm" :color="$task->priority->color()">{{ $task->priority->label() }}</flux:badge>
            @endif

            <div class="flex items-center" wire:sort:ignore>
                @unless ($task->isDone())
                    @if ($isRunning)
                        <x-elapsed :since="$running->started_at" :offset="$tracked" class="me-1.5 text-xs font-medium text-emerald-600 dark:text-emerald-400" />
                        <flux:button size="xs" variant="primary" color="emerald" icon="stop" wire:click="stopTimer" aria-label="Zastaviť čas" />
                    @else
                        <flux:button size="xs" variant="ghost" icon="play" wire:click="startTimer({{ $task->id }})" aria-label="Spustiť čas"
                            class="@md:opacity-50 @md:group-hover:opacity-100 @md:group-focus-within:opacity-100" />
                    @endif
                @endunless

                {{ $slot }}

                <flux:dropdown position="bottom" align="end">
                    <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal" aria-label="Ďalšie akcie"
                        class="@md:opacity-50 @md:group-hover:opacity-100 @md:group-focus-within:opacity-100" />

                    <flux:menu>
                        <flux:menu.item icon="pencil-square" x-on:click="$dispatch('edit-task', { id: {{ $task->id }} })">Upraviť</flux:menu.item>
                        @if ($task->isForAi())
                            <flux:menu.item icon="sparkles" :href="route('tasks.show', $task)" wire:navigate>Priebeh u AI</flux:menu.item>
                        @endif

                        @unless ($task->isDone())
                            <flux:menu.separator />
                            <flux:menu.group heading="Presunúť do">
                                @foreach (\App\Enums\Priority::cases() as $target)
                                    @continue($target === $task->priority)
                                    <flux:menu.item wire:click="moveTo({{ $task->id }}, {{ $target->value }})">
                                        {{ $target->label() }}
                                    </flux:menu.item>
                                @endforeach
                            </flux:menu.group>
                        @endunless

                        <flux:menu.separator />
                        <flux:menu.submenu heading="Zmazať" icon="trash">
                            <flux:menu.item variant="danger" icon="trash" wire:click="deleteTask({{ $task->id }})">Áno, zmazať úlohu</flux:menu.item>
                        </flux:menu.submenu>
                    </flux:menu>
                </flux:dropdown>
            </div>
        </div>
    </div>
</div>
