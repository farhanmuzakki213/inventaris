<?php

use App\Models\Location;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    public string $search = '';

    public string $statusFilter = 'all';

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $code = '';

    public string $name = '';

    public string $address = '';

    public string $latitude = '';

    public string $longitude = '';

    public bool $is_active = true;

    public function updatedSearch(): void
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

    public function openEdit(int $locationId): void
    {
        $this->authorizeManage();

        $location = Location::findOrFail($locationId);
        $this->resetValidation();

        $this->editingId = $location->id;
        $this->code = $location->code;
        $this->name = $location->name;
        $this->address = $location->address ?? '';
        $this->latitude = $location->latitude !== null ? (string) $location->latitude : '';
        $this->longitude = $location->longitude !== null ? (string) $location->longitude : '';
        $this->is_active = $location->is_active;
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->authorizeManage();

        $this->code = strtoupper(trim($this->code));
        $this->name = trim($this->name);
        $this->address = trim($this->address);
        $this->latitude = trim($this->latitude);
        $this->longitude = trim($this->longitude);

        $validated = $this->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('locations', 'code')->ignore($this->editingId)],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'is_active' => ['boolean'],
        ], [], [
            'code' => 'Kode Lokasi',
            'name' => 'Nama Lokasi',
            'address' => 'Alamat',
            'latitude' => 'Latitude',
            'longitude' => 'Longitude',
        ]);

        $payload = [
            'code' => $validated['code'],
            'name' => $validated['name'],
            'address' => $validated['address'] !== '' ? $validated['address'] : null,
            'latitude' => $validated['latitude'] !== '' && $validated['latitude'] !== null ? $validated['latitude'] : null,
            'longitude' => $validated['longitude'] !== '' && $validated['longitude'] !== null ? $validated['longitude'] : null,
            'is_active' => (bool) $validated['is_active'],
        ];

        if ($this->editingId) {
            Location::findOrFail($this->editingId)->update($payload);
            session()->flash('status', 'Lokasi berhasil diperbarui.');
        } else {
            Location::create($payload);
            session()->flash('status', 'Lokasi baru berhasil ditambahkan.');
        }

        $this->showModal = false;
        $this->resetForm();
    }

    public function toggleActive(int $locationId): void
    {
        $this->authorizeManage();

        $location = Location::findOrFail($locationId);
        $location->update([
            'is_active' => ! $location->is_active,
        ]);

        session()->flash(
            'status',
            $location->is_active
                ? "Lokasi {$location->name} diaktifkan."
                : "Lokasi {$location->name} dinonaktifkan.",
        );
    }

    public function with(): array
    {
        $user = Auth::user();
        $searchTerm = mb_strtolower(trim($this->search));

        $locations = $user->accessibleLocations()
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $like = "%{$searchTerm}%";
                $query->where(function (Builder $subQuery) use ($like): void {
                    $subQuery->whereRaw('LOWER(code) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(address, \'\')) LIKE ?', [$like]);
                });
            })
            ->when($this->statusFilter === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->orderBy('name')
            ->paginate(10);

        return [
            'locations' => $locations,
            'canManage' => $user->can('locations.manage'),
        ];
    }

    protected function authorizeManage(): void
    {
        abort_unless(Auth::user()?->can('locations.manage'), 403);
    }

    protected function resetForm(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->code = '';
        $this->name = '';
        $this->address = '';
        $this->latitude = '';
        $this->longitude = '';
        $this->is_active = true;
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Master Lokasi</flux:heading>
            <flux:subheading>
                {{ $canManage ? 'Kelola daftar gudang dan cabang operasional.' : 'Daftar lokasi/cabang yang ditugaskan kepada akun Anda.' }}
            </flux:subheading>
        </div>

        @if ($canManage)
            <flux:button variant="primary" icon="plus" wire:click="openCreate">
                Tambah Lokasi
            </flux:button>
        @endif
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="flex-1">
            <flux:input
                wire:model.live.debounce.300ms="search"
                icon="magnifying-glass"
                placeholder="Cari kode, nama, atau alamat lokasi..."
            />
        </div>

        <div class="w-full sm:w-48">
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
                        <th class="px-4 py-3">Kode</th>
                        <th class="px-4 py-3">Nama Lokasi</th>
                        <th class="px-4 py-3">Alamat</th>
                        <th class="px-4 py-3">Koordinat Referensi</th>
                        <th class="px-4 py-3">Status</th>
                        @if ($canManage)
                            <th class="px-4 py-3 text-right">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse ($locations as $location)
                        <tr wire:key="location-{{ $location->id }}" class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                            <td class="px-4 py-3 font-mono text-xs font-semibold text-zinc-900 dark:text-zinc-100">
                                {{ $location->code }}
                            </td>
                            <td class="px-4 py-3 font-medium text-zinc-900 dark:text-zinc-100">
                                {{ $location->name }}
                            </td>
                            <td class="px-4 py-3 text-zinc-600 dark:text-zinc-400">
                                {{ $location->address ?: '-' }}
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-zinc-600 dark:text-zinc-400">
                                @if ($location->latitude !== null && $location->longitude !== null)
                                    {{ $location->latitude }}, {{ $location->longitude }}
                                @else
                                    -
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <flux:badge size="sm" :color="$location->is_active ? 'green' : 'zinc'">
                                    {{ $location->is_active ? 'Aktif' : 'Nonaktif' }}
                                </flux:badge>
                            </td>
                            @if ($canManage)
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openEdit({{ $location->id }})">
                                            Edit
                                        </flux:button>
                                        <flux:button
                                            size="sm"
                                            variant="ghost"
                                            wire:click="toggleActive({{ $location->id }})"
                                        >
                                            {{ $location->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </flux:button>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canManage ? 6 : 5 }}" class="px-4 py-8 text-center text-zinc-500 dark:text-zinc-400">
                                Belum ada data lokasi yang sesuai.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div>
        {{ $locations->links() }}
    </div>

    @if ($canManage)
        <flux:modal wire:model="showModal" class="max-w-lg">
            <form wire:submit="save" class="space-y-5">
                <div>
                    <flux:heading size="lg">
                        {{ $editingId ? 'Edit Lokasi' : 'Tambah Lokasi Baru' }}
                    </flux:heading>
                    <flux:subheading>
                        Isi detail gudang atau cabang beserta koordinat referensi jika tersedia.
                    </flux:subheading>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input
                        wire:model="code"
                        label="Kode Lokasi"
                        placeholder="GDG-JKT"
                        required
                    />

                    <flux:input
                        wire:model="name"
                        label="Nama Lokasi"
                        placeholder="Gudang Pusat Jakarta"
                        required
                    />
                </div>

                <flux:textarea
                    wire:model="address"
                    label="Alamat"
                    rows="2"
                    placeholder="Alamat lengkap cabang/gudang"
                />

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input
                        wire:model="latitude"
                        label="Latitude (Opsional)"
                        placeholder="-6.14867300"
                    />

                    <flux:input
                        wire:model="longitude"
                        label="Longitude (Opsional)"
                        placeholder="106.87584200"
                    />
                </div>

                <flux:checkbox wire:model="is_active" label="Lokasi aktif digunakan untuk transaksi" />

                <div class="flex justify-end gap-2 pt-2">
                    <flux:modal.close>
                        <flux:button variant="filled">Batal</flux:button>
                    </flux:modal.close>
                    <flux:button variant="primary" type="submit">
                        {{ $editingId ? 'Simpan Perubahan' : 'Simpan Lokasi' }}
                    </flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
