<?php

namespace App\Services;

use App\Enums\ActivityStatus;
use App\Enums\ArchiveExportStatus;
use App\Enums\AttendanceStatus;
use App\Enums\AttendanceSubjectType;
use App\Enums\DocumentationMediaType;
use App\Models\Activity;
use App\Models\ArchiveExportJob;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\EventLocation;
use App\Models\MonitoringDownloadLog;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use ZipArchive;

class MonitoringService
{
    public function __construct(
        protected ActivityDocumentationService $documentationService,
    ) {}

    /**
     * Build aggregated monitoring data grouped by event locations.
     *
     * @return array{
     *     events: Collection<int, Event>,
     *     filterLocations: Collection<int, EventLocation>,
     *     locationsData: Collection<int, array<string, mixed>>,
     *     kpis: array<string, int>,
     * }
     *
     * @throws AuthorizationException
     */
    public function buildMonitoringOverview(
        User $actor,
        ?int $eventId = null,
        ?int $locationId = null,
        string $search = '',
    ): array {
        if (! $actor->can('monitoring.view')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mengakses halaman monitoring.');
        }

        $allAccessibleLocations = $actor->accessibleEventLocations()
            ->with('event')
            ->orderBy('location_code')
            ->get();

        $events = Event::query()
            ->whereIn('id', $allAccessibleLocations->pluck('event_id')->unique())
            ->orderByDesc('start_date')
            ->orderBy('code')
            ->get();

        $filterLocations = $eventId !== null
            ? $allAccessibleLocations->where('event_id', $eventId)->values()
            : $allAccessibleLocations;

        $searchTerm = mb_strtolower(trim($search));

        $locations = $actor->accessibleEventLocations()
            ->with([
                'event',
                'coordinators',
                'supervisors',
                'items',
                'fieldMembers',
            ])
            ->when($eventId !== null, fn (Builder $query) => $query->where('event_id', $eventId))
            ->when($locationId !== null, fn (Builder $query) => $query->whereKey($locationId))
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $like = "%{$searchTerm}%";
                $query->where(function (Builder $subQuery) use ($like): void {
                    $subQuery->whereRaw('LOWER(location_code) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(location_name) LIKE ?', [$like])
                        ->orWhereHas('event', function (Builder $eventQuery) use ($like): void {
                            $eventQuery->whereRaw('LOWER(name) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(code) LIKE ?', [$like]);
                        });
                });
            })
            ->orderBy('event_id')
            ->orderBy('location_code')
            ->get();

        $locationIds = $locations->pluck('id');

        $attendancesByLocation = Attendance::query()
            ->with(['user', 'fieldMember', 'recordedBy'])
            ->whereIn('event_location_id', $locationIds)
            ->orderByDesc('attendance_date')
            ->orderByDesc('captured_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('event_location_id');

        $activitiesByLocation = Activity::query()
            ->with([
                'createdBy',
                'reviewedBy',
                'documentations.item',
                'documentations.media',
                'documentations.uploadedBy',
            ])
            ->whereIn('event_location_id', $locationIds)
            ->orderByDesc('activity_date')
            ->orderByDesc('id')
            ->get()
            ->groupBy('event_location_id');

        $kpis = [
            'total_locations' => $locations->count(),
            'total_attendances' => 0,
            'total_activities' => 0,
            'approved_activities' => 0,
            'submitted_activities' => 0,
            'revision_activities' => 0,
        ];

        $locationsData = $locations->map(function (EventLocation $location) use (
            $attendancesByLocation,
            $activitiesByLocation,
            &$kpis,
        ): array {
            /** @var Collection<int, Attendance> $locationAttendances */
            $locationAttendances = $attendancesByLocation->get($location->id, collect());
            /** @var Collection<int, Activity> $locationActivities */
            $locationActivities = $activitiesByLocation->get($location->id, collect());

            $supervisorIds = $location->supervisors->pluck('id');
            $coordinatorIds = $location->coordinators->pluck('id');

            $attendanceStats = [
                'total' => $locationAttendances->count(),
                'present' => $locationAttendances->where('status', AttendanceStatus::Present)->count(),
                'permission' => $locationAttendances->where('status', AttendanceStatus::Permission)->count(),
                'absent' => $locationAttendances->where('status', AttendanceStatus::Absent)->count(),
                'supervisor_entries' => $locationAttendances
                    ->where('subject_type', AttendanceSubjectType::User)
                    ->filter(fn (Attendance $att): bool => $supervisorIds->contains($att->user_id))
                    ->count(),
                'coordinator_entries' => $locationAttendances
                    ->where('subject_type', AttendanceSubjectType::User)
                    ->filter(fn (Attendance $att): bool => $coordinatorIds->contains($att->user_id))
                    ->count(),
                'field_member_entries' => $locationAttendances
                    ->where('subject_type', AttendanceSubjectType::FieldMember)
                    ->count(),
                'active_field_members' => $location->fieldMembers->where('is_active', true)->count(),
            ];

            $activityRows = $locationActivities->map(function (Activity $activity): array {
                $summary = $this->documentationService->completenessSummary($activity);
                $percentage = $summary['total_items'] > 0
                    ? (int) round(($summary['completed_items'] / $summary['total_items']) * 100)
                    : 0;

                return [
                    'activity' => $activity,
                    'summary' => $summary,
                    'percentage' => $percentage,
                    'has_downloadable_files' => $summary['has_pdf']
                        || $activity->documentations->contains(fn ($doc): bool => $doc->media->isNotEmpty()),
                ];
            });

            $activityStats = [
                'total' => $locationActivities->count(),
                'draft' => $locationActivities->where('status', ActivityStatus::Draft)->count(),
                'submitted' => $locationActivities->where('status', ActivityStatus::Submitted)->count(),
                'needs_revision' => $locationActivities->where('status', ActivityStatus::NeedsRevision)->count(),
                'approved' => $locationActivities->where('status', ActivityStatus::Approved)->count(),
                'pdf_count' => $activityRows->filter(fn (array $row): bool => $row['summary']['has_pdf'])->count(),
            ];

            $kpis['total_attendances'] += $attendanceStats['total'];
            $kpis['total_activities'] += $activityStats['total'];
            $kpis['approved_activities'] += $activityStats['approved'];
            $kpis['submitted_activities'] += $activityStats['submitted'];
            $kpis['revision_activities'] += $activityStats['needs_revision'];

            if ($activityStats['total'] > 0 && $activityStats['approved'] === $activityStats['total']) {
                $readinessStatus = 'ready';
                $readinessLabel = 'Siap / Seluruh Kegiatan ACC';
            } elseif ($activityStats['total'] > 0 || $attendanceStats['total'] > 0) {
                $readinessStatus = 'in_progress';
                $readinessLabel = 'Dalam Progres';
            } else {
                $readinessStatus = 'empty';
                $readinessLabel = 'Belum Ada Data';
            }

            $hasDownloadableLocationFiles = $attendanceStats['total'] > 0
                || $activityRows->contains(fn (array $row): bool => $row['has_downloadable_files']);

            $progress = $this->computeLocationProgress($activityRows);

            return [
                'location' => $location,
                'attendanceStats' => $attendanceStats,
                'attendances' => $locationAttendances,
                'activityStats' => $activityStats,
                'activities' => $activityRows,
                'progress' => $progress,
                'readinessStatus' => $readinessStatus,
                'readinessLabel' => $readinessLabel,
                'hasDownloadableLocationFiles' => $hasDownloadableLocationFiles,
            ];
        });

        $mapMarkers = $locationsData
            ->filter(fn (array $entry): bool => $entry['location']->latitude !== null && $entry['location']->longitude !== null)
            ->map(function (array $entry): array {
                $loc = $entry['location'];

                return [
                    'id' => $loc->id,
                    'event_id' => $loc->event_id,
                    'location_code' => $loc->location_code,
                    'location_name' => $loc->location_name,
                    'event_code' => $loc->event?->code ?? '-',
                    'event_name' => $loc->event?->name ?? '-',
                    'latitude' => (float) $loc->latitude,
                    'longitude' => (float) $loc->longitude,
                    'readiness_status' => $entry['readinessStatus'],
                    'readiness_label' => $entry['readinessLabel'],
                    'attendances_total' => $entry['attendanceStats']['total'],
                    'activities_total' => $entry['activityStats']['total'],
                    'approved_activities' => $entry['activityStats']['approved'],
                    'pdf_count' => $entry['activityStats']['pdf_count'],
                ];
            })
            ->values();

        $accessibleEventIds = $locations->pluck('event_id')->unique()->values();

        $recentArchiveJobs = ArchiveExportJob::query()
            ->with(['requestedBy', 'event', 'eventLocation'])
            ->whereIn('event_id', $events->pluck('id'))
            ->when($eventId !== null, fn (Builder $query) => $query->where('event_id', $eventId))
            ->when($locationId !== null, function (Builder $query) use ($locationId): void {
                $query->where(function (Builder $subQuery) use ($locationId): void {
                    $subQuery->where('event_location_id', $locationId)
                        ->orWhereNull('event_location_id');
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $allArchiveJobs = ArchiveExportJob::query()
            ->with(['requestedBy', 'event', 'eventLocation'])
            ->whereIn('event_id', $events->pluck('id'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $latestEventJobs = $allArchiveJobs
            ->where('scope_type', 'event')
            ->unique('event_id')
            ->keyBy('event_id');

        $latestLocationJobs = $allArchiveJobs
            ->where('scope_type', 'location')
            ->whereNotNull('event_location_id')
            ->unique('event_location_id')
            ->keyBy('event_location_id');

        $archiveEntries = collect();

        if ($locationId === null) {
            $filteredEvents = $events
                ->when($eventId !== null, fn (Collection $col) => $col->where('id', $eventId))
                ->when($searchTerm !== '', function (Collection $col) use ($searchTerm): Collection {
                    return $col->filter(function (Event $ev) use ($searchTerm): bool {
                        return str_contains(mb_strtolower((string) $ev->code), $searchTerm)
                            || str_contains(mb_strtolower((string) $ev->name), $searchTerm);
                    });
                });

            foreach ($filteredEvents as $event) {
                $evLocIds = $allAccessibleLocations->where('event_id', $event->id)->pluck('id');
                $hasFiles = $this->locationIdsHaveDownloadableFiles($evLocIds);
                $latestJob = $latestEventJobs->get($event->id);
                $archiveEntries->push($this->buildArchiveEntry(
                    scopeType: 'event',
                    event: $event,
                    location: null,
                    latestJob: $latestJob,
                    hasDownloadableFiles: $hasFiles,
                ));
            }
        }

        foreach ($locationsData as $entry) {
            /** @var EventLocation $loc */
            $loc = $entry['location'];
            $latestJob = $latestLocationJobs->get($loc->id);
            $archiveEntries->push($this->buildArchiveEntry(
                scopeType: 'location',
                event: $loc->event,
                location: $loc,
                latestJob: $latestJob,
                hasDownloadableFiles: (bool) $entry['hasDownloadableLocationFiles'],
            ));
        }

        $recentDownloadLogs = $actor->hasRole('administrator')
            ? MonitoringDownloadLog::query()
                ->with(['user.roles', 'event', 'eventLocation', 'activity'])
                ->where(function (Builder $query) use ($locationIds, $accessibleEventIds, $locationId): void {
                    $query->whereIn('event_location_id', $locationIds);

                    if ($locationId === null && $accessibleEventIds->isNotEmpty()) {
                        $query->orWhere(function (Builder $eventLogQuery) use ($accessibleEventIds): void {
                            $eventLogQuery->whereNull('event_location_id')
                                ->whereIn('event_id', $accessibleEventIds);
                        });
                    }
                })
                ->when($eventId !== null, fn (Builder $query) => $query->where('event_id', $eventId))
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(15)
                ->get()
            : collect();

        return [
            'events' => $events,
            'filterLocations' => $filterLocations,
            'locationsData' => $locationsData,
            'kpis' => $kpis,
            'mapMarkers' => $mapMarkers,
            'recentArchiveJobs' => $recentArchiveJobs,
            'archiveEntries' => $archiveEntries,
            'recentDownloadLogs' => $recentDownloadLogs,
        ];
    }

    /**
     * Check whether any of the given location IDs have attendance photos, PDFs, or item media.
     *
     * @param  Collection<int, int>  $locationIds
     */
    protected function locationIdsHaveDownloadableFiles(Collection $locationIds): bool
    {
        if ($locationIds->isEmpty()) {
            return false;
        }

        if (Attendance::query()->whereIn('event_location_id', $locationIds)->exists()) {
            return true;
        }

        return Activity::query()
            ->whereIn('event_location_id', $locationIds)
            ->where(function (Builder $query): void {
                $query->where(function (Builder $pdfQuery): void {
                    $pdfQuery->whereNotNull('berita_acara_pdf_path')
                        ->where('berita_acara_pdf_path', '!=', '');
                })->orWhereHas('documentations.media');
            })
            ->exists();
    }

    /**
     * Build a normalized archive row entry for either an Event or an EventLocation.
     *
     * @return array<string, mixed>
     */
    protected function buildArchiveEntry(
        string $scopeType,
        ?Event $event,
        ?EventLocation $location,
        ?ArchiveExportJob $latestJob,
        bool $hasDownloadableFiles,
    ): array {
        $hasValidZip = $latestJob !== null
            && $latestJob->status === ArchiveExportStatus::Completed
            && is_string($latestJob->file_path)
            && $latestJob->file_path !== ''
            && is_file(storage_path('app/private/'.$latestJob->file_path));

        $isPendingOrFailed = $latestJob !== null
            && in_array($latestJob->status, [ArchiveExportStatus::Pending, ArchiveExportStatus::Failed], true);

        $zipStatus = match (true) {
            $hasValidZip => 'available',
            $isPendingOrFailed => 'pending',
            $hasDownloadableFiles => 'ready_to_build',
            default => 'empty',
        };

        return [
            'key' => $scopeType.'-'.($scopeType === 'event' ? ($event?->id ?? 0) : ($location?->id ?? 0)),
            'scope_type' => $scopeType,
            'event' => $event,
            'location' => $location,
            'latest_job' => $latestJob,
            'has_downloadable_files' => $hasDownloadableFiles,
            'has_valid_zip' => $hasValidZip,
            'zip_status' => $zipStatus,
        ];
    }

    /**
     * Compute composite readiness progress for a single event location from item documentation completeness (40%),
     * Berita Acara PDF upload (30%), and Approved (ACC) status (30%).
     *
     * @param  Collection<int, array<string, mixed>>  $activityRows
     * @return array{
     *     item_pct: int,
     *     pdf_pct: int,
     *     acc_pct: int,
     *     progress_pct: int,
     *     pdf_count: int,
     *     approved_activities: int,
     *     total_activities: int,
     * }
     */
    public function computeLocationProgress(Collection $activityRows): array
    {
        $totalActivities = $activityRows->count();
        if ($totalActivities === 0) {
            return [
                'item_pct' => 0,
                'pdf_pct' => 0,
                'acc_pct' => 0,
                'progress_pct' => 0,
                'pdf_count' => 0,
                'approved_activities' => 0,
                'total_activities' => 0,
            ];
        }

        $itemRatios = $activityRows->map(function (array $row): float {
            $totalItems = (int) ($row['summary']['total_items'] ?? 0);
            $completedItems = (int) ($row['summary']['completed_items'] ?? 0);

            return $totalItems > 0 ? min(1.0, $completedItems / $totalItems) : 0.0;
        });

        $pdfCount = $activityRows->filter(
            fn (array $row): bool => (bool) ($row['summary']['has_pdf'] ?? false)
        )->count();
        $approvedCount = $activityRows->filter(
            fn (array $row): bool => $row['activity']->status === ActivityStatus::Approved
        )->count();

        $avgItem = (float) $itemRatios->avg();
        $avgPdf = $pdfCount / $totalActivities;
        $avgAcc = $approvedCount / $totalActivities;

        return [
            'item_pct' => (int) round($avgItem * 100),
            'pdf_pct' => (int) round($avgPdf * 100),
            'acc_pct' => (int) round($avgAcc * 100),
            'progress_pct' => (int) round((($avgItem * 0.40) + ($avgPdf * 0.30) + ($avgAcc * 0.30)) * 100),
            'pdf_count' => $pdfCount,
            'approved_activities' => $approvedCount,
            'total_activities' => $totalActivities,
        ];
    }

    /**
     * Build a downloadable ZIP archive containing the Berita Acara PDF, all item media, and a summary text file.
     *
     * @return array{path: string, filename: string}
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function createActivityZipArchive(User $actor, Activity $activity): array
    {
        if (! $actor->canAny(['monitoring.download', 'activities.download-zip'])) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mengunduh arsip kegiatan.');
        }

        if (! $actor->hasAccessToEventLocation($activity->event_location_id)) {
            throw new AuthorizationException('Anda tidak memiliki akses pada titik lokasi kegiatan ini.');
        }

        $activity->load([
            'eventLocation.event',
            'eventLocation.items',
            'createdBy',
            'reviewedBy',
            'documentations.item',
            'documentations.media',
        ]);

        $disk = Storage::disk('public');
        $hasPdf = is_string($activity->berita_acara_pdf_path)
            && $activity->berita_acara_pdf_path !== ''
            && $disk->exists($activity->berita_acara_pdf_path);

        $mediaFiles = [];
        foreach ($activity->documentations as $doc) {
            $itemCode = Str::slug($doc->item?->item_code ?: 'item-'.$doc->event_location_item_id);
            $itemName = Str::slug($doc->item?->item_name ?: 'dokumentasi');
            $folderName = "02-dokumentasi-item/{$itemCode}-{$itemName}";

            $imgIndex = 1;
            $vidIndex = 1;

            foreach ($doc->media as $media) {
                if (! $disk->exists($media->file_path)) {
                    continue;
                }

                $ext = pathinfo($media->file_path, PATHINFO_EXTENSION) ?: ($media->media_type === DocumentationMediaType::Video ? 'mp4' : 'jpg');
                $prefix = $media->media_type === DocumentationMediaType::Video
                    ? 'video-'.$vidIndex++
                    : 'foto-'.$imgIndex++;

                $mediaFiles[] = [
                    'source' => $disk->path($media->file_path),
                    'entry' => "{$folderName}/{$prefix}.{$ext}",
                ];
            }
        }

        if (! $hasPdf && $mediaFiles === []) {
            throw ValidationException::withMessages([
                'zip' => 'Belum ada berkas PDF atau media dokumentasi yang tersimpan untuk diunduh pada kegiatan ini.',
            ]);
        }

        $tempDir = storage_path('app/private/temp-zips');
        File::ensureDirectoryExists($tempDir);

        $locationSlug = Str::slug($activity->eventLocation?->location_code ?: 'lokasi');
        $downloadFilename = "kegiatan-{$locationSlug}-{$activity->id}.zip";
        $zipPath = $tempDir.DIRECTORY_SEPARATOR.Str::uuid().'-'.$downloadFilename;

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip ZIP kegiatan.');
        }

        try {
            $this->appendActivityEntriesToZip($zip, $activity);
        } finally {
            $zip->close();
        }

        return [
            'path' => $zipPath,
            'filename' => $downloadFilename,
        ];
    }

    /**
     * Append a single activity's summary, Berita Acara PDF, and item media into an open ZipArchive.
     */
    public function appendActivityEntriesToZip(ZipArchive $zip, Activity $activity, string $baseFolder = ''): int
    {
        $activity->loadMissing([
            'eventLocation.event',
            'eventLocation.items',
            'createdBy',
            'reviewedBy',
            'documentations.item',
            'documentations.media',
        ]);

        $prefix = $baseFolder !== '' ? rtrim($baseFolder, '/').'/' : '';
        $disk = Storage::disk('public');
        $locationSlug = Str::slug($activity->eventLocation?->location_code ?: 'lokasi');
        $filesAdded = 0;

        $zip->addFromString($prefix.'00-ringkasan-kegiatan.txt', $this->buildSummaryText($activity));

        if (
            is_string($activity->berita_acara_pdf_path)
            && $activity->berita_acara_pdf_path !== ''
            && $disk->exists($activity->berita_acara_pdf_path)
        ) {
            $zip->addFile(
                $disk->path($activity->berita_acara_pdf_path),
                "{$prefix}01-berita-acara/berita-acara-{$locationSlug}-{$activity->id}.pdf",
            );
            $filesAdded++;
        }

        foreach ($activity->documentations as $doc) {
            $itemCode = Str::slug($doc->item?->item_code ?: 'item-'.$doc->event_location_item_id);
            $itemName = Str::slug($doc->item?->item_name ?: 'dokumentasi');
            $folderName = "{$prefix}02-dokumentasi-item/{$itemCode}-{$itemName}";

            $imgIndex = 1;
            $vidIndex = 1;

            foreach ($doc->media as $media) {
                if (! $disk->exists($media->file_path)) {
                    continue;
                }

                $ext = pathinfo($media->file_path, PATHINFO_EXTENSION)
                    ?: ($media->media_type === DocumentationMediaType::Video ? 'mp4' : 'jpg');
                $mediaPrefix = $media->media_type === DocumentationMediaType::Video
                    ? 'video-'.$vidIndex++
                    : 'foto-'.$imgIndex++;

                $zip->addFile($disk->path($media->file_path), "{$folderName}/{$mediaPrefix}.{$ext}");
                $filesAdded++;
            }
        }

        return $filesAdded;
    }

    protected function buildSummaryText(Activity $activity): string
    {
        $lines = [
            'RINGKASAN DOKUMENTASI KEGIATAN EVENT',
            '====================================',
            'Event          : '.($activity->eventLocation?->event?->name ?? '-').' ('.($activity->eventLocation?->event?->code ?? '-').')',
            'Titik Lokasi   : '.($activity->eventLocation?->location_code ?? '-').' - '.($activity->eventLocation?->location_name ?? '-'),
            'Judul Kegiatan : '.$activity->title,
            'Tanggal        : '.($activity->activity_date?->format('Y-m-d') ?? '-'),
            'Koordinator    : '.($activity->createdBy?->name ?? '-'),
            'Status         : '.$activity->status->label(),
            'Pemeriksa      : '.($activity->reviewedBy?->name ?? '-'),
            'Catatan Review : '.($activity->review_notes ?? '-'),
            '',
            'DOKUMENTASI ITEM:',
        ];

        $docsByItemId = $activity->documentations->keyBy('event_location_item_id');
        foreach ($activity->eventLocation?->items ?? [] as $item) {
            $doc = $docsByItemId->get($item->id);
            $qtyText = trim($item->quantity.' '.($item->unit ?? ''));
            $descText = $item->description ? " | Deskripsi: {$item->description}" : '';
            if ($doc) {
                $imgCount = $doc->media->where('media_type', DocumentationMediaType::Image)->count();
                $vidCount = $doc->media->where('media_type', DocumentationMediaType::Video)->count();
                $lines[] = sprintf(
                    '- %s (%s, Qty: %s%s): Foto=%d, Video=%d, Kondisi=%s',
                    $item->item_code,
                    $item->item_name,
                    $qtyText,
                    $descText,
                    $imgCount,
                    $vidCount,
                    $doc->status_label ?? '-',
                );
            } else {
                $lines[] = "- {$item->item_code} ({$item->item_name}, Qty: {$qtyText}{$descText}): BELUM DIDOKUMENTASIKAN";
            }
        }

        return implode(PHP_EOL, $lines).PHP_EOL;
    }
}
