<?php

namespace Tests\Feature;

use App\Enums\ActivityStatus;
use App\Enums\AssignmentRole;
use App\Enums\AttendanceStatus;
use App\Enums\AttendanceSubjectType;
use App\Enums\DocumentationMediaType;
use App\Models\Activity;
use App\Models\ActivityItemDocumentation;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\EventLocation;
use App\Models\EventLocationAssignment;
use App\Models\EventLocationItem;
use App\Models\FieldMember;
use App\Models\ItemDocumentationMedia;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_unique_constraints_are_enforced_across_event_tables(): void
    {
        $this->seed(DatabaseSeeder::class);

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $location = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $item = $location->items()->firstOrFail();

        $this->expectException(QueryException::class);
        Event::create([
            'code' => 'EV-CPNS-2026',
            'name' => 'Duplicate Event',
            'start_date' => '2026-12-13',
            'end_date' => '2026-12-14',
        ]);
    }

    public function test_unique_constraints_on_location_assignment_item_and_documentation(): void
    {
        $this->seed(DatabaseSeeder::class);

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $location = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $item = $location->items()->firstOrFail();

        // Duplicate (event_id, location_code)
        try {
            EventLocation::create([
                'event_id' => $event->id,
                'location_code' => 'PKU-01',
                'location_name' => 'Duplicate Loc',
            ]);
            $this->fail('Expected QueryException for duplicate event_location code');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // Duplicate (event_location_id, user_id, assignment_role)
        try {
            EventLocationAssignment::create([
                'event_location_id' => $location->id,
                'user_id' => $koordinator->id,
                'assignment_role' => AssignmentRole::Coordinator->value,
            ]);
            $this->fail('Expected QueryException for duplicate assignment');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // Duplicate (event_location_id, item_code)
        try {
            EventLocationItem::create([
                'event_location_id' => $location->id,
                'item_code' => $item->item_code,
                'item_name' => 'Duplicate Item',
            ]);
            $this->fail('Expected QueryException for duplicate item code');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // Duplicate (activity_id, event_location_item_id)
        $activity = Activity::create([
            'event_location_id' => $location->id,
            'created_by_user_id' => $koordinator->id,
            'title' => 'Sesi 1 Pagi',
            'activity_date' => '2026-12-13',
            'status' => ActivityStatus::Draft,
        ]);

        ActivityItemDocumentation::create([
            'activity_id' => $activity->id,
            'event_location_item_id' => $item->id,
            'uploaded_by_user_id' => $koordinator->id,
            'latitude' => 0.50706770,
            'longitude' => 101.44777930,
            'accuracy_m' => 12.5,
            'captured_at' => now(),
        ]);

        $this->expectException(QueryException::class);
        ActivityItemDocumentation::create([
            'activity_id' => $activity->id,
            'event_location_item_id' => $item->id,
            'uploaded_by_user_id' => $koordinator->id,
            'latitude' => 0.50706770,
            'longitude' => 101.44777930,
            'accuracy_m' => 10.0,
            'captured_at' => now(),
        ]);
    }

    public function test_event_relationships_and_user_location_scoping_work_properly(): void
    {
        $this->seed(DatabaseSeeder::class);

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $pku2 = $event->locations()->where('location_code', 'PKU-02')->firstOrFail();

        $admin = User::where('email', 'admin@event.test')->firstOrFail();
        $pimpinan = User::where('email', 'pimpinan@event.test')->firstOrFail();
        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $pengawas = User::where('email', 'pengawas@event.test')->firstOrFail();

        // Admin & Pimpinan BKN see all locations
        $this->assertTrue($admin->hasAccessToEventLocation($pku1));
        $this->assertTrue($admin->hasAccessToEventLocation($pku2));
        $this->assertTrue($pimpinan->hasAccessToEventLocation($pku1));
        $this->assertTrue($pimpinan->hasAccessToEventLocation($pku2));

        // Koordinator & Pengawas only see assigned PKU-01
        $this->assertTrue($koordinator->hasAccessToEventLocation($pku1, AssignmentRole::Coordinator));
        $this->assertFalse($koordinator->hasAccessToEventLocation($pku1, AssignmentRole::Supervisor));
        $this->assertFalse($koordinator->hasAccessToEventLocation($pku2));

        $this->assertTrue($pengawas->hasAccessToEventLocation($pku1, AssignmentRole::Supervisor));
        $this->assertFalse($pengawas->hasAccessToEventLocation($pku1, AssignmentRole::Coordinator));
        $this->assertFalse($pengawas->hasAccessToEventLocation($pku2));

        // Field member, attendance, activity, documentation, and media relations
        $member = FieldMember::create([
            'event_location_id' => $pku1->id,
            'created_by_user_id' => $koordinator->id,
            'name' => 'Budi Santoso',
            'position_label' => 'Teknisi IT',
            'phone' => '08123456789',
            'is_active' => true,
        ]);

        $attendance = Attendance::create([
            'event_location_id' => $pku1->id,
            'attendance_date' => '2026-12-13',
            'subject_type' => AttendanceSubjectType::FieldMember,
            'field_member_id' => $member->id,
            'recorded_by_user_id' => $koordinator->id,
            'status' => AttendanceStatus::Present,
            'photo_path' => 'attendances/sample.jpg',
            'latitude' => 0.50706770,
            'longitude' => 101.44777930,
            'accuracy_m' => 9.2,
            'captured_at' => now(),
        ]);

        $item = $pku1->items()->firstOrFail();
        $activity = Activity::create([
            'event_location_id' => $pku1->id,
            'created_by_user_id' => $koordinator->id,
            'title' => 'Persiapan Ruang Ujian',
            'activity_date' => '2026-12-13',
            'status' => ActivityStatus::Draft,
        ]);

        $doc = ActivityItemDocumentation::create([
            'activity_id' => $activity->id,
            'event_location_item_id' => $item->id,
            'uploaded_by_user_id' => $koordinator->id,
            'latitude' => 0.50706770,
            'longitude' => 101.44777930,
            'accuracy_m' => 8.0,
            'captured_at' => now(),
        ]);

        ItemDocumentationMedia::create([
            'activity_item_documentation_id' => $doc->id,
            'media_type' => DocumentationMediaType::Image,
            'file_path' => 'docs/foto-1.jpg',
            'mime_type' => 'image/jpeg',
            'file_size_bytes' => 150000,
        ]);

        ItemDocumentationMedia::create([
            'activity_item_documentation_id' => $doc->id,
            'media_type' => DocumentationMediaType::Video,
            'file_path' => 'docs/video-1.mp4',
            'mime_type' => 'video/mp4',
            'file_size_bytes' => 2500000,
        ]);

        $this->assertTrue($attendance->fieldMember->is($member));
        $this->assertCount(1, $activity->documentations);
        $this->assertCount(1, $doc->imageMedia);
        $this->assertCount(1, $doc->videoMedia);
    }
}
