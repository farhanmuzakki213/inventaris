<?php

namespace Tests\Feature;

use App\Enums\ActivityAuditAction;
use App\Enums\ActivityStatus;
use App\Enums\AttendanceStatus;
use App\Enums\AttendanceSubjectType;
use App\Models\ActivityReviewLog;
use App\Models\Event;
use App\Models\ItemDocumentationMedia;
use App\Models\MonitoringDownloadLog;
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

class ActivityAuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_multiple_revision_cycles_preserve_full_chronological_audit_history(): void
    {
        Storage::fake('public');

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $pengawas = User::where('email', 'pengawas@event.test')->firstOrFail();
        $inspektorat = User::where('email', 'inspektorat@event.test')->firstOrFail();

        $docService = app(ActivityDocumentationService::class);
        $reviewService = app(ActivityReviewService::class);

        // 1. Coordinator creates activity, uploads PDF & all items, and submits
        $activity = $docService->createActivity($koordinator, [
            'event_location_id' => $pku1->id,
            'title' => 'Kegiatan Uji Audit Revisi Berulang',
            'activity_date' => '2026-12-13',
        ]);

        $docService->uploadBeritaAcaraPdf(
            $koordinator,
            $activity,
            UploadedFile::fake()->create('ba-v1.pdf', 300, 'application/pdf'),
        );

        $items = $pku1->items()->get();
        foreach ($items as $index => $item) {
            $docService->saveItemDocumentation($koordinator, $activity->fresh(), $item, [
                'status_label' => 'Baik',
                'photos' => [UploadedFile::fake()->image("item-{$index}.jpg")],
                'videos' => [UploadedFile::fake()->create("item-{$index}.mp4", 512, 'video/mp4')],
                'latitude' => '0.50706770',
                'longitude' => '101.44777930',
            ]);
        }

        $activity = $docService->submitActivity($koordinator, $activity->fresh());

        // 2. Revision round #1
        $activity = $reviewService->requestRevision(
            $pengawas,
            $activity,
            'Revisi putaran 1: tanda tangan halaman 2 belum jelas.',
        );

        // Coordinator replaces PDF and resubmits
        $docService->uploadBeritaAcaraPdf(
            $koordinator,
            $activity,
            UploadedFile::fake()->create('ba-v2.pdf', 320, 'application/pdf'),
        );
        $activity = $docService->submitActivity($koordinator, $activity->fresh());

        // 3. Revision round #2
        $activity = $reviewService->requestRevision(
            $pengawas,
            $activity,
            'Revisi putaran 2: video item pertama terpotong.',
        );

        // Coordinator updates item 1 and resubmits, then supervisor approves
        $docService->saveItemDocumentation($koordinator, $activity->fresh(), $items[0], [
            'status_label' => 'Diperbaiki',
            'photos' => [UploadedFile::fake()->image('item-0-fixed.jpg')],
            'videos' => [UploadedFile::fake()->create('item-0-fixed.mp4', 600, 'video/mp4')],
            'latitude' => '0.50706770',
            'longitude' => '101.44777930',
        ]);
        $activity = $docService->submitActivity($koordinator, $activity->fresh());
        $activity = $reviewService->approveActivity($pengawas, $activity, 'Semua sudah lengkap dan sesuai.');

        $this->assertSame(ActivityStatus::Approved, $activity->status);

        $logs = ActivityReviewLog::query()
            ->where('activity_id', $activity->id)
            ->orderBy('id')
            ->get();

        // Expected sequence:
        // created + ba_uploaded + 3 items + submitted + rev#1 + ba_uploaded + resubmitted + rev#2 + item0 + resubmitted + approved = 13
        $this->assertCount(13, $logs);
        $this->assertSame(ActivityAuditAction::Created, $logs[0]->action);
        $this->assertSame(ActivityAuditAction::Submitted, $logs[5]->action);
        $this->assertSame(ActivityAuditAction::RevisionRequested, $logs[6]->action);
        $this->assertSame('Revisi putaran 1: tanda tangan halaman 2 belum jelas.', $logs[6]->notes);
        $this->assertSame(ActivityAuditAction::Resubmitted, $logs[8]->action);
        $this->assertSame(ActivityAuditAction::RevisionRequested, $logs[9]->action);
        $this->assertSame('Revisi putaran 2: video item pertama terpotong.', $logs[9]->notes);
        $this->assertSame(ActivityAuditAction::Resubmitted, $logs[11]->action);
        $this->assertSame(ActivityAuditAction::Approved, $logs[12]->action);
        $this->assertSame('Semua sudah lengkap dan sesuai.', $logs[12]->notes);

        // Audit timeline is restricted to Administrator only across activities, reviews, and monitoring
        $admin = User::where('email', 'admin@event.test')->firstOrFail();
        $pimpinan = User::where('email', 'pimpinan@event.test')->firstOrFail();

        $this->actingAs($koordinator)
            ->get(route('activities.show', $activity))
            ->assertOk()
            ->assertDontSee('Riwayat Aktivitas & Revisi (Audit Log)')
            ->assertDontSee('Revisi putaran 1: tanda tangan halaman 2 belum jelas.');

        $this->actingAs($pengawas)
            ->get(route('reviews.show', $activity))
            ->assertOk()
            ->assertDontSee('Riwayat Pemeriksaan & Aktivitas (Audit Log)')
            ->assertDontSee('Revisi putaran 1: tanda tangan halaman 2 belum jelas.');

        $this->actingAs($inspektorat);
        Volt::test('monitoring.index')
            ->call('openActivityDetail', $activity->id)
            ->assertDontSee('Riwayat Aktivitas & Revisi (Audit Log)')
            ->assertDontSee('Revisi putaran 1: tanda tangan halaman 2 belum jelas.');

        $this->actingAs($pimpinan);
        Volt::test('monitoring.index')
            ->call('openActivityDetail', $activity->id)
            ->assertDontSee('Riwayat Aktivitas & Revisi (Audit Log)')
            ->assertDontSee('Revisi putaran 1: tanda tangan halaman 2 belum jelas.');

        // Administrator can inspect full chronological audit timeline in both activities and monitoring modal
        $this->actingAs($admin)
            ->get(route('activities.show', $activity))
            ->assertOk()
            ->assertSee('Riwayat Aktivitas')
            ->assertSee('Revisi putaran 1: tanda tangan halaman 2 belum jelas.')
            ->assertSee('Revisi putaran 2: video item pertama terpotong.');

        $this->actingAs($admin);
        Volt::test('monitoring.index')
            ->call('openActivityDetail', $activity->id)
            ->assertSee('Riwayat Aktivitas')
            ->assertSee('Revisi putaran 1: tanda tangan halaman 2 belum jelas.')
            ->assertSee('Revisi putaran 2: video item pertama terpotong.');
    }

    public function test_monitoring_downloads_are_logged_and_visible_only_to_administrator(): void
    {
        Storage::fake('public');

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $inspektorat = User::where('email', 'inspektorat@event.test')->firstOrFail();
        $ppk = User::where('email', 'ppk@event.test')->firstOrFail();
        $admin = User::where('email', 'admin@event.test')->firstOrFail();

        $attendance = app(AttendanceService::class)->record($koordinator, [
            'event_location_id' => $pku1->id,
            'attendance_date' => '2026-12-13',
            'subject_type' => AttendanceSubjectType::User->value,
            'status' => AttendanceStatus::Present->value,
            'photo' => UploadedFile::fake()->image('absen.jpg'),
            'latitude' => '0.50706770',
            'longitude' => '101.44777930',
        ]);

        $docService = app(ActivityDocumentationService::class);
        $activity = $docService->createActivity($koordinator, [
            'event_location_id' => $pku1->id,
            'title' => 'Kegiatan Log Unduhan',
            'activity_date' => '2026-12-13',
        ]);
        $docService->uploadBeritaAcaraPdf(
            $koordinator,
            $activity,
            UploadedFile::fake()->create('ba.pdf', 200, 'application/pdf'),
        );
        foreach ($pku1->items()->get() as $index => $item) {
            $docService->saveItemDocumentation($koordinator, $activity->fresh(), $item, [
                'photos' => [UploadedFile::fake()->image("p-{$index}.jpg")],
                'videos' => [UploadedFile::fake()->create("v-{$index}.mp4", 400, 'video/mp4')],
                'latitude' => '0.50706770',
                'longitude' => '101.44777930',
            ]);
        }
        $media = ItemDocumentationMedia::firstOrFail();

        $this->actingAs($inspektorat);

        $this->get(route('monitoring.download.berita-acara', $activity))->assertOk();
        $this->get(route('monitoring.download.media', $media))->assertOk();
        $this->get(route('monitoring.download.attendance-photo', $attendance))->assertOk();
        $zipResp = $this->get(route('monitoring.download.activity-zip', $activity));
        $zipResp->assertOk();
        @unlink($zipResp->baseResponse->getFile()->getPathname());

        $this->assertDatabaseCount('monitoring_download_logs', 4);
        $this->assertSame(
            ['berita_acara_pdf', 'item_media', 'attendance_photo', 'activity_zip'],
            MonitoringDownloadLog::orderBy('id')->pluck('download_type')->all(),
        );

        // Non-admin monitoring roles cannot see download history even via ?tab=downloads
        foreach ([$inspektorat, $ppk] as $nonAdmin) {
            $this->actingAs($nonAdmin)
                ->get(route('monitoring.index', ['tab' => 'downloads']))
                ->assertOk()
                ->assertDontSee('Riwayat Unduhan Bukti Terbaru')
                ->assertDontSee("berita-acara-pku-01-{$activity->id}.pdf");
        }

        // Administrator sees full download history on the downloads tab
        $this->actingAs($admin)
            ->get(route('monitoring.index', ['tab' => 'downloads']))
            ->assertOk()
            ->assertSee('Riwayat Unduhan Bukti Terbaru')
            ->assertSee("berita-acara-pku-01-{$activity->id}.pdf")
            ->assertSee("kegiatan-pku-01-{$activity->id}.zip");
    }
}
