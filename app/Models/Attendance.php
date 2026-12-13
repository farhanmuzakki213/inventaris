<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use App\Enums\AttendanceSubjectType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_location_id',
        'attendance_date',
        'subject_type',
        'user_id',
        'field_member_id',
        'recorded_by_user_id',
        'status',
        'notes',
        'photo_path',
        'latitude',
        'longitude',
        'accuracy_m',
        'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'subject_type' => AttendanceSubjectType::class,
            'status' => AttendanceStatus::class,
            'latitude' => 'decimal:8',
            'longitude' => 'decimal:8',
            'accuracy_m' => 'float',
            'captured_at' => 'datetime',
        ];
    }

    public function eventLocation(): BelongsTo
    {
        return $this->belongsTo(EventLocation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fieldMember(): BelongsTo
    {
        return $this->belongsTo(FieldMember::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }
}
