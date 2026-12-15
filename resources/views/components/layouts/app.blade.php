<x-layouts.app.sidebar>
    <flux:main class="flex min-h-[calc(100dvh-3.5rem)] flex-col justify-between pb-3 lg:pb-4">
        <div>
            {{ $slot }}
        </div>
        <x-app-footer class="mt-8" />
    </flux:main>
</x-layouts.app.sidebar>
