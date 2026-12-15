<?php

use App\Enums\ArchiveExportStatus;
use App\Models\ArchiveExportJob;
use App\Models\Event;
use App\Models\EventLocation;
use App\Services\ArchiveExportService;
use App\Services\MonitoringService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    #[Url(as: 'event')]
    public string $eventFilter = '';

    #[Url(as: 'location')]
    public string $locationFilter = '';

    #[Url(as: 'tab')]
    public string $activeTab = 'locations';

    public string $search = '';

    public string $archiveTypeFilter = '';

    public string $archiveStatusFilter = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('monitoring.view'), 403);

        if (! Auth::user()?->hasRole('administrator') && $this->activeTab === 'downloads') {
            $this->activeTab = 'locations';
        }
    }

    public function updatedEventFilter(): void
    {
        $this->locationFilter = '';
    }

    public function resetFilters(): void
    {
        $this->eventFilter = '';
        $this->locationFilter = '';
        $this->search = '';
        $this->archiveTypeFilter = '';
        $this->archiveStatusFilter = '';
    }

    public function resetArchiveFilters(): void
    {
        $this->archiveTypeFilter = '';
        $this->archiveStatusFilter = '';
    }

    public function setTab(string $tab): void
    {
        $allowed = ['locations', 'archives'];
        if (Auth::user()?->hasRole('administrator')) {
            $allowed[] = 'downloads';
        }

        $this->activeTab = in_array($tab, $allowed, true) ? $tab : 'locations';
    }

    public function queueLocationArchive(int $locationId, ArchiveExportService $archiveExportService): void
    {
        $user = Auth::user();
        abort_unless($user?->can('monitoring.download'), 403);

        $location = EventLocation::findOrFail($locationId);

        try {
            $job = $archiveExportService->requestLocationArchive($user, $location, queued: true);
            $message = $job->status === ArchiveExportStatus::Completed
                ? "Arsip ZIP titik lokasi {$location->location_code} selesai dibuat dan siap diunduh pada tab Paket Arsip ZIP."
                : "Permintaan arsip ZIP titik lokasi {$location->location_code} dimasukkan ke antrean (lihat tab Paket Arsip ZIP).";
            session()->flash('status', $message);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
        }
    }

    public function queueEventArchive(int $eventId, ArchiveExportService $archiveExportService): void
    {
        $user = Auth::user();
        abort_unless($user?->can('monitoring.download'), 403);

        $event = Event::findOrFail($eventId);

        try {
            $job = $archiveExportService->requestEventArchive($user, $event, queued: true);
            $message = $job->status === ArchiveExportStatus::Completed
                ? "Arsip ZIP event {$event->code} selesai dibuat dan siap diunduh pada tab Paket Arsip ZIP."
                : "Permintaan arsip ZIP event {$event->code} dimasukkan ke antrean (lihat tab Paket Arsip ZIP).";
            session()->flash('status', $message);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
        }
    }

    public function processPendingArchiveJob(int $jobId, ArchiveExportService $archiveExportService): void
    {
        $user = Auth::user();
        abort_unless($user?->can('monitoring.download'), 403);

        $job = ArchiveExportJob::findOrFail($jobId);
        if ($job->event_location_id !== null) {
            abort_unless($user->hasAccessToEventLocation($job->event_location_id), 403);
        } else {
            abort_unless(
                $user->accessibleEventLocations()->where('event_id', $job->event_id)->exists(),
                403,
            );
        }

        if (in_array($job->status, [ArchiveExportStatus::Pending, ArchiveExportStatus::Failed], true)) {
            $archiveExportService->buildArchiveFile($job);
            session()->flash('status', 'Arsip ZIP agregat selesai dikemas dan siap diunduh.');
        }
    }

    public function with(MonitoringService $monitoringService): array
    {
        $user = Auth::user();
        $canViewAdminAuditLogs = (bool) $user?->hasRole('administrator');
        $eventId = $this->eventFilter !== '' ? (int) $this->eventFilter : null;
        $locationId = $this->locationFilter !== '' ? (int) $this->locationFilter : null;

        if (! $canViewAdminAuditLogs && $this->activeTab === 'downloads') {
            $this->activeTab = 'locations';
        }

        $overview = $monitoringService->buildMonitoringOverview(
            $user,
            $eventId,
            $locationId,
            $this->search,
        );

        $activeEvent = $eventId !== null
            ? $overview['events']->firstWhere('id', $eventId)
            : ($overview['events']->count() === 1 ? $overview['events']->first() : null);

        $allArchiveEntries = $overview['archiveEntries'];
        $filteredArchiveEntries = $allArchiveEntries
            ->when($this->archiveTypeFilter !== '', fn ($col) => $col->where('scope_type', $this->archiveTypeFilter))
            ->when($this->archiveStatusFilter !== '', fn ($col) => $col->where('zip_status', $this->archiveStatusFilter))
            ->values();

        return [
            'events' => $overview['events'],
            'activeEvent' => $activeEvent,
            'filterLocations' => $overview['filterLocations'],
            'locationsData' => $overview['locationsData'],
            'recentArchiveJobs' => $overview['recentArchiveJobs'],
            'archiveEntries' => $filteredArchiveEntries,
            'totalArchiveEntriesCount' => $allArchiveEntries->count(),
            'recentDownloadLogs' => $overview['recentDownloadLogs'],
            'canViewAdminAuditLogs' => $canViewAdminAuditLogs,
        ];
    }
}; ?>

