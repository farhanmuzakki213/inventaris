<?php

namespace App\Enums;

enum MovementType: string
{
    case IN = 'IN';
    case OUT = 'OUT';

    /**
     * Get the human-readable Indonesian label for the movement type.
     */
    public function label(): string
    {
        return match ($this) {
            self::IN => 'Barang Masuk',
            self::OUT => 'Barang Keluar',
        };
    }

    /**
     * Get the Flux badge color for the movement type.
     */
    public function badgeColor(): string
    {
        return match ($this) {
            self::IN => 'green',
            self::OUT => 'amber',
        };
    }
}
