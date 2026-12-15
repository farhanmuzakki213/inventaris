<?php

use App\Enums\ActivityStatus;
use App\Enums\AssignmentRole;
use App\Models\Activity;
use App\Services\ActivityDocumentationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    public string $search = '';

    public string $locationFilter = '';

    public string $statusFilter = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('activities.review'), 403);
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

    public function with(ActivityDocumentationService $documentationService): array
    {
        $user = Auth::user();
        $supervisorLocations = $user->accessibleEventLocations(AssignmentRole::Supervisor)
            ->with('event')
            ->orderBy('location_code')
            ->get();

        $accessibleIds = $supervisorLocations->pluck('id');
        $selectedLocationId = $this->locationFilter !== '' && $accessibleIds->contains((int) $this->locationFilter)
            ? (int) $this->locationFilter
            : null;

        $scopedIds = $selectedLocationId ? collect([$selectedLocationId]) : $accessibleIds;
        $searchTerm = mb_strtolower(trim($this->search));

        $activities = Activity::query()
            ->with(['eventLocation.event', 'createdBy', 'reviewedBy'])
            ->whereIn('event_location_id', $scopedIds)
            ->when($this->statusFilter !== '', fn (Builder $query) => $query->where('status', $this->statusFilter))
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $like = "%{$searchTerm}%";
                $query->whereRaw('LOWER(title) LIKE ?', [$like]);
            })
            ->orderByRaw("CASE WHEN status = 'submitted' THEN 0 WHEN status = 'needs_revision' THEN 1 WHEN status = 'approved' THEN 2 ELSE 3 END")
            ->orderByDesc('activity_date')
            ->orderByDesc('id')
            ->paginate(12);

        $completenessMap = [];
        foreach ($activities as $activity) {
            $completenessMap[$activity->id] = $documentationService->completenessSummary($activity);
        }

        $statusCounts = Activity::query()
            ->whereIn('event_location_id', $accessibleIds)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'supervisorLocations' => $supervisorLocations,
            'activities' => $activities,
            'completenessMap' => $completenessMap,
            'statuses' => ActivityStatus::cases(),
            'submittedCount' => (int) ($statusCounts[ActivityStatus::Submitted->value] ?? 0),
            'revisionCount' => (int) ($statusCounts[ActivityStatus::NeedsRevision->value] ?? 0),
            'approvedCount' => (int) ($statusCounts[ActivityStatus::Approved->value] ?? 0),
        ];
    }
}; ?>

