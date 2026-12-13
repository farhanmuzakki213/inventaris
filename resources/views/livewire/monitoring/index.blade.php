<?php

use App\Enums\ArchiveExportStatus;
use App\Enums\AttendanceSubjectType;
use App\Models\Activity;
use App\Models\ArchiveExportJob;
use App\Models\Event;
use App\Models\EventLocation;
use App\Services\ActivityDocumentationService;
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

    public bool $showDetailModal = false;

    public ?int $selectedActivityId = null;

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

    public function openActivityDetail(int $activityId): void
    {
        $user = Auth::user();
        abort_unless($user?->can('monitoring.view'), 403);

        $activity = Activity::findOrFail($activityId);
        abort_unless($user->hasAccessToEventLocation($activity->event_location_id), 403);

        $this->selectedActivityId = $activity->id;
        $this->showDetailModal = true;
    }

    public function with(
        MonitoringService $monitoringService,
        ActivityDocumentationService $documentationService,
    ): array {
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

        $selectedActivity = null;
        $selectedSummary = null;
        $selectedDocsByItemId = collect();

        if ($this->selectedActivityId !== null) {
            $relations = [
                'eventLocation.event',
                'eventLocation.items',
                'createdBy',
                'reviewedBy',
                'documentations.media',
                'documentations.imageMedia',
                'documentations.videoMedia',
            ];

            if ($canViewAdminAuditLogs) {
                $relations[] = 'auditLogs.actor.roles';
            }

            $selectedActivity = Activity::query()
                ->with($relations)
                ->find($this->selectedActivityId);

            if ($selectedActivity && $user->hasAccessToEventLocation($selectedActivity->event_location_id)) {
                $selectedSummary = $documentationService->completenessSummary($selectedActivity);
                $selectedDocsByItemId = $selectedActivity->documentations->keyBy('event_location_item_id');
            } else {
                $selectedActivity = null;
            }
        }

        $activeEvent = $eventId !== null
            ? $overview['events']->firstWhere('id', $eventId)
            : ($overview['events']->count() === 1 ? $overview['events']->first() : null);

        return [
            'events' => $overview['events'],
            'activeEvent' => $activeEvent,
            'filterLocations' => $overview['filterLocations'],
            'locationsData' => $overview['locationsData'],
            'recentArchiveJobs' => $overview['recentArchiveJobs'],
            'recentDownloadLogs' => $overview['recentDownloadLogs'],
            'canViewAdminAuditLogs' => $canViewAdminAuditLogs,
            'selectedActivity' => $selectedActivity,
            'selectedSummary' => $selectedSummary,
            'selectedDocsByItemId' => $selectedDocsByItemId,
        ];
    }
}; ?>

@php
    $readinessBadgeColors = [
        'ready' => 'green',
        'in_progress' => 'blue',
        'empty' => 'zinc',
    ];
    $hasActiveFilter = $eventFilter !== '' || $locationFilter !== '' || trim($search) !== '';
@endphp

