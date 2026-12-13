<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        <div class="mx-auto flex min-h-screen max-w-5xl flex-col justify-between px-6 py-10">
            <header class="flex items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <x-app-logo />
                </div>

                <nav class="flex items-center gap-3">
                    @auth
                        <a
                            href="{{ route('dashboard') }}"
                            class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-zinc-700 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-zinc-300"
                        >
                            Dashboard
                        </a>
                    @else
                        <a
                            href="{{ route('login') }}"
                            class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-zinc-700 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-zinc-300"
                        >
                            Pilih Portal Login
                        </a>
                    @endauth
                </nav>
            </header>

            <main class="my-12 space-y-8">
                <div class="max-w-2xl space-y-3">
                    <span class="inline-flex items-center rounded-full border border-zinc-200 bg-white px-3 py-1 text-xs font-medium text-zinc-700 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300">
                        Tahap 2 — Sistem Monitoring Kegiatan &amp; Dokumentasi Item Event
                    </span>
                    <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">
                        Monitoring Kegiatan Event &amp; Bukti Lapangan Multi-Lokasi
                    </h1>
                    <p class="text-sm leading-relaxed text-zinc-600 dark:text-zinc-400 sm:text-base">
                        Pilih portal autentikasi sesuai peran Anda untuk mengelola titik lokasi event, absensi harian berfoto &amp; GPS, dokumentasi item kegiatan, berita acara PDF, serta pemantauan progres dan pengunduhan berkas.
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (config('auth_portals.portals', []) as $portalKey => $portal)
                        <a
                            href="{{ route('auth.portal.login', ['portal' => $portalKey]) }}"
                            class="flex flex-col justify-between gap-3 rounded-xl border border-zinc-200 bg-white p-5 shadow-xs transition hover:border-zinc-400 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-zinc-600"
                        >
                            <div class="space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-base font-semibold">{{ $portal['badge'] }}</span>
                                    <span class="rounded bg-zinc-100 px-2 py-0.5 font-mono text-[11px] text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                                        /auth/{{ $portalKey }}
                                    </span>
                                </div>
                                <p class="text-xs leading-relaxed text-zinc-600 dark:text-zinc-400">
                                    {{ $portal['description'] }}
                                </p>
                            </div>
                            <span class="text-xs font-medium text-zinc-900 dark:text-zinc-100">
                                Masuk ke portal &rarr;
                            </span>
                        </a>
                    @endforeach
                </div>
            </main>

            <footer class="border-t border-zinc-200 pt-6 text-xs text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                Sistem Monitoring Kegiatan &amp; Dokumentasi Item Event Multi-Lokasi
            </footer>
        </div>
    </body>
</html>
