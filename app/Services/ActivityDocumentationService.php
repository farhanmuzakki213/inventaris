<?php

namespace App\Services;

use App\Enums\ActivityAuditAction;
use App\Enums\ActivityStatus;
use App\Enums\AssignmentRole;
use App\Enums\DocumentationMediaType;
use App\Models\Activity;
use App\Models\ActivityItemDocumentation;
use App\Models\ActivityReviewLog;
use App\Models\EventLocation;
use App\Models\EventLocationItem;
use App\Models\ItemDocumentationMedia;
use App\Models\User;
use App\Services\Concerns\HandlesGpsAndPublicStorage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class ActivityDocumentationService
{
    use HandlesGpsAndPublicStorage;

    /**
     * Create a new draft activity at an assigned coordinator event location.
     *
     * @param  array{
     *     event_location_id: int,
     *     title: string,
     *     description?: string|null,
     *     activity_date?: \DateTimeInterface|string|null,
     * }  $payload
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function createActivity(User $actor, array $payload): Activity
    {
        if (! $actor->can('activities.create')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk membuat kegiatan.');
        }

        $locationId = (int) ($payload['event_location_id'] ?? 0);
        if (! EventLocation::whereKey($locationId)->exists()) {
            throw ValidationException::withMessages([
                'event_location_id' => 'Titik lokasi event tidak ditemukan.',
            ]);
        }

        if (! $actor->hasAccessToEventLocation($locationId, AssignmentRole::Coordinator)) {
            throw new AuthorizationException('Anda tidak ditugaskan sebagai Koordinator pada titik lokasi ini.');
        }

        $title = trim((string) ($payload['title'] ?? ''));
        if ($title === '') {
            throw ValidationException::withMessages([
                'title' => 'Judul kegiatan wajib diisi.',
            ]);
        }

        $description = isset($payload['description']) ? trim((string) $payload['description']) : '';

        return DB::transaction(function () use ($actor, $locationId, $title, $description, $payload): Activity {
            $activity = Activity::create([
                'event_location_id' => $locationId,
                'created_by_user_id' => $actor->id,
                'title' => $title,
                'description' => $description !== '' ? $description : null,
                'activity_date' => $payload['activity_date'] ?: now('Asia/Jakarta')->toDateString(),
                'status' => ActivityStatus::Draft,
            ]);

            $this->recordAuditLog(
                $activity,
                $actor,
                ActivityAuditAction::Created,
                null,
                ActivityStatus::Draft,
                "Kegiatan \"{$title}\" dibuat.",
            );

            return $activity;
        });
    }

    /**
     * Upload or replace the Berita Acara PDF file for a draft/needs_revision activity.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function uploadBeritaAcaraPdf(User $actor, Activity $activity, ?UploadedFile $pdfFile): Activity
    {
        $this->ensureCoordinatorCanEditActivity($actor, $activity);

        if ($pdfFile === null) {
            throw ValidationException::withMessages([
                'beritaAcaraPdf' => 'Berkas Berita Acara PDF wajib dipilih.',
            ]);
        }

        $ext = strtolower($pdfFile->getClientOriginalExtension() ?: ($pdfFile->extension() ?? ''));
        $mime = strtolower((string) ($pdfFile->getMimeType() ?? $pdfFile->getClientMimeType() ?? ''));
        if ($ext !== 'pdf' && $mime !== 'application/pdf') {
            throw ValidationException::withMessages([
                'beritaAcaraPdf' => 'Berita Acara harus berupa berkas PDF (application/pdf).',
            ]);
        }

        $storedPaths = [];
        $oldPath = $activity->berita_acara_pdf_path;

        try {
            $updated = DB::transaction(function () use ($actor, $activity, $pdfFile, &$storedPaths): Activity {
                $directory = sprintf('event-activities/%d/berita-acara', $activity->id);
                $stored = $this->storePublicFile($pdfFile, $directory, 'pdf', 'application/pdf');
                $storedPaths[] = $stored['path'];

                $activity->update([
                    'berita_acara_pdf_path' => $stored['path'],
                    'berita_acara_uploaded_at' => now(),
                ]);

                $this->recordAuditLog(
                    $activity,
                    $actor,
                    ActivityAuditAction::BeritaAcaraUploaded,
                    $activity->status,
                    $activity->status,
                    $pdfFile->getClientOriginalName() ?: 'Berita Acara PDF diunggah.',
                    ['file_path' => $stored['path']],
                );

                return $activity->fresh();
            });

            if (is_string($oldPath) && $oldPath !== '' && $oldPath !== $updated->berita_acara_pdf_path) {
                $this->deletePublicFiles([$oldPath]);
            }

            return $updated;
        } catch (Throwable $exception) {
            $this->deletePublicFiles($storedPaths);

            throw $exception;
        }
    }

    /**
     * Save or update documentation for a single item in an activity (min 1 photo, min 1 video, and GPS).
     *
     * @param  array{
     *     status_label?: string|null,
     *     notes?: string|null,
     *     photos?: array<int, UploadedFile>,
     *     videos?: array<int, UploadedFile>,
     *     remove_media_ids?: array<int, int|string>,
     *     latitude: numeric-string|int|float|null,
     *     longitude: numeric-string|int|float|null,
     *     accuracy_m?: float|int|string|null,
     *     captured_at?: \DateTimeInterface|string|null,
     * }  $payload
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function saveItemDocumentation(
        User $actor,
        Activity $activity,
        EventLocationItem $item,
        array $payload,
    ): ActivityItemDocumentation {
        $this->ensureCoordinatorCanEditActivity($actor, $activity);

        if ((int) $item->event_location_id !== (int) $activity->event_location_id) {
            throw ValidationException::withMessages([
                'item' => 'Item yang dipilih tidak termasuk dalam titik lokasi kegiatan ini.',
            ]);
        }

        $gps = $this->validateAndNormalizeGps($payload);

        $newPhotos = array_values(array_filter(
            $payload['photos'] ?? [],
            fn (mixed $file): bool => $file instanceof UploadedFile,
        ));

        $newVideos = array_values(array_filter(
            $payload['videos'] ?? [],
            fn (mixed $file): bool => $file instanceof UploadedFile,
        ));

        $removeMediaIds = collect($payload['remove_media_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        $existingDoc = ActivityItemDocumentation::query()
            ->with('media')
            ->where('activity_id', $activity->id)
            ->where('event_location_item_id', $item->id)
            ->first();

        $remainingExistingPhotos = $existingDoc
            ? $existingDoc->media
                ->where('media_type', DocumentationMediaType::Image)
                ->whereNotIn('id', $removeMediaIds)
                ->count()
            : 0;

        $remainingExistingVideos = $existingDoc
            ? $existingDoc->media
                ->where('media_type', DocumentationMediaType::Video)
                ->whereNotIn('id', $removeMediaIds)
                ->count()
            : 0;

        $finalPhotoCount = $remainingExistingPhotos + count($newPhotos);
        $finalVideoCount = $remainingExistingVideos + count($newVideos);

        if ($finalPhotoCount < 1) {
            throw ValidationException::withMessages([
                'photos' => 'Setiap item wajib memiliki minimal 1 foto bukti.',
            ]);
        }

        if ($finalPhotoCount > 10) {
            throw ValidationException::withMessages([
                'photos' => 'Maksimal 10 foto bukti per item.',
            ]);
        }

        if ($finalVideoCount < 1) {
            throw ValidationException::withMessages([
                'videos' => 'Setiap item wajib memiliki minimal 1 video bukti.',
            ]);
        }

        if ($finalVideoCount > 3) {
            throw ValidationException::withMessages([
                'videos' => 'Maksimal 3 video bukti per item.',
            ]);
        }

        $storedPaths = [];
        $pathsToDeleteAfterCommit = [];

        try {
            $doc = DB::transaction(function () use (
                $actor,
                $activity,
                $item,
                $payload,
                $gps,
                $newPhotos,
                $newVideos,
                $removeMediaIds,
                $existingDoc,
                $finalPhotoCount,
                $finalVideoCount,
                &$storedPaths,
                &$pathsToDeleteAfterCommit,
            ): ActivityItemDocumentation {
                $statusLabel = isset($payload['status_label']) ? trim((string) $payload['status_label']) : '';
                $notes = isset($payload['notes']) ? trim((string) $payload['notes']) : '';

                $doc = ActivityItemDocumentation::updateOrCreate(
                    [
                        'activity_id' => $activity->id,
                        'event_location_item_id' => $item->id,
                    ],
                    [
                        'uploaded_by_user_id' => $actor->id,
                        'status_label' => $statusLabel !== '' ? $statusLabel : null,
                        'notes' => $notes !== '' ? $notes : null,
                        'latitude' => $gps['latitude'],
                        'longitude' => $gps['longitude'],
                        'accuracy_m' => $gps['accuracy_m'],
                        'captured_at' => $gps['captured_at'],
                    ],
                );

                if ($existingDoc && $removeMediaIds->isNotEmpty()) {
                    $mediaToRemove = $existingDoc->media->whereIn('id', $removeMediaIds);
                    foreach ($mediaToRemove as $media) {
                        $pathsToDeleteAfterCommit[] = $media->file_path;
                        $media->delete();
                    }
                }

                $directory = sprintf('event-activities/%d/items/%d', $activity->id, $item->id);

                foreach ($newPhotos as $photo) {
                    $stored = $this->storePublicFile($photo, $directory, 'jpg', 'image/jpeg');
                    $storedPaths[] = $stored['path'];

                    ItemDocumentationMedia::create([
                        'activity_item_documentation_id' => $doc->id,
                        'media_type' => DocumentationMediaType::Image,
                        'file_path' => $stored['path'],
                        'mime_type' => $stored['mime_type'],
                        'file_size_bytes' => $stored['size'],
                    ]);
                }

                foreach ($newVideos as $video) {
                    $stored = $this->storePublicFile($video, $directory, 'mp4', 'video/mp4');
                    $storedPaths[] = $stored['path'];

                    ItemDocumentationMedia::create([
                        'activity_item_documentation_id' => $doc->id,
                        'media_type' => DocumentationMediaType::Video,
                        'file_path' => $stored['path'],
                        'mime_type' => $stored['mime_type'],
                        'file_size_bytes' => $stored['size'],
                    ]);
                }

                $this->recordAuditLog(
                    $activity,
                    $actor,
                    ActivityAuditAction::ItemDocumented,
                    $activity->status,
                    $activity->status,
                    "Item {$item->item_code} — {$item->item_name} ({$finalPhotoCount} foto, {$finalVideoCount} video).",
                    [
                        'item_id' => $item->id,
                        'item_code' => $item->item_code,
                        'photo_count' => $finalPhotoCount,
                        'video_count' => $finalVideoCount,
                    ],
                );

                return $doc->load(['item', 'media']);
            });

            $this->deletePublicFiles($pathsToDeleteAfterCommit);

            return $doc;
        } catch (Throwable $exception) {
            $this->deletePublicFiles($storedPaths);

            throw $exception;
        }
    }

    /**
     * Submit a complete activity (PDF + all location items documented with photo, video, GPS) for supervisor review.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function submitActivity(User $actor, Activity $activity): Activity
    {
        if (! $actor->can('activities.submit')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mengajukan kegiatan.');
        }

        if (! $actor->hasAccessToEventLocation($activity->event_location_id, AssignmentRole::Coordinator)) {
            throw new AuthorizationException('Anda tidak ditugaskan sebagai Koordinator pada titik lokasi ini.');
        }

        if (! in_array($activity->status, [ActivityStatus::Draft, ActivityStatus::NeedsRevision], true)) {
            throw ValidationException::withMessages([
                'submit' => 'Hanya kegiatan berstatus Draft atau Perlu Revisi yang dapat diajukan.',
            ]);
        }

        $summary = $this->completenessSummary($activity);

        if (! $summary['is_ready_to_submit']) {
            $errors = [];

            if (! $summary['has_pdf']) {
                $errors[] = 'Berita Acara PDF belum diunggah.';
            }

            if ($summary['total_items'] === 0) {
                $errors[] = 'Titik lokasi ini belum memiliki daftar item yang ditetapkan Administrator.';
            }

            if ($summary['missing_items'] !== []) {
                $errors[] = 'Item belum lengkap: '.implode(', ', $summary['missing_items']).'.';
            }

            throw ValidationException::withMessages([
                'submit' => implode(' ', $errors),
            ]);
        }

        $previousStatus = $activity->status;
        $auditAction = $previousStatus === ActivityStatus::NeedsRevision
            ? ActivityAuditAction::Resubmitted
            : ActivityAuditAction::Submitted;

        return DB::transaction(function () use ($actor, $activity, $previousStatus, $auditAction): Activity {
            $activity->update([
                'status' => ActivityStatus::Submitted,
            ]);

            $this->recordAuditLog(
                $activity,
                $actor,
                $auditAction,
                $previousStatus,
                ActivityStatus::Submitted,
                $auditAction === ActivityAuditAction::Resubmitted
                    ? 'Kegiatan diajukan ulang ke Pengawas setelah perbaikan revisi.'
                    : 'Kegiatan diajukan untuk pemeriksaan Pengawas.',
            );

            return $activity->fresh();
        });
    }

    /**
     * Compute completeness metrics for an activity against all items configured for its location.
     *
     * @return array{
     *     total_items: int,
     *     completed_items: int,
     *     has_pdf: bool,
     *     is_ready_to_submit: bool,
     *     missing_items: array<int, string>,
     * }
     */
    public function completenessSummary(Activity $activity): array
    {
        $items = EventLocationItem::query()
            ->where('event_location_id', $activity->event_location_id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $docsByItemId = ActivityItemDocumentation::query()
            ->withCount(['imageMedia', 'videoMedia'])
            ->where('activity_id', $activity->id)
            ->get()
            ->keyBy('event_location_item_id');

        $completedCount = 0;
        $missingItems = [];

        foreach ($items as $item) {
            $doc = $docsByItemId->get($item->id);
            $isItemComplete = $doc !== null
                && $doc->latitude !== null
                && $doc->longitude !== null
                && $doc->image_media_count >= 1
                && $doc->video_media_count >= 1;

            if ($isItemComplete) {
                $completedCount++;
            } else {
                $missingItems[] = "{$item->item_code} ({$item->item_name})";
            }
        }

        $hasPdf = is_string($activity->berita_acara_pdf_path)
            && $activity->berita_acara_pdf_path !== ''
            && Storage::disk('public')->exists($activity->berita_acara_pdf_path);

        return [
            'total_items' => $items->count(),
            'completed_items' => $completedCount,
            'has_pdf' => $hasPdf,
            'is_ready_to_submit' => $hasPdf && $items->count() > 0 && $completedCount === $items->count(),
            'missing_items' => $missingItems,
        ];
    }

    /**
     * Ensure the actor is a coordinator of the activity's location and the activity is editable.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    protected function ensureCoordinatorCanEditActivity(User $actor, Activity $activity): void
    {
        if (! $actor->can('activities.create')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mengubah kegiatan.');
        }

        if (! $actor->hasAccessToEventLocation($activity->event_location_id, AssignmentRole::Coordinator)) {
            throw new AuthorizationException('Anda tidak ditugaskan sebagai Koordinator pada titik lokasi ini.');
        }

        if (! in_array($activity->status, [ActivityStatus::Draft, ActivityStatus::NeedsRevision], true)) {
            throw ValidationException::withMessages([
                'activity' => 'Kegiatan yang sudah diajukan atau disetujui tidak dapat diubah.',
            ]);
        }
    }

    /**
     * Append a chronological audit log entry for an activity.
     *
     * @param  array<string, mixed>|null  $metadata
     */
    protected function recordAuditLog(
        Activity $activity,
        User $actor,
        ActivityAuditAction $action,
        ?ActivityStatus $fromStatus,
        ?ActivityStatus $toStatus,
        ?string $notes = null,
        ?array $metadata = null,
    ): void {
        ActivityReviewLog::create([
            'activity_id' => $activity->id,
            'actor_user_id' => $actor->id,
            'action' => $action,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'notes' => $notes,
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }
}