@php
    $readinessBadgeColors = [
        'ready' => 'green',
        'in_progress' => 'blue',
        'empty' => 'zinc',
    ];
    $downloadTypeLabels = [
        'berita_acara_pdf' => 'Berita Acara PDF',
        'item_media' => 'Media Item',
        'attendance_photo' => 'Foto Absensi',
        'activity_zip' => 'ZIP Kegiatan',
        'location_zip' => 'ZIP Lokasi',
        'event_zip' => 'ZIP Event',
    ];
    $hasActiveFilter = $eventFilter !== '' || $locationFilter !== '' || trim($search) !== '';
@endphp

<div class="space-y-5">
    <!-- Header Ringkas -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <flux:heading size="xl">Monitoring &amp; Unduhan</flux:heading>
            <flux:subheading>
                Ringkasan progres titik lokasi, pengemasan arsip ZIP agregat, serta riwayat unduhan sistem.
            </flux:subheading>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <flux:button size="sm" variant="filled" icon="home" :href="route('dashboard')" wire:navigate>
                Kembali ke Dashboard
            </flux:button>
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @error('zip')
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-200">
            {{ $message }}
        </div>
    @enderror

    <!-- Filter & Tab Navigasi -->
    <div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="grid gap-3 sm:grid-cols-3">
            <flux:select wire:model.live="eventFilter" label="Filter Event">
                <option value="">Semua Event ({{ $events->count() }})</option>
                @foreach ($events as $event)
                    <option value="{{ $event->id }}">{{ $event->code }} — {{ $event->name }}</option>
                @endforeach
            </flux:select>

            <flux:select wire:model.live="locationFilter" label="Filter Titik Lokasi">
                <option value="">Semua Titik Lokasi ({{ $filterLocations->count() }})</option>
                @foreach ($filterLocations as $loc)
                    <option value="{{ $loc->id }}">{{ $loc->location_code }} — {{ $loc->location_name }}</option>
                @endforeach
            </flux:select>

            <flux:input wire:model.live.debounce.300ms="search" label="Cari Event / Titik Lokasi" placeholder="Kode atau nama lokasi/event..." />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-800">
            <div class="flex flex-wrap items-center gap-1.5">
                <flux:button
                    size="sm"
                    :variant="$activeTab === 'locations' ? 'primary' : 'filled'"
                    wire:click="setTab('locations')"
                >
                    Ringkasan Titik Lokasi ({{ $locationsData->count() }})
                </flux:button>
                <flux:button
                    size="sm"
                    :variant="$activeTab === 'archives' ? 'primary' : 'filled'"
                    wire:click="setTab('archives')"
                >
                    Paket Arsip ZIP ({{ $totalArchiveEntriesCount }})
                </flux:button>
                @if ($canViewAdminAuditLogs)
                    <flux:button
                        size="sm"
                        :variant="$activeTab === 'downloads' ? 'primary' : 'filled'"
                        wire:click="setTab('downloads')"
                    >
                        Riwayat Unduhan ({{ $recentDownloadLogs->count() }})
                    </flux:button>
                @endif
            </div>

            @if ($hasActiveFilter)
                <flux:button size="xs" variant="subtle" wire:click="resetFilters">
                    Reset Filter
                </flux:button>
            @endif
        </div>
    </div>

    <!-- Tab 1: Ringkasan Titik Lokasi -->
    @if ($activeTab === 'locations')
        @if ($locationsData->isEmpty())
            <div class="rounded-xl border border-dashed border-zinc-300 bg-white p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-400">
                Tidak ada titik lokasi event yang sesuai filter pencarian.
            </div>
        @else
            <div class="overflow-x-auto rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
                <table class="min-w-full divide-y divide-zinc-200 text-xs dark:divide-zinc-700">
                    <thead class="bg-zinc-50 text-left font-semibold uppercase tracking-wide text-zinc-500 dark:bg-zinc-800/70 dark:text-zinc-400">
                        <tr>
                            <th class="px-4 py-3">Titik Lokasi</th>
                            <th class="px-4 py-3">Petugas &amp; Cakupan</th>
                            <th class="min-w-64 px-4 py-3">Progres &amp; Absensi</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($locationsData as $entry)
                            @php
                                $location = $entry['location'];
                                $attStats = $entry['attendanceStats'];
                                $actStats = $entry['activityStats'];
                                $readinessColor = $readinessBadgeColors[$entry['readinessStatus']] ?? 'zinc';
                            @endphp
                            <tr wire:key="mon-loc-{{ $location->id }}" class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                                <td class="px-4 py-3.5 align-top">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-mono text-[11px] font-semibold text-zinc-500 dark:text-zinc-400">{{ $location->event?->code }}</span>
                                        <span class="text-zinc-300 dark:text-zinc-700">&bull;</span>
                                        <flux:badge size="sm" color="blue">{{ $location->location_code }}</flux:badge>
                                        <flux:badge size="sm" :color="$readinessColor">{{ $entry['readinessLabel'] }}</flux:badge>
                                    </div>
                                    <div class="mt-1 text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                                        {{ $location->location_name }}
                                    </div>
                                    @if ($location->address)
                                        <div class="mt-0.5 line-clamp-1 text-[11px] text-zinc-500 dark:text-zinc-400" title="{{ $location->address }}">
                                            {{ $location->address }}
                                        </div>
                                    @endif
                                </td>

                                <td class="px-4 py-3.5 align-top text-zinc-600 dark:text-zinc-300">
                                    <div>
                                        <span class="text-zinc-400 dark:text-zinc-500">Pengawas:</span>
                                        <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $location->supervisors->pluck('name')->join(', ') ?: '-' }}</span>
                                    </div>
                                    <div class="mt-0.5">
                                        <span class="text-zinc-400 dark:text-zinc-500">Koordinator:</span>
                                        <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $location->coordinators->pluck('name')->join(', ') ?: '-' }}</span>
                                    </div>
                                    <div class="mt-1 text-[11px] text-zinc-500 dark:text-zinc-400">
                                        {{ $location->items->count() }} Item Wajib &bull; {{ $attStats['active_field_members'] }} Anggota Aktif
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 align-top">
                                    <x-location-progress-bar :progress="$entry['progress']" :compact="true" />
                                    <div class="mt-1.5 text-[11px] text-zinc-500 dark:text-zinc-400">
                                        Kegiatan: <strong class="text-zinc-700 dark:text-zinc-200">{{ $actStats['total'] }}</strong>
                                        &bull;
                                        Absensi: <strong class="text-zinc-700 dark:text-zinc-200">{{ $attStats['total'] }}</strong> entri
                                        (Hadir {{ $attStats['present'] }}, Izin {{ $attStats['permission'] }}, Tidak Hadir {{ $attStats['absent'] }})
                                    </div>
                                </td>

                                <td class="px-4 py-3.5 text-right align-middle whitespace-nowrap">
                                    <flux:button
                                        size="xs"
                                        variant="filled"
                                        icon="clipboard-document-list"
                                        :href="route('activities.index', ['location' => $location->id])"
                                        wire:navigate
                                    >
                                        Detail Kegiatan
                                    </flux:button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

    <!-- Tab 2: Paket Arsip ZIP Lokasi & Event -->
    @elseif ($activeTab === 'archives')
        <div class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <flux:heading size="lg">Paket Arsip ZIP Lokasi &amp; Event</flux:heading>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        Daftar seluruh Event dan Titik Lokasi (mencakup foto absensi, Berita Acara PDF, dan media item). Jika ZIP sudah tersedia dapat langsung diunduh, atau buat &amp; unduh secara langsung.
                    </p>
                </div>
                <flux:badge size="sm" color="zinc">{{ $archiveEntries->count() }} Data</flux:badge>
            </div>

            <!-- Filter Paket Arsip ZIP -->
            <div class="grid gap-3 rounded-lg border border-zinc-200 bg-zinc-50/70 p-3 dark:border-zinc-700 dark:bg-zinc-800/40 sm:grid-cols-3">
                <flux:select wire:model.live="archiveTypeFilter" label="Filter Jenis Arsip">
                    <option value="">Semua Jenis (Event &amp; Lokasi)</option>
                    <option value="event">ZIP Event</option>
                    <option value="location">ZIP Lokasi</option>
                </flux:select>

                <flux:select wire:model.live="archiveStatusFilter" label="Filter Status ZIP">
                    <option value="">Semua Status</option>
                    <option value="available">ZIP Tersedia</option>
                    <option value="ready_to_build">Siap Dibuat</option>
                    <option value="empty">Belum Ada Berkas</option>
                </flux:select>

                <div class="flex items-end">
                    @if ($archiveTypeFilter !== '' || $archiveStatusFilter !== '')
                        <flux:button size="sm" variant="filled" wire:click="resetArchiveFilters" class="w-full sm:w-auto">
                            Reset Filter Arsip
                        </flux:button>
                    @endif
                </div>
            </div>

            @if ($archiveEntries->isEmpty())
                <div class="rounded-lg border border-dashed border-zinc-300 p-6 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                    Tidak ada data Event atau Titik Lokasi yang sesuai dengan filter saat ini.
                </div>
            @else
                <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                    <table class="min-w-full divide-y divide-zinc-200 text-xs dark:divide-zinc-700">
                        <thead class="bg-zinc-50 text-left font-semibold uppercase tracking-wide text-zinc-500 dark:bg-zinc-800/70 dark:text-zinc-400">
                            <tr>
                                <th class="px-4 py-2.5">Jenis &amp; Target</th>
                                <th class="px-4 py-2.5">Status ZIP</th>
                                <th class="px-4 py-2.5">Detail Arsip</th>
                                <th class="px-4 py-2.5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                            @foreach ($archiveEntries as $archEntry)
                                @php
                                    /** @var \App\Models\ArchiveExportJob|null $latestJob */
                                    $latestJob = $archEntry['latest_job'];
                                @endphp
                                <tr wire:key="arch-entry-{{ $archEntry['key'] }}" class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                                    <td class="px-4 py-3 align-top">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <flux:badge size="sm" :color="$archEntry['scope_type'] === 'event' ? 'purple' : 'zinc'">
                                                {{ $archEntry['scope_type'] === 'event' ? 'ZIP Event' : 'ZIP Lokasi' }}
                                            </flux:badge>
                                            <span class="font-semibold text-zinc-900 dark:text-zinc-100">
                                                @if ($archEntry['scope_type'] === 'event')
                                                    {{ $archEntry['event']?->code }} &mdash; {{ $archEntry['event']?->name }}
                                                @else
                                                    {{ $archEntry['location']?->location_code }} &mdash; {{ $archEntry['location']?->location_name }}
                                                @endif
                                            </span>
                                        </div>
                                        @if ($archEntry['scope_type'] === 'location' && $archEntry['event'])
                                            <div class="mt-0.5 text-[11px] text-zinc-500 dark:text-zinc-400">
                                                Event: {{ $archEntry['event']->code }} &mdash; {{ $archEntry['event']->name }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 align-top">
                                        @if ($archEntry['zip_status'] === 'available')
                                            <flux:badge size="sm" color="green">ZIP Tersedia</flux:badge>
                                        @elseif ($archEntry['zip_status'] === 'pending' && $latestJob)
                                            <flux:badge size="sm" :color="$latestJob->status->badgeColor()">
                                                {{ $latestJob->status->label() }}
                                            </flux:badge>
                                            @if ($latestJob->error_message)
                                                <div class="mt-1 text-[11px] text-rose-600">{{ $latestJob->error_message }}</div>
                                            @endif
                                        @elseif ($archEntry['zip_status'] === 'ready_to_build')
                                            <flux:badge size="sm" color="blue">Siap Dibuat</flux:badge>
                                        @else
                                            <flux:badge size="sm" color="zinc">Belum Ada Berkas</flux:badge>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 align-top text-zinc-500 dark:text-zinc-400">
                                        @if ($archEntry['has_valid_zip'] && $latestJob)
                                            <div class="font-medium text-zinc-800 dark:text-zinc-200">
                                                Dibuat oleh {{ $latestJob->requestedBy?->name ?? '-' }}
                                            </div>
                                            <div class="text-[11px]">
                                                {{ $latestJob->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
                                                @if ($latestJob->file_size_bytes)
                                                    &bull; {{ number_format($latestJob->file_size_bytes / 1024, 1) }} KB
                                                @endif
                                            </div>
                                        @elseif ($archEntry['has_downloadable_files'])
                                            <span class="text-[11px]">Berkas tersedia, siap dikemas menjadi ZIP.</span>
                                        @else
                                            <span class="text-[11px]">Belum ada absensi, Berita Acara PDF, atau media item.</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right align-middle whitespace-nowrap">
                                        @can('monitoring.download')
                                            @if ($archEntry['has_valid_zip'] && $latestJob)
                                                <flux:button
                                                    size="xs"
                                                    variant="primary"
                                                    icon="archive-box-arrow-down"
                                                    :href="route('monitoring.download.archive-job', $latestJob)"
                                                >
                                                    Unduh ZIP
                                                </flux:button>
                                            @elseif ($archEntry['zip_status'] === 'pending' && $latestJob)
                                                <flux:button size="xs" variant="filled" wire:click="processPendingArchiveJob({{ $latestJob->id }})">
                                                    Proses Sekarang
                                                </flux:button>
                                            @elseif ($archEntry['has_downloadable_files'])
                                                @php
                                                    $directZipRoute = $archEntry['scope_type'] === 'event'
                                                        ? route('monitoring.download.event-zip', $archEntry['event'])
                                                        : route('monitoring.download.location-zip', $archEntry['location']);
                                                @endphp
                                                <flux:button
                                                    size="xs"
                                                    variant="filled"
                                                    icon="archive-box-arrow-down"
                                                    :href="$directZipRoute"
                                                >
                                                    Buat &amp; Unduh ZIP
                                                </flux:button>
                                            @else
                                                <span class="text-zinc-400">-</span>
                                            @endif
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

    <!-- Tab 3: Riwayat Unduhan Bukti Terbaru (Khusus Administrator) -->
    @elseif ($activeTab === 'downloads' && $canViewAdminAuditLogs)
        <div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <flux:heading size="lg">Riwayat Unduhan Bukti Terbaru</flux:heading>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        Jejak audit pengunduhan berkas PDF, media item, foto absensi, dan paket arsip ZIP pada titik lokasi terfilter.
                    </p>
                </div>
                <flux:badge size="sm" color="zinc">{{ $recentDownloadLogs->count() }} Aktivitas Terbaru</flux:badge>
            </div>

            @if ($recentDownloadLogs->isEmpty())
                <div class="rounded-lg border border-dashed border-zinc-300 p-6 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                    Belum ada riwayat unduhan bukti tercatat.
                </div>
            @else
                <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                    <table class="min-w-full divide-y divide-zinc-200 text-xs dark:divide-zinc-700">
                        <thead class="bg-zinc-50 text-left font-semibold uppercase tracking-wide text-zinc-500 dark:bg-zinc-800/70 dark:text-zinc-400">
                            <tr>
                                <th class="px-4 py-2.5">Waktu (WIB)</th>
                                <th class="px-4 py-2.5">Pengunduh</th>
                                <th class="px-4 py-2.5">Titik Lokasi</th>
                                <th class="px-4 py-2.5">Jenis</th>
                                <th class="px-4 py-2.5">Nama Berkas</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                            @foreach ($recentDownloadLogs as $dlLog)
                                <tr wire:key="dl-log-{{ $dlLog->id }}" class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                                    <td class="whitespace-nowrap px-4 py-2.5 text-zinc-600 dark:text-zinc-300">
                                        {{ $dlLog->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }}
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $dlLog->user?->name ?? '-' }}</span>
                                        @if ($dlLog->user && $dlLog->user->roles->isNotEmpty())
                                            <span class="text-[11px] text-zinc-500">({{ $dlLog->user->roles->pluck('name')->join(', ') }})</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 font-mono text-zinc-700 dark:text-zinc-300">
                                        {{ $dlLog->eventLocation?->location_code ?? '-' }}
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <flux:badge size="sm" color="zinc">{{ $downloadTypeLabels[$dlLog->download_type] ?? $dlLog->download_type }}</flux:badge>
                                    </td>
                                    <td class="px-4 py-2.5 font-mono text-[11px] text-zinc-600 dark:text-zinc-300">
                                        {{ $dlLog->file_name }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
</div>