<div class="space-y-6">
    <div>
        <flux:heading size="xl">Pemeriksaan Pengawas</flux:heading>
        <flux:subheading>
            Periksa kesesuaian Berita Acara PDF terhadap dokumentasi seluruh item serta absensi titik lokasi, lalu tentukan ACC atau Revisi.
        </flux:subheading>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-blue-200 bg-blue-50/70 p-4 dark:border-blue-800/60 dark:bg-blue-950/30">
            <div class="text-xs font-medium text-blue-700 dark:text-blue-300">Menunggu Pemeriksaan (Diajukan)</div>
            <div class="mt-1 text-2xl font-bold text-blue-900 dark:text-blue-100">{{ $submittedCount }}</div>
        </div>
        <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-4 dark:border-amber-800/60 dark:bg-amber-950/30">
            <div class="text-xs font-medium text-amber-700 dark:text-amber-300">Dikembalikan (Perlu Revisi)</div>
            <div class="mt-1 text-2xl font-bold text-amber-900 dark:text-amber-100">{{ $revisionCount }}</div>
        </div>
        <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 dark:border-emerald-800/60 dark:bg-emerald-950/30">
            <div class="text-xs font-medium text-emerald-700 dark:text-emerald-300">Disetujui (ACC)</div>
            <div class="mt-1 text-2xl font-bold text-emerald-900 dark:text-emerald-100">{{ $approvedCount }}</div>
        </div>
    </div>

    <div class="grid gap-3 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900 sm:grid-cols-3">
        <flux:input wire:model.live.debounce.300ms="search" label="Cari Judul Kegiatan" placeholder="Cari judul kegiatan..." />

        @if (auth()->user()?->hasAnyRole(['koordinator', 'pengawas']))
            @php
                $assignedLoc = $supervisorLocations->first();
            @endphp
            <div class="flex flex-col justify-center gap-1 rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-xs dark:border-zinc-700 dark:bg-zinc-800/50">
                <span class="text-zinc-500 dark:text-zinc-400">Titik Lokasi Tugas</span>
                @if ($assignedLoc)
                    <div>
                        <flux:badge size="sm" color="zinc">{{ $assignedLoc->location_code }} &mdash; {{ $assignedLoc->location_name }}</flux:badge>
                    </div>
                @else
                    <div>
                        <flux:badge size="sm" color="amber">Belum Ditugaskan</flux:badge>
                    </div>
                @endif
            </div>
        @else
            <flux:select wire:model.live="locationFilter" label="Titik Lokasi Tugas">
                <option value="">Semua Titik Lokasi ({{ $supervisorLocations->count() }})</option>
                @foreach ($supervisorLocations as $loc)
                    <option value="{{ $loc->id }}">{{ $loc->location_code }} — {{ $loc->location_name }}</option>
                @endforeach
            </flux:select>
        @endif

        <flux:select wire:model.live="statusFilter" label="Filter Status">
            <option value="">Semua Status</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->value }}">{{ $status->label() }}</option>
            @endforeach
        </flux:select>
    </div>

    <div class="space-y-3">
        @forelse ($activities as $activity)
            @php
                $summary = $completenessMap[$activity->id] ?? ['completed_items' => 0, 'total_items' => 0, 'has_pdf' => false];
            @endphp
            <div wire:key="review-act-{{ $activity->id }}" class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div class="space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:badge size="sm" color="zinc">{{ $activity->eventLocation?->location_code }}</flux:badge>
                            <flux:badge size="sm" :color="$activity->status->badgeColor()">
                                {{ $activity->status->label() }}
                            </flux:badge>
                            <flux:badge size="sm" :color="$summary['has_pdf'] ? 'green' : 'amber'">
                                {{ $summary['has_pdf'] ? 'PDF Berita Acara Ada' : 'PDF Belum Ada' }}
                            </flux:badge>
                            <flux:badge size="sm" :color="$summary['total_items'] > 0 && $summary['completed_items'] === $summary['total_items'] ? 'green' : 'amber'">
                                Item: {{ $summary['completed_items'] }}/{{ $summary['total_items'] }}
                            </flux:badge>
                        </div>

                        <div class="text-base font-semibold text-zinc-900 dark:text-zinc-100">
                            {{ $activity->title }}
                        </div>

                        <div class="text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $activity->eventLocation?->event?->name }} &bull;
                            {{ $activity->eventLocation?->location_name }} &bull;
                            Tanggal: {{ $activity->activity_date?->format('d M Y') ?? '-' }} &bull;
                            Koordinator: {{ $activity->createdBy?->name ?? '-' }}
                        </div>

                        @if ($activity->review_notes)
                            <p class="text-xs text-zinc-600 dark:text-zinc-300">
                                <strong>Catatan Review:</strong> {{ $activity->review_notes }}
                            </p>
                        @endif
                    </div>

                    <div class="shrink-0">
                        <flux:button
                            size="sm"
                            :variant="$activity->status === ActivityStatus::Submitted ? 'primary' : 'filled'"
                            icon="document-check"
                            :href="route('reviews.show', $activity)"
                            wire:navigate
                        >
                            {{ $activity->status === ActivityStatus::Submitted ? 'Periksa & Putuskan' : 'Lihat Detail' }}
                        </flux:button>
                    </div>
                </div>
            </div>
        @empty
            <div class="rounded-xl border border-dashed border-zinc-300 bg-white p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-400">
                @if ($supervisorLocations->isEmpty())
                    Anda belum ditugaskan sebagai Pengawas pada titik lokasi event mana pun.
                @else
                    Belum ada kegiatan pada titik lokasi tugas Anda yang sesuai filter.
                @endif
            </div>
        @endforelse
    </div>

    <div>
        {{ $activities->links() }}
    </div>
</div>
