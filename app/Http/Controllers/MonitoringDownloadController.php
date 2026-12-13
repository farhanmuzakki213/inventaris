<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceSubjectType;
use App\Models\Activity;
use App\Models\Attendance;
use App\Models\ItemDocumentationMedia;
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

        return response()
            ->download($archive['path'], $archive['filename'], ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend(true);
    }
}
