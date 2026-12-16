<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\AttendanceSubjectType;
use App\Models\Event;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ExecutiveViewOnlyAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_pimpinan_inspektorat_and_ppk_have_strict_view_only_access_to_attendances_and_activities(): void
    {
        Storage::fake('public');

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();

        app(\App\Services\AttendanceService::class)->record($koordinator, [
            'event_location_id' => $pku1->id,
            'attendance_date' => '2026-12-13',
            'subject_type' => AttendanceSubjectType::User->value,
            'status' => AttendanceStatus::Present->value,
            'photo' => UploadedFile::fake()->image('absen-koor.jpg'),
            'latitude' => '0.50706770',
            'longitude' => '101.44777930',
        ]);

        $activeMember = \App\Models\FieldMember::create([
            'event_location_id' => $pku1->id,
            'created_by_user_id' => $koordinator->id,
            'name' => 'Budi Santoso Aktif',
            'position_label' => 'Teknisi Jaringan',
            'is_active' => true,
        ]);

        \App\Models\FieldMember::create([
            'event_location_id' => $pku1->id,
            'created_by_user_id' => $koordinator->id,
            'name' => 'Joko Nonaktif',
            'position_label' => 'Cadangan',
            'is_active' => false,
        ]);

        app(\App\Services\AttendanceService::class)->record($koordinator, [
            'event_location_id' => $pku1->id,
            'attendance_date' => '2026-12-13',
            'subject_type' => AttendanceSubjectType::FieldMember->value,
            'field_member_id' => $activeMember->id,
            'status' => AttendanceStatus::Present->value,
            'photo' => UploadedFile::fake()->image('absen-budi.jpg'),
            'latitude' => '0.50706770',
            'longitude' => '101.44777930',
        ]);

        $docService = app(\App\Services\ActivityDocumentationService::class);
        $activity = $docService->createActivity($koordinator, [
            'event_location_id' => $pku1->id,
            'title' => 'Kegiatan Uji View Only Eksekutif',
            'activity_date' => '2026-12-13',
        ]);
        $docService->uploadBeritaAcaraPdf(
            $koordinator,
            $activity,
            UploadedFile::fake()->create('ba.pdf', 200, 'application/pdf'),
        );
        $firstItem = $pku1->items()->firstOrFail();
        $docService->saveItemDocumentation($koordinator, $activity->fresh(), $firstItem, [
            'photos' => [
                UploadedFile::fake()->image('item-1.jpg'),
                UploadedFile::fake()->image('item-2.jpg'),
                UploadedFile::fake()->image('item-3.jpg'),
            ],
            'videos' => [UploadedFile::fake()->create('item.mp4', 400, 'video/mp4')],
            'latitude' => '0.50706770',
            'longitude' => '101.44777930',
        ]);

        foreach (['pimpinan@event.test', 'inspektorat@event.test', 'ppk@event.test'] as $email) {
            $viewer = User::where('email', $email)->firstOrFail();
            $this->actingAs($viewer);

            // 1. Absensi Harian: can view list, cannot see create form, submit returns 403
            $this->get(route('attendances.index'))
                ->assertOk()
                ->assertSee('Daftar Absensi Harian')
                ->assertSee('Koordinator Lapangan')
                ->assertDontSee('Catat Absensi Harian')
                ->assertDontSee('Simpan Absensi');

            Volt::test('attendances.index')
                ->call('submit')
                ->assertForbidden();

            // 2. Kegiatan & Dokumentasi Index: can view list (including ?location= filter), cannot see create button, create actions return 403
            $this->get(route('activities.index', ['location' => $pku1->id]))
                ->assertOk()
                ->assertSee('Kegiatan Uji View Only Eksekutif')
                ->assertSee('Lihat Detail')
                ->assertSee('Kembali ke Monitoring')
                ->assertDontSee('Buat Kegiatan Baru');

            Volt::test('activities.index')
                ->call('openCreateModal')
                ->assertForbidden();

            Volt::test('activities.index')
                ->set('event_location_id', (string) $pku1->id)
                ->set('title', 'Percobaan Ilegal')
                ->set('activity_date', '2026-12-13')
                ->call('createActivity')
                ->assertForbidden();

            // 3. Kegiatan & Dokumentasi Detail: can view PDF/items, location/team/attendance info & download buttons, cannot see edit/submit/audit controls, write actions return 403
            $this->get(route('activities.show', $activity))
                ->assertOk()
                ->assertSee('Kegiatan Uji View Only Eksekutif')
                ->assertSee($firstItem->item_code)
                ->assertSee('Informasi lengkap kegiatan, lokasi, petugas aktif, dan kehadiran tim lapangan.')
                ->assertSee($event->name)
                ->assertSee($pku1->address)
                ->assertSee('Pengawas Lapangan')
                ->assertSee('Koordinator Lapangan')
                ->assertSee('Budi Santoso Aktif')
                ->assertSee('Teknisi Jaringan')
                ->assertDontSee('Joko Nonaktif')
                ->assertSee('Hadir')
                ->assertSee('Belum Absen')
                ->assertDontSee('Unduh PDF')
                ->assertSee('Buka PDF di Tab Baru')
                ->assertSee('Unduh ZIP Kegiatan')
                ->assertDontSee('Ajukan ke Pengawas')
                ->assertDontSee('Ganti PDF')
                ->assertDontSee('Perbarui Bukti')
                ->assertDontSee('Dokumentasikan')
                ->assertDontSee('Riwayat Aktivitas & Revisi (Audit Log)');

            Volt::test('activities.show', ['activity' => $activity])
                ->call('saveBeritaAcaraPdf')
                ->assertForbidden();

            Volt::test('activities.show', ['activity' => $activity])
                ->call('openItemModal', $firstItem->id)
                ->assertForbidden();

            Volt::test('activities.show', ['activity' => $activity])
                ->call('saveItemDocumentation')
                ->assertForbidden();

            Volt::test('activities.show', ['activity' => $activity])
                ->call('submitForReview')
                ->assertForbidden();

            // 4. Field Members and Supervisor Review remain forbidden
            $this->get(route('field-members.index'))->assertForbidden();
            $this->get(route('reviews.index'))->assertForbidden();
        }
    }
}
