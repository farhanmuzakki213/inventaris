<?php

namespace App\Services;

use App\Enums\AssignmentRole;
use App\Enums\AttendanceStatus;
use App\Enums\AttendanceSubjectType;
use App\Models\Attendance;
use App\Models\EventLocation;
use App\Models\FieldMember;
use App\Models\User;
use App\Services\Concerns\HandlesGpsAndPublicStorage;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class AttendanceService
{
    use HandlesGpsAndPublicStorage;

    /**
     * Record a daily attendance entry with 1 required photo and GPS coordinates.
     *
     * @param  array{
     *     event_location_id: int,
     *     attendance_date: \DateTimeInterface|string,
     *     subject_type: AttendanceSubjectType|string,
     *     field_member_id?: int|null,
     *     status: AttendanceStatus|string,
     *     notes?: string|null,
     *     photo: UploadedFile|null,
     *     latitude: numeric-string|int|float|null,
     *     longitude: numeric-string|int|float|null,
     *     accuracy_m?: float|int|string|null,
     *     captured_at?: \DateTimeInterface|string|null,
     * }  $payload
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function record(User $actor, array $payload): Attendance
    {
        if (! $actor->can('attendances.create')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mencatat absensi.');
        }

        $locationId = (int) ($payload['event_location_id'] ?? 0);
        $location = EventLocation::find($locationId);

        if ($location === null) {
            throw ValidationException::withMessages([
                'event_location_id' => 'Titik lokasi event tidak ditemukan.',
            ]);
        }

        $subjectType = $payload['subject_type'] instanceof AttendanceSubjectType
            ? $payload['subject_type']
            : AttendanceSubjectType::from((string) ($payload['subject_type'] ?? AttendanceSubjectType::User->value));

        $isCoordinator = $actor->hasRole('koordinator');
        $isSupervisor = $actor->hasRole('pengawas');

        $targetUserId = null;
        $targetFieldMemberId = null;

        if ($subjectType === AttendanceSubjectType::FieldMember) {
            if (! $isCoordinator || ! $actor->hasAccessToEventLocation($locationId, AssignmentRole::Coordinator)) {
                throw new AuthorizationException('Hanya Koordinator lokasi yang dapat mencatat absensi anggota lapangan.');
            }

            $fieldMemberId = (int) ($payload['field_member_id'] ?? 0);
            $fieldMember = FieldMember::query()
                ->where('id', $fieldMemberId)
                ->where('event_location_id', $locationId)
                ->first();

            if ($fieldMember === null) {
                throw ValidationException::withMessages([
                    'field_member_id' => 'Anggota lapangan tidak ditemukan pada titik lokasi terpilih.',
                ]);
            }

            if (! $fieldMember->is_active) {
                throw ValidationException::withMessages([
                    'field_member_id' => 'Anggota lapangan sedang nonaktif.',
                ]);
            }

            $targetFieldMemberId = $fieldMember->id;
        } else {
            $canCoord = $isCoordinator && $actor->hasAccessToEventLocation($locationId, AssignmentRole::Coordinator);
            $canSuper = $isSupervisor && $actor->hasAccessToEventLocation($locationId, AssignmentRole::Supervisor);

            if (! $canCoord && ! $canSuper) {
                throw new AuthorizationException('Anda tidak ditugaskan pada titik lokasi ini.');
            }

            $targetUserId = $actor->id;
        }

        $status = $payload['status'] instanceof AttendanceStatus
            ? $payload['status']
            : AttendanceStatus::from((string) ($payload['status'] ?? AttendanceStatus::Present->value));

        $photo = ($payload['photo'] ?? null) instanceof UploadedFile ? $payload['photo'] : null;
        if ($photo === null) {
            throw ValidationException::withMessages([
                'photo' => 'Foto bukti absensi wajib diunggah.',
            ]);
        }

        $attendanceDate = CarbonImmutable::parse((string) ($payload['attendance_date'] ?? now()->toDateString()))->toDateString();
        $gps = $this->validateAndNormalizeGps($payload);

        $storedPaths = [];

        try {
            return DB::transaction(function () use (
                $actor,
                $location,
                $attendanceDate,
                $subjectType,
                $targetUserId,
                $targetFieldMemberId,
                $status,
                $payload,
                $photo,
                $gps,
                &$storedPaths,
            ): Attendance {
                $directory = sprintf('event-attendances/%s/%s', now()->format('Y/m'), $location->location_code);
                $stored = $this->storePublicFile($photo, $directory, 'jpg', 'image/jpeg');
                $storedPaths[] = $stored['path'];

                $notes = isset($payload['notes']) ? trim((string) $payload['notes']) : '';

                $attendance = Attendance::create([
                    'event_location_id' => $location->id,
                    'attendance_date' => $attendanceDate,
                    'subject_type' => $subjectType,
                    'user_id' => $targetUserId,
                    'field_member_id' => $targetFieldMemberId,
                    'recorded_by_user_id' => $actor->id,
                    'status' => $status,
                    'notes' => $notes !== '' ? $notes : null,
                    'photo_path' => $stored['path'],
                    'latitude' => $gps['latitude'],
                    'longitude' => $gps['longitude'],
                    'accuracy_m' => $gps['accuracy_m'],
                    'captured_at' => $gps['captured_at'],
                ]);

                return $attendance->load(['eventLocation', 'user', 'fieldMember', 'recordedBy']);
            });
        } catch (Throwable $exception) {
            $this->deletePublicFiles($storedPaths);

            throw $exception;
        }
    }
}
