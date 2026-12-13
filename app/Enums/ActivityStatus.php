<?php

namespace App\Enums;

enum ActivityStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case NeedsRevision = 'needs_revision';
    case Approved = 'approved';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Diajukan',
            self::NeedsRevision => 'Perlu Revisi',
            self::Approved => 'Disetujui (ACC)',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Draft => 'zinc',
            self::Submitted => 'blue',
            self::NeedsRevision => 'amber',
            self::Approved => 'green',
        };
    }
}
