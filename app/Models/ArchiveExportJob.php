<?php

namespace App\Models;

use App\Enums\ArchiveExportStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArchiveExportJob extends Model
{
    use HasFactory;

    protected $fillable = [
        'requested_by_user_id',
        'scope_type',
        'event_id',
        'event_location_id',
        'status',
        'file_path',
        'file_name',
        'file_size_bytes',
        'error_message',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ArchiveExportStatus::class,
            'file_size_bytes' => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function eventLocation(): BelongsTo
    {
        return $this->belongsTo(EventLocation::class);
    }
}
