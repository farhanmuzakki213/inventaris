<?php

namespace App\Models;

use App\Enums\DocumentationMediaType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActivityItemDocumentation extends Model
{
    use HasFactory;

    protected $fillable = [
        'activity_id',
        'event_location_item_id',
        'uploaded_by_user_id',
        'status_label',
        'notes',
        'latitude',
        'longitude',
        'accuracy_m',
        'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:8',
            'longitude' => 'decimal:8',
            'accuracy_m' => 'float',
            'captured_at' => 'datetime',
        ];
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(EventLocationItem::class, 'event_location_item_id');
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(ItemDocumentationMedia::class);
    }

    public function imageMedia(): HasMany
    {
        return $this->media()->where('media_type', DocumentationMediaType::Image->value);
    }

    public function videoMedia(): HasMany
    {
        return $this->media()->where('media_type', DocumentationMediaType::Video->value);
    }
}
