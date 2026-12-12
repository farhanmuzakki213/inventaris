<?php

namespace App\Models;

use App\Enums\EvidenceMediaType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MovementEvidence extends Model
{
    use HasFactory;

    protected $table = 'movement_evidences';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'stock_movement_id',
        'media_type',
        'file_path',
        'mime_type',
        'file_size_bytes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'media_type' => EvidenceMediaType::class,
            'file_size_bytes' => 'integer',
        ];
    }

    /**
     * Parent stock movement for this evidence attachment.
     */
    public function stockMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class);
    }
}
