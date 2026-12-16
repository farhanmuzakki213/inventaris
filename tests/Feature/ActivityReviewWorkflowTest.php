<?php

namespace Tests\Feature;

use App\Enums\ActivityStatus;
use App\Enums\AssignmentRole;
use App\Enums\AttendanceStatus;
use App\Enums\AttendanceSubjectType;
use App\Models\Activity;
use App\Models\Event;
use App\Models\EventLocation;
use App\Models\User;
use App\Services\ActivityDocumentationService;
use App\Services\AttendanceService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ActivityReviewWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_non_supervisor_roles_cannot_access_review_routes(): void
    {
        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();

        Storage::fake('public');
        $activity = $this->createSubmittedActivity($koordinator, $pku1);

        foreach (['koordinator@event.test', 'admin@event.test', 'pimpinan@event.test', 'inspektorat@event.test', 'ppk@event.test'] as $email) {
            $user = User::where('email', $email)->firstOrFail();
            $this->actingAs($user);

            $this->get(route('reviews.index'))->assertForbidden();
            $this->get(route('reviews.show', $activity))->assertForbidden();
        }
    }

    public function test_supervisor_is_scoped_to_assigned_location_only(): void
    {
        Storage::fake('public');

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $pku2 = $event->locations()->where('location_code', 'PKU-02')->firstOrFail();

        $pengawas = User::where('email', 'pengawas@event.test')->firstOrFail();
        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();

        $koordinator2 = User::factory()->create(['is_active' => true]);
        $koordinator2->assignRole('koordinator');
        $pku2->assignments()->create([
            'user_id' => $koordinator2->id,
            'assignment_role' => AssignmentRole::Coordinator->value,
        ]);

        $activity1 = $this->createSubmittedActivity($koordinator, $pku1, 'Kegiatan Lokasi PKU-01');
        $activity2 = $this->createSubmittedActivity($koordinator2, $pku2, 'Kegiatan Lokasi PKU-02');

        $this->actingAs($pengawas);

        $this->get(route('reviews.index'))
            ->assertOk()
            ->assertSee('Kegiatan Lokasi PKU-01')
            ->assertDontSee('Kegiatan Lokasi PKU-02');

        $this->get(route('reviews.show', $activity1))->assertOk();
        $this->get(route('reviews.show', $activity2))->assertForbidden();
    }

    public function test_supervisor_can_request_revision_coordinator_can_fix_and_resubmit_then_supervisor_approves(): void
    {
        Storage::fake('public');

        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $pengawas = User::where('email', 'pengawas@event.test')->firstOrFail();

        app(AttendanceService::class)->record($koordinator, [
            'event_location_id' => $pku1->id,
            'attendance_date' => '2026-12-13',
            'subject_type' => AttendanceSubjectType::User->value,
            'status' => AttendanceStatus::Present->value,
            'photo' => UploadedFile::fake()->image('absen.jpg'),
            'latitude' => '0.50706770',
            'longitude' => '101.44777930',
        ]);

        $activity = $this->createSubmittedActivity($koordinator, $pku1, 'Kegiatan Uji Revisi & ACC');

        // 1. Supervisor opens review page and must enter revision notes when requesting revision
        $this->actingAs($pengawas);

        $this->get(route('reviews.show', $activity))
            ->assertOk()
            ->assertSee('Berita Acara Kegiatan (PDF)')
            ->assertSee($koordinator->name);

        Volt::test('reviews.show', ['activity' => $activity])
            ->set('review_notes', '')
            ->call('requestRevision')
            ->assertHasErrors(['review_notes']);

        Volt::test('reviews.show', ['activity' => $activity])
            ->set('review_notes', 'Mohon perbarui Berita Acara PDF dengan tanda tangan lengkap.')
            ->call('requestRevision')
            ->assertHasNoErrors();

        $activity->refresh();
        $this->assertSame(ActivityStatus::NeedsRevision, $activity->status);
        $this->assertSame($pengawas->id, $activity->reviewed_by_user_id);
        $this->assertSame('Mohon perbarui Berita Acara PDF dengan tanda tangan lengkap.', $activity->review_notes);

        // 2. Coordinator sees revision note, replaces Berita Acara PDF, and resubmits
        $this->actingAs($koordinator);

        $this->get(route('activities.show', $activity))
            ->assertOk()
            ->assertSee('Mohon perbarui Berita Acara PDF dengan tanda tangan lengkap.');

        Volt::test('activities.show', ['activity' => $activity])
            ->set('beritaAcaraPdf', UploadedFile::fake()->create('berita-acara-revisi.pdf', 400, 'application/pdf'))
            ->call('saveBeritaAcaraPdf')
            ->assertHasNoErrors()
            ->call('submitForReview')
            ->assertHasNoErrors();

        $activity->refresh();
        $this->assertSame(ActivityStatus::Submitted, $activity->status);

        // 3. Supervisor approves (ACC) the resubmitted activity
        $this->actingAs($pengawas);

        Volt::test('reviews.show', ['activity' => $activity])
            ->set('review_notes', 'Dokumen sudah lengkap dan sesuai.')
            ->call('approve')
            ->assertHasNoErrors();

        $activity->refresh();
        $this->assertSame(ActivityStatus::Approved, $activity->status);
        $this->assertSame('Dokumen sudah lengkap dan sesuai.', $activity->review_notes);
        $this->assertNotNull($activity->reviewed_at);

        // 4. Coordinator cannot edit or resubmit an approved activity
        $this->actingAs($koordinator);

        Volt::test('activities.show', ['activity' => $activity])
            ->set('beritaAcaraPdf', UploadedFile::fake()->create('coba-ubah.pdf', 200, 'application/pdf'))
            ->call('saveBeritaAcaraPdf')
            ->assertForbidden();
    }

    protected function createSubmittedActivity(
        User $coordinator,
        EventLocation $location,
        string $title = 'Kegiatan Monitoring',
    ): Activity {
        $service = app(ActivityDocumentationService::class);

        $activity = $service->createActivity($coordinator, [
            'event_location_id' => $location->id,
            'title' => $title,
            'activity_date' => '2026-12-13',
        ]);

        $service->uploadBeritaAcaraPdf(
            $coordinator,
            $activity,
            UploadedFile::fake()->create('berita-acara.pdf', 300, 'application/pdf'),
        );

        foreach ($location->items()->get() as $index => $item) {
            $service->saveItemDocumentation($coordinator, $activity->fresh(), $item, [
                'status_label' => 'Lengkap',
                'photos' => [
                    UploadedFile::fake()->image("foto-{$index}-1.jpg"),
                    UploadedFile::fake()->image("foto-{$index}-2.jpg"),
                    UploadedFile::fake()->image("foto-{$index}-3.jpg"),
                ],
                'videos' => [UploadedFile::fake()->create("video-{$index}.mp4", 512, 'video/mp4')],
                'latitude' => '0.50706770',
                'longitude' => '101.44777930',
            ]);
        }

        return $service->submitActivity($coordinator, $activity->fresh());
    }
}
