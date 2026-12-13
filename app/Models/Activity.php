<?php

namespace App\Models;

use App\Enums\ActivityStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Activity extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_location_id',
        'created_by_user_id',
        'title',
        'description',
        'activity_date',
        'status',
        'berita_acara_pdf_path',
        'berita_acara_uploaded_at',
        'reviewed_by_user_id',
        'review_notes',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'activity_date' => 'date',
            'status' => ActivityStatus::class,
            'berita_acara_uploaded_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function eventLocation(): BelongsTo
    {
        return $this->belongsTo(EventLocation::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function documentations(): HasMany
    {
        return $this->hasMany(ActivityItemDocumentation::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(ActivityReviewLog::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
