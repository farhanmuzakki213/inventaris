<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky stashable class="border-r border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />

            <a href="{{ route('dashboard') }}" class="flex w-full items-center justify-center py-2" wire:navigate>
                <img
                    src="{{ asset('logo/logo-milenia.png') }}"
                    alt="Logo Milenia Sarana Solusi"
                    class="h-25 w-auto object-contain"
                />
            </a>

            <flux:navlist variant="outline">
                <flux:navlist.group heading="Menu Utama" class="grid">
                    <flux:navlist.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        Dashboard
                    </flux:navlist.item>

                    @can('events.manage')
                        <flux:navlist.item
                            icon="calendar-days"
                            :href="Route::has('admin.events.index') ? route('admin.events.index') : route('dashboard')"
                            :current="request()->routeIs('admin.events.*')"
                            wire:navigate
                        >
                            Manajemen Event
                        </flux:navlist.item>
                    @endcan

                    @can('users.manage')
                        <flux:navlist.item
                            icon="users"
                            :href="Route::has('admin.users.index') ? route('admin.users.index') : route('dashboard')"
                            :current="request()->routeIs('admin.users.*')"
                            wire:navigate
                        >
                            Pengguna &amp; Role
                        </flux:navlist.item>
                    @endcan

                    @can('field-members.manage')
                        <flux:navlist.item
                            icon="user-group"
                            :href="Route::has('field-members.index') ? route('field-members.index') : route('dashboard')"
                            :current="request()->routeIs('field-members.*')"
                            wire:navigate
                        >
                            Anggota Lapangan
                        </flux:navlist.item>
                    @endcan

                    @can('attendances.view')
                        <flux:navlist.item
                            icon="camera"
                            :href="Route::has('attendances.index') ? route('attendances.index') : route('dashboard')"
                            :current="request()->routeIs('attendances.*')"
                            wire:navigate
                        >
                            Absensi Harian
                        </flux:navlist.item>
                    @endcan

                    @can('activities.view')
                        <flux:navlist.item
                            icon="clipboard-document-check"
                            :href="Route::has('activities.index') ? route('activities.index') : route('dashboard')"
                            :current="request()->routeIs('activities.*')"
                            wire:navigate
                        >
                            Kegiatan &amp; Dokumentasi
                        </flux:navlist.item>
                    @endcan

                    @can('activities.review')
                        <flux:navlist.item
                            icon="document-check"
                            :href="Route::has('reviews.index') ? route('reviews.index') : route('dashboard')"
                            :current="request()->routeIs('reviews.*')"
                            wire:navigate
                        >
                            Pemeriksaan Pengawas
                        </flux:navlist.item>
                    @endcan

                    @can('monitoring.view')
                        <flux:navlist.item
                            icon="chart-bar"
                            :href="Route::has('monitoring.index') ? route('monitoring.index') : route('dashboard')"
                            :current="request()->routeIs('monitoring.*')"
                            wire:navigate
                        >
                            Monitoring &amp; Unduhan
                        </flux:navlist.item>
                    @endcan
                </flux:navlist.group>
            </flux:navlist>

            <flux:spacer />

            <!-- Desktop User Menu -->
            <flux:dropdown position="bottom" align="start">
                <flux:profile
                    :name="auth()->user()->name"
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevrons-up-down"
                />

                <flux:menu class="w-[220px]">
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                                <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                                    <span
                                        class="flex h-full w-full items-center justify-center rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white"
                                    >
                                        {{ auth()->user()->initials() }}
                                    </span>
                                </span>

                                <div class="grid flex-1 text-left text-sm leading-tight">
                                    <span class="truncate font-semibold">{{ auth()->user()->name }}</span>
                                    <span class="truncate text-xs">{{ auth()->user()->email }}</span>
                                    <span class="truncate text-[11px] text-zinc-500 dark:text-zinc-400">
                                        {{ auth()->user()->roles->pluck('name')->join(', ') ?: 'tanpa-role' }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item href="/settings/profile" icon="cog" wire:navigate>Settings</flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                            {{ __('Log Out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:sidebar>

        <!-- Global Header -->
        <flux:header class="border-b border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <div class="ml-2 flex items-center gap-3 lg:ml-0">
                <img
                    src="{{ asset('logo/logo BKN.png') }}"
                    class="h-9 w-auto object-contain sm:h-10"
                />
                <img
                    src="{{ asset('logo/Logo TTI.png') }}"
                    alt="Logo Partner TTI"
                    class="h-9 w-auto object-contain sm:h-10"
                />
            </div>

            <flux:spacer />

            <flux:dropdown position="top" align="end" class="lg:hidden">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                                <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                                    <span
                                        class="flex h-full w-full items-center justify-center rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white"
                                    >
                                        {{ auth()->user()->initials() }}
                                    </span>
                                </span>

                                <div class="grid flex-1 text-left text-sm leading-tight">
                                    <span class="truncate font-semibold">{{ auth()->user()->name }}</span>
                                    <span class="truncate text-xs">{{ auth()->user()->email }}</span>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item href="/settings/profile" icon="cog" wire:navigate>Settings</flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                            {{ __('Log Out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @fluxScripts
    </body>
</html>
