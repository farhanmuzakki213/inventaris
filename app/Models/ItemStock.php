<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemStock extends Model
{
    use HasFactory;

    public const CREATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'location_id',
        'item_id',
        'quantity',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
        ];
    }

    /**
     * Location where this stock balance is held.
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * Item associated with this stock balance.
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
