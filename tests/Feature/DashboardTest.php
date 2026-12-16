<?php

namespace Tests\Feature;

use App\Enums\AssignmentRole;
use App\Enums\AttendanceStatus;
use App\Enums\AttendanceSubjectType;
use App\Models\Event;
use App\Models\User;
use App\Services\ActivityDocumentationService;
use App\Services\ActivityReviewService;
use App\Services\AttendanceService;
use App\Services\DashboardService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get('/dashboard');
        $response->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get('/dashboard');
        $response->assertStatus(200);
    }

    public function test_each_role_sees_tailored_general_dashboard_content(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $pengawas = User::where('email', 'pengawas@event.test')->firstOrFail();

        app(AttendanceService::class)->record($koordinator, [
            'event_location_id' => $pku1->id,
            'attendance_date' => now('Asia/Jakarta')->toDateString(),
            'subject_type' => AttendanceSubjectType::User->value,
            'status' => AttendanceStatus::Present->value,
            'photo' => UploadedFile::fake()->image('absen-dash.jpg'),
            'latitude' => '0.50706770',
            'longitude' => '101.44777930',
        ]);

        $docService = app(ActivityDocumentationService::class);

        // Activity 1: submitted (waiting supervisor review)
        $submittedActivity = $docService->createActivity($koordinator, [
            'event_location_id' => $pku1->id,
            'title' => 'Kegiatan Menunggu Pengawas',
            'activity_date' => now('Asia/Jakarta')->toDateString(),
        ]);
        $docService->uploadBeritaAcaraPdf(
            $koordinator,
            $submittedActivity,
            UploadedFile::fake()->create('ba-sub.pdf', 200, 'application/pdf'),
        );
        foreach ($pku1->items()->get() as $index => $item) {
            $docService->saveItemDocumentation($koordinator, $submittedActivity->fresh(), $item, [
                'photos' => [
                    UploadedFile::fake()->image("sub-{$index}-1.jpg"),
                    UploadedFile::fake()->image("sub-{$index}-2.jpg"),
                    UploadedFile::fake()->image("sub-{$index}-3.jpg"),
                ],
                'videos' => [UploadedFile::fake()->create("sub-{$index}.mp4", 400, 'video/mp4')],
                'latitude' => '0.50706770',
                'longitude' => '101.44777930',
            ]);
        }
        $docService->submitActivity($koordinator, $submittedActivity->fresh());

        // Activity 2: needs revision (shown in coordinator follow-up & inspektorat attention)
        $revisionActivity = $docService->createActivity($koordinator, [
            'event_location_id' => $pku1->id,
            'title' => 'Kegiatan Perlu Perbaikan',
            'activity_date' => now('Asia/Jakarta')->toDateString(),
        ]);
        $docService->uploadBeritaAcaraPdf(
            $koordinator,
            $revisionActivity,
            UploadedFile::fake()->create('ba-rev.pdf', 200, 'application/pdf'),
        );
        foreach ($pku1->items()->get() as $index => $item) {
            $docService->saveItemDocumentation($koordinator, $revisionActivity->fresh(), $item, [
                'photos' => [
                    UploadedFile::fake()->image("rev-{$index}-1.jpg"),
                    UploadedFile::fake()->image("rev-{$index}-2.jpg"),
                    UploadedFile::fake()->image("rev-{$index}-3.jpg"),
                ],
                'videos' => [UploadedFile::fake()->create("rev-{$index}.mp4", 400, 'video/mp4')],
                'latitude' => '0.50706770',
                'longitude' => '101.44777930',
            ]);
        }
        $revisionActivity = $docService->submitActivity($koordinator, $revisionActivity->fresh());
        app(ActivityReviewService::class)->requestRevision($pengawas, $revisionActivity, 'Mohon perjelas foto panel');

        // 1. Administrator
        $admin = User::where('email', 'admin@event.test')->firstOrFail();
        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Administrator')
            ->assertSee('Kesiapan Konfigurasi Lokasi')
            ->assertSee('Aktivitas Unduhan Terbaru')
            ->assertSee('PKU-02');

        // 2. Pimpinan BKN
        $pimpinan = User::where('email', 'pimpinan@event.test')->firstOrFail();
        $this->actingAs($pimpinan)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Pimpinan BKN')
            ->assertSee('Progres Kesiapan per Titik Lokasi')
            ->assertSee('Titik Lokasi')
            ->assertSee('Pengawas & Koordinator')
            ->assertSee('Pengawas Lapangan')
            ->assertSee('Koordinator Lapangan')
            ->assertSee('Peta Sebaran Titik Lokasi Event')
            ->assertDontSee('Kesiapan Konfigurasi Lokasi');

        // 3. Inspektorat
        $inspektorat = User::where('email', 'inspektorat@event.test')->firstOrFail();
        $this->actingAs($inspektorat)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Inspektorat')
            ->assertSee('Prioritas Pengawasan')
            ->assertSee('Kegiatan Perlu Perbaikan')
            ->assertSee('Pengawas Lapangan')
            ->assertSee('Koordinator Lapangan')
            ->assertSee('Detail Kegiatan')
            ->assertSee(route('activities.show', $revisionActivity));

        // 4. PPK
        $ppk = User::where('email', 'ppk@event.test')->firstOrFail();
        $this->actingAs($ppk)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dashboard PPK')
            ->assertSee('Prioritas Pengawasan')
            ->assertSee('Kegiatan Perlu Perbaikan')
            ->assertSee('Pengawas Lapangan')
            ->assertSee('Koordinator Lapangan')
            ->assertSee(route('activities.show', $revisionActivity))
            ->assertSee('Paket Arsip ZIP Siap Unduh')
            ->assertSee('Kesiapan Dokumen');

        // 5. Pengawas
        $this->actingAs($pengawas)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Pengawas')
            ->assertSee('Antrean Menunggu Pemeriksaan')
            ->assertSee('Kegiatan Menunggu Pengawas')
            ->assertDontSee('Peta Sebaran Titik Lokasi Event');

        // 6. Koordinator
        $this->actingAs($koordinator)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Koordinator')
            ->assertSee('Kegiatan Perlu Tindak Lanjut')
            ->assertSee('Kegiatan Perlu Perbaikan')
            ->assertSee('Mohon perjelas foto panel')
            ->assertDontSee('Peta Sebaran Titik Lokasi Event');
    }

    public function test_location_progress_bar_reflects_item_completeness_pdf_and_acc_status(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $pku2 = $event->locations()->where('location_code', 'PKU-02')->firstOrFail();

        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $pengawas = User::where('email', 'pengawas@event.test')->firstOrFail();
        $pimpinan = User::where('email', 'pimpinan@event.test')->firstOrFail();

        $docService = app(ActivityDocumentationService::class);
        $reviewService = app(ActivityReviewService::class);
        $dashboardService = app(DashboardService::class);

        // 0. Baseline: both locations at 0%
        $locations = $dashboardService->buildForUser($pimpinan)['locationSummaries']->keyBy('id');
        $this->assertSame(0, $locations[$pku1->id]['progress_pct']);
        $this->assertSame(0, $locations[$pku2->id]['progress_pct']);

        // 1. Document 1 of 3 items at PKU-01 without PDF or ACC -> 1/3 * 40% = 13%
        $act1 = $docService->createActivity($koordinator, [
            'event_location_id' => $pku1->id,
            'title' => 'Sesi 1 PKU-01',
            'activity_date' => '2026-12-13',
        ]);
        $pku1Items = $pku1->items()->get();
        $docService->saveItemDocumentation($koordinator, $act1->fresh(), $pku1Items[0], [
            'photos' => [
                UploadedFile::fake()->image('i0-1.jpg'),
                UploadedFile::fake()->image('i0-2.jpg'),
                UploadedFile::fake()->image('i0-3.jpg'),
            ],
            'videos' => [UploadedFile::fake()->create('i0.mp4', 400, 'video/mp4')],
            'latitude' => '0.50706770',
            'longitude' => '101.44777930',
        ]);

        $locations = $dashboardService->buildForUser($pimpinan)['locationSummaries']->keyBy('id');
        $this->assertSame(33, $locations[$pku1->id]['item_pct']);
        $this->assertSame(0, $locations[$pku1->id]['pdf_pct']);
        $this->assertSame(0, $locations[$pku1->id]['acc_pct']);
        $this->assertSame(13, $locations[$pku1->id]['progress_pct']);
        $this->assertSame(0, $locations[$pku2->id]['progress_pct']);

        // 2. Complete remaining items at PKU-01 + upload Berita Acara PDF + submit (not yet ACC) -> 70%
        foreach ([1, 2] as $idx) {
            $docService->saveItemDocumentation($koordinator, $act1->fresh(), $pku1Items[$idx], [
                'photos' => [
                    UploadedFile::fake()->image("i{$idx}-1.jpg"),
                    UploadedFile::fake()->image("i{$idx}-2.jpg"),
                    UploadedFile::fake()->image("i{$idx}-3.jpg"),
                ],
                'videos' => [UploadedFile::fake()->create("i{$idx}.mp4", 400, 'video/mp4')],
                'latitude' => '0.50706770',
                'longitude' => '101.44777930',
            ]);
        }
        $docService->uploadBeritaAcaraPdf(
            $koordinator,
            $act1->fresh(),
            UploadedFile::fake()->create('ba1.pdf', 200, 'application/pdf'),
        );
        $act1 = $docService->submitActivity($koordinator, $act1->fresh());

        $locations = $dashboardService->buildForUser($pimpinan)['locationSummaries']->keyBy('id');
        $this->assertSame(100, $locations[$pku1->id]['item_pct']);
        $this->assertSame(100, $locations[$pku1->id]['pdf_pct']);
        $this->assertSame(0, $locations[$pku1->id]['acc_pct']);
        $this->assertSame(70, $locations[$pku1->id]['progress_pct']);
        $this->assertSame(0, $locations[$pku2->id]['progress_pct']);

        // 3. Approve PKU-01 activity -> PKU-01 at 100%, PKU-02 still at 0%
        $reviewService->approveActivity($pengawas, $act1, 'Lengkap');

        $locations = $dashboardService->buildForUser($pimpinan)['locationSummaries']->keyBy('id');
        $this->assertSame(100, $locations[$pku1->id]['item_pct']);
        $this->assertSame(100, $locations[$pku1->id]['pdf_pct']);
        $this->assertSame(100, $locations[$pku1->id]['acc_pct']);
        $this->assertSame(100, $locations[$pku1->id]['progress_pct']);
        $this->assertSame(0, $locations[$pku2->id]['progress_pct']);

        // 4. Complete and approve PKU-02 -> both locations at 100%
        $pku2->assignments()->create([
            'user_id' => $koordinator->id,
            'assignment_role' => AssignmentRole::Coordinator->value,
        ]);
        $pku2->assignments()->create([
            'user_id' => $pengawas->id,
            'assignment_role' => AssignmentRole::Supervisor->value,
        ]);

        $act2 = $docService->createActivity($koordinator, [
            'event_location_id' => $pku2->id,
            'title' => 'Sesi 1 PKU-02',
            'activity_date' => '2026-12-13',
        ]);
        foreach ($pku2->items()->get() as $idx => $item) {
            $docService->saveItemDocumentation($koordinator, $act2->fresh(), $item, [
                'photos' => [
                    UploadedFile::fake()->image("p2-{$idx}-1.jpg"),
                    UploadedFile::fake()->image("p2-{$idx}-2.jpg"),
                    UploadedFile::fake()->image("p2-{$idx}-3.jpg"),
                ],
                'videos' => [UploadedFile::fake()->create("p2-{$idx}.mp4", 400, 'video/mp4')],
                'latitude' => '0.46489120',
                'longitude' => '101.38495010',
            ]);
        }
        $docService->uploadBeritaAcaraPdf(
            $koordinator,
            $act2->fresh(),
            UploadedFile::fake()->create('ba2.pdf', 200, 'application/pdf'),
        );
        $act2 = $docService->submitActivity($koordinator, $act2->fresh());
        $reviewService->approveActivity($pengawas, $act2, 'OK');

        $locations = $dashboardService->buildForUser($pimpinan)['locationSummaries']->keyBy('id');
        $this->assertSame(100, $locations[$pku1->id]['progress_pct']);
        $this->assertSame(100, $locations[$pku2->id]['item_pct']);
        $this->assertSame(100, $locations[$pku2->id]['pdf_pct']);
        $this->assertSame(100, $locations[$pku2->id]['acc_pct']);
        $this->assertSame(100, $locations[$pku2->id]['progress_pct']);
    }
}
