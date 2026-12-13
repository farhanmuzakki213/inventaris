<?php

namespace App\Models;

use App\Enums\AssignmentRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventLocationAssignment extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_location_id',
        'user_id',
        'assignment_role',
    ];

    protected function casts(): array
    {
        return [
            'assignment_role' => AssignmentRole::class,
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
}
