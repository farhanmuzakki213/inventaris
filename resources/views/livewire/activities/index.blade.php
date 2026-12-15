<?php

use App\Enums\ActivityStatus;
use App\Enums\AssignmentRole;
use App\Models\Activity;
use App\Services\ActivityDocumentationService;
use App\Services\ArchiveExportService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    public string $search = '';

    #[Url(as: 'location')]
    public string $locationFilter = '';

    public string $statusFilter = '';

    public bool $showCreateModal = false;

    public string $event_location_id = '';

    public string $title = '';

    public string $activity_date = '';

    public string $description = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('activities.view'), 403);

        $this->activity_date = now('Asia/Jakarta')->toDateString();

        $coordLocations = Auth::user()
            ->accessibleEventLocations(AssignmentRole::Coordinator)
            ->orderBy('location_code')
            ->get();

        if ($coordLocations->count() === 1) {
            $this->event_location_id = (string) $coordLocations->first()->id;
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedLocationFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        abort_unless(Auth::user()?->can('activities.create'), 403);
        $this->resetValidation();
        $this->title = '';
        $this->description = '';
        $this->activity_date = now('Asia/Jakarta')->toDateString();
        $this->showCreateModal = true;
    }

    public function createActivity(ActivityDocumentationService $service): void
    {
        $user = Auth::user();
        abort_unless($user?->can('activities.create'), 403);

        $coordLocationIds = $user->accessibleEventLocationIds(AssignmentRole::Coordinator)->all();

        $validated = $this->validate([
            'event_location_id' => ['required', 'integer', Rule::in($coordLocationIds)],
            'title' => ['required', 'string', 'max:255'],
            'activity_date' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:2000'],
        ], [
            'event_location_id.in' => 'Titik lokasi tidak termasuk dalam penugasan Koordinator Anda.',
        ]);

        $activity = $service->createActivity($user, $validated);

        $this->showCreateModal = false;
        session()->flash('status', 'Kegiatan berhasil dibuat. Silakan unggah Berita Acara PDF dan dokumentasi seluruh item.');

        $this->redirectRoute('activities.show', ['activity' => $activity->id], navigate: true);
    }

    public function with(ActivityDocumentationService $service, ArchiveExportService $archiveExportService): array
    {
        $user = Auth::user();
        $accessibleLocations = $user->accessibleEventLocations()
            ->with('event')
            ->orderBy('location_code')
            ->get();

        $accessibleIds = $accessibleLocations->pluck('id');
        $selectedLocationId = $this->locationFilter !== '' && $accessibleIds->contains((int) $this->locationFilter)
            ? (int) $this->locationFilter
            : null;

        $scopedIds = $selectedLocationId ? collect([$selectedLocationId]) : $accessibleIds;
        $searchTerm = mb_strtolower(trim($this->search));

        $activities = Activity::query()
            ->with(['eventLocation.event', 'createdBy'])
            ->whereIn('event_location_id', $scopedIds)
            ->when($this->statusFilter !== '', fn (Builder $q) => $q->where('status', $this->statusFilter))
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $like = "%{$searchTerm}%";
                $query->whereRaw('LOWER(title) LIKE ?', [$like]);
            })
            ->orderByDesc('activity_date')
            ->orderByDesc('id')
            ->paginate(12);

        $completenessMap = [];
        foreach ($activities as $activity) {
            $completenessMap[$activity->id] = $service->completenessSummary($activity);
        }

        $coordinatorLocations = $user->hasRole('koordinator')
            ? $user->accessibleEventLocations(AssignmentRole::Coordinator)->with('event')->orderBy('location_code')->get()
            : collect();

        $isFieldRole = $user->hasAnyRole(['pengawas', 'koordinator']);
        $assignedLocationForZip = $isFieldRole && $user->can('activities.download-zip')
            ? $accessibleLocations->first()
            : null;
        $canDownloadLocationZip = $assignedLocationForZip !== null
            && $archiveExportService->locationHasDownloadableFiles($assignedLocationForZip);

        return [
            'accessibleLocations' => $accessibleLocations,
            'coordinatorLocations' => $coordinatorLocations,
            'activities' => $activities,
            'completenessMap' => $completenessMap,
            'assignedLocationForZip' => $assignedLocationForZip,
            'canDownloadLocationZip' => $canDownloadLocationZip,
            'statuses' => ActivityStatus::cases(),
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Kegiatan &amp; Dokumentasi Item</flux:heading>
            <flux:subheading>
                Kelola kegiatan per titik lokasi, lengkapi dokumentasi seluruh item (min. 3 foto + 1 video) dan Berita Acara PDF.
            </flux:subheading>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @can('monitoring.view')
                <flux:button size="sm" variant="filled" icon="arrow-left" :href="route('monitoring.index')" wire:navigate>
                    Kembali ke Monitoring
                </flux:button>
            @endcan

            @if ($canDownloadLocationZip)
                <flux:button
                    size="sm"
                    variant="filled"
                    icon="archive-box-arrow-down"
                    :href="route('monitoring.download.location-zip', $assignedLocationForZip)"
                >
                    Unduh ZIP Lokasi
                </flux:button>
            @endif

            @can('activities.create')
                <flux:button variant="primary" icon="plus" wire:click="openCreateModal">
                    Buat Kegiatan Baru
                </flux:button>
            @endcan
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <div class="grid gap-3 sm:grid-cols-3">
        <flux:input
            wire:model.live.debounce.300ms="search"
            icon="magnifying-glass"
            placeholder="Cari judul kegiatan..."
        />

        @if (auth()->user()?->hasAnyRole(['koordinator', 'pengawas']))
            @php
                $assignedLoc = $accessibleLocations->first();
            @endphp
            <div class="flex items-center gap-2 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-800/50">
                <span class="text-zinc-500 dark:text-zinc-400">Lokasi:</span>
                @if ($assignedLoc)
                    <flux:badge size="sm" color="zinc">{{ $assignedLoc->location_code }} &mdash; {{ $assignedLoc->location_name }}</flux:badge>
                @else
                    <flux:badge size="sm" color="amber">Belum Ditugaskan</flux:badge>
                @endif
            </div>
        @else
            <flux:select wire:model.live="locationFilter">
                <option value="">Semua Titik Lokasi Terakses</option>
                @foreach ($accessibleLocations as $location)
                    <option value="{{ $location->id }}">{{ $location->location_code }} — {{ $location->location_name }}</option>
                @endforeach
            </flux:select>
        @endif

        <flux:select wire:model.live="statusFilter">
            <option value="">Semua Status</option>
            @foreach ($statuses as $activityStatus)
                <option value="{{ $activityStatus->value }}">{{ $activityStatus->label() }}</option>
            @endforeach
        </flux:select>
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 text-left text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-3">Kegiatan</th>
                        <th class="px-4 py-3">Titik Lokasi</th>
                        <th class="px-4 py-3">Kelengkapan Item</th>
                        <th class="px-4 py-3">Berita Acara PDF</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse ($activities as $activity)
                        @php
                            $summary = $completenessMap[$activity->id] ?? ['completed_items' => 0, 'total_items' => 0, 'has_pdf' => false];
                        @endphp
                        <tr wire:key="act-{{ $activity->id }}" class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                            <td class="px-4 py-3">
                                <div class="font-medium text-zinc-900 dark:text-zinc-100">{{ $activity->title }}</div>
                                <div class="text-xs text-zinc-500">
                                    {{ $activity->activity_date?->format('d M Y') ?? '-' }} &bull; oleh {{ $activity->createdBy?->name }}
                                </div>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <div class="font-mono font-semibold">{{ $activity->eventLocation?->location_code }}</div>
                                <div class="text-zinc-500">{{ $activity->eventLocation?->location_name }}</div>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <flux:badge size="sm" :color="$summary['total_items'] > 0 && $summary['completed_items'] === $summary['total_items'] ? 'green' : 'amber'">
                                    {{ $summary['completed_items'] }} / {{ $summary['total_items'] }} item lengkap
                                </flux:badge>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <flux:badge size="sm" :color="$summary['has_pdf'] ? 'green' : 'zinc'">
                                    {{ $summary['has_pdf'] ? 'PDF Terunggah' : 'Belum Ada PDF' }}
                                </flux:badge>
                            </td>
                            <td class="px-4 py-3">
                                <flux:badge size="sm" :color="$activity->status->badgeColor()">
                                    {{ $activity->status->label() }}
                                </flux:badge>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <flux:button size="sm" variant="filled" icon="folder-open" :href="route('activities.show', $activity)" wire:navigate>
                                    @can('activities.create')
                                        Kelola / Detail
                                    @else
                                        Lihat Detail
                                    @endcan
                                </flux:button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-zinc-500 dark:text-zinc-400">
                                Belum ada kegiatan pada titik lokasi terakses.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div>
        {{ $activities->links() }}
    </div>

    @can('activities.create')
        <flux:modal wire:model="showCreateModal" class="max-w-lg">
            <form wire:submit="createActivity" class="space-y-5">
                <div>
                    <flux:heading size="lg">Buat Kegiatan Baru</flux:heading>
                    <flux:subheading>
                        Setelah dibuat, Anda wajib melengkapi dokumentasi seluruh item titik lokasi serta mengunggah Berita Acara PDF.
                    </flux:subheading>
                </div>

                <flux:select wire:model="event_location_id" label="Titik Lokasi Event" required>
                    <option value="">Pilih Titik Lokasi...</option>
                    @foreach ($coordinatorLocations as $location)
                        <option value="{{ $location->id }}">{{ $location->location_code }} — {{ $location->location_name }}</option>
                    @endforeach
                </flux:select>

                <flux:input wire:model="title" label="Judul Kegiatan" placeholder="Pelaksanaan Sesi 1 Hari Pertama" required />

                <flux:input wire:model="activity_date" label="Tanggal Kegiatan" type="date" required />

                <flux:textarea wire:model="description" label="Deskripsi (Opsional)" rows="3" />

                <div class="flex justify-end gap-2 pt-2">
                    <flux:modal.close>
                        <flux:button variant="filled">Batal</flux:button>
                    </flux:modal.close>
                    <flux:button variant="primary" type="submit">Buat Kegiatan</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan
</div>
