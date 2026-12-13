@props([
    'activities',
    'emptyLocations' => null,
])

@php
    $emptyLocations = $emptyLocations ?? collect();
@endphp

<div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <flux:heading size="lg">Prioritas Pengawasan &amp; Tindak Lanjut</flux:heading>
            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                Kegiatan berstatus Revisi, Menunggu Pemeriksaan, atau belum memiliki Berita Acara PDF.
            </p>
        </div>
        <flux:badge size="sm" color="amber">{{ $activities->count() }} Item Perlu Perhatian</flux:badge>
    </div>

    @if ($activities->isEmpty() && $emptyLocations->isEmpty())
        <div class="rounded-lg border border-dashed border-emerald-300 bg-emerald-50/40 p-4 text-center text-xs text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/20 dark:text-emerald-300">
            Seluruh kegiatan pada filter saat ini sudah lengkap dan disetujui (ACC).
        </div>
    @elseif ($activities->isEmpty())
        <div class="rounded-lg border border-dashed border-amber-300 bg-amber-50/40 p-4 text-center text-xs text-amber-800 dark:border-amber-800 dark:bg-amber-950/20 dark:text-amber-300">
            Terdapat {{ $emptyLocations->count() }} titik lokasi yang belum memiliki kegiatan tercatat.
        </div>
    @else
        <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
            <table class="min-w-full divide-y divide-zinc-200 text-xs dark:divide-zinc-700">
                <thead class="bg-zinc-50 text-left font-semibold uppercase tracking-wide text-zinc-500 dark:bg-zinc-800/70 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-2.5">Kegiatan &amp; Lokasi</th>
                        <th class="px-4 py-2.5">Pengawas &amp; Koordinator</th>
                        <th class="px-4 py-2.5">Status &amp; Kelengkapan</th>
                        <th class="px-4 py-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 bg-white dark:divide-zinc-800 dark:bg-zinc-900">
                    @foreach ($activities as $row)
                        @php $act = $row['activity']; @endphp
                        <tr class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                            <td class="px-4 py-3 align-top">
                                <div class="font-mono text-[11px] text-zinc-500 dark:text-zinc-400">
                                    {{ $act->eventLocation?->location_code }} &bull; {{ $act->activity_date?->format('d M Y') ?? '-' }}
                                </div>
                                <div class="mt-0.5 text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                                    {{ $act->title }}
                                </div>
                            </td>
                            <td class="px-4 py-3 align-top text-zinc-600 dark:text-zinc-300">
                                <div>
                                    <span class="text-zinc-400 dark:text-zinc-500">Pengawas:</span>
                                    <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $row['supervisors'] ?? '-' }}</span>
                                </div>
                                <div class="mt-0.5">
                                    <span class="text-zinc-400 dark:text-zinc-500">Koordinator:</span>
                                    <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $row['coordinators'] ?? '-' }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 align-top">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <flux:badge size="sm" :color="$act->status->badgeColor()">{{ $act->status->label() }}</flux:badge>
                                    @if ($row['summary']['has_pdf'])
                                        <flux:badge size="sm" color="green">PDF Ada</flux:badge>
                                    @else
                                        <flux:badge size="sm" color="red">PDF Belum Ada</flux:badge>
                                    @endif
                                </div>
                                <div class="mt-1 text-[11px] text-zinc-500 dark:text-zinc-400">
                                    Item: <strong class="text-zinc-700 dark:text-zinc-200">{{ $row['summary']['completed_items'] }}/{{ $row['summary']['total_items'] }}</strong>
                                    @if ($act->status === \App\Enums\ActivityStatus::NeedsRevision && $act->review_notes)
                                        &bull; Catatan Revisi: {{ $act->review_notes }}
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right align-middle whitespace-nowrap">
                                <flux:button size="xs" variant="filled" icon="arrow-top-right-on-square" :href="route('activities.show', $act)" wire:navigate>
                                    Detail Kegiatan
                                </flux:button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
