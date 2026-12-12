<?php

namespace App\Models;

use App\Enums\EvidenceMediaType;
use App\Enums\MovementType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockMovement extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'reference_number',
        'location_id',
        'item_id',
        'user_id',
        'type',
        'quantity',
        'notes',
        'captured_latitude',
        'captured_longitude',
        'location_accuracy_m',
        'captured_at',
        'verified_by',
        'verified_at',
        'verification_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MovementType::class,
            'quantity' => 'decimal:2',
            'captured_latitude' => 'decimal:8',
            'captured_longitude' => 'decimal:8',
            'location_accuracy_m' => 'float',
            'captured_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    /**
     * Location where the movement occurred.
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * Item involved in the movement.
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * User who recorded the movement.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * All photo/video evidences attached to this movement.
     */
    public function evidences(): HasMany
    {
        return $this->hasMany(MovementEvidence::class);
    }

    /**
     * Photo evidences attached to this movement.
     */
    public function imageEvidences(): HasMany
    {
        return $this->evidences()->where('media_type', EvidenceMediaType::Image->value);
    }

    /**
     * Video evidences attached to this movement.
     */
    public function videoEvidences(): HasMany
    {
        return $this->evidences()->where('media_type', EvidenceMediaType::Video->value);
    }

    /**
     * User (PIC / Super Admin) who verified the movement evidence.
     */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Determine whether this movement has been verified.
     */
    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    /**
     * Calculate approximate Haversine distance in meters from the master location coordinates.
     */
    public function distanceFromLocationMeters(): ?float
    {
        if (
            $this->location === null
            || $this->location->latitude === null
            || $this->location->longitude === null
        ) {
            return null;
        }

        $earthRadiusMeters = 6371000;
        $latFrom = deg2rad((float) $this->location->latitude);
        $lonFrom = deg2rad((float) $this->location->longitude);
        $latTo = deg2rad((float) $this->captured_latitude);
        $lonTo = deg2rad((float) $this->captured_longitude);

        $latDelta = $latTo - $latFrom;
        $lonDelta = $lonTo - $lonFrom;

        $angle = 2 * asin(sqrt(
            (sin($latDelta / 2) ** 2)
            + cos($latFrom) * cos($latTo) * (sin($lonDelta / 2) ** 2)
        ));

        return round($angle * $earthRadiusMeters, 1);
    }
}
