<?php

namespace App\Jobs;

use App\Models\ArchiveExportJob;
use App\Services\ArchiveExportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateAggregateArchiveJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 300;

    public function __construct(
        public int $archiveExportJobId,
    ) {}

    public function handle(ArchiveExportService $archiveExportService): void
    {
        $jobRecord = ArchiveExportJob::findOrFail($this->archiveExportJobId);
        $archiveExportService->buildArchiveFile($jobRecord);
    }
}
