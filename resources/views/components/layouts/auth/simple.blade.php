<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-linear-to-b dark:from-neutral-950 dark:to-neutral-900">
        <div class="bg-background flex min-h-svh flex-col items-center justify-between gap-6 px-6 pt-6 pb-3 md:px-10 md:pt-10 md:pb-4">
            <div class="flex w-full max-w-sm flex-1 flex-col justify-center gap-4">
                <a href="{{ route('home') }}" class="flex flex-col items-center gap-2 font-medium" wire:navigate>
                    <x-app-logo />
                    <span class="sr-only">{{ config('app.name', 'Teman Terbaik Indonesia') }}</span>
                </a>
                <div class="flex flex-col gap-6">
                    {{ $slot }}
                </div>
            </div>
            <x-app-footer class="w-full" />
        </div>
        @fluxScripts
    </body>
</html>
