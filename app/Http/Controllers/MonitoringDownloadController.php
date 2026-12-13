<?php

namespace App\Http\Controllers;

use App\Enums\ArchiveExportStatus;
use App\Enums\AttendanceSubjectType;
use App\Models\Activity;
use App\Models\ArchiveExportJob;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\EventLocation;
use App\Models\ItemDocumentationMedia;
use App\Models\MonitoringDownloadLog;
use App\Services\ArchiveExportService;
use App\Services\MonitoringService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;

class MonitoringDownloadController extends Controller
{
    public function beritaAcara(Request $request, Activity $activity): BinaryFileResponse
    {
        $user = $request->user();
        abort_unless($user?->can('monitoring.download'), 403);
        abort_unless($user->hasAccessToEventLocation($activity->event_location_id), 403);

        $disk = Storage::disk('public');
        abort_unless(
            is_string($activity->berita_acara_pdf_path)
            && $activity->berita_acara_pdf_path !== ''
            && $disk->exists($activity->berita_acara_pdf_path),
            404,
        );

        $activity->loadMissing('eventLocation');
        $locationSlug = Str::slug($activity->eventLocation?->location_code ?: 'lokasi');
        $filename = "berita-acara-{$locationSlug}-{$activity->id}.pdf";

        $this->recordDownloadLog(
            $request,
            'berita_acara_pdf',
            $filename,
            $activity->eventLocation?->event_id,
            $activity->event_location_id,
            $activity->id,
        );

        return response()->download(
            $disk->path($activity->berita_acara_pdf_path),
            $filename,
            ['Content-Type' => 'application/pdf'],
        );
    }

    public function media(Request $request, ItemDocumentationMedia $media): BinaryFileResponse
    {
        $media->loadMissing('documentation.activity.eventLocation', 'documentation.item');
        $activity = $media->documentation?->activity;

        $user = $request->user();
        abort_unless($user?->can('monitoring.download'), 403);
        abort_unless($activity !== null && $user->hasAccessToEventLocation($activity->event_location_id), 403);

        $disk = Storage::disk('public');
        abort_unless($disk->exists($media->file_path), 404);

        $itemSlug = Str::slug($media->documentation?->item?->item_code ?: 'item');
        $ext = pathinfo($media->file_path, PATHINFO_EXTENSION) ?: 'bin';
        $filename = "{$itemSlug}-{$media->media_type->value}-{$media->id}.{$ext}";

        $this->recordDownloadLog(
            $request,
            'item_media',
            $filename,
            $activity->eventLocation?->event_id,
            $activity->event_location_id,
            $activity->id,
        );

        return response()->download($disk->path($media->file_path), $filename);
    }

    public function attendancePhoto(Request $request, Attendance $attendance): BinaryFileResponse
    {
        $attendance->loadMissing('eventLocation', 'user', 'fieldMember');

        $user = $request->user();
        abort_unless($user?->can('monitoring.download'), 403);
        abort_unless($user->hasAccessToEventLocation($attendance->event_location_id), 403);

        $disk = Storage::disk('public');
        abort_unless($disk->exists($attendance->photo_path), 404);

        $subjectName = $attendance->subject_type === AttendanceSubjectType::User
            ? ($attendance->user?->name ?? 'petugas')
            : ($attendance->fieldMember?->name ?? 'anggota');

        $ext = pathinfo($attendance->photo_path, PATHINFO_EXTENSION) ?: 'jpg';
        $filename = sprintf(
            'absensi-%s-%s-%s.%s',
            Str::slug($attendance->eventLocation?->location_code ?: 'lokasi'),
            Str::slug($subjectName),
            $attendance->attendance_date?->format('Ymd') ?? 'hari',
            $ext,
        );

        $this->recordDownloadLog(
            $request,
            'attendance_photo',
            $filename,
            $attendance->eventLocation?->event_id,
            $attendance->event_location_id,
            null,
        );

        return response()->download($disk->path($attendance->photo_path), $filename);
    }

