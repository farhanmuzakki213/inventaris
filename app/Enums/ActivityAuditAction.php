<?php

namespace App\Enums;

enum ActivityAuditAction: string
{
    case Created = 'created';
    case BeritaAcaraUploaded = 'berita_acara_uploaded';
    case ItemDocumented = 'item_documented';
    case Submitted = 'submitted';
    case Resubmitted = 'resubmitted';
    case RevisionRequested = 'revision_requested';
    case Approved = 'approved';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Kegiatan Dibuat',
            self::BeritaAcaraUploaded => 'Berita Acara PDF Diunggah',
            self::ItemDocumented => 'Dokumentasi Item Disimpan',
            self::Submitted => 'Diajukan ke Pengawas',
            self::Resubmitted => 'Diajukan Ulang Setelah Revisi',
            self::RevisionRequested => 'Diminta Revisi Pengawas',
            self::Approved => 'Disetujui (ACC) Pengawas',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Created => 'zinc',
            self::BeritaAcaraUploaded => 'zinc',
            self::ItemDocumented => 'zinc',
            self::Submitted => 'blue',
            self::Resubmitted => 'blue',
            self::RevisionRequested => 'amber',
            self::Approved => 'green',
        };
    }
}
