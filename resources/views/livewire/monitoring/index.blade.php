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
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public string $eventFilter = '';

    public string $locationFilter = '';

    public string $search = '';

    public bool $showDetailModal = false;

    public ?int $selectedActivityId = null;

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('monitoring.view'), 403);
    }

    public function updatedEventFilter(): void
    {
        $this->locationFilter = '';
    }

    public function focusLocation(int $locationId): void
    {
        $user = Auth::user();
        abort_unless($user?->can('monitoring.view'), 403);

        $location = EventLocation::findOrFail($locationId);
        abort_unless($user->hasAccessToEventLocation($location), 403);

        $this->eventFilter = (string) $location->event_id;
        $this->locationFilter = (string) $location->id;
        $this->search = '';
    }

    public function queueLocationArchive(int $locationId, ArchiveExportService $archiveExportService): void
    {
        $user = Auth::user();
        abort_unless($user?->can('monitoring.download'), 403);

        $location = EventLocation::findOrFail($locationId);

        try {
            $job = $archiveExportService->requestLocationArchive($user, $location, queued: true);
            $message = $job->status === ArchiveExportStatus::Completed
                ? "Arsip ZIP titik lokasi {$location->location_code} selesai dibuat dan siap diunduh."
                : "Permintaan arsip ZIP titik lokasi {$location->location_code} dimasukkan ke antrean.";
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
                ? "Arsip ZIP event {$event->code} selesai dibuat dan siap diunduh."
                : "Permintaan arsip ZIP event {$event->code} dimasukkan ke antrean.";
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

        $mapMarkers = $overview['mapMarkers'];
        $this->dispatch('monitoring-map-updated', markers: $mapMarkers->all());

        $activeEvent = $eventId !== null
            ? $overview['events']->firstWhere('id', $eventId)
            : ($overview['events']->count() === 1 ? $overview['events']->first() : null);

        return [
            'events' => $overview['events'],
            'activeEvent' => $activeEvent,
            'filterLocations' => $overview['filterLocations'],
            'locationsData' => $overview['locationsData'],
            'kpis' => $overview['kpis'],
            'mapMarkers' => $mapMarkers,
            'recentArchiveJobs' => $overview['recentArchiveJobs'],
            'recentDownloadLogs' => $overview['recentDownloadLogs'],
            'canViewAdminAuditLogs' => $canViewAdminAuditLogs,
            'selectedActivity' => $selectedActivity,
            'selectedSummary' => $selectedSummary,
            'selectedDocsByItemId' => $selectedDocsByItemId,
        ];
    }
}; ?>