    public function activityZip(
        Request $request,
        Activity $activity,
        MonitoringService $monitoringService,
    ): BinaryFileResponse|RedirectResponse {
        $user = $request->user();
        abort_unless($user?->can('monitoring.download'), 403);
        abort_unless($user->hasAccessToEventLocation($activity->event_location_id), 403);

        try {
            $archive = $monitoringService->createActivityZipArchive($user, $activity);
        } catch (ValidationException $exception) {
            return redirect()
                ->route('monitoring.index')
                ->withErrors($exception->errors());
        }

        $activity->loadMissing('eventLocation');
        $this->recordDownloadLog(
            $request,
            'activity_zip',
            $archive['filename'],
            $activity->eventLocation?->event_id,
            $activity->event_location_id,
            $activity->id,
        );

        return response()
            ->download($archive['path'], $archive['filename'], ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend(true);
    }

    public function locationZip(
        Request $request,
        EventLocation $location,
        ArchiveExportService $archiveExportService,
    ): BinaryFileResponse|RedirectResponse {
        $user = $request->user();
        abort_unless($user?->can('monitoring.download'), 403);
        abort_unless($user->hasAccessToEventLocation($location), 403);

        try {
            $jobRecord = $archiveExportService->requestLocationArchive($user, $location, queued: false);
        } catch (ValidationException $exception) {
            return redirect()
                ->route('monitoring.index')
                ->withErrors($exception->errors());
        }

        return $this->serveArchiveJobDownload($request, $jobRecord);
    }

    public function eventZip(
        Request $request,
        Event $event,
        ArchiveExportService $archiveExportService,
    ): BinaryFileResponse|RedirectResponse {
        $user = $request->user();
        abort_unless($user?->can('monitoring.download'), 403);

        try {
            $jobRecord = $archiveExportService->requestEventArchive($user, $event, queued: false);
        } catch (ValidationException $exception) {
            return redirect()
                ->route('monitoring.index')
                ->withErrors($exception->errors());
        }

        return $this->serveArchiveJobDownload($request, $jobRecord);
    }

    public function archiveJob(Request $request, ArchiveExportJob $archiveExportJob): BinaryFileResponse
    {
        $user = $request->user();
        abort_unless($user?->can('monitoring.download'), 403);

        if ($archiveExportJob->event_location_id !== null) {
            abort_unless($user->hasAccessToEventLocation($archiveExportJob->event_location_id), 403);
        } else {
            abort_unless(
                $user->accessibleEventLocations()->where('event_id', $archiveExportJob->event_id)->exists(),
                403,
            );
        }

        abort_unless($archiveExportJob->status === ArchiveExportStatus::Completed, 404);

        return $this->serveArchiveJobDownload($request, $archiveExportJob);
    }

    protected function serveArchiveJobDownload(Request $request, ArchiveExportJob $jobRecord): BinaryFileResponse
    {
        $fullPath = is_string($jobRecord->file_path) && $jobRecord->file_path !== ''
            ? storage_path('app/private/'.$jobRecord->file_path)
            : '';

        abort_unless($fullPath !== '' && is_file($fullPath), 404);

        $downloadType = $jobRecord->scope_type === 'location' ? 'location_zip' : 'event_zip';
        $filename = $jobRecord->file_name ?: basename($fullPath);

        $this->recordDownloadLog(
            $request,
            $downloadType,
            $filename,
            $jobRecord->event_id,
            $jobRecord->event_location_id,
            null,
        );

        return response()->download($fullPath, $filename, ['Content-Type' => 'application/zip']);
    }

    protected function recordDownloadLog(
        Request $request,
        string $downloadType,
        string $fileName,
        ?int $eventId,
        ?int $eventLocationId,
        ?int $activityId,
    ): void {
        MonitoringDownloadLog::create([
            'user_id' => $request->user()?->id,
            'event_id' => $eventId,
            'event_location_id' => $eventLocationId,
            'activity_id' => $activityId,
            'download_type' => $downloadType,
            'file_name' => $fileName,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
