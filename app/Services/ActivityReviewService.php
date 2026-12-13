<?php

namespace App\Services;

use App\Enums\ActivityAuditAction;
use App\Enums\ActivityStatus;
use App\Enums\AssignmentRole;
use App\Models\Activity;
use App\Models\ActivityReviewLog;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActivityReviewService
{
    public function __construct(
        protected ActivityDocumentationService $documentationService,
    ) {}

    /**
     * Approve (ACC) a submitted activity after verifying completeness.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function approveActivity(User $supervisor, Activity $activity, ?string $notes = null): Activity
    {
        $this->ensureSupervisorCanReview($supervisor, $activity);

        $summary = $this->documentationService->completenessSummary($activity);
        if (! $summary['is_ready_to_submit']) {
            throw ValidationException::withMessages([
                'status' => 'Kegiatan belum dapat di-ACC karena Berita Acara PDF atau dokumentasi seluruh item belum lengkap.',
            ]);
        }

        $trimmedNotes = $notes !== null ? trim($notes) : '';
        if (mb_strlen($trimmedNotes) > 2000) {
            throw ValidationException::withMessages([
                'review_notes' => 'Catatan pemeriksaan maksimal 2000 karakter.',
            ]);
        }

        return DB::transaction(function () use ($supervisor, $activity, $trimmedNotes): Activity {
            $previousStatus = $activity->status;

            $activity->update([
                'status' => ActivityStatus::Approved,
                'reviewed_by_user_id' => $supervisor->id,
                'reviewed_at' => now(),
                'review_notes' => $trimmedNotes !== '' ? $trimmedNotes : null,
            ]);

            ActivityReviewLog::create([
                'activity_id' => $activity->id,
                'actor_user_id' => $supervisor->id,
                'action' => ActivityAuditAction::Approved,
                'from_status' => $previousStatus,
                'to_status' => ActivityStatus::Approved,
                'notes' => $trimmedNotes !== '' ? $trimmedNotes : 'Kegiatan disetujui (ACC) tanpa catatan tambahan.',
                'created_at' => now(),
            ]);

            return $activity->fresh(['eventLocation.event', 'createdBy', 'reviewedBy']);
        });
    }

    /**
     * Return a submitted activity to the coordinator with mandatory revision notes.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function requestRevision(User $supervisor, Activity $activity, string $notes): Activity
    {
        $this->ensureSupervisorCanReview($supervisor, $activity);

        $trimmedNotes = trim($notes);
        if (mb_strlen($trimmedNotes) < 5) {
            throw ValidationException::withMessages([
                'review_notes' => 'Catatan revisi wajib diisi minimal 5 karakter.',
            ]);
        }

        if (mb_strlen($trimmedNotes) > 2000) {
            throw ValidationException::withMessages([
                'review_notes' => 'Catatan revisi maksimal 2000 karakter.',
            ]);
        }

        return DB::transaction(function () use ($supervisor, $activity, $trimmedNotes): Activity {
            $previousStatus = $activity->status;

            $activity->update([
                'status' => ActivityStatus::NeedsRevision,
                'reviewed_by_user_id' => $supervisor->id,
                'reviewed_at' => now(),
                'review_notes' => $trimmedNotes,
            ]);

            ActivityReviewLog::create([
                'activity_id' => $activity->id,
                'actor_user_id' => $supervisor->id,
                'action' => ActivityAuditAction::RevisionRequested,
                'from_status' => $previousStatus,
                'to_status' => ActivityStatus::NeedsRevision,
                'notes' => $trimmedNotes,
                'created_at' => now(),
            ]);

            return $activity->fresh(['eventLocation.event', 'createdBy', 'reviewedBy']);
        });
    }

    /**
     * Ensure the user is an authorized supervisor for the activity's location and the activity is submitted.
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    protected function ensureSupervisorCanReview(User $supervisor, Activity $activity): void
    {
        if (! $supervisor->can('activities.review')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk memeriksa kegiatan.');
        }

        if (! $supervisor->hasAccessToEventLocation($activity->event_location_id, AssignmentRole::Supervisor)) {
            throw new AuthorizationException('Anda tidak ditugaskan sebagai Pengawas pada titik lokasi kegiatan ini.');
        }

        if ($activity->status !== ActivityStatus::Submitted) {
            throw ValidationException::withMessages([
                'status' => 'Hanya kegiatan berstatus Diajukan yang dapat diproses untuk ACC atau Revisi.',
            ]);
        }
    }
}
