<?php

use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    public function with(): array
    {
        return [
            'portals' => config('auth_portals.portals', []),
        ];
    }
}; ?>

<div class="flex flex-col gap-6">
    <x-auth-header
        title="Pilih Portal Login"
        description="Masuk melalui endpoint autentikasi sesuai peran Anda"
    />

    <x-auth-session-status class="text-center" :status="session('status')" />

    <div class="flex flex-col gap-3">
        @foreach ($portals as $portalKey => $portal)
            <a
                href="{{ route('auth.portal.login', ['portal' => $portalKey]) }}"
                wire:navigate
                class="group flex flex-col gap-1 rounded-xl border border-zinc-200 bg-white p-3.5 transition hover:border-zinc-400 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-500 dark:hover:bg-zinc-800/70"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                        {{ $portal['badge'] }}
                    </span>
                    <span class="rounded-md bg-zinc-100 px-2 py-0.5 font-mono text-[11px] text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                        /auth/{{ $portalKey }}
                    </span>
                </div>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    {{ $portal['description'] }}
                </p>
            </a>
        @endforeach
    </div>
</div>
