@props([
    'locations',
    'title' => 'Progres Kesiapan per Titik Lokasi',
    'subtitle' => 'Ringkasan status kesiapan dan penanggung jawab tiap titik lokasi.',
])

<div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <flux:heading size="lg">{{ $title }}</flux:heading>
            <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $subtitle }}</p>
        </div>
        <flux:button size="sm" variant="filled" icon="arrow-top-right-on-square" :href="route('monitoring.index')" wire:navigate>
            Buka Monitoring
        </flux:button>
    </div>

    @if ($locations->isEmpty())
        <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
            Belum ada titik lokasi terdaftar pada filter saat ini.
        </div>
    @else
        <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 text-left text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:bg-zinc-800/70 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-2.5">Titik Lokasi</th>
                        <th class="px-4 py-2.5">Pengawas &amp; Koordinator</th>
                        <th class="w-56 px-4 py-2.5">Progres Kesiapan</th>
                        <th class="px-4 py-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 bg-white dark:divide-zinc-800 dark:bg-zinc-900">
                    @foreach ($locations as $loc)
                        <tr class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                            <td class="px-4 py-3 align-middle">
                                <div class="font-mono text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $loc['event_code'] }} &bull; {{ $loc['location_code'] }}
                                </div>
                                <div class="font-medium text-zinc-900 dark:text-zinc-100">
                                    {{ $loc['location_name'] }}
                                </div>
                            </td>
                            <td class="px-4 py-3 align-middle text-xs text-zinc-600 dark:text-zinc-300">
                                <div>
                                    <span class="text-zinc-400 dark:text-zinc-500">Pengawas:</span>
                                    <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $loc['supervisors'] ?: '-' }}</span>
                                </div>
                                <div class="mt-0.5">
                                    <span class="text-zinc-400 dark:text-zinc-500">Koordinator:</span>
                                    <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $loc['coordinators'] ?: '-' }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 align-middle">
                                <x-location-progress-bar :progress="$loc['progress']" :simple="true" />
                            </td>
                            <td class="px-4 py-3 text-right align-middle whitespace-nowrap">
                                <div class="inline-flex items-center gap-3 text-xs font-medium">
                                    <a
                                        href="{{ route('activities.index', ['location' => $loc['id']]) }}"
                                        class="text-blue-600 hover:underline dark:text-blue-400"
                                        wire:navigate
                                    >
                                        Kegiatan
                                    </a>
                                    <a
                                        href="{{ route('monitoring.index', ['event' => $loc['event_id'], 'location' => $loc['id']]) }}"
                                        class="text-zinc-600 hover:underline dark:text-zinc-300"
                                        wire:navigate
                                    >
                                        Monitoring &rarr;
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
