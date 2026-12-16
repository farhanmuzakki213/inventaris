<?php

namespace Tests\Feature;

use App\Enums\ArchiveExportStatus;
use App\Enums\AssignmentRole;
use App\Enums\AttendanceStatus;
use App\Enums\AttendanceSubjectType;
use App\Jobs\GenerateAggregateArchiveJob;
use App\Models\ArchiveExportJob;
use App\Models\Event;
use App\Models\MonitoringDownloadLog;
use App\Models\User;
use App\Services\ActivityDocumentationService;
use App\Services\ActivityReviewService;
use App\Services\AttendanceService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;
use ZipArchive;

class MonitoringMapAndAggregateArchiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_monitoring_map_markers_reflect_location_readiness_and_focus_action(): void
    {
        Storage::fake('public');

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $pku2 = $event->locations()->where('location_code', 'PKU-02')->firstOrFail();
        $pku2 = $event->locations()->where('location_code', 'PKU-02')->firstOrFail();

        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $pengawas = User::where('email', 'pengawas@event.test')->firstOrFail();
        $pimpinan = User::where('email', 'pimpinan@event.test')->firstOrFail();

        // PKU-01 becomes ready (1 approved activity); PKU-02 remains empty
        $docService = app(ActivityDocumentationService::class);
        $activity = $docService->createActivity($koordinator, [
            'event_location_id' => $pku1->id,
            'title' => 'Kegiatan Peta Ready',
            'activity_date' => '2026-12-13',
        ]);
        $docService->uploadBeritaAcaraPdf(
            $koordinator,
            $activity,
            UploadedFile::fake()->create('ba.pdf', 200, 'application/pdf'),
        );
        foreach ($pku1->items()->get() as $index => $item) {
            $docService->saveItemDocumentation($koordinator, $activity->fresh(), $item, [
                'photos' => [
                    UploadedFile::fake()->image("p-{$index}-1.jpg"),
                    UploadedFile::fake()->image("p-{$index}-2.jpg"),
                    UploadedFile::fake()->image("p-{$index}-3.jpg"),
                ],
                'videos' => [UploadedFile::fake()->create("v-{$index}.mp4", 400, 'video/mp4')],
                'latitude' => '0.50706770',
                'longitude' => '101.44777930',
            ]);
        }
        $activity = $docService->submitActivity($koordinator, $activity->fresh());
        app(ActivityReviewService::class)->approveActivity($pengawas, $activity, 'OK');

        $this->actingAs($pimpinan);

        $component = Volt::test('dashboard.overview')
            ->assertSee('Peta Sebaran Titik Lokasi Event')
            ->assertSee('Siap / ACC (1)')
            ->assertSee('Belum Ada Data (1)')
            ->assertDispatched('dashboard-map-updated');

        $markers = $component->viewData('mapMarkers')->keyBy('location_code');
        $this->assertSame('ready', $markers['PKU-01']['readiness_status']);
        $this->assertSame('empty', $markers['PKU-02']['readiness_status']);

        Volt::test('monitoring.index', ['locationFilter' => (string) $pku2->id])
            ->assertSet('locationFilter', (string) $pku2->id)
            ->assertDontSee('Kegiatan Peta Ready')
            ->assertSee('PKU-02');
    }

    public function test_aggregate_location_and_event_zip_downloads_and_queue_flow_work(): void
    {
        Storage::fake('public');

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $pku2 = $event->locations()->where('location_code', 'PKU-02')->firstOrFail();
        $pku2 = $event->locations()->where('location_code', 'PKU-02')->firstOrFail();

        $koordinator1 = User::where('email', 'koordinator@event.test')->firstOrFail();
        $koordinator2 = User::factory()->create(['is_active' => true]);
        $koordinator2->assignRole('koordinator');
        $pku2->assignments()->create([
            'user_id' => $koordinator2->id,
            'assignment_role' => AssignmentRole::Coordinator->value,
        ]);

        $ppk = User::where('email', 'ppk@event.test')->firstOrFail();

        // Populate PKU-01 attendance + activity
        app(AttendanceService::class)->record($koordinator1, [
            'event_location_id' => $pku1->id,
            'attendance_date' => '2026-12-13',
            'subject_type' => AttendanceSubjectType::User->value,
            'status' => AttendanceStatus::Present->value,
            'photo' => UploadedFile::fake()->image('absen-pku1.jpg'),
            'latitude' => '0.50706770',
            'longitude' => '101.44777930',
        ]);

        $docService = app(ActivityDocumentationService::class);
        $act1 = $docService->createActivity($koordinator1, [
            'event_location_id' => $pku1->id,
            'title' => 'Sesi Pagi PKU 1',
            'activity_date' => '2026-12-13',
        ]);
        $docService->uploadBeritaAcaraPdf(
            $koordinator1,
            $act1,
            UploadedFile::fake()->create('ba1.pdf', 200, 'application/pdf'),
        );
        foreach ($pku1->items()->get() as $index => $item) {
            $docService->saveItemDocumentation($koordinator1, $act1->fresh(), $item, [
                'photos' => [
                    UploadedFile::fake()->image("p1-{$index}-1.jpg"),
                    UploadedFile::fake()->image("p1-{$index}-2.jpg"),
                    UploadedFile::fake()->image("p1-{$index}-3.jpg"),
                ],
                'videos' => [UploadedFile::fake()->create("v1-{$index}.mp4", 400, 'video/mp4')],
                'latitude' => '0.50706770',
                'longitude' => '101.44777930',
            ]);
        }

        // Populate PKU-02 attendance
        app(AttendanceService::class)->record($koordinator2, [
            'event_location_id' => $pku2->id,
            'attendance_date' => '2026-12-13',
            'subject_type' => AttendanceSubjectType::User->value,
            'status' => AttendanceStatus::Present->value,
            'photo' => UploadedFile::fake()->image('absen-pku2.jpg'),
            'latitude' => '0.46489120',
            'longitude' => '101.38495010',
        ]);

        $this->actingAs($ppk);

        // 1. Direct location ZIP download
        $locResp = $this->get(route('monitoring.download.location-zip', $pku1));
        $locResp->assertOk();
        $locZipPath = $locResp->baseResponse->getFile()->getPathname();

        $locZip = new ZipArchive;
        $this->assertTrue($locZip->open($locZipPath) === true);
        $this->assertNotFalse($locZip->locateName('00-ringkasan-arsip.txt'));
        $this->assertGreaterThanOrEqual(8, $locZip->numFiles);
        $locZip->close();
        @unlink($locZipPath);

        // 2. Direct event ZIP download (contains both PKU-01 and PKU-02 folders)
        $eventResp = $this->get(route('monitoring.download.event-zip', $event));
        $eventResp->assertOk();
        $eventZipPath = $eventResp->baseResponse->getFile()->getPathname();

        $eventZip = new ZipArchive;
        $this->assertTrue($eventZip->open($eventZipPath) === true);
        $entryNames = [];
        for ($i = 0; $i < $eventZip->numFiles; $i++) {
            $entryNames[] = $eventZip->getNameIndex($i);
        }
        $eventZip->close();
        @unlink($eventZipPath);

        $this->assertTrue(collect($entryNames)->contains(fn (string $n): bool => str_starts_with($n, 'pku-01-')));
        $this->assertTrue(collect($entryNames)->contains(fn (string $n): bool => str_starts_with($n, 'pku-02-')));

        // Check download logs recorded location_zip and event_zip (visible to admin only)
        $this->assertSame(
            ['location_zip', 'event_zip'],
            MonitoringDownloadLog::orderBy('id')->pluck('download_type')->all(),
        );

        Volt::test('monitoring.index')
            ->set('activeTab', 'downloads')
            ->assertSet('activeTab', 'locations')
            ->assertDontSee('Riwayat Unduhan Bukti Terbaru');

        $admin = User::where('email', 'admin@event.test')->firstOrFail();
        $this->actingAs($admin);
        Volt::test('monitoring.index')
            ->set('activeTab', 'downloads')
            ->assertSee('Riwayat Unduhan Bukti Terbaru')
            ->assertSee('ZIP Lokasi')
            ->assertSee('ZIP Event');

        // 3. Koordinator can download assigned location ZIP, but not unassigned location or event ZIP
        $this->actingAs($koordinator1);
        $coordLocResp = $this->get(route('monitoring.download.location-zip', $pku1));
        $coordLocResp->assertOk();
        @unlink($coordLocResp->baseResponse->getFile()->getPathname());

        $this->get(route('monitoring.download.location-zip', $pku2))->assertForbidden();
        $this->get(route('monitoring.download.event-zip', $event))->assertForbidden();

        $this->actingAs($ppk);

        // 4. Queued event archive job flow
        Queue::fake();
        Volt::test('monitoring.index')
            ->call('queueEventArchive', $event->id)
            ->assertHasNoErrors();

        Queue::assertPushed(GenerateAggregateArchiveJob::class);

        $pendingJob = ArchiveExportJob::where('status', ArchiveExportStatus::Pending)->latest('id')->firstOrFail();

        Volt::test('monitoring.index')
            ->call('processPendingArchiveJob', $pendingJob->id)
            ->assertHasNoErrors();

        $pendingJob->refresh();
        $this->assertSame(ArchiveExportStatus::Completed, $pendingJob->status);
        $this->assertNotNull($pendingJob->file_path);

        $jobResp = $this->get(route('monitoring.download.archive-job', $pendingJob));
        $jobResp->assertOk();
        @unlink($jobResp->baseResponse->getFile()->getPathname());

        $this->actingAs($koordinator1);
        $this->get(route('monitoring.download.archive-job', $pendingJob))->assertForbidden();
    }

    public function test_in_progress_map_status_and_expired_archive_cleanup(): void
    {
        Storage::fake('public');

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $pku2 = $event->locations()->where('location_code', 'PKU-02')->firstOrFail();
        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $inspektorat = User::where('email', 'inspektorat@event.test')->firstOrFail();

        app(AttendanceService::class)->record($koordinator, [
            'event_location_id' => $pku1->id,
            'attendance_date' => '2026-12-13',
            'subject_type' => AttendanceSubjectType::User->value,
            'status' => AttendanceStatus::Present->value,
            'photo' => UploadedFile::fake()->image('absen-progress.jpg'),
            'latitude' => '0.50706770',
            'longitude' => '101.44777930',
        ]);

        $this->actingAs($inspektorat);

        $component = Volt::test('dashboard.overview')
            ->assertSee('Dalam Progres (1)');

        $markers = $component->viewData('mapMarkers')->keyBy('location_code');
        $this->assertSame('in_progress', $markers['PKU-01']['readiness_status']);
        $this->assertSame('empty', $markers['PKU-02']['readiness_status']);

        $job = app(\App\Services\ArchiveExportService::class)->requestLocationArchive($inspektorat, $pku1, queued: false);
        $fullPath = storage_path('app/private/'.$job->file_path);
        $this->assertFileExists($fullPath);

        // Mark completed_at as older than 24 hours and run cleanup command
        $job->forceFill(['completed_at' => now()->subHours(30)])->save();

        $this->artisan('archives:cleanup', ['--hours' => 24])
            ->assertExitCode(0);

        $job->refresh();
        $this->assertNull($job->file_path);
        $this->assertFileDoesNotExist($fullPath);

        Volt::test('monitoring.index')
            ->set('activeTab', 'archives')
            ->assertSee('Siap Dibuat')
            ->assertSee('Buat &amp; Unduh ZIP', false);
    }

    public function test_monitoring_summary_hides_zip_actions_and_archives_tab_lists_and_filters_events_and_locations(): void
    {
        Storage::fake('public');

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $pku2 = $event->locations()->where('location_code', 'PKU-02')->firstOrFail();
        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $inspektorat = User::where('email', 'inspektorat@event.test')->firstOrFail();

        app(AttendanceService::class)->record($koordinator, [
            'event_location_id' => $pku1->id,
            'attendance_date' => '2026-12-13',
            'subject_type' => AttendanceSubjectType::User->value,
            'status' => AttendanceStatus::Present->value,
            'photo' => UploadedFile::fake()->image('absen-filter.jpg'),
            'latitude' => '0.50706770',
            'longitude' => '101.44777930',
        ]);

        $this->actingAs($inspektorat);

        // 1. Ringkasan tab must not show Antrekan ZIP, Unduh ZIP Lokasi, or Unduh ZIP Event
        $this->get(route('monitoring.index'))
            ->assertOk()
            ->assertSee('Detail Kegiatan')
            ->assertDontSee('Antrekan ZIP')
            ->assertDontSee('Unduh ZIP Lokasi')
            ->assertDontSee('Unduh ZIP Event');

        // 2. Paket Arsip ZIP tab shows all accessible events & locations with status & filters
        Volt::test('monitoring.index')
            ->set('activeTab', 'archives')
            ->assertSee('EV-CPNS-2026')
            ->assertSee('PKU-01')
            ->assertSee('PKU-02')
            ->assertSee('Siap Dibuat')
            ->assertSee('Belum Ada Berkas')
            ->assertSee('Buat &amp; Unduh ZIP', false)
            ->set('archiveTypeFilter', 'event')
            ->assertSee('EV-CPNS-2026')
            ->assertSee('1 Data')
            ->assertDontSee('arch-entry-location-'.$pku1->id)
            ->set('archiveTypeFilter', 'location')
            ->set('archiveStatusFilter', 'empty')
            ->assertSee('PKU-02')
            ->assertDontSee('arch-entry-location-'.$pku1->id);

        // 3. After building location ZIP, status becomes ZIP Tersedia with direct Unduh ZIP button
        $job = app(\App\Services\ArchiveExportService::class)->requestLocationArchive($inspektorat, $pku1, queued: false);

        Volt::test('monitoring.index')
            ->set('activeTab', 'archives')
            ->set('archiveTypeFilter', 'location')
            ->set('archiveStatusFilter', 'available')
            ->assertSee('PKU-01')
            ->assertSee('ZIP Tersedia')
            ->assertSee(route('monitoring.download.archive-job', $job))
            ->assertDontSee('arch-entry-location-'.$pku2->id);

        @unlink(storage_path('app/private/'.$job->file_path));
    }
}
