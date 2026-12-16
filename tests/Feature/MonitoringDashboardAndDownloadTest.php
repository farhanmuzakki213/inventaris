<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\AttendanceSubjectType;
use App\Models\Activity;
use App\Models\Event;
use App\Models\ItemDocumentationMedia;
use App\Models\User;
use App\Services\ActivityDocumentationService;
use App\Services\ActivityReviewService;
use App\Services\AttendanceService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;
use ZipArchive;

class MonitoringDashboardAndDownloadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_monitoring_page_is_accessible_by_executives_and_admin_only(): void
    {
        foreach (['pimpinan@event.test', 'inspektorat@event.test', 'ppk@event.test', 'admin@event.test'] as $email) {
            $user = User::where('email', $email)->firstOrFail();
            $this->actingAs($user)
                ->get(route('monitoring.index'))
                ->assertOk()
                ->assertSee('PKU-01')
                ->assertSee('PKU-02');
        }

        foreach (['koordinator@event.test', 'pengawas@event.test'] as $email) {
            $user = User::where('email', $email)->firstOrFail();
            $this->actingAs($user)
                ->get(route('monitoring.index'))
                ->assertForbidden();
        }
    }

    public function test_monitoring_displays_progress_and_supports_individual_and_zip_downloads(): void
    {
        Storage::fake('public');

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $pku2 = $event->locations()->where('location_code', 'PKU-02')->firstOrFail();

        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $pengawas = User::where('email', 'pengawas@event.test')->firstOrFail();
        $pimpinan = User::where('email', 'pimpinan@event.test')->firstOrFail();

        $attendance = app(AttendanceService::class)->record($koordinator, [
            'event_location_id' => $pku1->id,
            'attendance_date' => '2026-12-13',
            'subject_type' => AttendanceSubjectType::User->value,
            'status' => AttendanceStatus::Present->value,
            'photo' => UploadedFile::fake()->image('absen-koor.jpg'),
            'latitude' => '0.50706770',
            'longitude' => '101.44777930',
        ]);

        $docService = app(ActivityDocumentationService::class);
        $activity = $docService->createActivity($koordinator, [
            'event_location_id' => $pku1->id,
            'title' => 'Pembukaan Ujian CAT Sesi Pagi',
            'activity_date' => '2026-12-13',
        ]);

        $docService->uploadBeritaAcaraPdf(
            $koordinator,
            $activity,
            UploadedFile::fake()->create('berita-acara.pdf', 300, 'application/pdf'),
        );

        foreach ($pku1->items()->get() as $index => $item) {
            $docService->saveItemDocumentation($koordinator, $activity->fresh(), $item, [
                'status_label' => 'Baik',
                'photos' => [
                    UploadedFile::fake()->image("item-{$index}-1.jpg"),
                    UploadedFile::fake()->image("item-{$index}-2.jpg"),
                    UploadedFile::fake()->image("item-{$index}-3.jpg"),
                ],
                'videos' => [UploadedFile::fake()->create("item-{$index}.mp4", 512, 'video/mp4')],
                'latitude' => '0.50706770',
                'longitude' => '101.44777930',
            ]);
        }

        $activity = $docService->submitActivity($koordinator, $activity->fresh());
        $activity = app(ActivityReviewService::class)->approveActivity($pengawas, $activity, 'Sudah lengkap');

        $media = ItemDocumentationMedia::firstOrFail();

        // Filter, ringkasan lokasi, dan navigasi ke kegiatan titik lokasi sebagai Pimpinan BKN
        $this->actingAs($pimpinan);

        Volt::test('monitoring.index')
            ->assertSee('Titik Lokasi')
            ->assertSee('Petugas & Cakupan')
            ->assertSee('Progres & Absensi')
            ->assertSee('Progres Kesiapan Lokasi')
            ->assertSee('Pengawas Lapangan')
            ->assertSee('Koordinator Lapangan')
            ->assertSee('100%')
            ->assertSee('0%')
            ->assertSee('Detail Kegiatan')
            ->assertDontSee('Unduh ZIP Lokasi')
            ->assertDontSee('Pembukaan Ujian CAT Sesi Pagi')
            ->set('locationFilter', (string) $pku2->id)
            ->assertSee('0%')
            ->assertDontSee('100%')
            ->set('locationFilter', (string) $pku1->id)
            ->assertSee('100%')
            ->assertSee('Detail Kegiatan');

        // Halaman kegiatan titik lokasi terfilter (?location=) dan halaman detail kegiatan utuh beserta tombol unduh
        $this->get(route('activities.index', ['location' => $pku1->id]))
            ->assertOk()
            ->assertSee('Pembukaan Ujian CAT Sesi Pagi')
            ->assertSee('Disetujui (ACC)')
            ->assertDontSee('Unduh ZIP Lokasi');

        $this->get(route('activities.index', ['location' => $pku2->id]))
            ->assertOk()
            ->assertDontSee('Pembukaan Ujian CAT Sesi Pagi');

        $this->get(route('activities.show', $activity))
            ->assertOk()
            ->assertSee('Pembukaan Ujian CAT Sesi Pagi')
            ->assertDontSee('Unduh PDF')
            ->assertSee('Buka PDF di Tab Baru')
            ->assertSee('Pratinjau Berita Acara PDF')
            ->assertSee('Unduh ZIP Kegiatan');

        // Individual file downloads
        $this->get(route('monitoring.download.media', $media))
            ->assertOk()
            ->assertDownload();

        $this->get(route('monitoring.download.attendance-photo', $attendance))
            ->assertOk()
            ->assertDownload();

        // ZIP archive download & content verification
        $zipResponse = $this->get(route('monitoring.download.activity-zip', $activity));
        $zipResponse->assertOk()
            ->assertDownload("kegiatan-pku-01-{$activity->id}.zip");

        $zipPath = $zipResponse->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);
        $this->assertNotFalse($zip->locateName('00-ringkasan-kegiatan.txt'));
        $this->assertNotFalse($zip->locateName("01-berita-acara/berita-acara-pku-01-{$activity->id}.pdf"));
        $this->assertGreaterThanOrEqual(8, $zip->numFiles); // summary + pdf + 3 photos + 3 videos
        $zip->close();
        @unlink($zipPath);

        // Koordinator can download activity ZIP & location ZIP for assigned location, but not media/attendance endpoints
        $this->actingAs($koordinator);
        $this->get(route('activities.index'))
            ->assertOk()
            ->assertSee('Unduh ZIP Lokasi')
            ->assertDontSee(route('monitoring.download.activity-zip', $activity));

        $coordZipResponse = $this->get(route('monitoring.download.activity-zip', $activity));
        $coordZipResponse->assertOk();
        @unlink($coordZipResponse->baseResponse->getFile()->getPathname());

        $this->get(route('monitoring.download.media', $media))->assertForbidden();
        $this->get(route('monitoring.download.attendance-photo', $attendance))->assertForbidden();
    }

    public function test_supervisor_and_coordinator_can_preview_pdf_and_download_activity_and_location_zips(): void
    {
        Storage::fake('public');

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $pku2 = $event->locations()->where('location_code', 'PKU-02')->firstOrFail();

        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $pengawas = User::where('email', 'pengawas@event.test')->firstOrFail();
        $inspektorat = User::where('email', 'inspektorat@event.test')->firstOrFail();

        $docService = app(ActivityDocumentationService::class);
        $activity = $docService->createActivity($koordinator, [
            'event_location_id' => $pku1->id,
            'title' => 'Kegiatan Uji PDF dan ZIP',
            'activity_date' => '2026-12-13',
        ]);
        $activity = $docService->uploadBeritaAcaraPdf(
            $koordinator,
            $activity,
            UploadedFile::fake()->create('berita-acara.pdf', 300, 'application/pdf'),
        );

        $this->assertFalse(\Illuminate\Support\Facades\Route::has('monitoring.download.berita-acara'));

        foreach ([$koordinator, $pengawas] as $fieldUser) {
            $this->actingAs($fieldUser)
                ->get(route('activities.show', $activity))
                ->assertOk()
                ->assertDontSee('Unduh PDF')
                ->assertSee('Buka PDF di Tab Baru')
                ->assertSee('Pratinjau Berita Acara PDF')
                ->assertSee('Unduh ZIP Kegiatan');

            $this->actingAs($fieldUser)
                ->get(route('activities.index'))
                ->assertOk()
                ->assertSee('Unduh ZIP Lokasi')
                ->assertDontSee(route('monitoring.download.activity-zip', $activity));

            $actZipResp = $this->actingAs($fieldUser)->get(route('monitoring.download.activity-zip', $activity));
            $actZipResp->assertOk()->assertDownload("kegiatan-pku-01-{$activity->id}.zip");
            @unlink($actZipResp->baseResponse->getFile()->getPathname());

            $locZipResp = $this->actingAs($fieldUser)->get(route('monitoring.download.location-zip', $pku1));
            $locZipResp->assertOk();
            @unlink($locZipResp->baseResponse->getFile()->getPathname());

            $this->actingAs($fieldUser)->get(route('monitoring.download.location-zip', $pku2))->assertForbidden();
            $this->actingAs($fieldUser)->get(route('monitoring.download.event-zip', $event))->assertForbidden();
        }

        $this->actingAs($inspektorat)
            ->get(route('activities.index', ['location' => $pku1->id]))
            ->assertOk()
            ->assertDontSee('Unduh ZIP Lokasi');
    }
}
