<?php

namespace App\Services;

use App\Enums\ArchiveExportStatus;
use App\Enums\AttendanceSubjectType;
use App\Jobs\GenerateAggregateArchiveJob;
use App\Models\ArchiveExportJob;
use App\Models\Event;
use App\Models\EventLocation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
use ZipArchive;

class ArchiveExportService
{
    public function __construct(
        protected MonitoringService $monitoringService,
    ) {}

    /**
     * Request an aggregate ZIP archive for a single event location.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function requestLocationArchive(User $actor, EventLocation $location, bool $queued = false): ArchiveExportJob
    {
        if (! $actor->canAny(['monitoring.download', 'activities.download-zip'])) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mengunduh arsip titik lokasi.');
        }

        if (! $actor->hasAccessToEventLocation($location)) {
            throw new AuthorizationException('Anda tidak memiliki akses pada titik lokasi ini.');
        }

        if (! $this->locationHasDownloadableFiles($location)) {
            throw ValidationException::withMessages([
                'zip' => 'Titik lokasi ini belum memiliki berkas absensi, Berita Acara PDF, atau media item untuk diarsipkan.',
            ]);
        }

        $jobRecord = ArchiveExportJob::create([
            'requested_by_user_id' => $actor->id,
            'scope_type' => 'location',
            'event_id' => $location->event_id,
            'event_location_id' => $location->id,
            'status' => ArchiveExportStatus::Pending,
        ]);

        if ($queued) {
            GenerateAggregateArchiveJob::dispatch($jobRecord->id);
        } else {
            GenerateAggregateArchiveJob::dispatchSync($jobRecord->id);
        }

        return $jobRecord->fresh(['requestedBy', 'event', 'eventLocation']);
    }

    /**
     * Request an aggregate ZIP archive across all accessible locations of an event.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function requestEventArchive(User $actor, Event $event, bool $queued = false): ArchiveExportJob
    {
        if (! $actor->can('monitoring.download')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mengunduh arsip event.');
        }

        $locations = $actor->accessibleEventLocations()
            ->where('event_id', $event->id)
            ->get();

        $hasAnyFile = $locations->contains(
            fn (EventLocation $location): bool => $this->locationHasDownloadableFiles($location),
        );

        if (! $hasAnyFile) {
            throw ValidationException::withMessages([
                'zip' => 'Event ini belum memiliki berkas absensi, Berita Acara PDF, atau media item untuk diarsipkan.',
            ]);
        }

        $jobRecord = ArchiveExportJob::create([
            'requested_by_user_id' => $actor->id,
            'scope_type' => 'event',
            'event_id' => $event->id,
            'event_location_id' => null,
            'status' => ArchiveExportStatus::Pending,
        ]);

        if ($queued) {
            GenerateAggregateArchiveJob::dispatch($jobRecord->id);
        } else {
            GenerateAggregateArchiveJob::dispatchSync($jobRecord->id);
        }

        return $jobRecord->fresh(['requestedBy', 'event', 'eventLocation']);
    }

    /**
     * Build the physical ZIP archive file on disk for the given ArchiveExportJob record.
     */
    public function buildArchiveFile(ArchiveExportJob $jobRecord): ArchiveExportJob
    {
        $jobRecord->update([
            'status' => ArchiveExportStatus::Processing,
            'error_message' => null,
        ]);

        try {
            $jobRecord->load(['requestedBy', 'event', 'eventLocation']);
            $actor = $jobRecord->requestedBy;

            $locations = $jobRecord->scope_type === 'location' && $jobRecord->eventLocation !== null
                ? new EloquentCollection([$jobRecord->eventLocation])
                : ($actor
                    ? $actor->accessibleEventLocations()
                        ->where('event_id', $jobRecord->event_id)
                        ->orderBy('location_code')
                        ->get()
                    : EventLocation::query()
                        ->where('event_id', $jobRecord->event_id)
                        ->orderBy('location_code')
                        ->get());

            $locations->load([
                'event',
                'items',
                'attendances.user',
                'attendances.fieldMember',
                'activities.createdBy',
                'activities.reviewedBy',
                'activities.documentations.item',
                'activities.documentations.media',
            ]);

            $archiveDir = storage_path('app/private/aggregate-archives');
            File::ensureDirectoryExists($archiveDir);

            if ($jobRecord->scope_type === 'location' && $jobRecord->eventLocation !== null) {
                $slug = Str::slug($jobRecord->eventLocation->location_code ?: 'lokasi');
                $downloadFilename = "lokasi-{$slug}-{$jobRecord->id}.zip";
            } else {
                $slug = Str::slug($jobRecord->event?->code ?: 'event');
                $downloadFilename = "event-{$slug}-{$jobRecord->id}.zip";
            }

            $relativePath = 'aggregate-archives/'.Str::uuid().'-'.$downloadFilename;
            $fullZipPath = storage_path('app/private/'.$relativePath);

            $zip = new ZipArchive;
            if ($zip->open($fullZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Gagal membuka berkas ZIP arsip agregat.');
            }

            $publicDisk = Storage::disk('public');
            $filesAdded = 0;

            $summaryLines = [
                'ARSIP AGREGAT MONITORING EVENT',
                '==============================',
                'Cakupan        : '.($jobRecord->scope_type === 'location' ? 'Titik Lokasi' : 'Seluruh Event'),
                'Event          : '.($jobRecord->event?->name ?? '-').' ('.($jobRecord->event?->code ?? '-').')',
                'Waktu Pengemas : '.now('Asia/Jakarta')->format('Y-m-d H:i:s').' WIB',
                '',
                'DAFTAR TITIK LOKASI:',
            ];

            try {
                foreach ($locations as $location) {
                    $locSlug = Str::slug($location->location_code ?: 'loc-'.$location->id);
                    $locFolder = "{$locSlug}-".Str::slug($location->location_name ?: 'lokasi');

                    $locFiles = 0;
                    foreach ($location->attendances as $attendance) {
                        if (! $publicDisk->exists($attendance->photo_path)) {
                            continue;
                        }

                        $subjectName = $attendance->subject_type === AttendanceSubjectType::User
                            ? ($attendance->user?->name ?? 'petugas')
                            : ($attendance->fieldMember?->name ?? 'anggota');
                        $ext = pathinfo($attendance->photo_path, PATHINFO_EXTENSION) ?: 'jpg';
                        $datePart = $attendance->attendance_date?->format('Ymd') ?? 'hari';
                        $entryName = "{$locFolder}/absensi/{$datePart}-".Str::slug($subjectName)."-{$attendance->id}.{$ext}";

                        $zip->addFile($publicDisk->path($attendance->photo_path), $entryName);
                        $locFiles++;
                        $filesAdded++;
                    }

                    foreach ($location->activities as $activity) {
                        $actFolder = "{$locFolder}/kegiatan-{$activity->id}-".Str::slug($activity->title ?: 'kegiatan');
                        $added = $this->monitoringService->appendActivityEntriesToZip($zip, $activity, $actFolder);
                        $locFiles += $added;
                        $filesAdded += $added;
                    }

                    $summaryLines[] = sprintf(
                        '- %s (%s): Absensi=%d, Kegiatan=%d, Total Berkas=%d',
                        $location->location_code,
                        $location->location_name,
                        $location->attendances->count(),
                        $location->activities->count(),
                        $locFiles,
                    );
                }

                if ($filesAdded === 0) {
                    throw new RuntimeException('Tidak ada berkas fisik (foto absensi, PDF, atau media item) yang tersedia pada storage.');
                }

                $zip->addFromString('00-ringkasan-arsip.txt', implode(PHP_EOL, $summaryLines).PHP_EOL);
            } finally {
                $zip->close();
            }

            $jobRecord->update([
                'status' => ArchiveExportStatus::Completed,
                'file_path' => $relativePath,
                'file_name' => $downloadFilename,
                'file_size_bytes' => file_exists($fullZipPath) ? filesize($fullZipPath) : 0,
                'completed_at' => now(),
            ]);

            return $jobRecord->fresh(['requestedBy', 'event', 'eventLocation']);
        } catch (Throwable $exception) {
            if (isset($fullZipPath) && file_exists($fullZipPath)) {
                @unlink($fullZipPath);
            }

            $jobRecord->update([
                'status' => ArchiveExportStatus::Failed,
                'error_message' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    public function locationHasDownloadableFiles(EventLocation $location): bool
    {
        $publicDisk = Storage::disk('public');

        $location->loadMissing(['attendances', 'activities.documentations.media']);

        foreach ($location->attendances as $attendance) {
            if ($publicDisk->exists($attendance->photo_path)) {
                return true;
            }
        }

        foreach ($location->activities as $activity) {
            if (
                is_string($activity->berita_acara_pdf_path)
                && $activity->berita_acara_pdf_path !== ''
                && $publicDisk->exists($activity->berita_acara_pdf_path)
            ) {
                return true;
            }

            foreach ($activity->documentations as $doc) {
                foreach ($doc->media as $media) {
                    if ($publicDisk->exists($media->file_path)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Delete expired aggregate archive ZIP files older than the given hours.
     */
    public function cleanupExpiredArchives(int $olderThanHours = 24): int
    {
        $cutoff = now()->subHours($olderThanHours);
        $deletedCount = 0;

        $expiredJobs = ArchiveExportJob::query()
            ->whereNotNull('file_path')
            ->where(function ($query) use ($cutoff): void {
                $query->where('completed_at', '<=', $cutoff)
                    ->orWhere(function ($subQuery) use ($cutoff): void {
                        $subQuery->whereNull('completed_at')
                            ->where('created_at', '<=', $cutoff);
                    });
            })
            ->get();

        foreach ($expiredJobs as $job) {
            $fullPath = storage_path('app/private/'.$job->file_path);
            if (is_file($fullPath) && @unlink($fullPath)) {
                $deletedCount++;
            }

            $job->update([
                'file_path' => null,
            ]);
        }

        return $deletedCount;
    }
}
