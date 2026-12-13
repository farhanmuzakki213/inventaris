<?php

use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    public string $search = '';

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $code = '';

    public string $name = '';

    public string $start_date = '';

    public string $end_date = '';

    public string $description = '';

    public function mount(): void
    {
        $this->authorizeManage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->authorizeManage();
        $this->resetForm();
        $this->showModal = true;
    }

    public function openEdit(int $eventId): void
    {
        $this->authorizeManage();

        $event = Event::findOrFail($eventId);
        $this->resetValidation();

        $this->editingId = $event->id;
        $this->code = $event->code;
        $this->name = $event->name;
        $this->start_date = $event->start_date?->format('Y-m-d') ?? '';
        $this->end_date = $event->end_date?->format('Y-m-d') ?? '';
        $this->description = (string) ($event->description ?? '');
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->authorizeManage();

        $this->code = Str::upper(trim($this->code));
        $this->name = trim($this->name);
        $this->description = trim($this->description);

        $validated = $this->validate([
            'code' => [
                'required',
                'string',
                'max:64',
                Rule::unique('events', 'code')->ignore($this->editingId),
            ],
            'name' => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'description' => ['nullable', 'string', 'max:2000'],
        ], [
            'end_date.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
        ]);

        $payload = [
            'code' => $validated['code'],
            'name' => $validated['name'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'description' => $validated['description'] !== '' ? $validated['description'] : null,
        ];

        if ($this->editingId) {
            Event::findOrFail($this->editingId)->update($payload);
            session()->flash('status', 'Data event berhasil diperbarui.');
        } else {
            Event::create($payload);
            session()->flash('status', 'Event baru berhasil ditambahkan.');
        }

        $this->showModal = false;
        $this->resetForm();
    }

    public function deleteEvent(int $eventId): void
    {
        $this->authorizeManage();

        $event = Event::with(['locations' => fn ($query) => $query->withCount(['activities', 'attendances'])])
            ->findOrFail($eventId);

        $hasOperationalData = $event->locations->contains(
            fn ($location) => $location->activities_count > 0 || $location->attendances_count > 0
        );

        if ($hasOperationalData) {
            session()->flash('error', 'Event tidak dapat dihapus karena sudah memiliki data absensi atau kegiatan.');

            return;
        }

        $event->delete();
        session()->flash('status', 'Event berhasil dihapus.');
    }

    public function with(): array
    {
        $searchTerm = mb_strtolower(trim($this->search));

        $events = Event::query()
            ->withCount('locations')
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $like = "%{$searchTerm}%";
                $query->where(function (Builder $subQuery) use ($like): void {
                    $subQuery->whereRaw('LOWER(code) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(name) LIKE ?', [$like]);
                });
            })
            ->orderByDesc('start_date')
            ->orderBy('code')
            ->paginate(10);

        return [
            'events' => $events,
        ];
    }

    protected function authorizeManage(): void
    {
        abort_unless(Auth::user()?->can('events.manage'), 403);
    }

    protected function resetForm(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->code = '';
        $this->name = '';
        $this->start_date = '';
        $this->end_date = '';
        $this->description = '';
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Manajemen Event</flux:heading>
            <flux:subheading>
                Kelola daftar event serta lanjutkan pengaturan titik lokasi, penugasan petugas, dan daftar item per titik lokasi.
            </flux:subheading>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="openCreate">
            Tambah Event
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

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="flex-1">
            <flux:input
                wire:model.live.debounce.300ms="search"
                icon="magnifying-glass"
                placeholder="Cari kode atau nama event..."
            />
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 text-left text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-3">Kode Event</th>
                        <th class="px-4 py-3">Nama Event</th>
                        <th class="px-4 py-3">Periode Pelaksanaan</th>
                        <th class="px-4 py-3 text-center">Titik Lokasi</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse ($events as $event)
                        <tr wire:key="event-{{ $event->id }}" class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                            <td class="px-4 py-3 font-mono text-xs font-semibold text-zinc-900 dark:text-zinc-100">
                                {{ $event->code }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-zinc-900 dark:text-zinc-100">{{ $event->name }}</div>
                                @if ($event->description)
                                    <div class="line-clamp-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $event->description }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-zinc-600 dark:text-zinc-300">
                                {{ $event->start_date?->format('d M Y') }} – {{ $event->end_date?->format('d M Y') }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                <flux:badge size="sm" color="zinc">{{ $event->locations_count }} lokasi</flux:badge>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex items-center gap-2">
                                    <flux:button
                                        size="sm"
                                        variant="filled"
                                        icon="map-pin"
                                        :href="route('admin.events.locations', $event)"
                                        wire:navigate
                                    >
                                        Titik Lokasi
                                    </flux:button>
                                    <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openEdit({{ $event->id }})">
                                        Edit
                                    </flux:button>
                                    <flux:button
                                        size="sm"
                                        variant="ghost"
                                        icon="trash"
                                        wire:click="deleteEvent({{ $event->id }})"
                                        wire:confirm="Hapus event ini?"
                                    >
                                        Hapus
                                    </flux:button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-zinc-500 dark:text-zinc-400">
                                Belum ada data event. Silakan tambahkan event baru.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div>
        {{ $events->links() }}
    </div>

    <flux:modal wire:model="showModal" class="max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <div>
                <flux:heading size="lg">
                    {{ $editingId ? 'Edit Event' : 'Tambah Event Baru' }}
                </flux:heading>
                <flux:subheading>
                    Masukkan informasi identitas dan rentang tanggal pelaksanaan event.
                </flux:subheading>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="code" label="Kode Event" placeholder="EV-CPNS-2026" required />
                <flux:input wire:model="name" label="Nama Event" placeholder="Seleksi CPNS 2026" required />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="start_date" label="Tanggal Mulai" type="date" required />
                <flux:input wire:model="end_date" label="Tanggal Selesai" type="date" required />
            </div>

            <flux:textarea
                wire:model="description"
                label="Deskripsi"
                rows="3"
                placeholder="Keterangan singkat pelaksanaan event (opsional)"
            />

            <div class="flex justify-end gap-2 pt-2">
                <flux:modal.close>
                    <flux:button variant="filled">Batal</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit">
                    {{ $editingId ? 'Simpan Perubahan' : 'Simpan Event' }}
                </flux:button>
            </div>
        </form>
    </flux:modal>
</div>
