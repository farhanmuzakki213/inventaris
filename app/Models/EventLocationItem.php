<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventLocationItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_location_id',
        'item_code',
        'item_name',
        'unit',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function eventLocation(): BelongsTo
    {
        return $this->belongsTo(EventLocation::class);
    }

    public function documentations(): HasMany
    {
        return $this->hasMany(ActivityItemDocumentation::class);
    }
}
