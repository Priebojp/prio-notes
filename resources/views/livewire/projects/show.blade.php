<div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
    <div class="flex items-end justify-between gap-4">
        <div>
            <flux:text>
                <flux:link :href="route('projects.index')" wire:navigate variant="subtle">{{ $project->company->name }}</flux:link>
            </flux:text>
            <flux:heading size="xl">
                {{ $project->name }}
                @if ($project->archived_at)
                    <flux:badge size="sm">archív</flux:badge>
                @endif
                @if ($project->hasRepo())
                    <flux:badge size="sm" color="violet" icon="sparkles">AI</flux:badge>
                @endif
            </flux:heading>
        </div>
        <div class="flex gap-2">
            <flux:modal.trigger name="project-settings">
                <flux:button variant="ghost" icon="cog-6-tooth" aria-label="Nastavenia projektu" />
            </flux:modal.trigger>
            <flux:button icon="plus" x-on:click="$dispatch('edit-task', { projectId: {{ $project->id }} })">Nová úloha</flux:button>
        </div>
    </div>

    <div class="flex flex-col gap-2">
        @forelse ($this->openTasks as $task)
            <x-task-row :task="$task" :running="$this->runningEntry" wire:key="open-{{ $task->id }}" />
        @empty
            <flux:text>Žiadne otvorené úlohy.</flux:text>
        @endforelse
    </div>

    <div class="flex flex-col gap-2">
        <div class="flex items-center gap-3">
            <flux:heading>Dokumentácia</flux:heading>
            <flux:spacer />
            <flux:button size="sm" variant="ghost" icon="plus" wire:click="createDocument">Nový dokument</flux:button>
        </div>
        @forelse ($this->documents as $doc)
            <x-doc-row :doc="$doc" wire:key="doc-{{ $doc->id }}" />
        @empty
            <flux:text class="text-sm">Zatiaľ nič. Hodí sa na servery, postupy nasadenia, príkazy a pravidlá pre AI k tomuto projektu.</flux:text>
        @endforelse
    </div>

    @if ($this->doneTasks->isNotEmpty())
        <div class="flex flex-col gap-2">
            <flux:heading>Hotové</flux:heading>
            @foreach ($this->doneTasks as $task)
                <x-task-row :task="$task" :running="$this->runningEntry" :show-priority="false" wire:key="done-{{ $task->id }}" />
            @endforeach
        </div>
    @endif

    <flux:modal name="project-settings" class="md:w-96">
        <form wire:submit="rename" class="space-y-5">
            <flux:heading size="lg">Projekt</flux:heading>
            <flux:input wire:model="name" label="Názov" required />
            <flux:input wire:model="repoPath" label="Priečinok repozitára na tvojom PC" placeholder="/home/peter/PhpstormProjects/bikeUp"
                description:trailing="Tu runner púšťa Claude Code na úlohy pre AI. Bez neho sa úlohy tohto projektu nespustia." />
            <div class="flex gap-2">
                <flux:button type="button" variant="ghost" wire:click="toggleArchive">
                    {{ $project->archived_at ? 'Obnoviť z archívu' : 'Archivovať' }}
                </flux:button>
                <flux:spacer />
                <flux:button type="submit" variant="primary">Uložiť</flux:button>
            </div>
        </form>
    </flux:modal>

    @include('livewire.partials.priority-conflict')
</div>
