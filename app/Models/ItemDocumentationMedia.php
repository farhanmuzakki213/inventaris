<?php

namespace App\Models;

use App\Enums\DocumentationMediaType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemDocumentationMedia extends Model
{
    use HasFactory;

    protected $table = 'item_documentation_media';

    protected $fillable = [
        'activity_item_documentation_id',
        'media_type',
        'file_path',
        'mime_type',
        'file_size_bytes',
    ];

    protected function casts(): array
    {
        return [
            'media_type' => DocumentationMediaType::class,
            'file_size_bytes' => 'integer',
        ];
    }

    public function documentation(): BelongsTo
    {
        return $this->belongsTo(ActivityItemDocumentation::class, 'activity_item_documentation_id');
    }
}
