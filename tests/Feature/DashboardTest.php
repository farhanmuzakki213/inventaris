<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\AttendanceSubjectType;
use App\Models\Event;
use App\Models\User;
use App\Services\ActivityDocumentationService;
use App\Services\ActivityReviewService;
use App\Services\AttendanceService;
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
                'photos' => [UploadedFile::fake()->image("sub-{$index}.jpg")],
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
                'photos' => [UploadedFile::fake()->image("rev-{$index}.jpg")],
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
            ->assertSee('Progres Kesiapan per Event')
            ->assertSee('Peta Sebaran Titik Lokasi Event')
            ->assertDontSee('Kesiapan Konfigurasi Lokasi');

        // 3. Inspektorat
        $inspektorat = User::where('email', 'inspektorat@event.test')->firstOrFail();
        $this->actingAs($inspektorat)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dashboard Inspektorat')
            ->assertSee('Prioritas Pengawasan')
            ->assertSee('Kegiatan Perlu Perbaikan');

        // 4. PPK
        $ppk = User::where('email', 'ppk@event.test')->firstOrFail();
        $this->actingAs($ppk)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dashboard PPK')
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
}
