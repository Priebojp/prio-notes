<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.item icon="bolt" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                    Teraz
                </flux:sidebar.item>
                <flux:sidebar.item icon="queue-list" :href="route('board')" :current="request()->routeIs('board')" wire:navigate>
                    Priority
                </flux:sidebar.item>
                <flux:sidebar.item icon="pencil-square" :href="route('notes.index')" :current="request()->routeIs('notes.*')" wire:navigate>
                    Poznámky
                </flux:sidebar.item>
                <flux:sidebar.item icon="book-open" :href="route('docs.index')" :current="request()->routeIs('docs.*')" wire:navigate>
                    Dokumentácia
                </flux:sidebar.item>
                <flux:sidebar.item icon="sparkles" :href="route('runs.index')" :current="request()->routeIs('runs.*')" wire:navigate
                    :badge="app(\App\Runs\RunQueue::class)->attentionCount(auth()->user()) ?: null" badge:color="sky">
                    AI úlohy
                </flux:sidebar.item>
                <flux:sidebar.item icon="chat-bubble-left-right" :href="route('meetings.index')" :current="request()->routeIs('meetings.*')" wire:navigate>
                    Porady
                </flux:sidebar.item>
                <flux:sidebar.item icon="clock" :href="route('time')" :current="request()->routeIs('time')" wire:navigate>
                    Čas
                </flux:sidebar.item>
                <flux:sidebar.item icon="building-office" :href="route('projects.index')" :current="request()->routeIs('projects.index')" wire:navigate>
                    Firmy a projekty
                </flux:sidebar.item>
            </flux:sidebar.nav>

            @foreach (auth()->user()->projects()->active()->with('company')->get()->groupBy('company.name')->sortKeys() as $companyName => $projects)
                <flux:sidebar.nav>
                    <flux:sidebar.group :heading="$companyName" class="grid">
                        @foreach ($projects->sortBy('name') as $project)
                            <flux:sidebar.item icon="folder" :href="route('projects.show', $project)"
                                :current="request()->is('projects/'.$project->id)" wire:navigate>
                                {{ $project->name }}
                            </flux:sidebar.item>
                        @endforeach
                    </flux:sidebar.group>
                </flux:sidebar.nav>
            @endforeach

            <flux:spacer />

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        <livewire:task-editor />
        <livewire:running-timer />

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
