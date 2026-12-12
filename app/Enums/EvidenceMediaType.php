<?php

namespace App\Enums;

enum EvidenceMediaType: string
{
    case Image = 'image';
    case Video = 'video';

    /**
     * Get the human-readable Indonesian label for the media type.
     */
    public function label(): string
    {
        return match ($this) {
            self::Image => 'Foto',
            self::Video => 'Video',
        };
    }
}