<div class="space-y-5" x-data="{ lightboxUrl: null, lightboxTitle: '' }">
    <!-- Header Ringkas -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <flux:heading size="xl">Monitoring &amp; Unduhan Detail</flux:heading>
            <flux:subheading>
                Rincian dokumentasi kegiatan, absensi per lokasi, serta pengunduhan berkas PDF, media, dan arsip ZIP.
            </flux:subheading>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <flux:button size="sm" variant="filled" icon="home" :href="route('dashboard')" wire:navigate>
                Ringkasan &amp; Peta
            </flux:button>

            @can('monitoring.download')
                @if ($activeEvent)
                    <flux:button
                        size="sm"
                        variant="filled"
                        icon="clock"
                        wire:click="queueEventArchive({{ $activeEvent->id }})"
                    >
                        Antrekan ZIP Event
                    </flux:button>
                    <flux:button
                        size="sm"
                        variant="primary"
                        icon="archive-box-arrow-down"
                        :href="route('monitoring.download.event-zip', $activeEvent)"
                    >
                        Unduh ZIP Event ({{ $activeEvent->code }})
                    </flux:button>
                @endif
            @endcan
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
                    Detail Lokasi &amp; Kegiatan ({{ $locationsData->count() }})
                </flux:button>
                <flux:button
                    size="sm"
                    :variant="$activeTab === 'archives' ? 'primary' : 'filled'"
                    wire:click="setTab('archives')"
                >
                    Paket Arsip ZIP ({{ $recentArchiveJobs->count() }})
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

    <!-- Tab 1: Detail Lokasi, Kegiatan & Absensi -->
    @if ($activeTab === 'locations')
        <div class="space-y-4">
            @forelse ($locationsData as $entry)
                @php
                    $location = $entry['location'];
                    $attStats = $entry['attendanceStats'];
                    $attendances = $entry['attendances'];
                    $actStats = $entry['activityStats'];
                    $activities = $entry['activities'];
                    $readinessColor = $readinessBadgeColors[$entry['readinessStatus']] ?? 'zinc';
                @endphp

                <div
                    wire:key="mon-loc-{{ $location->id }}"
                    x-data="{ section: 'activities' }"
                    class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900"
                >
                    <!-- Header Lokasi Ringkas -->
                    <div class="flex flex-col gap-3 border-b border-zinc-100 pb-4 dark:border-zinc-800 lg:flex-row lg:items-center lg:justify-between">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-semibold text-zinc-500 dark:text-zinc-400">{{ $location->event?->code }}</span>
                                <span class="text-zinc-300 dark:text-zinc-700">&bull;</span>
                                <flux:badge size="sm" color="blue">{{ $location->location_code }}</flux:badge>
                                <flux:badge size="sm" :color="$readinessColor">{{ $entry['readinessLabel'] }}</flux:badge>
                            </div>
                            <flux:heading size="lg">{{ $location->location_name }}</flux:heading>
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                                <span>Koordinator: <strong class="font-medium text-zinc-700 dark:text-zinc-300">{{ $location->coordinators->pluck('name')->join(', ') ?: '-' }}</strong></span>
                                <span>&bull;</span>
                                <span>Pengawas: <strong class="font-medium text-zinc-700 dark:text-zinc-300">{{ $location->supervisors->pluck('name')->join(', ') ?: '-' }}</strong></span>
                                <span>&bull;</span>
                                <span>{{ $location->items->count() }} Item Wajib &bull; {{ $attStats['active_field_members'] }} Anggota Aktif</span>
                            </div>
                        </div>

                        @can('monitoring.download')
                            @if ($entry['hasDownloadableLocationFiles'])
                                <div class="flex flex-wrap items-center gap-2">
                                    <flux:button
                                        size="sm"
                                        variant="filled"
                                        icon="clock"
                                        wire:click="queueLocationArchive({{ $location->id }})"
                                    >
                                        Antrekan ZIP
                                    </flux:button>
                                    <flux:button
                                        size="sm"
                                        variant="primary"
                                        icon="archive-box-arrow-down"
                                        :href="route('monitoring.download.location-zip', $location)"
                                    >
                                        Unduh ZIP Lokasi
                                    </flux:button>
                                </div>
                            @endif
                        @endcan
                    </div>

                    <!-- Sub-Navigasi Lokasi (Kegiatan vs Absensi) -->
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <button
                                type="button"
                                @click="section = 'activities'"
                                :class="section === 'activities'
                                    ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900'
                                    : 'bg-zinc-100 text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700'"
                                class="rounded-lg px-3 py-1.5 text-xs font-medium transition"
                            >
                                Kegiatan &amp; Berita Acara ({{ $actStats['total'] }})
                            </button>
                            <button
                                type="button"
                                @click="section = 'attendances'"
                                :class="section === 'attendances'
                                    ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900'
                                    : 'bg-zinc-100 text-zinc-700 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700'"
                                class="rounded-lg px-3 py-1.5 text-xs font-medium transition"
                            >
                                Absensi Harian ({{ $attStats['total'] }})
                            </button>
                        </div>

                        <div class="text-xs text-zinc-500 dark:text-zinc-400">
                            <span x-show="section === 'activities'">
                                ACC: {{ $actStats['approved'] }}/{{ $actStats['total'] }} &bull; PDF: {{ $actStats['pdf_count'] }}/{{ $actStats['total'] }}
                            </span>
                            <span x-show="section === 'attendances'" x-cloak>
                                Hadir: {{ $attStats['present'] }} &bull; Izin: {{ $attStats['permission'] }} &bull; Tidak Hadir: {{ $attStats['absent'] }}
                            </span>
                        </div>
                    </div>

                    <!-- Sub-bagian 1: Kegiatan & Berita Acara -->
                    <div x-show="section === 'activities'" class="mt-3">
                        @if ($activities->isEmpty())
                            <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                                Belum ada kegiatan dibuat di titik lokasi ini.
                            </div>
                        @else
                            <div class="divide-y divide-zinc-100 rounded-lg border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700">
                                @foreach ($activities as $row)
                                    @php
                                        $activity = $row['activity'];
                                        $summary = $row['summary'];
                                        $percentage = $row['percentage'];
                                    @endphp
                                    <div wire:key="mon-act-{{ $activity->id }}" class="flex flex-col gap-3 p-3.5 lg:flex-row lg:items-center lg:justify-between">
                                        <div class="min-w-0 flex-1 space-y-1.5">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $activity->title }}</span>
                                                <flux:badge size="sm" :color="$activity->status->badgeColor()">
                                                    {{ $activity->status->label() }}
                                                </flux:badge>
                                            </div>

                                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                <span>{{ $activity->activity_date?->format('d M Y') ?? '-' }}</span>
                                                <span>&bull;</span>
                                                <span>Koordinator: {{ $activity->createdBy?->name ?? '-' }}</span>
                                                <span>&bull;</span>
                                                <span>Item: <strong class="text-zinc-700 dark:text-zinc-200">{{ $summary['completed_items'] }}/{{ $summary['total_items'] }}</strong> ({{ $percentage }}%)</span>
                                                <span>&bull;</span>
                                                <span class="{{ $summary['has_pdf'] ? 'text-emerald-700 dark:text-emerald-400 font-medium' : 'text-amber-700 dark:text-amber-400' }}">
                                                    {{ $summary['has_pdf'] ? 'PDF Berita Acara Ada' : 'PDF Belum Ada' }}
                                                </span>
                                            </div>

                                            <div class="h-1.5 w-full max-w-sm overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                                                <div class="h-full bg-emerald-600" style="width: {{ $percentage }}%"></div>
                                            </div>
                                        </div>

                                        <div class="flex flex-wrap items-center gap-2">
                                            <flux:button size="sm" variant="filled" icon="eye" wire:click="openActivityDetail({{ $activity->id }})">
                                                Lihat Bukti
                                            </flux:button>

                                            @can('monitoring.download')
                                                @if ($summary['has_pdf'])
                                                    <!-- <flux:button
                                                        size="sm"
                                                        variant="filled"
                                                        icon="document-arrow-down"
                                                        :href="route('monitoring.download.berita-acara', $activity)"
                                                    >
                                                        PDF
                                                    </flux:button> -->
                                                @endif

                                                @if ($row['has_downloadable_files'])
                                                    <!-- <flux:button
                                                        size="sm"
                                                        variant="primary"
                                                        icon="archive-box-arrow-down"
                                                        :href="route('monitoring.download.activity-zip', $activity)"
                                                    >
                                                        ZIP
                                                    </flux:button> -->
                                                @endif
                                            @endcan
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <!-- Sub-bagian 2: Absensi Harian (Toggle via Alpine) -->
                    <div x-show="section === 'attendances'" x-cloak class="mt-3 space-y-3">
                        <div class="flex flex-wrap items-center gap-3 text-xs text-zinc-500 dark:text-zinc-400">
                            <span>Pengawas: <strong>{{ $attStats['supervisor_entries'] }}</strong></span>
                            <span>&bull;</span>
                            <span>Koordinator: <strong>{{ $attStats['coordinator_entries'] }}</strong></span>
                            <span>&bull;</span>
                            <span>Anggota Lapangan: <strong>{{ $attStats['field_member_entries'] }}</strong></span>
                        </div>

                        @if ($attendances->isEmpty())
                            <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                                Belum ada absensi harian tercatat di titik lokasi ini.
                            </div>
                        @else
                            <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($attendances as $att)
                                    @php
                                        $subjectName = $att->subject_type === AttendanceSubjectType::User
                                            ? ($att->user?->name ?? 'Petugas')
                                            : ($att->fieldMember?->name ?? 'Anggota Lapangan');
                                        $photoUrl = asset('storage/'.ltrim($att->photo_path, '/'));
                                    @endphp
                                    <div wire:key="mon-att-{{ $att->id }}" class="flex items-center gap-3 rounded-lg border border-zinc-200 p-2.5 text-xs dark:border-zinc-700">
                                        <button
                                            type="button"
                                            @click="lightboxUrl = @js($photoUrl); lightboxTitle = @js($subjectName)"
                                            class="shrink-0"
                                        >
                                            <img src="{{ $photoUrl }}" alt="Absensi {{ $subjectName }}" class="h-12 w-12 rounded object-cover" />
                                        </button>
                                        <div class="min-w-0 flex-1">
                                            <div class="truncate font-semibold text-zinc-900 dark:text-zinc-100">{{ $subjectName }}</div>
                                            <div class="text-[11px] text-zinc-500">
                                                {{ $att->attendance_date?->format('d M Y') }} &bull; {{ $att->status->label() }}
                                            </div>
                                            <div class="mt-1 flex flex-wrap items-center gap-2 text-[11px]">
                                                <a
                                                    href="https://www.google.com/maps?q={{ $att->latitude }},{{ $att->longitude }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="text-blue-600 underline dark:text-blue-400"
                                                >
                                                    GPS
                                                </a>
                                                @can('monitoring.download')
                                                    <a
                                                        href="{{ route('monitoring.download.attendance-photo', $att) }}"
                                                        class="font-medium text-emerald-700 underline dark:text-emerald-400"
                                                    >
                                                        Unduh Foto
                                                    </a>
                                                @endcan
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @empty
                <div class="rounded-xl border border-dashed border-zinc-300 bg-white p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-400">
                    Tidak ada titik lokasi event yang sesuai filter pencarian.
                </div>
            @endforelse
        </div>

    <!-- Tab 2: Antrean & Paket Arsip ZIP Agregat -->
    @elseif ($activeTab === 'archives')
        <div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <flux:heading size="lg">Antrean &amp; Paket Arsip ZIP Agregat</flux:heading>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        Daftar arsip ZIP gabungan per Titik Lokasi atau per Event (mencakup foto absensi, Berita Acara PDF, dan media item).
                    </p>
                </div>
                <flux:badge size="sm" color="zinc">{{ $recentArchiveJobs->count() }} Arsip</flux:badge>
            </div>

            @if ($recentArchiveJobs->isEmpty())
                <div class="rounded-lg border border-dashed border-zinc-300 p-6 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                    Belum ada permintaan arsip ZIP agregat. Anda dapat membuat antrean ZIP dari tombol pada tab Detail Lokasi &amp; Kegiatan.
                </div>
            @else
                <div class="space-y-2">
                    @foreach ($recentArchiveJobs as $archJob)
                        <div wire:key="arch-job-{{ $archJob->id }}" class="flex flex-col gap-2 rounded-lg border border-zinc-200 p-3 text-xs dark:border-zinc-700 sm:flex-row sm:items-center sm:justify-between">
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <flux:badge size="sm" color="zinc">
                                        {{ $archJob->scope_type === 'location' ? 'ZIP Lokasi' : 'ZIP Event' }}
                                    </flux:badge>
                                    <flux:badge size="sm" :color="$archJob->status->badgeColor()">
                                        {{ $archJob->status->label() }}
                                    </flux:badge>
                                    <span class="font-semibold text-zinc-900 dark:text-zinc-100">
                                        {{ $archJob->event?->code }}
                                        @if ($archJob->eventLocation)
                                            &bull; {{ $archJob->eventLocation->location_code }} ({{ $archJob->eventLocation->location_name }})
                                        @endif
                                    </span>
                                </div>
                                <div class="text-[11px] text-zinc-500 dark:text-zinc-400">
                                    Diminta oleh {{ $archJob->requestedBy?->name ?? '-' }}
                                    &bull; {{ $archJob->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
                                    @if ($archJob->file_size_bytes)
                                        &bull; {{ number_format($archJob->file_size_bytes / 1024, 1) }} KB
                                    @endif
                                </div>
                                @if ($archJob->error_message)
                                    <div class="text-[11px] text-rose-600">{{ $archJob->error_message }}</div>
                                @endif
                            </div>

                            @can('monitoring.download')
                                <div class="flex flex-wrap gap-2">
                                    @if (in_array($archJob->status, [ArchiveExportStatus::Pending, ArchiveExportStatus::Failed], true))
                                        <flux:button size="sm" variant="filled" wire:click="processPendingArchiveJob({{ $archJob->id }})">
                                            Proses Sekarang
                                        </flux:button>
                                    @elseif ($archJob->status === ArchiveExportStatus::Completed && $archJob->file_path)
                                        <flux:button
                                            size="sm"
                                            variant="primary"
                                            icon="archive-box-arrow-down"
                                            :href="route('monitoring.download.archive-job', $archJob)"
                                        >
                                            Unduh ZIP
                                        </flux:button>
                                    @elseif ($archJob->status === ArchiveExportStatus::Completed)
                                        <flux:badge size="sm" color="zinc">Kedaluwarsa</flux:badge>
                                    @endif
                                </div>
                            @endcan
                        </div>
                    @endforeach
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
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-zinc-200 text-xs dark:divide-zinc-700">
                        <thead>
                            <tr class="text-left text-zinc-500 dark:text-zinc-400">
                                <th class="py-2 pr-3 font-medium">Waktu (WIB)</th>
                                <th class="py-2 pr-3 font-medium">Pengunduh</th>
                                <th class="py-2 pr-3 font-medium">Titik Lokasi</th>
                                <th class="py-2 pr-3 font-medium">Jenis</th>
                                <th class="py-2 font-medium">Nama Berkas</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                            @foreach ($recentDownloadLogs as $dlLog)
                                <tr wire:key="dl-log-{{ $dlLog->id }}">
                                    <td class="whitespace-nowrap py-2 pr-3 text-zinc-600 dark:text-zinc-300">
                                        {{ $dlLog->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }}
                                    </td>
                                    <td class="py-2 pr-3">
                                        <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $dlLog->user?->name ?? '-' }}</span>
                                        @if ($dlLog->user && $dlLog->user->roles->isNotEmpty())
                                            <span class="text-[11px] text-zinc-500">({{ $dlLog->user->roles->pluck('name')->join(', ') }})</span>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-3 font-mono text-zinc-700 dark:text-zinc-300">
                                        {{ $dlLog->eventLocation?->location_code ?? '-' }}
                                    </td>
                                    <td class="py-2 pr-3">
                                        <flux:badge size="sm" color="zinc">{{ $dlLog->download_type }}</flux:badge>
                                    </td>
                                    <td class="py-2 font-mono text-[11px] text-zinc-600 dark:text-zinc-300">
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

    <!-- Modal Detail Bukti Kegiatan (Read-Only) -->
    <flux:modal wire:model="showDetailModal" class="max-w-4xl">
        @if ($selectedActivity)
            <div class="space-y-5">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:badge size="sm" color="zinc">{{ $selectedActivity->eventLocation?->location_code }}</flux:badge>
                            <flux:badge size="sm" :color="$selectedActivity->status->badgeColor()">
                                {{ $selectedActivity->status->label() }}
                            </flux:badge>
                        </div>
                        <flux:heading size="lg" class="mt-2">{{ $selectedActivity->title }}</flux:heading>
                        <flux:subheading>
                            {{ $selectedActivity->eventLocation?->event?->name }} &bull; {{ $selectedActivity->eventLocation?->location_name }}
                        </flux:subheading>
                    </div>

                    @can('monitoring.download')
                        @if ($selectedSummary && ($selectedSummary['has_pdf'] || $selectedActivity->documentations->contains(fn ($d) => $d->media->isNotEmpty())))
                            <flux:button
                                size="sm"
                                variant="primary"
                                icon="archive-box-arrow-down"
                                :href="route('monitoring.download.activity-zip', $selectedActivity)"
                            >
                                Unduh Paket ZIP
                            </flux:button>
                        @endif
                    @endcan
                </div>

                @if ($selectedActivity->reviewed_at)
                    <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-3 text-xs dark:border-zinc-700 dark:bg-zinc-800/40">
                        <div>
                            <strong>Pemeriksaan Pengawas:</strong> {{ $selectedActivity->reviewedBy?->name ?? '-' }}
                            ({{ $selectedActivity->reviewed_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB)
                        </div>
                        @if ($selectedActivity->review_notes)
                            <div class="mt-1 text-zinc-600 dark:text-zinc-300">Catatan: {{ $selectedActivity->review_notes }}</div>
                        @endif
                    </div>
                @endif

                <div class="rounded-lg border border-zinc-200 p-3 text-xs dark:border-zinc-700">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <strong>Berita Acara PDF:</strong>
                            {{ $selectedSummary['has_pdf'] ? 'Tersedia' : 'Belum diunggah' }}
                        </div>
                        @if ($selectedSummary['has_pdf'])
                            <div class="flex flex-wrap gap-2">
                                <a
                                    href="{{ asset('storage/'.ltrim($selectedActivity->berita_acara_pdf_path, '/')) }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="font-semibold text-blue-600 underline dark:text-blue-400"
                                >
                                    Pratinjau PDF
                                </a>
                                @can('monitoring.download')
                                    <a
                                        href="{{ route('monitoring.download.berita-acara', $selectedActivity) }}"
                                        class="font-semibold text-emerald-700 underline dark:text-emerald-400"
                                    >
                                        Unduh PDF
                                    </a>
                                @endcan
                            </div>
                        @endif
                    </div>
                </div>

                <div class="max-h-[55vh] space-y-3 overflow-y-auto pr-1">
                    @foreach ($selectedActivity->eventLocation?->items ?? [] as $item)
                        @php
                            $doc = $selectedDocsByItemId->get($item->id);
                        @endphp
                        <div class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                <div>
                                    <span class="font-mono font-semibold">{{ $item->item_code }}</span>
                                    <span class="font-semibold">{{ $item->item_name }}</span>
                                </div>
                                <flux:badge size="sm" :color="$doc && $doc->imageMedia->isNotEmpty() && $doc->videoMedia->isNotEmpty() ? 'green' : 'amber'">
                                    {{ $doc ? 'Terdokumentasi' : 'Belum Ada' }}
                                </flux:badge>
                            </div>

                            @if ($doc)
                                <div class="mt-1.5 flex flex-wrap gap-3 text-[11px] text-zinc-500">
                                    <span>GPS: {{ $doc->latitude }}, {{ $doc->longitude }}</span>
                                    <a
                                        href="https://www.google.com/maps?q={{ $doc->latitude }},{{ $doc->longitude }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="text-blue-600 underline dark:text-blue-400"
                                    >
                                        Buka Peta
                                    </a>
                                </div>

                                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                                    <div class="flex flex-wrap gap-2">
                                        @foreach ($doc->imageMedia as $img)
                                            @php
                                                $imgUrl = asset('storage/'.ltrim($img->file_path, '/'));
                                            @endphp
                                            <div class="space-y-1">
                                                <button type="button" @click="lightboxUrl = @js($imgUrl); lightboxTitle = @js($item->item_name)">
                                                    <img src="{{ $imgUrl }}" class="h-16 w-16 rounded border border-zinc-200 object-cover dark:border-zinc-700" />
                                                </button>
                                                @can('monitoring.download')
                                                    <div>
                                                        <a href="{{ route('monitoring.download.media', $img) }}" class="text-[11px] text-emerald-700 underline dark:text-emerald-400">
                                                            Unduh
                                                        </a>
                                                    </div>
                                                @endcan
                                            </div>
                                        @endforeach
                                    </div>
                                    <div class="space-y-2">
                                        @foreach ($doc->videoMedia as $vid)
                                            <div class="space-y-1">
                                                <video controls preload="metadata" class="h-28 w-full rounded border border-zinc-200 bg-black dark:border-zinc-700">
                                                    <source src="{{ asset('storage/'.ltrim($vid->file_path, '/')) }}" type="{{ $vid->mime_type }}" />
                                                </video>
                                                @can('monitoring.download')
                                                    <div>
                                                        <a href="{{ route('monitoring.download.media', $vid) }}" class="text-[11px] text-emerald-700 underline dark:text-emerald-400">
                                                            Unduh Video
                                                        </a>
                                                    </div>
                                                @endcan
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if ($canViewAdminAuditLogs)
                    <x-activity-audit-timeline :logs="$selectedActivity->auditLogs" />
                @endif

                <div class="flex justify-end">
                    <flux:modal.close>
                        <flux:button variant="filled">Tutup</flux:button>
                    </flux:modal.close>
                </div>
            </div>
        @endif
    </flux:modal>

    <!-- Lightbox Modal Foto -->
    <div
        x-show="lightboxUrl !== null"
        x-cloak
        @keydown.escape.window="lightboxUrl = null"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4"
        @click.self="lightboxUrl = null"
    >
        <div class="relative max-h-[90vh] max-w-4xl overflow-hidden rounded-xl bg-zinc-900 p-3">
            <div class="mb-2 flex items-center justify-between gap-4 text-xs text-zinc-200">
                <span x-text="lightboxTitle" class="font-semibold"></span>
                <button type="button" @click="lightboxUrl = null" class="rounded bg-zinc-700 px-2 py-1 hover:bg-zinc-600">Tutup</button>
            </div>
            <img :src="lightboxUrl" class="max-h-[80vh] w-auto rounded object-contain" />
        </div>
    </div>
</div>
