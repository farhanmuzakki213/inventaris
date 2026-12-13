<?php

namespace App\Models;

use App\Enums\AssignmentRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventLocation extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_id',
        'location_code',
        'location_name',
        'address',
        'latitude',
        'longitude',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:8',
            'longitude' => 'decimal:8',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(EventLocationAssignment::class);
    }

    public function coordinators(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_location_assignments')
            ->wherePivot('assignment_role', AssignmentRole::Coordinator->value)
            ->withPivot('assignment_role')
            ->withTimestamps();
    }

    public function supervisors(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_location_assignments')
            ->wherePivot('assignment_role', AssignmentRole::Supervisor->value)
            ->withPivot('assignment_role')
            ->withTimestamps();
    }

    public function items(): HasMany
    {
        return $this->hasMany(EventLocationItem::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function fieldMembers(): HasMany
    {
        return $this->hasMany(FieldMember::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }
}
