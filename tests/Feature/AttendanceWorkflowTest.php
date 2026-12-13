<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\AttendanceSubjectType;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\FieldMember;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class AttendanceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_coordinator_can_manage_field_members_scoped_to_assigned_location_and_others_are_forbidden(): void
    {
        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $pengawas = User::where('email', 'pengawas@event.test')->firstOrFail();
        $admin = User::where('email', 'admin@event.test')->firstOrFail();

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $pku2 = $event->locations()->where('location_code', 'PKU-02')->firstOrFail();

        $this->actingAs($pengawas)->get(route('field-members.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('field-members.index'))->assertForbidden();

        $this->actingAs($koordinator);
        $this->get(route('field-members.index'))->assertOk();

        // Can create on assigned PKU-01
        Volt::test('field-members.index')
            ->call('openCreate')
            ->set('event_location_id', (string) $pku1->id)
            ->set('name', 'Rizky Pratama')
            ->set('position_label', 'Teknisi Ruang CAT')
            ->set('phone', '081299887766')
            ->call('save')
            ->assertHasNoErrors();

        $member = FieldMember::where('name', 'Rizky Pratama')->firstOrFail();
        $this->assertSame($pku1->id, $member->event_location_id);

        // Cannot create on unassigned PKU-02
        Volt::test('field-members.index')
            ->call('openCreate')
            ->set('event_location_id', (string) $pku2->id)
            ->set('name', 'Anggota Ilegal')
            ->call('save')
            ->assertHasErrors(['event_location_id']);
    }

    public function test_coordinator_and_supervisor_can_record_daily_attendance_with_photo_and_gps(): void
    {
        Storage::fake('public');

        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $pengawas = User::where('email', 'pengawas@event.test')->firstOrFail();
        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();

        $member = FieldMember::create([
            'event_location_id' => $pku1->id,
            'created_by_user_id' => $koordinator->id,
            'name' => 'Andi Wijaya',
            'position_label' => 'Registrasi',
            'is_active' => true,
        ]);

        // Coordinator records self attendance
        $this->actingAs($koordinator);
        $this->get(route('attendances.index'))->assertOk();

        Volt::test('attendances.index')
            ->set('event_location_id', (string) $pku1->id)
            ->set('attendance_date', '2026-12-13')
            ->set('subjectSelection', 'self')
            ->set('status', AttendanceStatus::Present->value)
            ->set('photo', UploadedFile::fake()->image('koor.jpg', 800, 600))
            ->set('capturedLatitude', '0.50706770')
            ->set('capturedLongitude', '101.44777930')
            ->set('locationAccuracyM', '12.5')
            ->set('capturedAt', '2026-12-13T08:00:00Z')
            ->call('submit')
            ->assertHasNoErrors();

        // Coordinator records field member attendance
        Volt::test('attendances.index')
            ->set('event_location_id', (string) $pku1->id)
            ->set('attendance_date', '2026-12-13')
            ->set('subjectSelection', "member:{$member->id}")
            ->set('status', AttendanceStatus::Present->value)
            ->set('photo', UploadedFile::fake()->image('andi.png', 800, 600))
            ->set('capturedLatitude', '0.50710000')
            ->set('capturedLongitude', '101.44780000')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame(2, Attendance::count());
        $memberAtt = Attendance::where('field_member_id', $member->id)->firstOrFail();
        $this->assertSame(AttendanceSubjectType::FieldMember, $memberAtt->subject_type);
        Storage::disk('public')->assertExists($memberAtt->photo_path);

        // Missing photo or GPS is rejected
        Volt::test('attendances.index')
            ->set('event_location_id', (string) $pku1->id)
            ->set('attendance_date', '2026-12-13')
            ->set('subjectSelection', 'self')
            ->set('status', AttendanceStatus::Present->value)
            ->set('capturedLatitude', '')
            ->set('capturedLongitude', '')
            ->call('submit')
            ->assertHasErrors(['photo', 'capturedLatitude', 'capturedLongitude']);

        // Supervisor records self attendance & sees coordinator + field member attendances at PKU-01
        $this->actingAs($pengawas);
        $this->get(route('attendances.index'))
            ->assertOk()
            ->assertSee('Koordinator Lapangan')
            ->assertSee('Andi Wijaya');

        Volt::test('attendances.index')
            ->set('event_location_id', (string) $pku1->id)
            ->set('attendance_date', '2026-12-13')
            ->set('subjectSelection', 'self')
            ->set('status', AttendanceStatus::Present->value)
            ->set('photo', UploadedFile::fake()->image('pengawas.jpg', 800, 600))
            ->set('capturedLatitude', '0.50720000')
            ->set('capturedLongitude', '101.44790000')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame(3, Attendance::count());
    }
}
