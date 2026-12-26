<div class="mx-auto flex w-full max-w-2xl flex-col gap-6">
    <div>
        <flux:heading size="xl">Nová porada</flux:heading>
        <flux:text class="mt-1">Vlož poznámky alebo prepis, ktoré k porade spravil Google Meet. Pripraví sa z nich zápis s návrhmi úloh.</flux:text>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:textarea wire:model="text" label="Text z Google Meet" rows="14"
            placeholder="Skopíruj sem „Poznámky od Gemini“ alebo celý prepis z dokumentu, ktorý Meet poslal po porade." />

        <flux:input wire:model="title" label="Názov" placeholder="Nechaj prázdne, AI navrhne názov" />

        <div class="grid gap-4 sm:grid-cols-2">
            <flux:select wire:model="projectId" label="Projekt">
                <flux:select.option value="">— bez projektu —</flux:select.option>
                @foreach ($this->projects as $project)
                    <flux:select.option :value="$project->id">{{ $project->company->name }} · {{ $project->name }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:input type="datetime-local" wire:model="heldAt" label="Kedy porada prebehla" />
        </div>

        <div class="flex">
            <flux:spacer />
            <flux:button type="submit" variant="primary" icon="sparkles" wire:loading.attr="disabled" wire:target="save">
                Uložiť a spracovať
            </flux:button>
        </div>
    </form>
</div>
