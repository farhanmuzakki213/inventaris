<?php

use App\Enums\AssignmentRole;
use App\Models\Event;
use App\Models\EventLocation;
use App\Models\EventLocationAssignment;
use App\Models\EventLocationItem;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Event $event;

    public bool $showLocationModal = false;

    public ?int $editingLocationId = null;

    public string $location_code = '';

    public string $location_name = '';

    public string $address = '';

    public string $latitude = '';

    public string $longitude = '';

    public bool $showAssignmentModal = false;

    public ?int $assignmentLocationId = null;

    public string $assignmentLocationTitle = '';

    /** @var array<int, int|string> */
    public array $selectedCoordinatorIds = [];

    /** @var array<int, int|string> */
    public array $selectedSupervisorIds = [];

    public bool $showItemModal = false;

    public ?int $itemLocationId = null;

    public string $itemLocationTitle = '';

    public ?int $editingItemId = null;

    public string $item_code = '';

    public string $item_name = '';

    public string $unit = '';

    public int $sort_order = 1;

    public function mount(Event $event): void
    {
        $this->authorizeManage();
        $this->event = $event;
    }

    public function openCreateLocation(): void
    {
        $this->authorizeManage();
        $this->resetLocationForm();
        $this->showLocationModal = true;
    }

    public function openEditLocation(int $locationId): void
    {
        $this->authorizeManage();

        $location = $this->findEventLocation($locationId);
        $this->resetValidation();

        $this->editingLocationId = $location->id;
        $this->location_code = $location->location_code;
        $this->location_name = $location->location_name;
        $this->address = (string) ($location->address ?? '');
        $this->latitude = $location->latitude !== null ? (string) $location->latitude : '';
        $this->longitude = $location->longitude !== null ? (string) $location->longitude : '';
        $this->showLocationModal = true;
    }

    public function saveLocation(): void
    {
        $this->authorizeManage();

        $this->location_code = Str::upper(trim($this->location_code));
        $this->location_name = trim($this->location_name);
        $this->address = trim($this->address);
        $this->latitude = trim($this->latitude);
        $this->longitude = trim($this->longitude);

        $validated = $this->validate([
            'location_code' => [
                'required',
                'string',
                'max:64',
                Rule::unique('event_locations', 'location_code')
                    ->where(fn ($query) => $query->where('event_id', $this->event->id))
                    ->ignore($this->editingLocationId),
            ],
            'location_name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $payload = [
            'event_id' => $this->event->id,
            'location_code' => $validated['location_code'],
            'location_name' => $validated['location_name'],
            'address' => $validated['address'] !== '' ? $validated['address'] : null,
            'latitude' => $validated['latitude'] !== '' ? $validated['latitude'] : null,
            'longitude' => $validated['longitude'] !== '' ? $validated['longitude'] : null,
        ];

        if ($this->editingLocationId) {
            $this->findEventLocation($this->editingLocationId)->update($payload);
            session()->flash('status', 'Titik lokasi berhasil diperbarui.');
        } else {
            EventLocation::create($payload);
            session()->flash('status', 'Titik lokasi baru berhasil ditambahkan.');
        }

        $this->showLocationModal = false;
        $this->resetLocationForm();
    }

    public function deleteLocation(int $locationId): void
    {
        $this->authorizeManage();

        $location = $this->event->locations()
            ->withCount(['activities', 'attendances'])
            ->findOrFail($locationId);

        if ($location->activities_count > 0 || $location->attendances_count > 0) {
            session()->flash('error', 'Titik lokasi tidak dapat dihapus karena sudah memiliki data absensi atau kegiatan.');

            return;
        }

        $location->delete();
        session()->flash('status', 'Titik lokasi berhasil dihapus.');
    }

    public function openAssignments(int $locationId): void
    {
        $this->authorizeManage();

        $location = $this->event->locations()
            ->with(['coordinators', 'supervisors'])
            ->findOrFail($locationId);

        $this->resetValidation();
        $this->assignmentLocationId = $location->id;
        $this->assignmentLocationTitle = "{$location->location_code} — {$location->location_name}";
        $this->selectedCoordinatorIds = $location->coordinators->pluck('id')->map(fn (int $id) => (string) $id)->all();
        $this->selectedSupervisorIds = $location->supervisors->pluck('id')->map(fn (int $id) => (string) $id)->all();
        $this->showAssignmentModal = true;
    }

    public function saveAssignments(): void
    {
        $this->authorizeManage();

        $location = $this->findEventLocation((int) $this->assignmentLocationId);

        $coordinatorIds = collect($this->selectedCoordinatorIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        $supervisorIds = collect($this->selectedSupervisorIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        $validCoordinatorIds = User::query()
            ->active()
            ->role('koordinator')
            ->whereIn('id', $coordinatorIds)
            ->pluck('id');

        if ($validCoordinatorIds->count() !== $coordinatorIds->count()) {
            $this->addError('selectedCoordinatorIds', 'Hanya akun aktif ber-role Koordinator yang dapat ditugaskan.');

            return;
        }

        $validSupervisorIds = User::query()
            ->active()
            ->role('pengawas')
            ->whereIn('id', $supervisorIds)
            ->pluck('id');

        if ($validSupervisorIds->count() !== $supervisorIds->count()) {
            $this->addError('selectedSupervisorIds', 'Hanya akun aktif ber-role Pengawas yang dapat ditugaskan.');

            return;
        }

        DB::transaction(function () use ($location, $validCoordinatorIds, $validSupervisorIds): void {
            EventLocationAssignment::where('event_location_id', $location->id)->delete();

            foreach ($validCoordinatorIds as $userId) {
                EventLocationAssignment::create([
                    'event_location_id' => $location->id,
                    'user_id' => $userId,
                    'assignment_role' => AssignmentRole::Coordinator->value,
                ]);
            }

            foreach ($validSupervisorIds as $userId) {
                EventLocationAssignment::create([
                    'event_location_id' => $location->id,
                    'user_id' => $userId,
                    'assignment_role' => AssignmentRole::Supervisor->value,
                ]);
            }
        });

        session()->flash('status', 'Penugasan Koordinator dan Pengawas berhasil disimpan.');
        $this->showAssignmentModal = false;
    }

    public function openItems(int $locationId): void
    {
        $this->authorizeManage();

        $location = $this->findEventLocation($locationId);
        $this->itemLocationId = $location->id;
        $this->itemLocationTitle = "{$location->location_code} — {$location->location_name}";
        $this->resetItemForm();
        $this->showItemModal = true;
    }

    public function editItem(int $itemId): void
    {
        $this->authorizeManage();

        $location = $this->findEventLocation((int) $this->itemLocationId);
        $item = $location->items()->findOrFail($itemId);

        $this->resetValidation();
        $this->editingItemId = $item->id;
        $this->item_code = $item->item_code;
        $this->item_name = $item->item_name;
        $this->unit = (string) ($item->unit ?? '');
        $this->sort_order = $item->sort_order;
    }

    public function saveItem(): void
    {
        $this->authorizeManage();

        $location = $this->findEventLocation((int) $this->itemLocationId);

        $this->item_code = Str::upper(trim($this->item_code));
        $this->item_name = trim($this->item_name);
        $this->unit = trim($this->unit);

        $validated = $this->validate([
            'item_code' => [
                'required',
                'string',
                'max:64',
                Rule::unique('event_location_items', 'item_code')
                    ->where(fn ($query) => $query->where('event_location_id', $location->id))
                    ->ignore($this->editingItemId),
            ],
            'item_name' => ['required', 'string', 'max:255'],
            'unit' => ['nullable', 'string', 'max:32'],
            'sort_order' => ['required', 'integer', 'min:0'],
        ]);

        $payload = [
            'event_location_id' => $location->id,
            'item_code' => $validated['item_code'],
            'item_name' => $validated['item_name'],
            'unit' => $validated['unit'] !== '' ? $validated['unit'] : null,
            'sort_order' => $validated['sort_order'],
        ];

        if ($this->editingItemId) {
            $location->items()->findOrFail($this->editingItemId)->update($payload);
            session()->flash('status', 'Item titik lokasi berhasil diperbarui.');
        } else {
            EventLocationItem::create($payload);
            session()->flash('status', 'Item titik lokasi berhasil ditambahkan.');
        }

        $this->resetItemForm();
    }

    public function deleteItem(int $itemId): void
    {
        $this->authorizeManage();

        $location = $this->findEventLocation((int) $this->itemLocationId);
        $item = $location->items()->withCount('documentations')->findOrFail($itemId);

        if ($item->documentations_count > 0) {
            session()->flash('error', 'Item tidak dapat dihapus karena sudah memiliki dokumentasi kegiatan.');

            return;
        }

        $item->delete();
        if ($this->editingItemId === $itemId) {
            $this->resetItemForm();
        }
        session()->flash('status', 'Item titik lokasi berhasil dihapus.');
    }

    public function cancelEditItem(): void
    {
        $this->resetItemForm();
    }

    public function with(): array
    {
        $locations = $this->event->locations()
            ->with(['coordinators', 'supervisors', 'items'])
            ->withCount(['activities', 'attendances'])
            ->orderBy('location_code')
            ->get();

        $activeLocationItems = $this->itemLocationId
            ? EventLocationItem::where('event_location_id', $this->itemLocationId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
            : collect();

        return [
            'locations' => $locations,
            'availableCoordinators' => User::query()->active()->role('koordinator')->orderBy('name')->get(),
            'availableSupervisors' => User::query()->active()->role('pengawas')->orderBy('name')->get(),
            'activeLocationItems' => $activeLocationItems,
        ];
    }

    protected function findEventLocation(int $locationId): EventLocation
    {
        return $this->event->locations()->findOrFail($locationId);
    }

    protected function authorizeManage(): void
    {
        abort_unless(Auth::user()?->can('events.manage'), 403);
    }

    protected function resetLocationForm(): void
    {
        $this->resetValidation();
        $this->editingLocationId = null;
        $this->location_code = '';
        $this->location_name = '';
        $this->address = '';
        $this->latitude = '';
        $this->longitude = '';
    }

    protected function resetItemForm(): void
    {
        $this->resetValidation();
        $this->editingItemId = null;
        $this->item_code = '';
        $this->item_name = '';
        $this->unit = '';
        $nextOrder = $this->itemLocationId
            ? ((int) EventLocationItem::where('event_location_id', $this->itemLocationId)->max('sort_order') + 1)
            : 1;
        $this->sort_order = $nextOrder;
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="flex items-center gap-2">
                <flux:button size="sm" variant="ghost" icon="arrow-left" :href="route('admin.events.index')" wire:navigate>
                    Kembali
                </flux:button>
                <flux:badge size="sm" color="zinc">{{ $event->code }}</flux:badge>
            </div>
            <flux:heading size="xl" class="mt-2">{{ $event->name }}</flux:heading>
            <flux:subheading>
                Periode {{ $event->start_date?->format('d M Y') }} – {{ $event->end_date?->format('d M Y') }}. Atur titik lokasi, penugasan Koordinator &amp; Pengawas, serta daftar item tiap lokasi.
            </flux:subheading>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="openCreateLocation">
            Tambah Titik Lokasi
        </flux:button>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error'))
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-200">
            {{ session('error') }}
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        @forelse ($locations as $location)
            <div wire:key="event-loc-{{ $location->id }}" class="flex flex-col justify-between gap-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <div class="space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-xs font-semibold text-zinc-700 dark:text-zinc-300">{{ $location->location_code }}</span>
                                <flux:badge size="sm" color="zinc">{{ $location->items->count() }} item</flux:badge>
                            </div>
                            <h3 class="mt-1 text-base font-semibold text-zinc-900 dark:text-zinc-100">
                                {{ $location->location_name }}
                            </h3>
                            @if ($location->address)
                                <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{{ $location->address }}</p>
                            @endif
                            @if ($location->latitude !== null && $location->longitude !== null)
                                <p class="mt-1 font-mono text-[11px] text-zinc-500 dark:text-zinc-400">
                                    GPS: {{ $location->latitude }}, {{ $location->longitude }}
                                </p>
                            @endif
                        </div>

                        <div class="flex items-center gap-1">
                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openEditLocation({{ $location->id }})" />
                            <flux:button
                                size="sm"
                                variant="ghost"
                                icon="trash"
                                wire:click="deleteLocation({{ $location->id }})"
                                wire:confirm="Hapus titik lokasi ini?"
                            />
                        </div>
                    </div>

                    <div class="grid gap-3 rounded-lg bg-zinc-50 p-3 text-xs dark:bg-zinc-800/60 sm:grid-cols-2">
                        <div>
                            <div class="font-semibold text-zinc-600 dark:text-zinc-300">Koordinator</div>
                            <div class="mt-1 flex flex-wrap gap-1">
                                @forelse ($location->coordinators as $coordinator)
                                    <flux:badge size="sm" color="blue">{{ $coordinator->name }}</flux:badge>
                                @empty
                                    <span class="text-amber-600 dark:text-amber-400">Belum ditugaskan</span>
                                @endforelse
                            </div>
                        </div>
                        <div>
                            <div class="font-semibold text-zinc-600 dark:text-zinc-300">Pengawas</div>
                            <div class="mt-1 flex flex-wrap gap-1">
                                @forelse ($location->supervisors as $supervisor)
                                    <flux:badge size="sm" color="emerald">{{ $supervisor->name }}</flux:badge>
                                @empty
                                    <span class="text-amber-600 dark:text-amber-400">Belum ditugaskan</span>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="text-xs font-semibold text-zinc-600 dark:text-zinc-300">Daftar Item Wajib Dokumentasi</div>
                        @if ($location->items->isEmpty())
                            <p class="mt-1 text-xs text-amber-600 dark:text-amber-400">Belum ada item ditetapkan untuk titik lokasi ini.</p>
                        @else
                            <ul class="mt-2 space-y-1 text-xs text-zinc-700 dark:text-zinc-300">
                                @foreach ($location->items as $item)
                                    <li class="flex items-center justify-between rounded border border-zinc-100 px-2.5 py-1.5 dark:border-zinc-800">
                                        <span>
                                            <span class="font-mono font-semibold">{{ $item->item_code }}</span>
                                            — {{ $item->item_name }}
                                        </span>
                                        @if ($item->unit)
                                            <flux:badge size="sm" color="zinc">{{ $item->unit }}</flux:badge>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>

                <div class="flex flex-wrap gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                    <flux:button size="sm" variant="filled" icon="users" wire:click="openAssignments({{ $location->id }})">
                        Atur Petugas
                    </flux:button>
                    <flux:button size="sm" variant="filled" icon="clipboard-document-list" wire:click="openItems({{ $location->id }})">
                        Kelola Item ({{ $location->items->count() }})
                    </flux:button>
                </div>
            </div>
        @empty
            <div class="rounded-xl border border-dashed border-zinc-300 bg-white p-8 text-center text-sm text-zinc-500 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-400 lg:col-span-2">
                Belum ada titik lokasi pada event ini. Klik <strong>Tambah Titik Lokasi</strong> untuk memulai.
            </div>
        @endforelse
    </div>

    <!-- Modal Tambah/Edit Titik Lokasi -->
    <flux:modal wire:model="showLocationModal" class="max-w-lg">
        <form wire:submit="saveLocation" class="space-y-5">
            <div>
                <flux:heading size="lg">
                    {{ $editingLocationId ? 'Edit Titik Lokasi' : 'Tambah Titik Lokasi Event' }}
                </flux:heading>
                <flux:subheading>
                    Tentukan kode, nama, alamat, dan koordinat referensi titik lokasi event.
                </flux:subheading>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="location_code" label="Kode Titik Lokasi" placeholder="PKU-01" required />
                <flux:input wire:model="location_name" label="Nama Titik Lokasi" placeholder="Lokasi Pekanbaru 1" required />
            </div>

            <flux:textarea wire:model="address" label="Alamat" rows="2" placeholder="Alamat lengkap lokasi event" />

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="latitude" label="Latitude (Opsional)" placeholder="0.50706770" />
                <flux:input wire:model="longitude" label="Longitude (Opsional)" placeholder="101.44777930" />
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <flux:modal.close>
                    <flux:button variant="filled">Batal</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit">
                    {{ $editingLocationId ? 'Simpan Perubahan' : 'Simpan Lokasi' }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <!-- Modal Penugasan Koordinator & Pengawas -->
    <flux:modal wire:model="showAssignmentModal" class="max-w-xl">
        <form wire:submit="saveAssignments" class="space-y-5">
            <div>
                <flux:heading size="lg">Penugasan Petugas Titik Lokasi</flux:heading>
                <flux:subheading>{{ $assignmentLocationTitle }}</flux:subheading>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="space-y-2">
                    <div class="text-sm font-medium text-zinc-800 dark:text-zinc-200">Koordinator</div>
                    <div class="max-h-52 space-y-2 overflow-y-auto rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                        @forelse ($availableCoordinators as $coordinator)
                            <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-200">
                                <input
                                    type="checkbox"
                                    wire:model="selectedCoordinatorIds"
                                    value="{{ $coordinator->id }}"
                                    class="rounded border-zinc-300 text-zinc-900 focus:ring-zinc-500 dark:border-zinc-600 dark:bg-zinc-800"
                                />
                                <div>
                                    <div class="font-medium">{{ $coordinator->name }}</div>
                                    <div class="text-xs text-zinc-500">{{ $coordinator->email }}</div>
                                </div>
                            </label>
                        @empty
                            <p class="text-xs text-zinc-500">Belum ada akun Koordinator aktif.</p>
                        @endforelse
                    </div>
                    @error('selectedCoordinatorIds')
                        <p class="text-xs text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-2">
                    <div class="text-sm font-medium text-zinc-800 dark:text-zinc-200">Pengawas</div>
                    <div class="max-h-52 space-y-2 overflow-y-auto rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                        @forelse ($availableSupervisors as $supervisor)
                            <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-200">
                                <input
                                    type="checkbox"
                                    wire:model="selectedSupervisorIds"
                                    value="{{ $supervisor->id }}"
                                    class="rounded border-zinc-300 text-zinc-900 focus:ring-zinc-500 dark:border-zinc-600 dark:bg-zinc-800"
                                />
                                <div>
                                    <div class="font-medium">{{ $supervisor->name }}</div>
                                    <div class="text-xs text-zinc-500">{{ $supervisor->email }}</div>
                                </div>
                            </label>
                        @empty
                            <p class="text-xs text-zinc-500">Belum ada akun Pengawas aktif.</p>
                        @endforelse
                    </div>
                    @error('selectedSupervisorIds')
                        <p class="text-xs text-rose-600">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <flux:modal.close>
                    <flux:button variant="filled">Batal</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit">Simpan Penugasan</flux:button>
            </div>
        </form>
    </flux:modal>

    <!-- Modal Kelola Item per Titik Lokasi -->
    <flux:modal wire:model="showItemModal" class="max-w-2xl">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Daftar Item Titik Lokasi</flux:heading>
                <flux:subheading>{{ $itemLocationTitle }}</flux:subheading>
            </div>

            <form wire:submit="saveItem" class="space-y-4 rounded-xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/40">
                <div class="text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                    {{ $editingItemId ? 'Edit Item' : 'Tambah Item Baru' }}
                </div>

                <div class="grid gap-3 sm:grid-cols-4">
                    <flux:input wire:model="item_code" label="Kode Item" placeholder="ITM-01" required />
                    <div class="sm:col-span-2">
                        <flux:input wire:model="item_name" label="Nama Item" placeholder="Meja Registrasi" required />
                    </div>
                    <flux:input wire:model="unit" label="Satuan" placeholder="unit / set" />
                </div>

                <div class="flex flex-wrap items-end justify-between gap-3">
                    <div class="w-32">
                        <flux:input wire:model="sort_order" label="Urutan" type="number" min="0" required />
                    </div>

                    <div class="flex gap-2">
                        @if ($editingItemId)
                            <flux:button size="sm" variant="filled" wire:click="cancelEditItem">Batal Edit</flux:button>
                        @endif
                        <flux:button size="sm" variant="primary" type="submit">
                            {{ $editingItemId ? 'Perbarui Item' : 'Tambah Item' }}
                        </flux:button>
                    </div>
                </div>
            </form>

            <div class="max-h-72 overflow-y-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
                <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                    <thead class="bg-zinc-50 text-left text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                        <tr>
                            <th class="px-3 py-2">#</th>
                            <th class="px-3 py-2">Kode</th>
                            <th class="px-3 py-2">Nama Item</th>
                            <th class="px-3 py-2">Satuan</th>
                            <th class="px-3 py-2 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                        @forelse ($activeLocationItems as $item)
                            <tr wire:key="loc-item-{{ $item->id }}">
                                <td class="px-3 py-2 text-xs text-zinc-500">{{ $item->sort_order }}</td>
                                <td class="px-3 py-2 font-mono text-xs font-semibold">{{ $item->item_code }}</td>
                                <td class="px-3 py-2">{{ $item->item_name }}</td>
                                <td class="px-3 py-2 text-xs text-zinc-500">{{ $item->unit ?: '-' }}</td>
                                <td class="px-3 py-2 text-right">
                                    <div class="inline-flex gap-1">
                                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editItem({{ $item->id }})" />
                                        <flux:button
                                            size="sm"
                                            variant="ghost"
                                            icon="trash"
                                            wire:click="deleteItem({{ $item->id }})"
                                            wire:confirm="Hapus item ini?"
                                        />
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-3 py-6 text-center text-xs text-zinc-500">
                                    Belum ada item untuk titik lokasi ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="flex justify-end">
                <flux:modal.close>
                    <flux:button variant="filled">Tutup</flux:button>
                </flux:modal.close>
            </div>
        </div>
    </flux:modal>
</div>
