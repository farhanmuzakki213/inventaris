<?php

namespace App\Enums;

enum AttendanceSubjectType: string
{
    case User = 'user';
    case FieldMember = 'field_member';

    public function label(): string
    {
        return match ($this) {
            self::User => 'Petugas Akun',
            self::FieldMember => 'Anggota Lapangan',
        };
    }
}
