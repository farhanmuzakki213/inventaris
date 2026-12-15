<?php

use App\Enums\AssignmentRole;
use App\Models\FieldMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    public string $search = '';

    public string $locationFilter = '';

    public string $statusFilter = 'all';

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $event_location_id = '';

    public string $name = '';

    public string $position_label = '';

    public string $phone = '';

    public bool $is_active = true;

    public function mount(): void
    {
        $this->authorizeManage();

        $locations = Auth::user()
            ->accessibleEventLocations(AssignmentRole::Coordinator)
            ->orderBy('location_code')
            ->get();

        if ($locations->count() === 1) {
            $firstId = (string) $locations->first()->id;
            $this->locationFilter = $firstId;
            $this->event_location_id = $firstId;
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

    public function openCreate(): void
    {
        $this->authorizeManage();
        $this->resetForm();
        $this->showModal = true;
    }

    public function openEdit(int $memberId): void
    {
        $this->authorizeManage();

        $member = FieldMember::findOrFail($memberId);
        $this->authorizeLocation($member->event_location_id);
        $this->resetValidation();

        $this->editingId = $member->id;
        $this->event_location_id = (string) $member->event_location_id;
        $this->name = $member->name;
        $this->position_label = (string) ($member->position_label ?? '');
        $this->phone = (string) ($member->phone ?? '');
        $this->is_active = $member->is_active;
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->authorizeManage();

        $this->name = trim($this->name);
        $this->position_label = trim($this->position_label);
        $this->phone = trim($this->phone);

        $accessibleLocationIds = Auth::user()
            ->accessibleEventLocationIds(AssignmentRole::Coordinator)
            ->all();

        $validated = $this->validate([
            'event_location_id' => ['required', 'integer', Rule::in($accessibleLocationIds)],
            'name' => ['required', 'string', 'max:255'],
            'position_label' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:32'],
            'is_active' => ['boolean'],
        ], [
            'event_location_id.in' => 'Titik lokasi tidak termasuk dalam penugasan Anda.',
        ]);

        $payload = [
            'event_location_id' => (int) $validated['event_location_id'],
            'name' => $validated['name'],
            'position_label' => $validated['position_label'] !== '' ? $validated['position_label'] : null,
            'phone' => $validated['phone'] !== '' ? $validated['phone'] : null,
            'is_active' => (bool) $validated['is_active'],
        ];

        if ($this->editingId) {
            $member = FieldMember::findOrFail($this->editingId);
            $this->authorizeLocation($member->event_location_id);
            $member->update($payload);
            session()->flash('status', 'Data anggota lapangan berhasil diperbarui.');
        } else {
            $payload['created_by_user_id'] = Auth::id();
            FieldMember::create($payload);
            session()->flash('status', 'Anggota lapangan baru berhasil ditambahkan.');
        }

        $this->showModal = false;
        $this->resetForm();
    }

    public function toggleActive(int $memberId): void
    {
        $this->authorizeManage();

        $member = FieldMember::findOrFail($memberId);
        $this->authorizeLocation($member->event_location_id);

        $member->update([
            'is_active' => ! $member->is_active,
        ]);

        session()->flash('status', "Status anggota {$member->name} berhasil diperbarui.");
    }

    public function with(): array
    {
        $user = Auth::user();
        $locations = $user->accessibleEventLocations(AssignmentRole::Coordinator)
            ->with('event')
            ->orderBy('location_code')
            ->get();

        $accessibleIds = $locations->pluck('id');
        $selectedLocationId = $this->locationFilter !== '' && $accessibleIds->contains((int) $this->locationFilter)
            ? (int) $this->locationFilter
            : null;

        $scopedIds = $selectedLocationId ? collect([$selectedLocationId]) : $accessibleIds;
        $searchTerm = mb_strtolower(trim($this->search));

        $members = FieldMember::query()
            ->with('eventLocation.event')
            ->whereIn('event_location_id', $scopedIds)
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $like = "%{$searchTerm}%";
                $query->where(function (Builder $subQuery) use ($like): void {
                    $subQuery->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(position_label, \'\')) LIKE ?', [$like]);
                });
            })
            ->when($this->statusFilter === 'active', fn (Builder $q) => $q->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn (Builder $q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(12);

        return [
            'locations' => $locations,
            'members' => $members,
        ];
    }

    protected function authorizeManage(): void
    {
        abort_unless(Auth::user()?->can('field-members.manage'), 403);
    }

    protected function authorizeLocation(int $locationId): void
    {
        abort_unless(
            Auth::user()?->hasAccessToEventLocation($locationId, AssignmentRole::Coordinator),
            403
        );
    }

    protected function resetForm(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->name = '';
        $this->position_label = '';
        $this->phone = '';
        $this->is_active = true;

        $locations = Auth::user()
            ->accessibleEventLocations(AssignmentRole::Coordinator)
            ->orderBy('location_code')
            ->get();

        $this->event_location_id = $locations->count() === 1
            ? (string) $locations->first()->id
            : ($this->locationFilter !== '' ? $this->locationFilter : '');
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Anggota Lapangan</flux:heading>
            <flux:subheading>
                Kelola daftar anggota tim lapangan (tanpa akun login) pada titik lokasi yang Anda koordinasikan.
            </flux:subheading>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="openCreate">
            Tambah Anggota Lapangan
        </flux:button>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if ($locations->isEmpty())
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-200">
            Akun Anda belum ditugaskan sebagai Koordinator pada titik lokasi event mana pun. Hubungi Administrator.
        </div>
    @endif

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="flex-1">
            <flux:input
                wire:model.live.debounce.300ms="search"
                icon="magnifying-glass"
                placeholder="Cari nama atau posisi anggota..."
            />
        </div>

        @if (auth()->user()?->hasAnyRole(['koordinator', 'pengawas']))
            @php
                $assignedLoc = $locations->first();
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
            <div class="w-full sm:w-64">
                <flux:select wire:model.live="locationFilter">
                    <option value="">Semua Titik Lokasi Tugas</option>
                    @foreach ($locations as $location)
                        <option value="{{ $location->id }}">{{ $location->location_code }} — {{ $location->location_name }}</option>
                    @endforeach
                </flux:select>
            </div>
        @endif

        <div class="w-full sm:w-44">
            <flux:select wire:model.live="statusFilter">
                <option value="all">Semua Status</option>
                <option value="active">Aktif</option>
                <option value="inactive">Nonaktif</option>
            </flux:select>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 text-left text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-3">Titik Lokasi</th>
                        <th class="px-4 py-3">Nama Anggota</th>
                        <th class="px-4 py-3">Posisi / Tugas</th>
                        <th class="px-4 py-3">No. Telepon</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse ($members as $member)
                        <tr wire:key="member-{{ $member->id }}" class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                            <td class="px-4 py-3">
                                <div class="font-mono text-xs font-semibold">{{ $member->eventLocation?->location_code }}</div>
                                <div class="text-xs text-zinc-500">{{ $member->eventLocation?->location_name }}</div>
                            </td>
                            <td class="px-4 py-3 font-medium text-zinc-900 dark:text-zinc-100">{{ $member->name }}</td>
                            <td class="px-4 py-3 text-zinc-600 dark:text-zinc-300">{{ $member->position_label ?: '-' }}</td>
                            <td class="px-4 py-3 font-mono text-xs text-zinc-600 dark:text-zinc-300">{{ $member->phone ?: '-' }}</td>
                            <td class="px-4 py-3">
                                <flux:badge size="sm" :color="$member->is_active ? 'green' : 'zinc'">
                                    {{ $member->is_active ? 'Aktif' : 'Nonaktif' }}
                                </flux:badge>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex items-center gap-2">
                                    <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openEdit({{ $member->id }})">
                                        Edit
                                    </flux:button>
                                    <flux:button size="sm" variant="ghost" wire:click="toggleActive({{ $member->id }})">
                                        {{ $member->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </flux:button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-zinc-500 dark:text-zinc-400">
                                Belum ada anggota lapangan pada titik lokasi terpilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div>
        {{ $members->links() }}
    </div>

    <flux:modal wire:model="showModal" class="max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <div>
                <flux:heading size="lg">
                    {{ $editingId ? 'Edit Anggota Lapangan' : 'Tambah Anggota Lapangan' }}
                </flux:heading>
                <flux:subheading>
                    Anggota lapangan tidak memiliki akun login dan absensinya dicatat oleh Koordinator.
                </flux:subheading>
            </div>

            <flux:select wire:model="event_location_id" label="Titik Lokasi Tugas" required>
                <option value="">Pilih Titik Lokasi...</option>
                @foreach ($locations as $location)
                    <option value="{{ $location->id }}">{{ $location->location_code }} — {{ $location->location_name }}</option>
                @endforeach
            </flux:select>

            <flux:input wire:model="name" label="Nama Lengkap" placeholder="Budi Santoso" required />

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="position_label" label="Jabatan / Posisi (Opsional)" placeholder="Teknisi IT / Verifikator" />
                <flux:input wire:model="phone" label="No. Telepon (Opsional)" placeholder="081234567890" />
            </div>

            <flux:checkbox wire:model="is_active" label="Anggota lapangan aktif" />

            <div class="flex justify-end gap-2 pt-2">
                <flux:modal.close>
                    <flux:button variant="filled">Batal</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit">
                    {{ $editingId ? 'Simpan Perubahan' : 'Simpan Anggota' }}
                </flux:button>
            </div>
        </form>
    </flux:modal>
</div>
