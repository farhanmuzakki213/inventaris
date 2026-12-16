<?php

namespace Tests\Feature;

use App\Enums\ActivityStatus;
use App\Models\Activity;
use App\Models\Event;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ActivityDocumentationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_coordinator_must_complete_all_items_and_pdf_before_submitting_activity(): void
    {
        Storage::fake('public');

        $koordinator = User::where('email', 'koordinator@event.test')->firstOrFail();
        $event = Event::where('code', 'EV-CPNS-2026')->firstOrFail();
        $pku1 = $event->locations()->where('location_code', 'PKU-01')->firstOrFail();
        $pku2 = $event->locations()->where('location_code', 'PKU-02')->firstOrFail();

        $this->actingAs($koordinator);

        // Cannot access unassigned location PKU-02 activity creation
        Volt::test('activities.index')
            ->call('openCreateModal')
            ->set('event_location_id', (string) $pku2->id)
            ->set('title', 'Kegiatan Ilegal')
            ->set('activity_date', '2026-12-13')
            ->call('createActivity')
            ->assertHasErrors(['event_location_id']);

        // Create activity at PKU-01
        Volt::test('activities.index')
            ->call('openCreateModal')
            ->set('event_location_id', (string) $pku1->id)
            ->set('title', 'Pelaksanaan Tes Sesi 1')
            ->set('activity_date', '2026-12-13')
            ->set('description', 'Dokumentasi pembukaan dan perangkat ruang CAT')
            ->call('createActivity')
            ->assertHasNoErrors();

        $activity = Activity::where('title', 'Pelaksanaan Tes Sesi 1')->firstOrFail();
        $this->assertSame(ActivityStatus::Draft, $activity->status);

        $this->get(route('activities.show', $activity))->assertOk();

        // Reject non-PDF upload for Berita Acara
        Volt::test('activities.show', ['activity' => $activity])
            ->set('beritaAcaraPdf', UploadedFile::fake()->image('bukan-pdf.jpg'))
            ->call('saveBeritaAcaraPdf')
            ->assertHasErrors(['beritaAcaraPdf']);

        // Upload valid Berita Acara PDF
        Volt::test('activities.show', ['activity' => $activity])
            ->set('beritaAcaraPdf', UploadedFile::fake()->create('berita-acara.pdf', 500, 'application/pdf'))
            ->call('saveBeritaAcaraPdf')
            ->assertHasNoErrors();

        $activity->refresh();
        $this->assertNotNull($activity->berita_acara_pdf_path);
        Storage::disk('public')->assertExists($activity->berita_acara_pdf_path);

        $items = $pku1->items()->get();
        $this->assertCount(3, $items);

        // Reject item documentation with fewer than 3 photos or missing video
        Volt::test('activities.show', ['activity' => $activity])
            ->call('openItemModal', $items[0]->id)
            ->set('photos', [UploadedFile::fake()->image('item0.jpg')])
            ->call('saveItemDocumentation')
            ->assertHasErrors(['photos']);

        // Reject item documentation with 3 photos but missing video
        Volt::test('activities.show', ['activity' => $activity])
            ->call('openItemModal', $items[0]->id)
            ->set('photos', [
                UploadedFile::fake()->image('item0-1.jpg'),
                UploadedFile::fake()->image('item0-2.jpg'),
                UploadedFile::fake()->image('item0-3.jpg'),
            ])
            ->call('saveItemDocumentation')
            ->assertHasErrors(['videos']);

        // Document only item 1 of 3 -> submit must still be rejected
        Volt::test('activities.show', ['activity' => $activity])
            ->call('openItemModal', $items[0]->id)
            ->set('photos', [
                UploadedFile::fake()->image('item0-1.jpg'),
                UploadedFile::fake()->image('item0-2.jpg'),
                UploadedFile::fake()->image('item0-3.jpg'),
            ])
            ->set('videos', [UploadedFile::fake()->create('item0.mp4', 1024, 'video/mp4')])
            ->call('saveItemDocumentation')
            ->assertHasNoErrors()
            ->call('submitForReview')
            ->assertHasErrors(['submit']);

        $this->assertSame(ActivityStatus::Draft, $activity->fresh()->status);

        // Document remaining 2 items -> submit succeeds
        foreach ([$items[1], $items[2]] as $index => $item) {
            Volt::test('activities.show', ['activity' => $activity])
                ->call('openItemModal', $item->id)
                ->set('photos', [
                    UploadedFile::fake()->image("item-{$index}-1.jpg"),
                    UploadedFile::fake()->image("item-{$index}-2.jpg"),
                    UploadedFile::fake()->image("item-{$index}-3.jpg"),
                ])
                ->set('videos', [UploadedFile::fake()->create("item-{$index}.mp4", 1024, 'video/mp4')])
                ->call('saveItemDocumentation')
                ->assertHasNoErrors();
        }

        Volt::test('activities.show', ['activity' => $activity])
            ->call('submitForReview')
            ->assertHasNoErrors();

        $activity->refresh();
        $this->assertSame(ActivityStatus::Submitted, $activity->status);
        $this->assertCount(3, $activity->documentations);

        foreach ($activity->documentations as $doc) {
            $this->assertGreaterThanOrEqual(3, $doc->imageMedia()->count());
            $this->assertGreaterThanOrEqual(1, $doc->videoMedia()->count());
            foreach ($doc->media as $media) {
                Storage::disk('public')->assertExists($media->file_path);
            }
        }
    }
}
