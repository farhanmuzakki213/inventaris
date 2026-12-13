<?php

namespace App\Enums;

enum AssignmentRole: string
{
    case Coordinator = 'coordinator';
    case Supervisor = 'supervisor';

    public function label(): string
    {
        return match ($this) {
            self::Coordinator => 'Koordinator',
            self::Supervisor => 'Pengawas',
        };
    }

    public function spatieRole(): string
    {
        return match ($this) {
            self::Coordinator => 'koordinator',
            self::Supervisor => 'pengawas',
        };
    }
}
