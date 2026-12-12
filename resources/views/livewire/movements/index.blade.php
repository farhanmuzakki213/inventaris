<?php

use App\Enums\MovementType;
use App\Models\StockMovement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    public string $search = '';

    public string $locationFilter = '';

    public string $typeFilter = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public bool $showDetailModal = false;

    public ?int $selectedMovementId = null;

    public string $verificationNotes = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('movements.view'), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedLocationFilter(): void
    {
        $this->resetPage();
    }

    public function updatedTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'locationFilter', 'typeFilter', 'dateFrom', 'dateTo']);
        $this->resetPage();
    }

    public function openDetail(int $movementId): void
    {
        $user = Auth::user();
        abort_unless($user?->can('movements.view'), 403);

        $movement = StockMovement::query()->findOrFail($movementId);
        abort_unless($user->hasAccessToLocation($movement->location_id), 403);

        $this->selectedMovementId = $movement->id;
        $this->verificationNotes = $movement->verification_notes ?? '';
        $this->resetValidation('verificationNotes');
        $this->showDetailModal = true;
    }

    public function closeDetail(): void
    {
        $this->showDetailModal = false;
        $this->selectedMovementId = null;
        $this->verificationNotes = '';
        $this->resetValidation('verificationNotes');
    }

    public function verifySelectedMovement(): void
    {
        $user = Auth::user();
        abort_unless($user?->can('movements.verify'), 403);

        if ($this->selectedMovementId === null) {
            return;
        }

        $movement = StockMovement::query()->findOrFail($this->selectedMovementId);
        abort_unless($user->hasAccessToLocation($movement->location_id), 403);

        $this->verificationNotes = trim($this->verificationNotes);

        $validated = $this->validate([
            'verificationNotes' => ['nullable', 'string', 'max:500'],
        ], [], [
            'verificationNotes' => 'Catatan Verifikasi',
        ]);

        $movement->update([
            'verified_by' => $user->id,
            'verified_at' => now(),
            'verification_notes' => $validated['verificationNotes'] !== '' ? $validated['verificationNotes'] : null,
        ]);

        session()->flash('status', "Bukti transaksi {$movement->reference_number} berhasil diverifikasi.");
    }

    public function with(): array
    {
        $user = Auth::user();
        $accessibleLocations = $user->accessibleLocations()->orderBy('name')->get();
        $accessibleIds = $accessibleLocations->pluck('id');

        $selectedLocationId = $this->locationFilter !== '' && $accessibleIds->contains((int) $this->locationFilter)
            ? (int) $this->locationFilter
            : null;

        $scopedLocationIds = $selectedLocationId ? collect([$selectedLocationId]) : $accessibleIds;
        $searchTerm = mb_strtolower(trim($this->search));
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');

        $fromDate = null;
        if ($this->dateFrom !== '') {
            try {
                $fromDate = CarbonImmutable::createFromFormat('Y-m-d', $this->dateFrom, $timezone)->startOfDay();
            } catch (\Throwable) {
                $fromDate = null;
            }
        }

        $toDate = null;
        if ($this->dateTo !== '') {
            try {
                $toDate = CarbonImmutable::createFromFormat('Y-m-d', $this->dateTo, $timezone)->endOfDay();
            } catch (\Throwable) {
                $toDate = null;
            }
        }

        $movements = StockMovement::query()
            ->with(['location', 'item', 'user', 'verifiedBy'])
            ->withCount(['imageEvidences', 'videoEvidences'])
            ->whereIn('location_id', $scopedLocationIds)
            ->when(
                in_array($this->typeFilter, [MovementType::IN->value, MovementType::OUT->value], true),
                fn (Builder $query) => $query->where('type', $this->typeFilter),
            )
            ->when($fromDate !== null, fn (Builder $query) => $query->where('created_at', '>=', $fromDate))
            ->when($toDate !== null, fn (Builder $query) => $query->where('created_at', '<=', $toDate))
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $like = "%{$searchTerm}%";
                $query->where(function (Builder $subQuery) use ($like): void {
                    $subQuery->whereRaw('LOWER(reference_number) LIKE ?', [$like])
                        ->orWhereHas('item', function (Builder $itemQuery) use ($like): void {
                            $itemQuery->whereRaw('LOWER(sku) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(name) LIKE ?', [$like]);
                        })
                        ->orWhereHas('user', function (Builder $userQuery) use ($like): void {
                            $userQuery->whereRaw('LOWER(name) LIKE ?', [$like]);
                        });
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15);

        $selectedMovement = null;
        if ($this->selectedMovementId !== null) {
            $selectedMovement = StockMovement::query()
                ->with(['location', 'item', 'user', 'verifiedBy', 'imageEvidences', 'videoEvidences'])
                ->whereIn('location_id', $accessibleIds)
                ->find($this->selectedMovementId);
        }

        return [
            'accessibleLocations' => $accessibleLocations,
            'movements' => $movements,
            'selectedMovement' => $selectedMovement,
            'canVerify' => $user->can('movements.verify'),
            'hasActiveFilters' => $this->search !== ''
                || $this->locationFilter !== ''
                || $this->typeFilter !== ''
                || $this->dateFrom !== ''
                || $this->dateTo !== '',
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Riwayat & Audit Transaksi</flux:heading>
            <flux:subheading>
                Pantau seluruh transaksi barang masuk/keluar, bukti foto dan video, serta koordinat lokasi pencatatan.
            </flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            @can('movements.create')
                <flux:button variant="primary" size="sm" icon="plus" :href="route('movements.create')" wire:navigate>
                    Catat Transaksi
                </flux:button>
            @endcan
            <flux:button variant="filled" size="sm" icon="arrow-left" :href="route('dashboard')" wire:navigate>
                Dashboard
            </flux:button>
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    {{-- Filter Bar --}}
    <div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="grid gap-3 md:grid-cols-2 lg:grid-cols-5">
            <div class="lg:col-span-2">
                <flux:input
                    wire:model.live.debounce.300ms="search"
                    icon="magnifying-glass"
                    placeholder="Cari no. referensi, SKU, nama barang, atau petugas..."
                />
            </div>

            <div>
                <flux:select wire:model.live="locationFilter">
                    <option value="">Semua Lokasi Terakses</option>
                    @foreach ($accessibleLocations as $location)
                        <option value="{{ $location->id }}">{{ $location->code }} — {{ $location->name }}</option>
                    @endforeach
                </flux:select>
            </div>

            <div>
                <flux:select wire:model.live="typeFilter">
                    <option value="">Semua Jenis</option>
                    <option value="IN">Barang Masuk (IN)</option>
                    <option value="OUT">Barang Keluar (OUT)</option>
                </flux:select>
            </div>

            <div class="flex items-center gap-2">
                @if ($hasActiveFilters)
                    <flux:button variant="ghost" size="sm" wire:click="resetFilters" class="w-full">
                        Reset Filter
                    </flux:button>
                @endif
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <flux:input type="date" wire:model.live="dateFrom" label="Dari Tanggal" />
            </div>
            <div>
                <flux:input type="date" wire:model.live="dateTo" label="Sampai Tanggal" />
            </div>
        </div>
    </div>

    {{-- Tabel Riwayat --}}
    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 text-left text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-3">Referensi & Jenis</th>
                        <th class="px-4 py-3">Waktu</th>
                        <th class="px-4 py-3">Lokasi</th>
                        <th class="px-4 py-3">Barang & Jumlah</th>
                        <th class="px-4 py-3">Petugas</th>
                        <th class="px-4 py-3">Bukti & Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse ($movements as $movement)
                        <tr wire:key="movement-{{ $movement->id }}" class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                            <td class="px-4 py-3">
                                <div class="font-mono text-xs font-semibold text-zinc-900 dark:text-zinc-100">
                                    {{ $movement->reference_number }}
                                </div>
                                <div class="mt-1">
                                    <flux:badge size="sm" :color="$movement->type->badgeColor()">
                                        {{ $movement->type->label() }}
                                    </flux:badge>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-xs text-zinc-600 dark:text-zinc-300">
                                <div class="font-medium text-zinc-900 dark:text-zinc-100">
                                    {{ $movement->created_at?->format('d M Y H:i') }}
                                </div>
                                <div class="text-zinc-500 dark:text-zinc-400">
                                    GPS: {{ $movement->captured_at?->format('H:i:s') ?? '-' }}
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-mono text-xs font-semibold text-zinc-900 dark:text-zinc-100">{{ $movement->location?->code }}</div>
                                <div class="text-xs text-zinc-600 dark:text-zinc-400">{{ $movement->location?->name }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-zinc-900 dark:text-zinc-100">
                                    <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ $movement->item?->sku }}</span>
                                    &mdash; {{ $movement->item?->name }}
                                </div>
                                <div class="mt-0.5 font-mono text-xs font-semibold text-zinc-800 dark:text-zinc-200">
                                    {{ $movement->type === \App\Enums\MovementType::IN ? '+' : '-' }}{{ number_format((float) $movement->quantity, 2, ',', '.') }} {{ $movement->item?->unit }}
                                </div>
                            </td>
                            <td class="px-4 py-3 text-xs text-zinc-700 dark:text-zinc-300">
                                {{ $movement->user?->name ?? '-' }}
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <flux:badge size="sm" color="zinc">{{ $movement->image_evidences_count }} Foto</flux:badge>
                                    @if ($movement->video_evidences_count > 0)
                                        <flux:badge size="sm" color="sky">{{ $movement->video_evidences_count }} Video</flux:badge>
                                    @endif
                                </div>
                                <div class="mt-1">
                                    @if ($movement->isVerified())
                                        <span class="inline-flex items-center gap-1 text-[11px] font-medium text-emerald-600 dark:text-emerald-400">
                                            Terverifikasi
                                        </span>
                                    @else
                                        <span class="text-[11px] text-zinc-500 dark:text-zinc-400">Belum diverifikasi</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <flux:button size="sm" variant="filled" icon="eye" wire:click="openDetail({{ $movement->id }})">
                                    Detail
                                </flux:button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-zinc-500 dark:text-zinc-400">
                                Belum ada riwayat transaksi yang sesuai dengan filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div>
        {{ $movements->links() }}
    </div>

    {{-- Modal Detail Audit Bukti --}}
    <flux:modal wire:model="showDetailModal" class="max-w-4xl">
        @if ($selectedMovement)
            @php
                $distanceMeters = $selectedMovement->distanceFromLocationMeters();
                $googleMapsUrl = "https://www.google.com/maps?q={$selectedMovement->captured_latitude},{$selectedMovement->captured_longitude}";
                $osmUrl = "https://www.openstreetmap.org/?mlat={$selectedMovement->captured_latitude}&mlon={$selectedMovement->captured_longitude}#map=18/{$selectedMovement->captured_latitude}/{$selectedMovement->captured_longitude}";
            @endphp

            <div class="space-y-6" x-data="{ lightboxUrl: null }">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-zinc-200 pb-4 dark:border-zinc-700">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:heading size="lg" class="font-mono">{{ $selectedMovement->reference_number }}</flux:heading>
                            <flux:badge size="sm" :color="$selectedMovement->type->badgeColor()">
                                {{ $selectedMovement->type->label() }}
                            </flux:badge>
                            @if ($selectedMovement->isVerified())
                                <flux:badge size="sm" color="green">Terverifikasi</flux:badge>
                            @else
                                <flux:badge size="sm" color="zinc">Menunggu Verifikasi</flux:badge>
                            @endif
                        </div>
                        <flux:subheading class="mt-1">
                            Dicatat pada {{ $selectedMovement->created_at?->format('d M Y H:i:s') }} oleh {{ $selectedMovement->user?->name }} ({{ $selectedMovement->user?->email }})
                        </flux:subheading>
                    </div>
                </div>

                {{-- Ringkasan Detail Barang & Lokasi --}}
                <div class="grid gap-3 rounded-xl border border-zinc-200 bg-zinc-50 p-4 text-xs sm:grid-cols-2 lg:grid-cols-4 dark:border-zinc-700 dark:bg-zinc-800/60">
                    <div>
                        <div class="text-zinc-500 dark:text-zinc-400">Lokasi</div>
                        <div class="mt-1 font-semibold text-zinc-900 dark:text-zinc-100">
                            {{ $selectedMovement->location?->code }} — {{ $selectedMovement->location?->name }}
                        </div>
                    </div>
                    <div>
                        <div class="text-zinc-500 dark:text-zinc-400">Barang</div>
                        <div class="mt-1 font-semibold text-zinc-900 dark:text-zinc-100">
                            {{ $selectedMovement->item?->sku }} — {{ $selectedMovement->item?->name }}
                        </div>
                    </div>
                    <div>
                        <div class="text-zinc-500 dark:text-zinc-400">Jumlah</div>
                        <div class="mt-1 font-mono text-sm font-bold text-zinc-900 dark:text-zinc-100">
                            {{ number_format((float) $selectedMovement->quantity, 2, ',', '.') }} {{ $selectedMovement->item?->unit }}
                        </div>
                    </div>
                    <div>
                        <div class="text-zinc-500 dark:text-zinc-400">Catatan</div>
                        <div class="mt-1 text-zinc-800 dark:text-zinc-200">
                            {{ $selectedMovement->notes ?: '-' }}
                        </div>
                    </div>
                </div>

                {{-- Panel Koordinat GPS & Tautan Peta --}}
                <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="space-y-1 text-xs">
                            <div class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Koordinat GPS Saat Perekaman</div>
                            <div class="flex flex-wrap gap-x-4 gap-y-1 text-zinc-600 dark:text-zinc-300">
                                <span>Lat/Lng: <strong class="font-mono text-zinc-900 dark:text-zinc-100">{{ $selectedMovement->captured_latitude }}, {{ $selectedMovement->captured_longitude }}</strong></span>
                                <span>Akurasi: <strong class="font-mono">{{ $selectedMovement->location_accuracy_m !== null ? '± '.number_format($selectedMovement->location_accuracy_m, 1).' m' : '-' }}</strong></span>
                                <span>Waktu Tangkap: <strong class="font-mono">{{ $selectedMovement->captured_at?->format('d M Y H:i:s') }}</strong></span>
                                @if ($distanceMeters !== null)
                                    <span>Jarak ke Titik Cabang: <strong class="font-mono">{{ $distanceMeters >= 1000 ? number_format($distanceMeters / 1000, 2, ',', '.').' km' : number_format($distanceMeters, 0, ',', '.').' m' }}</strong></span>
                                @endif
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <flux:button size="xs" variant="filled" icon="map-pin" :href="$googleMapsUrl" target="_blank" rel="noopener noreferrer">
                                Google Maps
                            </flux:button>
                            <flux:button size="xs" variant="ghost" icon="globe-alt" :href="$osmUrl" target="_blank" rel="noopener noreferrer">
                                OpenStreetMap
                            </flux:button>
                        </div>
                    </div>
                </div>

                {{-- Galeri Bukti Foto --}}
                <div class="space-y-3">
                    <div class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                        Bukti Foto ({{ $selectedMovement->imageEvidences->count() }})
                    </div>

                    @if ($selectedMovement->imageEvidences->isNotEmpty())
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            @foreach ($selectedMovement->imageEvidences as $image)
                                @php
                                    $imageExists = Storage::disk('public')->exists($image->file_path);
                                    $imageUrl = asset('storage/'.ltrim($image->file_path, '/'));
                                @endphp
                                <div wire:key="detail-img-{{ $image->id }}" class="overflow-hidden rounded-lg border border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800">
                                    @if ($imageExists)
                                        <button type="button" x-on:click="lightboxUrl = @js($imageUrl)" class="block w-full cursor-zoom-in">
                                            <img
                                                src="{{ $imageUrl }}"
                                                alt="Bukti foto {{ $selectedMovement->reference_number }}"
                                                class="aspect-video w-full object-cover transition hover:opacity-90"
                                            />
                                        </button>
                                    @else
                                        <div class="flex aspect-video items-center justify-center text-xs text-zinc-500">
                                            Berkas foto tidak ditemukan di storage
                                        </div>
                                    @endif
                                    <div class="flex items-center justify-between gap-2 px-2.5 py-1.5 text-[11px] text-zinc-600 dark:text-zinc-300">
                                        <span>{{ number_format($image->file_size_bytes / 1024, 0) }} KB</span>
                                        <a href="{{ $imageUrl }}" target="_blank" rel="noopener noreferrer" class="font-medium text-sky-600 hover:underline dark:text-sky-400">
                                            Buka Asli
                                        </a>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="text-xs text-zinc-500 dark:text-zinc-400">Tidak ada lampiran foto.</div>
                    @endif
                </div>

                {{-- Pemutar Video --}}
                @if ($selectedMovement->videoEvidences->isNotEmpty())
                    <div class="space-y-3">
                        <div class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                            Bukti Video ({{ $selectedMovement->videoEvidences->count() }})
                        </div>

                        <div class="space-y-3">
                            @foreach ($selectedMovement->videoEvidences as $video)
                                @php
                                    $videoExists = Storage::disk('public')->exists($video->file_path);
                                    $videoUrl = asset('storage/'.ltrim($video->file_path, '/'));
                                @endphp
                                <div wire:key="detail-vid-{{ $video->id }}" class="overflow-hidden rounded-lg border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-800">
                                    @if ($videoExists)
                                        <video controls playsinline preload="metadata" class="max-h-80 w-full rounded-md bg-black">
                                            <source src="{{ $videoUrl }}" type="{{ $video->mime_type }}">
                                            Browser Anda tidak mendukung pemutar video HTML5.
                                        </video>
                                    @else
                                        <div class="py-6 text-center text-xs text-zinc-500">
                                            Berkas video tidak ditemukan di storage.
                                        </div>
                                    @endif
                                    <div class="mt-2 flex items-center justify-between text-xs text-zinc-600 dark:text-zinc-300">
                                        <span>{{ $video->mime_type }} &bull; {{ number_format($video->file_size_bytes / (1024 * 1024), 2) }} MB</span>
                                        <a href="{{ $videoUrl }}" target="_blank" rel="noopener noreferrer" class="font-medium text-sky-600 hover:underline dark:text-sky-400">
                                            Unduh / Buka Video
                                        </a>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Panel Verifikasi Bukti --}}
                <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/60">
                    @if ($selectedMovement->isVerified())
                        <div class="text-xs text-emerald-800 dark:text-emerald-200">
                            <span class="font-semibold">Diverifikasi oleh {{ $selectedMovement->verifiedBy?->name ?? '-' }}</span>
                            pada {{ $selectedMovement->verified_at?->format('d M Y H:i') }}.
                            @if ($selectedMovement->verification_notes)
                                <div class="mt-1 text-zinc-700 dark:text-zinc-300">Catatan: {{ $selectedMovement->verification_notes }}</div>
                            @endif
                        </div>
                    @endif

                    @if ($canVerify)
                        <form wire:submit="verifySelectedMovement" class="{{ $selectedMovement->isVerified() ? 'mt-3 border-t border-zinc-200 pt-3 dark:border-zinc-700' : '' }} space-y-3">
                            <flux:textarea
                                wire:model="verificationNotes"
                                rows="2"
                                label="{{ $selectedMovement->isVerified() ? 'Perbarui Catatan Verifikasi (Opsional)' : 'Verifikasi Bukti Transaksi (PIC / Admin)' }}"
                                placeholder="Catatan hasil pemeriksaan foto, video, atau kesesuaian GPS..."
                            />
                            <flux:error name="verificationNotes" />
                            <div class="flex justify-end gap-2">
                                <flux:button type="button" variant="ghost" wire:click="closeDetail">Tutup</flux:button>
                                <flux:button type="submit" variant="primary" icon="check-circle">
                                    {{ $selectedMovement->isVerified() ? 'Perbarui Verifikasi' : 'Tandai Terverifikasi' }}
                                </flux:button>
                            </div>
                        </form>
                    @else
                        <div class="mt-3 flex justify-end">
                            <flux:button type="button" variant="ghost" wire:click="closeDetail">Tutup</flux:button>
                        </div>
                    @endif
                </div>

                {{-- Lightbox Foto Sederhana --}}
                <div
                    x-show="lightboxUrl !== null"
                    x-cloak
                    x-on:keydown.escape.window="lightboxUrl = null"
                    class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4"
                    x-on:click.self="lightboxUrl = null"
                >
                    <div class="relative max-h-[90vh] max-w-4xl">
                        <img :src="lightboxUrl" alt="Perbesaran bukti foto" class="max-h-[85vh] rounded-lg object-contain shadow-2xl" />
                        <button
                            type="button"
                            x-on:click="lightboxUrl = null"
                            class="absolute -top-3 -right-3 rounded-full bg-white px-2.5 py-1 text-xs font-semibold text-zinc-900 shadow"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        @endif
    </flux:modal>
</div>
