@props([
    'locations',
    'title' => 'Ringkasan Kesiapan Titik Lokasi',
    'subtitle' => 'Status umum per lokasi. Buka Monitoring & Unduhan untuk rincian berkas, foto absensi, dan pengunduhan.',
])

@php
    $statusColors = [
        'ready' => 'green',
        'in_progress' => 'blue',
        'empty' => 'zinc',
    ];
@endphp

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
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-xs dark:divide-zinc-700">
                <thead>
                    <tr class="text-left text-zinc-500 dark:text-zinc-400">
                        <th class="py-2 pr-3 font-medium">Titik Lokasi</th>
                        <th class="py-2 pr-3 font-medium">Status</th>
                        <th class="py-2 pr-3 font-medium">Kegiatan (ACC / PDF)</th>
                        <th class="py-2 pr-3 font-medium">Absensi</th>
                        <th class="py-2 text-right font-medium">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($locations as $loc)
                        <tr>
                            <td class="py-2.5 pr-3">
                                <div class="font-semibold text-zinc-900 dark:text-zinc-100">
                                    {{ $loc['location_code'] }} — {{ $loc['location_name'] }}
                                </div>
                                <div class="text-[11px] text-zinc-500 dark:text-zinc-400">
                                    {{ $loc['event_code'] }} &bull; {{ $loc['event_name'] }}
                                </div>
                            </td>
                            <td class="whitespace-nowrap py-2.5 pr-3">
                                <flux:badge size="sm" :color="$statusColors[$loc['readiness_status']] ?? 'zinc'">
                                    {{ $loc['readiness_label'] }}
                                </flux:badge>
                            </td>
                            <td class="whitespace-nowrap py-2.5 pr-3 text-zinc-700 dark:text-zinc-300">
                                {{ $loc['approved_activities'] }}/{{ $loc['activities_total'] }} ACC
                                <span class="text-zinc-400">&bull;</span>
                                {{ $loc['pdf_count'] }} PDF
                            </td>
                            <td class="whitespace-nowrap py-2.5 pr-3 text-zinc-700 dark:text-zinc-300">
                                {{ $loc['attendances_total'] }} entri
                            </td>
                            <td class="whitespace-nowrap py-2.5 text-right">
                                <flux:button
                                    size="xs"
                                    variant="filled"
                                    :href="route('monitoring.index', ['event' => $loc['event_id'], 'location' => $loc['id']])"
                                    wire:navigate
                                >
                                    Detail &amp; Unduh
                                </flux:button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