<div class="space-y-6" x-data="{ lightboxUrl: null, lightboxTitle: '' }">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <flux:heading size="xl">Monitoring &amp; Unduhan Event</flux:heading>
            <flux:subheading>
                Pantau sebaran titik lokasi, progres absensi harian, kelengkapan dokumentasi item, serta Berita Acara &amp; status ACC.
            </flux:subheading>
        </div>

        @can('monitoring.download')
            @if ($activeEvent)
                <div class="flex flex-wrap items-center gap-2">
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
                </div>
            @endif
        @endcan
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

    <!-- KPI Ringkasan -->
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Titik Lokasi Event</div>
            <div class="mt-1 text-2xl font-bold text-zinc-900 dark:text-zinc-100">{{ $kpis['total_locations'] }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total Entri Absensi</div>
            <div class="mt-1 text-2xl font-bold text-zinc-900 dark:text-zinc-100">{{ $kpis['total_attendances'] }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Total Kegiatan</div>
            <div class="mt-1 text-2xl font-bold text-zinc-900 dark:text-zinc-100">{{ $kpis['total_activities'] }}</div>
            <div class="mt-1 text-[11px] text-zinc-500">
                Diajukan: {{ $kpis['submitted_activities'] }} &bull; Revisi: {{ $kpis['revision_activities'] }}
            </div>
        </div>
        <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 dark:border-emerald-800/60 dark:bg-emerald-950/30">
            <div class="text-xs font-medium text-emerald-700 dark:text-emerald-300">Kegiatan Disetujui (ACC)</div>
            <div class="mt-1 text-2xl font-bold text-emerald-900 dark:text-emerald-100">{{ $kpis['approved_activities'] }}</div>
        </div>
    </div>

    <!-- Filter -->
    <div class="grid gap-3 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900 sm:grid-cols-3">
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

    <!-- Peta Sebaran Titik Lokasi Interaktif (Leaflet) -->
    <div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <flux:heading size="lg">Peta Sebaran Titik Lokasi Event</flux:heading>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    Klik marker titik lokasi untuk melihat ringkasan progres dan memfokuskan daftar di bawah.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3 text-xs">
                <span class="inline-flex items-center gap-1.5">
                    <span class="size-2.5 rounded-full bg-emerald-600"></span>
                    Siap / ACC ({{ $mapMarkers->where('readiness_status', 'ready')->count() }})
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <span class="size-2.5 rounded-full bg-blue-600"></span>
                    Dalam Progres ({{ $mapMarkers->where('readiness_status', 'in_progress')->count() }})
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <span class="size-2.5 rounded-full bg-rose-600"></span>
                    Belum Ada Data ({{ $mapMarkers->where('readiness_status', 'empty')->count() }})
                </span>
            </div>
        </div>

        <div
            wire:ignore
            x-data="{
                map: null,
                layerGroup: null,
                markers: @js($mapMarkers->all()),
                initMap() {
                    if (typeof window.L === 'undefined') {
                        setTimeout(() => this.initMap(), 50);
                        return;
                    }
                    if (this.map) {
                        return;
                    }
                    this.map = window.L.map(this.$refs.mapContainer, { scrollWheelZoom: false }).setView([0.5071, 101.4478], 11);
                    window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                        attribution: '&copy; OpenStreetMap contributors',
                        maxZoom: 18,
                    }).addTo(this.map);
                    this.layerGroup = window.L.layerGroup().addTo(this.map);
                    this.renderMarkers();
                },
                updateMarkers(nextMarkers) {
                    this.markers = Array.isArray(nextMarkers) ? nextMarkers : [];
                    if (this.map) {
                        this.renderMarkers();
                    }
                },
                renderMarkers() {
                    if (!this.map || !this.layerGroup) {
                        return;
                    }
                    this.layerGroup.clearLayers();
                    if (!this.markers.length) {
                        return;
                    }
                    const colors = { ready: '#16a34a', in_progress: '#2563eb', empty: '#dc2626' };
                    const bounds = [];
                    this.markers.forEach((m) => {
                        const marker = window.L.circleMarker([m.latitude, m.longitude], {
                            radius: 10,
                            fillColor: colors[m.readiness_status] || '#2563eb',
                            color: '#ffffff',
                            weight: 2,
                            opacity: 1,
                            fillOpacity: 0.92,
                        });
                        const popupEl = document.createElement('div');
                        popupEl.className = 'space-y-1 text-xs';
                        popupEl.innerHTML = `
                            <div class='font-semibold'>${this.escape(m.location_code)} — ${this.escape(m.location_name)}</div>
                            <div class='text-zinc-600'>${this.escape(m.event_name)}</div>
                            <div>Status: <strong>${this.escape(m.readiness_label)}</strong></div>
                            <div>Absensi: ${m.attendances_total} &bull; Kegiatan: ${m.activities_total} (ACC: ${m.approved_activities})</div>
                        `;
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.textContent = 'Fokus Lokasi';
                        btn.className = 'mt-1 rounded bg-zinc-900 px-2 py-1 text-[11px] font-semibold text-white';
                        btn.addEventListener('click', () => $wire.focusLocation(m.id));
                        popupEl.appendChild(btn);
                        marker.bindPopup(popupEl);
                        marker.addTo(this.layerGroup);
                        bounds.push([m.latitude, m.longitude]);
                    });
                    if (bounds.length === 1) {
                        this.map.setView(bounds[0], 14);
                    } else if (bounds.length > 1) {
                        this.map.fitBounds(bounds, { padding: [32, 32] });
                    }
                },
                escape(val) {
                    const div = document.createElement('div');
                    div.textContent = val ?? '';
                    return div.innerHTML;
                }
            }"
            x-init="initMap()"
            x-on:monitoring-map-updated.window="updateMarkers($event.detail?.markers ?? $event.detail?.[0]?.markers ?? [])"
            class="relative overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700"
        >
            <div x-ref="mapContainer" class="z-0 h-72 w-full bg-zinc-100 dark:bg-zinc-800"></div>
        </div>

        @if ($mapMarkers->isEmpty())
            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                Belum ada titik lokasi pada filter saat ini yang memiliki koordinat GPS (latitude &amp; longitude).
            </p>
        @endif
    </div>

    <!-- Daftar Titik Lokasi -->
    <div class="space-y-6">
        @forelse ($locationsData as $entry)
            @php
                $location = $entry['location'];
                $attStats = $entry['attendanceStats'];
                $attendances = $entry['attendances'];
                $actStats = $entry['activityStats'];
                $activities = $entry['activities'];
            @endphp

            <div wire:key="mon-loc-{{ $location->id }}" class="space-y-5 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <!-- Header Titik Lokasi -->
                <div class="flex flex-col gap-3 border-b border-zinc-100 pb-4 dark:border-zinc-800 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:badge size="sm" color="zinc">{{ $location->event?->code }}</flux:badge>
                            <flux:badge size="sm" color="blue">{{ $location->location_code }}</flux:badge>
                            <span class="text-xs text-zinc-500">{{ $location->event?->name }}</span>
                        </div>
                        <flux:heading size="lg" class="mt-1">{{ $location->location_name }}</flux:heading>
                        @if ($location->address)
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $location->address }}</p>
                        @endif
                    </div>

                    <div class="flex flex-col items-start gap-3 lg:items-end">
                        <div class="grid gap-2 text-xs text-zinc-600 dark:text-zinc-300 sm:grid-cols-3">
                            <div class="rounded-lg bg-zinc-50 px-3 py-2 dark:bg-zinc-800/50">
                                <div class="text-[11px] text-zinc-500">Koordinator</div>
                                <div class="font-medium">{{ $location->coordinators->pluck('name')->join(', ') ?: '-' }}</div>
                            </div>
                            <div class="rounded-lg bg-zinc-50 px-3 py-2 dark:bg-zinc-800/50">
                                <div class="text-[11px] text-zinc-500">Pengawas</div>
                                <div class="font-medium">{{ $location->supervisors->pluck('name')->join(', ') ?: '-' }}</div>
                            </div>
                            <div class="rounded-lg bg-zinc-50 px-3 py-2 dark:bg-zinc-800/50">
                                <div class="text-[11px] text-zinc-500">Item Wajib / Anggota</div>
                                <div class="font-medium">{{ $location->items->count() }} Item &bull; {{ $attStats['active_field_members'] }} Anggota</div>
                            </div>
                        </div>

                        @can('monitoring.download')
                            @if ($entry['hasDownloadableLocationFiles'])
                                <div class="flex flex-wrap gap-2">
                                    <flux:button
                                        size="sm"
                                        variant="filled"
                                        icon="clock"
                                        wire:click="queueLocationArchive({{ $location->id }})"
                                    >
                                        Antrekan ZIP Lokasi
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
                </div>

                <!-- 1. Progres Absensi -->
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Progres Absensi Harian</div>
                        <div class="flex flex-wrap gap-1.5">
                            <flux:badge size="sm" color="zinc">Total: {{ $attStats['total'] }}</flux:badge>
                            <flux:badge size="sm" color="green">Hadir: {{ $attStats['present'] }}</flux:badge>
                            <flux:badge size="sm" color="amber">Izin: {{ $attStats['permission'] }}</flux:badge>
                            <flux:badge size="sm" color="red">Tidak Hadir: {{ $attStats['absent'] }}</flux:badge>
                            <flux:badge size="sm" color="blue">Pengawas: {{ $attStats['supervisor_entries'] }}</flux:badge>
                            <flux:badge size="sm" color="blue">Koordinator: {{ $attStats['coordinator_entries'] }}</flux:badge>
                            <flux:badge size="sm" color="zinc">Anggota: {{ $attStats['field_member_entries'] }}</flux:badge>
                        </div>
                    </div>

                    @if ($attendances->isEmpty())
                        <div class="rounded-lg border border-dashed border-zinc-300 p-3 text-xs text-zinc-500 dark:border-zinc-700">
                            Belum ada absensi harian tercatat di titik lokasi ini.
                        </div>
                    @else
                        <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($attendances->take(6) as $att)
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

                <!-- 2. Progres Kegiatan, Dokumentasi Item & Berita Acara -->
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Progres Dokumentasi Kegiatan &amp; Berita Acara</div>
                        <div class="flex flex-wrap gap-1.5">
                            <flux:badge size="sm" color="zinc">Kegiatan: {{ $actStats['total'] }}</flux:badge>
                            <flux:badge size="sm" color="blue">PDF Ada: {{ $actStats['pdf_count'] }}/{{ $actStats['total'] }}</flux:badge>
                            <flux:badge size="sm" color="green">ACC: {{ $actStats['approved'] }}</flux:badge>
                            <flux:badge size="sm" color="amber">Revisi: {{ $actStats['needs_revision'] }}</flux:badge>
                        </div>
                    </div>

                    @if ($activities->isEmpty())
                        <div class="rounded-lg border border-dashed border-zinc-300 p-3 text-xs text-zinc-500 dark:border-zinc-700">
                            Belum ada kegiatan dibuat di titik lokasi ini.
                        </div>
                    @else
                        <div class="space-y-2.5">
                            @foreach ($activities as $row)
                                @php
                                    $activity = $row['activity'];
                                    $summary = $row['summary'];
                                    $percentage = $row['percentage'];
                                @endphp
                                <div wire:key="mon-act-{{ $activity->id }}" class="rounded-lg border border-zinc-200 p-3.5 dark:border-zinc-700">
                                    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                                        <div class="space-y-1.5">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $activity->title }}</span>
                                                <flux:badge size="sm" :color="$activity->status->badgeColor()">
                                                    {{ $activity->status->label() }}
                                                </flux:badge>
                                                <flux:badge size="sm" :color="$summary['has_pdf'] ? 'green' : 'amber'">
                                                    {{ $summary['has_pdf'] ? 'PDF Berita Acara Ada' : 'PDF Belum Ada' }}
                                                </flux:badge>
                                            </div>

                                            <div class="flex flex-wrap items-center gap-3 text-xs text-zinc-500 dark:text-zinc-400">
                                                <span>Tanggal: {{ $activity->activity_date?->format('d M Y') ?? '-' }}</span>
                                                <span>Koordinator: {{ $activity->createdBy?->name ?? '-' }}</span>
                                                <span>Dokumentasi Item: <strong>{{ $summary['completed_items'] }}/{{ $summary['total_items'] }}</strong> ({{ $percentage }}%)</span>
                                            </div>

                                            <div class="h-1.5 w-full max-w-md overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                                                <div class="h-full bg-emerald-600" style="width: {{ $percentage }}%"></div>
                                            </div>
                                        </div>

                                        <div class="flex flex-wrap items-center gap-2">
                                            <flux:button size="sm" variant="filled" icon="eye" wire:click="openActivityDetail({{ $activity->id }})">
                                                Lihat Bukti
                                            </flux:button>

                                            @can('monitoring.download')
                                                @if ($summary['has_pdf'])
                                                    <flux:button
                                                        size="sm"
                                                        variant="filled"
                                                        icon="document-arrow-down"
                                                        :href="route('monitoring.download.berita-acara', $activity)"
                                                    >
                                                        Unduh PDF
                                                    </flux:button>
                                                @endif

                                                @if ($row['has_downloadable_files'])
                                                    <flux:button
                                                        size="sm"
                                                        variant="primary"
                                                        icon="archive-box-arrow-down"
                                                        :href="route('monitoring.download.activity-zip', $activity)"
                                                    >
                                                        Unduh ZIP
                                                    </flux:button>
                                                @endif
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

    <!-- Panel Antrean & Paket Arsip ZIP Agregat -->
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
            <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                Belum ada permintaan arsip ZIP agregat.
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

    @if ($canViewAdminAuditLogs)
        <!-- Panel Riwayat Unduhan Bukti (Khusus Administrator) -->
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
                <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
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
