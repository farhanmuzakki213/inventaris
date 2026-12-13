<?php

use App\Enums\ActivityStatus;
use App\Services\DashboardService;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component {
    public string $eventFilter = '';

    public function with(DashboardService $dashboardService): array
    {
        $user = Auth::user();
        $eventId = $this->eventFilter !== '' ? (int) $this->eventFilter : null;

        $data = $dashboardService->buildForUser($user, $eventId);

        if (isset($data['mapMarkers']) && $data['mapMarkers']->isNotEmpty()) {
            $this->dispatch('dashboard-map-updated', markers: $data['mapMarkers']->all());
        } elseif (in_array($data['roleName'] ?? '', ['administrator', 'pimpinan-bkn', 'inspektorat', 'ppk'], true)) {
            $this->dispatch('dashboard-map-updated', markers: []);
        }

        return $data;
    }
}; ?>

<div class="space-y-6">
    <!-- Header & Aksi Cepat Sesuai Peran -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading size="xl">Dashboard {{ $roleLabel }}</flux:heading>
                <flux:badge size="sm" color="zinc">{{ $roleName }}</flux:badge>
            </div>
            <flux:subheading class="mt-1">
                Halo, {{ auth()->user()->name }}. {{ $summaryText }}
            </flux:subheading>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @can('events.manage')
                <flux:button variant="primary" size="sm" icon="calendar-days" :href="route('admin.events.index')" wire:navigate>
                    Manajemen Event
                </flux:button>
            @endcan
            @can('users.manage')
                <flux:button variant="filled" size="sm" icon="users" :href="route('admin.users.index')" wire:navigate>
                    Pengguna &amp; Role
                </flux:button>
            @endcan
            @can('field-members.manage')
                <flux:button variant="filled" size="sm" icon="user-group" :href="route('field-members.index')" wire:navigate>
                    Anggota Lapangan
                </flux:button>
            @endcan
            @can('attendances.view')
                <flux:button variant="filled" size="sm" icon="camera" :href="route('attendances.index')" wire:navigate>
                    Absensi Harian
                </flux:button>
            @endcan
            @can('activities.view')
                <flux:button :variant="auth()->user()->can('monitoring.view') ? 'filled' : 'primary'" size="sm" icon="clipboard-document-check" :href="route('activities.index')" wire:navigate>
                    Kegiatan &amp; Dokumentasi
                </flux:button>
            @endcan
            @can('activities.review')
                <flux:button variant="primary" size="sm" icon="document-check" :href="route('reviews.index')" wire:navigate>
                    Pemeriksaan Pengawas
                </flux:button>
            @endcan
            @can('monitoring.view')
                <flux:button variant="primary" size="sm" icon="chart-bar" :href="route('monitoring.index')" wire:navigate>
                    Monitoring &amp; Unduhan
                </flux:button>
            @endcan
        </div>
    </div>

    <!-- Filter Event untuk Role Monitoring & Admin -->
    @if (in_array($roleName, ['administrator', 'pimpinan-bkn', 'inspektorat', 'ppk'], true) && $events->isNotEmpty())
        <div class="flex flex-col gap-3 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900 sm:flex-row sm:items-center sm:justify-between">
            <div class="text-xs text-zinc-600 dark:text-zinc-300">
                Menampilkan ringkasan umum pada seluruh lokasi yang dapat Anda akses. Gunakan filter untuk memfokuskan satu event.
            </div>
            <div class="w-full sm:w-80">
                <flux:select wire:model.live="eventFilter" aria-label="Filter Event Dashboard">
                    <option value="">Semua Event ({{ $events->count() }})</option>
                    @foreach ($events as $event)
                        <option value="{{ $event->id }}">{{ $event->code }} — {{ $event->name }}</option>
                    @endforeach
                </flux:select>
            </div>
        </div>
    @endif

    <!-- KPI Ringkasan Peran -->
    <x-dashboard.kpi-grid :kpis="$kpis" />

    @if ($roleName === 'pimpinan-bkn')
        <!-- Pimpinan BKN: Peta Sebaran + Ringkasan Event + Ringkasan Lokasi -->
        <x-dashboard.location-map :markers="$mapMarkers" />

        @if ($eventSummaries->isNotEmpty())
            <div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg">Progres Kesiapan per Event</flux:heading>
                <div class="grid gap-3 md:grid-cols-2">
                    @foreach ($eventSummaries as $evSummary)
                        @php $ev = $evSummary['event']; @endphp
                        <div class="space-y-2 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="text-xs font-mono text-zinc-500">{{ $ev->code }}</div>
                                    <div class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $ev->name }}</div>
                                </div>
                                <flux:badge size="sm" :color="$evSummary['progress_pct'] === 100 ? 'green' : 'blue'">
                                    {{ $evSummary['ready_locations'] }}/{{ $evSummary['total_locations'] }} Lokasi Siap
                                </flux:badge>
                            </div>
                            <div class="h-2 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                                <div class="h-full bg-emerald-600" style="width: {{ $evSummary['progress_pct'] }}%"></div>
                            </div>
                            <div class="flex items-center justify-between text-xs text-zinc-500 dark:text-zinc-400">
                                <span>Kegiatan ACC: {{ $evSummary['approved_activities'] }}/{{ $evSummary['total_activities'] }}</span>
                                <a href="{{ route('monitoring.index', ['event' => $ev->id]) }}" class="font-medium text-blue-600 hover:underline dark:text-blue-400" wire:navigate>
                                    Lihat Detail &rarr;
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <x-dashboard.location-readiness-table :locations="$locationSummaries" />

    @elseif ($roleName === 'inspektorat')
        <!-- Inspektorat: Peta Sebaran + Prioritas Temuan & Revisi + Ringkasan Lokasi -->
        <x-dashboard.location-map :markers="$mapMarkers" />

        <div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <flux:heading size="lg">Prioritas Pengawasan &amp; Tindak Lanjut</flux:heading>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        Kegiatan berstatus Revisi, Menunggu Pemeriksaan, atau belum memiliki Berita Acara PDF.
                    </p>
                </div>
                <flux:badge size="sm" color="amber">{{ $attentionActivities->count() }} Item Perlu Perhatian</flux:badge>
            </div>

            @if ($attentionActivities->isEmpty() && $emptyLocations->isEmpty())
                <div class="rounded-lg border border-dashed border-emerald-300 bg-emerald-50/40 p-4 text-center text-xs text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/20 dark:text-emerald-300">
                    Seluruh kegiatan pada filter saat ini sudah lengkap dan disetujui (ACC).
                </div>
            @else
                <div class="space-y-2">
                    @foreach ($attentionActivities as $row)
                        @php $act = $row['activity']; @endphp
                        <div class="flex flex-col gap-2 rounded-lg border border-zinc-200 p-3 text-xs dark:border-zinc-700 sm:flex-row sm:items-center sm:justify-between">
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono font-semibold text-zinc-600 dark:text-zinc-300">{{ $act->eventLocation?->location_code }}</span>
                                    <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $act->title }}</span>
                                    <flux:badge size="sm" :color="$act->status->badgeColor()">{{ $act->status->label() }}</flux:badge>
                                    @if (! $row['summary']['has_pdf'])
                                        <flux:badge size="sm" color="red">PDF Belum Ada</flux:badge>
                                    @endif
                                </div>
                                <div class="text-[11px] text-zinc-500 dark:text-zinc-400">
                                    Item: {{ $row['summary']['completed_items'] }}/{{ $row['summary']['total_items'] }}
                                    @if ($act->status === ActivityStatus::NeedsRevision && $act->review_notes)
                                        &bull; Catatan Revisi: {{ $act->review_notes }}
                                    @endif
                                </div>
                            </div>
                            <flux:button size="xs" variant="filled" :href="route('monitoring.index', ['event' => $act->eventLocation?->event_id, 'location' => $act->event_location_id])" wire:navigate>
                                Tinjau di Monitoring
                            </flux:button>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <x-dashboard.location-readiness-table :locations="$locationSummaries" />

    @elseif ($roleName === 'ppk')
        <!-- PPK: Peta Sebaran + Kesiapan Arsip Unduhan + Ringkasan Kesiapan Dokumen per Lokasi -->
        <x-dashboard.location-map :markers="$mapMarkers" />

        <div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <flux:heading size="lg">Paket Arsip ZIP Siap Unduh</flux:heading>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        Arsip ZIP agregat terbaru yang telah selesai dikemas dan siap diunduh untuk pertanggungjawaban.
                    </p>
                </div>
                <flux:button size="sm" variant="filled" :href="route('monitoring.index', ['tab' => 'archives'])" wire:navigate>
                    Kelola Semua Arsip
                </flux:button>
            </div>

            @if ($completedArchives->isEmpty())
                <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                    Belum ada paket arsip ZIP agregat yang selesai dibuat. Anda dapat membuat atau mengunduhnya melalui halaman Monitoring &amp; Unduhan.
                </div>
            @else
                <div class="space-y-2">
                    @foreach ($completedArchives as $arch)
                        <div class="flex flex-col gap-2 rounded-lg border border-zinc-200 p-3 text-xs dark:border-zinc-700 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <div class="font-semibold text-zinc-900 dark:text-zinc-100">
                                    {{ $arch->scope_type === 'location' ? 'ZIP Lokasi' : 'ZIP Event' }}:
                                    {{ $arch->event?->code }}
                                    @if ($arch->eventLocation)
                                        &bull; {{ $arch->eventLocation->location_code }} ({{ $arch->eventLocation->location_name }})
                                    @endif
                                </div>
                                <div class="text-[11px] text-zinc-500">
                                    Dibuat {{ $arch->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
                                    @if ($arch->file_size_bytes)
                                        &bull; {{ number_format($arch->file_size_bytes / 1024, 1) }} KB
                                    @endif
                                </div>
                            </div>
                            <flux:button size="xs" variant="primary" icon="archive-box-arrow-down" :href="route('monitoring.download.archive-job', $arch)">
                                Unduh ZIP
                            </flux:button>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <x-dashboard.location-readiness-table
            :locations="$locationSummaries"
            title="Kesiapan Dokumen &amp; Berita Acara per Lokasi"
            subtitle="Pantau kelengkapan PDF Berita Acara dan status ACC sebelum mengunduh paket dokumen."
        />

    @elseif ($roleName === 'administrator')
        <!-- Administrator: Peta + Kelengkapan Master Data + Aktivitas Sistem + Ringkasan Lokasi -->
        <x-dashboard.location-map :markers="$mapMarkers" />

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <flux:heading size="lg">Kesiapan Konfigurasi Lokasi</flux:heading>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                            Titik lokasi yang belum memiliki Koordinator, Pengawas, atau Item Wajib.
                        </p>
                    </div>
                    <flux:button size="xs" variant="filled" :href="route('admin.events.index')" wire:navigate>
                        Kelola Event
                    </flux:button>
                </div>

                @if ($unconfiguredLocations->isEmpty())
                    <div class="rounded-lg border border-dashed border-emerald-300 bg-emerald-50/40 p-4 text-center text-xs text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/20 dark:text-emerald-300">
                        Semua titik lokasi sudah memiliki Koordinator, Pengawas, dan Item Wajib.
                    </div>
                @else
                    <div class="space-y-2">
                        @foreach ($unconfiguredLocations as $item)
                            @php $loc = $item['location']; @endphp
                            <div class="flex items-center justify-between gap-2 rounded-lg border border-amber-200 bg-amber-50/50 p-3 text-xs dark:border-amber-800/60 dark:bg-amber-950/20">
                                <div>
                                    <div class="font-semibold text-zinc-900 dark:text-zinc-100">
                                        {{ $loc->location_code }} — {{ $loc->location_name }}
                                    </div>
                                    <div class="text-[11px] text-amber-800 dark:text-amber-300">
                                        Belum ada: {{ implode(', ', $item['missing']) }}
                                    </div>
                                </div>
                                <flux:button size="xs" variant="filled" :href="route('admin.events.locations', $loc->event_id)" wire:navigate>
                                    Lengkapi
                                </flux:button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <flux:heading size="lg">Aktivitas Unduhan Terbaru</flux:heading>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                            Ringkasan {{ $recentDownloadsCount }} log unduhan bukti tersimpan.
                        </p>
                    </div>
                    <flux:button size="xs" variant="filled" :href="route('monitoring.index', ['tab' => 'downloads'])" wire:navigate>
                        Lihat Semua Log
                    </flux:button>
                </div>

                @if ($recentDownloadLogs->isEmpty())
                    <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                        Belum ada aktivitas pengunduhan bukti tercatat.
                    </div>
                @else
                    <div class="space-y-2">
                        @foreach ($recentDownloadLogs as $dl)
                            <div class="flex items-center justify-between gap-2 rounded-lg border border-zinc-200 p-2.5 text-xs dark:border-zinc-700">
                                <div class="min-w-0">
                                    <div class="truncate font-medium text-zinc-900 dark:text-zinc-100">
                                        {{ $dl->user?->name ?? '-' }} &bull; <span class="font-mono text-[11px]">{{ $dl->file_name }}</span>
                                    </div>
                                    <div class="text-[11px] text-zinc-500">
                                        {{ $dl->eventLocation?->location_code ?? 'Event' }} &bull; {{ $dl->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
                                    </div>
                                </div>
                                <flux:badge size="sm" color="zinc">{{ $dl->download_type }}</flux:badge>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <x-dashboard.location-readiness-table :locations="$locationSummaries" />

    @elseif ($roleName === 'pengawas')
        <!-- Pengawas: Antrean Pemeriksaan + Status Absensi Hari Ini -->
        <div class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900 lg:col-span-2">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <flux:heading size="lg">Antrean Menunggu Pemeriksaan</flux:heading>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                            Kegiatan yang telah diajukan Koordinator dan menunggu pemeriksaan Berita Acara &amp; ACC Anda.
                        </p>
                    </div>
                    <flux:button size="xs" variant="filled" :href="route('reviews.index')" wire:navigate>
                        Semua Pemeriksaan
                    </flux:button>
                </div>

                @if ($pendingReviews->isEmpty())
                    <div class="rounded-lg border border-dashed border-zinc-300 p-6 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                        Belum ada kegiatan menunggu pemeriksaan saat ini.
                    </div>
                @else
                    <div class="space-y-2.5">
                        @foreach ($pendingReviews as $row)
                            @php $act = $row['activity']; @endphp
                            <div class="flex flex-col gap-2 rounded-lg border border-zinc-200 p-3.5 text-xs dark:border-zinc-700 sm:flex-row sm:items-center sm:justify-between">
                                <div class="space-y-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <flux:badge size="sm" color="blue">{{ $act->eventLocation?->location_code }}</flux:badge>
                                        <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $act->title }}</span>
                                    </div>
                                    <div class="text-[11px] text-zinc-500 dark:text-zinc-400">
                                        Tanggal: {{ $act->activity_date?->format('d M Y') ?? '-' }}
                                        &bull; Koordinator: {{ $act->createdBy?->name ?? '-' }}
                                        &bull; Item: {{ $row['summary']['completed_items'] }}/{{ $row['summary']['total_items'] }}
                                    </div>
                                </div>
                                <flux:button size="xs" variant="primary" :href="route('reviews.show', $act)" wire:navigate>
                                    Periksa Sekarang
                                </flux:button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <flux:heading size="lg">Absensi Hari Ini</flux:heading>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $todayDate }}</p>
                    </div>
                    <flux:button size="xs" variant="filled" :href="route('attendances.index')" wire:navigate>
                        Buka Absensi
                    </flux:button>
                </div>

                @if ($todayAttendanceLocations->isEmpty())
                    <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-center text-xs text-zinc-500 dark:border-zinc-700">
                        Belum ada lokasi penugasan.
                    </div>
                @else
                    <div class="space-y-2">
                        @foreach ($todayAttendanceLocations as $item)
                            <div class="rounded-lg border border-zinc-200 p-3 text-xs dark:border-zinc-700">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold text-zinc-900 dark:text-zinc-100">
                                        {{ $item['location']->location_code }}
                                    </span>
                                    <flux:badge size="sm" :color="$item['self_checked_in'] ? 'green' : 'amber'">
                                        {{ $item['self_checked_in'] ? 'Sudah Absen' : 'Belum Absen' }}
                                    </flux:badge>
                                </div>
                                <div class="mt-1 text-[11px] text-zinc-500 dark:text-zinc-400">
                                    {{ $item['location']->location_name }} &bull; Total tim hari ini: {{ $item['total_today'] }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

    @elseif ($roleName === 'koordinator')
        <!-- Koordinator: Kegiatan Perlu Tindak Lanjut + Checklist Absensi Harian -->
        <div class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900 lg:col-span-2">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <flux:heading size="lg">Kegiatan Perlu Tindak Lanjut</flux:heading>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">
                            Prioritas kegiatan berstatus Revisi dari Pengawas atau Draft yang belum diajukan.
                        </p>
                    </div>
                    <flux:button size="xs" variant="filled" :href="route('activities.index')" wire:navigate>
                        Semua Kegiatan
                    </flux:button>
                </div>

                @if ($actionActivities->isEmpty())
                    <div class="rounded-lg border border-dashed border-zinc-300 p-6 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                        Tidak ada kegiatan berstatus Revisi atau Draft saat ini.
                    </div>
                @else
                    <div class="space-y-2.5">
                        @foreach ($actionActivities as $row)
                            @php $act = $row['activity']; @endphp
                            <div class="space-y-2 rounded-lg border border-zinc-200 p-3.5 text-xs dark:border-zinc-700">
                                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <flux:badge size="sm" color="zinc">{{ $act->eventLocation?->location_code }}</flux:badge>
                                        <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $act->title }}</span>
                                        <flux:badge size="sm" :color="$act->status->badgeColor()">{{ $act->status->label() }}</flux:badge>
                                    </div>
                                    <flux:button size="xs" variant="primary" :href="route('activities.show', $act)" wire:navigate>
                                        {{ $act->status === ActivityStatus::NeedsRevision ? 'Perbaiki Revisi' : 'Lanjutkan' }}
                                    </flux:button>
                                </div>

                                @if ($act->status === ActivityStatus::NeedsRevision && $act->review_notes)
                                    <div class="rounded bg-amber-50 px-2.5 py-1.5 text-[11px] text-amber-900 dark:bg-amber-950/30 dark:text-amber-200">
                                        <strong>Catatan Pengawas:</strong> {{ $act->review_notes }}
                                    </div>
                                @endif

                                <div class="flex items-center gap-3 text-[11px] text-zinc-500 dark:text-zinc-400">
                                    <span>Kelengkapan Item: {{ $row['summary']['completed_items'] }}/{{ $row['summary']['total_items'] }} ({{ $row['percentage'] }}%)</span>
                                    <span>&bull;</span>
                                    <span>PDF Berita Acara: {{ $row['summary']['has_pdf'] ? 'Ada' : 'Belum diunggah' }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <flux:heading size="lg">Absensi Harian Tim</flux:heading>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $todayDate }}</p>
                    </div>
                    <flux:button size="xs" variant="filled" :href="route('attendances.index')" wire:navigate>
                        Catat Absensi
                    </flux:button>
                </div>

                @if ($todayAttendanceLocations->isEmpty())
                    <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-center text-xs text-zinc-500 dark:border-zinc-700">
                        Belum ada lokasi penugasan.
                    </div>
                @else
                    <div class="space-y-2">
                        @foreach ($todayAttendanceLocations as $item)
                            <div class="rounded-lg border border-zinc-200 p-3 text-xs dark:border-zinc-700">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold text-zinc-900 dark:text-zinc-100">
                                        {{ $item['location']->location_code }}
                                    </span>
                                    <flux:badge size="sm" :color="$item['self_checked_in'] ? 'green' : 'amber'">
                                        {{ $item['self_checked_in'] ? 'Mandiri: Sudah' : 'Mandiri: Belum' }}
                                    </flux:badge>
                                </div>
                                <div class="mt-1 text-[11px] text-zinc-500 dark:text-zinc-400">
                                    Anggota lapangan hadir/dicatat: {{ $item['member_checked_in'] }}/{{ $item['active_members'] }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

    @else
        <div class="rounded-xl border border-dashed border-zinc-300 bg-white p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-400">
            Akun Anda belum memiliki peran aktif. Silakan hubungi Administrator untuk mengatur hak akses akun Anda.
        </div>
    @endif
</div>
