<?php

use App\Services\ArchiveExportService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Artisan::command('archives:cleanup {--hours=24 : Hapus file arsip agregat yang lebih lama dari N jam}', function (ArchiveExportService $archiveExportService): void {
    $hours = max(1, (int) $this->option('hours'));
    $deleted = $archiveExportService->cleanupExpiredArchives($hours);
    $this->info("Berhasil membersihkan {$deleted} file arsip agregat yang kedaluwarsa (> {$hours} jam).");
})->purpose('Membersihkan file ZIP arsip agregat kedaluwarsa dari penyimpanan');

Schedule::command('archives:cleanup')->daily();
