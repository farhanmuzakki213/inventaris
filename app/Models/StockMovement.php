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
}
