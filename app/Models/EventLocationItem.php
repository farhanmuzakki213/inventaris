<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class EventLocationItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'event_location_id',
        'item_code',
        'item_name',
        'quantity',
        'unit',
        'description',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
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

    public static function generateNextCode(EventLocation $location): string
    {
        $prefix = 'ITM-'.Str::upper(trim($location->location_code)).'-';

        $existingCodes = static::query()
            ->where('event_location_id', $location->id)
            ->where('item_code', 'like', $prefix.'%')
            ->pluck('item_code');

        $maxNumber = 0;
        foreach ($existingCodes as $code) {
            $suffix = substr($code, strlen($prefix));
            if (ctype_digit($suffix)) {
                $maxNumber = max($maxNumber, (int) $suffix);
            }
        }

        return $prefix.str_pad((string) ($maxNumber + 1), 3, '0', STR_PAD_LEFT);
    }
}
