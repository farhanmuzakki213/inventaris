<?php

use App\Enums\MovementType;
use App\Models\Item;
use App\Models\ItemStock;
use App\Services\StockMovementService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('components.layouts.app')] class extends Component {
    use WithFileUploads;

    public string $type = 'IN';

    public string $location_id = '';

    public string $item_id = '';

    public string $quantity = '';

    public string $notes = '';

    /** @var array<int, mixed> */
    public array $photos = [];

    /** @var array<int, mixed> */
    public array $newPhotos = [];

    public mixed $video = null;

    public string $capturedLatitude = '';

    public string $capturedLongitude = '';

    public string $locationAccuracyM = '';

    public string $capturedAt = '';

    /** @var array<string, mixed>|null */
    public ?array $lastReceipt = null;

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('movements.create'), 403);

        $accessibleLocations = Auth::user()
            ->accessibleLocations(onlyActive: true)
            ->orderBy('name')
            ->get();

        if ($accessibleLocations->count() === 1) {
            $this->location_id = (string) $accessibleLocations->first()->id;
        }
    }

    public function setType(string $type): void
    {
        $this->type = $type === MovementType::OUT->value
            ? MovementType::OUT->value
            : MovementType::IN->value;

        $this->resetValidation('quantity');
    }

    public function updatedNewPhotos(): void
    {
        if ($this->newPhotos === []) {
            return;
        }

        $this->validate([
            'newPhotos' => ['array', 'max:10'],
            'newPhotos.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'newPhotos.*.image' => 'Setiap berkas foto harus berupa gambar yang valid.',
            'newPhotos.*.mimes' => 'Format foto harus JPG, JPEG, PNG, atau WEBP.',
            'newPhotos.*.max' => 'Ukuran setiap foto maksimal 5 MB (5.120 KB).',
        ], [
            'newPhotos' => 'Foto Bukti',
            'newPhotos.*' => 'Foto Bukti',
        ]);

        foreach ($this->newPhotos as $file) {
            if (count($this->photos) >= 10) {
                $this->addError('photos', 'Maksimal 10 foto bukti per transaksi.');
                break;
            }

            $this->photos[] = $file;
        }

        $this->newPhotos = [];
        $this->resetValidation('photos');
    }

    public function removePhoto(int $index): void
    {
        if (! array_key_exists($index, $this->photos)) {
            return;
        }

        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
        $this->resetValidation('photos');
    }

    public function updatedVideo(): void
    {
        if ($this->video === null) {
            return;
        }

        $this->validate([
            'video' => ['file', 'mimes:mp4,mov,webm', 'max:30720'],
        ], [
            'video.mimes' => 'Format video harus MP4, MOV, atau WEBM.',
            'video.max' => 'Ukuran video maksimal 30 MB (30.720 KB).',
        ], [
            'video' => 'Video Bukti',
        ]);
    }

    public function removeVideo(): void
    {
        $this->video = null;
        $this->resetValidation('video');
    }

    public function submit(StockMovementService $movementService): void
    {
        $user = Auth::user();
        abort_unless($user?->can('movements.create'), 403);

        $this->quantity = trim($this->quantity);
        $this->notes = trim($this->notes);

        $validated = $this->validate([
            'type' => ['required', Rule::in([MovementType::IN->value, MovementType::OUT->value])],
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'item_id' => ['required', 'integer', 'exists:items,id'],
            'quantity' => ['required', 'numeric', 'min:0.01', 'max:9999999999999.99', 'regex:/^\d+(\.\d{1,2})?$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'photos' => ['required', 'array', 'min:1', 'max:10'],
            'photos.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'video' => ['nullable', 'file', 'mimes:mp4,mov,webm', 'max:30720'],
            'capturedLatitude' => ['required', 'numeric', 'between:-90,90'],
            'capturedLongitude' => ['required', 'numeric', 'between:-180,180'],
            'locationAccuracyM' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'capturedAt' => ['required', 'date'],
        ], [
            'photos.required' => 'Minimal 1 foto bukti wajib dilampirkan.',
            'photos.min' => 'Minimal 1 foto bukti wajib dilampirkan.',
            'photos.max' => 'Maksimal 10 foto bukti per transaksi.',
            'photos.*.image' => 'Setiap berkas foto harus berupa gambar yang valid.',
            'photos.*.mimes' => 'Format foto harus JPG, JPEG, PNG, atau WEBP.',
            'photos.*.max' => 'Ukuran setiap foto maksimal 5 MB.',
            'video.mimes' => 'Format video harus MP4, MOV, atau WEBM.',
            'video.max' => 'Ukuran video maksimal 30 MB.',
            'quantity.regex' => 'Jumlah barang maksimal memiliki 2 angka di belakang koma.',
            'capturedLatitude.required' => 'Koordinat GPS wajib dikunci sebelum menyimpan transaksi.',
            'capturedLongitude.required' => 'Koordinat GPS wajib dikunci sebelum menyimpan transaksi.',
            'capturedAt.required' => 'Waktu tangkap GPS wajib tersedia.',
        ], [
            'type' => 'Jenis Transaksi',
            'location_id' => 'Lokasi',
            'item_id' => 'Barang',
            'quantity' => 'Jumlah',
            'notes' => 'Catatan',
            'photos' => 'Foto Bukti',
            'photos.*' => 'Foto Bukti',
            'video' => 'Video Bukti',
            'capturedLatitude' => 'Latitude GPS',
            'capturedLongitude' => 'Longitude GPS',
            'locationAccuracyM' => 'Akurasi GPS',
            'capturedAt' => 'Waktu Tangkap GPS',
        ]);

        if (! $user->hasAccessToLocation((int) $validated['location_id'], onlyActive: true)) {
            abort(403, 'Anda tidak memiliki akses ke lokasi aktif yang dipilih.');
        }

        $result = $movementService->record($user, [
            'location_id' => (int) $validated['location_id'],
            'item_id' => (int) $validated['item_id'],
            'type' => $validated['type'],
            'quantity' => $validated['quantity'],
            'notes' => $validated['notes'],
            'captured_latitude' => $validated['capturedLatitude'],
            'captured_longitude' => $validated['capturedLongitude'],
            'location_accuracy_m' => $validated['locationAccuracyM'] !== '' ? $validated['locationAccuracyM'] : null,
            'captured_at' => $validated['capturedAt'],
            'photos' => $this->photos,
            'video' => $this->video,
        ]);

        $movement = $result['movement'];
        $stock = $result['stock'];

        $this->lastReceipt = [
            'reference_number' => $movement->reference_number,
            'type_label' => $movement->type->label(),
            'type_color' => $movement->type->badgeColor(),
            'location_label' => $movement->location->code.' — '.$movement->location->name,
            'item_label' => $movement->item->sku.' — '.$movement->item->name,
            'unit' => $movement->item->unit,
            'quantity' => number_format((float) $movement->quantity, 2, ',', '.'),
            'new_stock' => number_format((float) $stock->quantity, 2, ',', '.'),
            'evidence_count' => $movement->evidences->count(),
            'coordinates' => $movement->captured_latitude.', '.$movement->captured_longitude,
        ];

        $this->reset([
            'item_id',
            'quantity',
            'notes',
            'photos',
            'newPhotos',
            'video',
            'capturedLatitude',
            'capturedLongitude',
            'locationAccuracyM',
            'capturedAt',
        ]);

        $this->resetValidation();
        $this->dispatch('gps-refresh-requested');
    }

    public function with(): array
    {
        $user = Auth::user();
        $accessibleLocations = $user->accessibleLocations(onlyActive: true)->orderBy('name')->get();
        $items = Item::query()->orderBy('name')->get();

        $selectedLocationId = $this->location_id !== '' && $accessibleLocations->pluck('id')->contains((int) $this->location_id)
            ? (int) $this->location_id
            : null;

        $selectedItem = $this->item_id !== ''
            ? $items->firstWhere('id', (int) $this->item_id)
            : null;

        $currentStock = null;
        if ($selectedLocationId !== null && $selectedItem !== null) {
            $currentStock = ItemStock::query()
                ->where('location_id', $selectedLocationId)
                ->where('item_id', $selectedItem->id)
                ->value('quantity') ?? '0.00';
        }

        $exceedsStock = $this->type === MovementType::OUT->value
            && $currentStock !== null
            && is_numeric(trim($this->quantity))
            && (float) $this->quantity > (float) $currentStock;

        return [
            'accessibleLocations' => $accessibleLocations,
            'items' => $items,
            'selectedItem' => $selectedItem,
            'currentStock' => $currentStock,
            'exceedsStock' => $exceedsStock,
        ];
    }
}; ?>

<div
    class="space-y-6"
    x-data="{
        gpsStatus: 'idle',
        gpsLatitude: @js($capturedLatitude),
        gpsLongitude: @js($capturedLongitude),
        gpsAccuracy: @js($locationAccuracyM),
        gpsCapturedAt: @js($capturedAt),
        gpsError: '',
        isInsecureContext: false,
        isUploading: false,
        uploadProgress: 0,
        hasLocations: @js($accessibleLocations->isNotEmpty()),

        init() {
            this.checkContext();
            this.captureGps();
        },

        checkContext() {
            const host = window.location.hostname;
            const isLocal = host === 'localhost' || host === '127.0.0.1' || host === '[::1]';
            this.isInsecureContext = !window.isSecureContext && !isLocal;
        },

        captureGps() {
            this.checkContext();
            this.gpsError = '';

            if (!navigator.geolocation) {
                this.gpsStatus = 'error';
                this.gpsError = 'Peramban Anda tidak mendukung HTML5 Geolocation API.';
                return;
            }

            if (this.isInsecureContext) {
                this.gpsStatus = 'error';
                this.gpsError = 'Pengambilan lokasi GPS membutuhkan koneksi HTTPS yang aman (atau localhost).';
                return;
            }

            this.gpsStatus = 'locating';

            navigator.geolocation.getCurrentPosition(
                (position) => {
                    const lat = position.coords.latitude.toFixed(8);
                    const lng = position.coords.longitude.toFixed(8);
                    const acc = position.coords.accuracy !== null && position.coords.accuracy !== undefined
                        ? Number(position.coords.accuracy).toFixed(2)
                        : '';
                    const capturedAt = new Date(position.timestamp || Date.now()).toISOString();

                    this.gpsLatitude = lat;
                    this.gpsLongitude = lng;
                    this.gpsAccuracy = acc;
                    this.gpsCapturedAt = capturedAt;
                    this.gpsStatus = 'locked';
                    this.gpsError = '';

                    $wire.capturedLatitude = lat;
                    $wire.capturedLongitude = lng;
                    $wire.locationAccuracyM = acc;
                    $wire.capturedAt = capturedAt;
                },
                (error) => {
                    this.gpsStatus = 'error';
                    this.gpsLatitude = '';
                    this.gpsLongitude = '';
                    this.gpsAccuracy = '';
                    this.gpsCapturedAt = '';

                    $wire.capturedLatitude = '';
                    $wire.capturedLongitude = '';
                    $wire.locationAccuracyM = '';
                    $wire.capturedAt = '';

                    switch (error.code) {
                        case 1:
                            this.gpsError = 'Izin lokasi ditolak oleh browser. Aktifkan izin lokasi untuk situs ini lalu klik Coba Ambil GPS Lagi.';
                            break;
                        case 2:
                            this.gpsError = 'Sinyal lokasi/GPS perangkat tidak tersedia saat ini. Pastikan GPS aktif dan coba lagi.';
                            break;
                        case 3:
                            this.gpsError = 'Waktu pengambilan koordinat GPS habis. Silakan pindah ke area terbuka lalu coba lagi.';
                            break;
                        default:
                            this.gpsError = 'Gagal mengambil koordinat GPS perangkat.';
                    }
                },
                {
                    enableHighAccuracy: true,
                    timeout: 15000,
                    maximumAge: 0,
                }
            );
        }
    }"
    x-on:gps-refresh-requested.window="captureGps()"
    x-on:livewire-upload-start="isUploading = true; uploadProgress = 0"
    x-on:livewire-upload-progress="uploadProgress = $event.detail.progress"
    x-on:livewire-upload-finish="isUploading = false; uploadProgress = 100"
    x-on:livewire-upload-cancel="isUploading = false; uploadProgress = 0"
    x-on:livewire-upload-error="isUploading = false; uploadProgress = 0"
>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Catat Transaksi Barang Masuk / Keluar</flux:heading>
            <flux:subheading>
                Setiap transaksi wajib melampirkan minimal 1 foto bukti dan koordinat GPS aktif dari perangkat.
            </flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            @can('movements.view')
                <flux:button variant="filled" size="sm" icon="clipboard-document-list" :href="route('movements.index')" wire:navigate>
                    Riwayat Transaksi
                </flux:button>
            @endcan
            <flux:button variant="filled" size="sm" icon="arrow-left" :href="route('dashboard')" wire:navigate>
                Kembali ke Dashboard
            </flux:button>
        </div>
    </div>

    @if ($lastReceipt)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-100">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-2 font-semibold">
                    <span>Transaksi berhasil dicatat:</span>
                    <span class="font-mono">{{ $lastReceipt['reference_number'] }}</span>
                    <flux:badge size="sm" :color="$lastReceipt['type_color']">{{ $lastReceipt['type_label'] }}</flux:badge>
                </div>
                <span class="text-xs text-emerald-700 dark:text-emerald-300">
                    {{ $lastReceipt['evidence_count'] }} bukti tersimpan &bull; GPS {{ $lastReceipt['coordinates'] }}
                </span>
            </div>
            <div class="mt-2 grid gap-1 text-xs sm:grid-cols-3">
                <div><span class="text-emerald-700 dark:text-emerald-300">Lokasi:</span> {{ $lastReceipt['location_label'] }}</div>
                <div><span class="text-emerald-700 dark:text-emerald-300">Barang:</span> {{ $lastReceipt['item_label'] }} ({{ $lastReceipt['quantity'] }} {{ $lastReceipt['unit'] }})</div>
                <div><span class="text-emerald-700 dark:text-emerald-300">Saldo Stok Terbaru:</span> <strong class="font-mono">{{ $lastReceipt['new_stock'] }} {{ $lastReceipt['unit'] }}</strong></div>
            </div>
            @can('movements.view')
                <div class="mt-2.5">
                    <a href="{{ route('movements.index') }}" wire:navigate class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-800 underline hover:text-emerald-950 dark:text-emerald-200 dark:hover:text-white">
                        Lihat di Riwayat Transaksi &rarr;
                    </a>
                </div>
            @endcan
        </div>
    @endif

    @if ($accessibleLocations->isEmpty())
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-100">
            Akun Anda belum ditugaskan ke lokasi aktif mana pun. Hubungi Super Admin untuk penugasan lokasi sebelum mencatat transaksi.
        </div>
    @endif

    <form wire:submit="submit" class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Jenis Transaksi --}}
            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <div class="mb-3 text-sm font-semibold text-zinc-900 dark:text-zinc-100">1. Jenis Transaksi</div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <button
                        type="button"
                        wire:click="setType('IN')"
                        @class([
                            'flex items-start gap-3 rounded-xl border p-4 text-left transition',
                            'border-emerald-500 bg-emerald-50/70 ring-2 ring-emerald-500/20 dark:border-emerald-500 dark:bg-emerald-950/40' => $type === 'IN',
                            'border-zinc-200 hover:border-zinc-300 dark:border-zinc-700 dark:hover:border-zinc-600' => $type !== 'IN',
                        ])
                    >
                        <span class="mt-0.5 inline-flex size-8 shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700 dark:bg-emerald-900/60 dark:text-emerald-300">
                            <flux:icon.arrow-down-tray class="size-4" />
                        </span>
                        <div>
                            <div class="font-semibold text-zinc-900 dark:text-zinc-100">Barang Masuk (IN)</div>
                            <div class="text-xs text-zinc-500 dark:text-zinc-400">Menambah saldo stok di lokasi terpilih.</div>
                        </div>
                    </button>

                    <button
                        type="button"
                        wire:click="setType('OUT')"
                        @class([
                            'flex items-start gap-3 rounded-xl border p-4 text-left transition',
                            'border-amber-500 bg-amber-50/70 ring-2 ring-amber-500/20 dark:border-amber-500 dark:bg-amber-950/40' => $type === 'OUT',
                            'border-zinc-200 hover:border-zinc-300 dark:border-zinc-700 dark:hover:border-zinc-600' => $type !== 'OUT',
                        ])
                    >
                        <span class="mt-0.5 inline-flex size-8 shrink-0 items-center justify-center rounded-lg bg-amber-100 text-amber-700 dark:bg-amber-900/60 dark:text-amber-300">
                            <flux:icon.arrow-up-tray class="size-4" />
                        </span>
                        <div>
                            <div class="font-semibold text-zinc-900 dark:text-zinc-100">Barang Keluar (OUT)</div>
                            <div class="text-xs text-zinc-500 dark:text-zinc-400">Mengurangi saldo stok (maks. stok tersedia).</div>
                        </div>
                    </button>
                </div>
                <flux:error name="type" />
            </div>

            {{-- Lokasi, Barang & Jumlah --}}
            <div class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <div class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">2. Detail Lokasi & Barang</div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <flux:select wire:model.live="location_id" label="Lokasi / Cabang">
                            <option value="">-- Pilih Lokasi Aktif --</option>
                            @foreach ($accessibleLocations as $location)
                                <option value="{{ $location->id }}">{{ $location->code }} — {{ $location->name }}</option>
                            @endforeach
                        </flux:select>
                        <flux:error name="location_id" />
                    </div>

                    <div>
                        <flux:select wire:model.live="item_id" label="Barang (SKU)">
                            <option value="">-- Pilih Barang --</option>
                            @foreach ($items as $item)
                                <option value="{{ $item->id }}">{{ $item->sku }} — {{ $item->name }} ({{ $item->unit }})</option>
                            @endforeach
                        </flux:select>
                        <flux:error name="item_id" />
                    </div>
                </div>

                @if ($currentStock !== null && $selectedItem !== null)
                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-zinc-200 bg-zinc-50 px-3.5 py-2.5 text-xs dark:border-zinc-700 dark:bg-zinc-800/60">
                        <span class="text-zinc-600 dark:text-zinc-300">
                            Saldo stok tersedia di lokasi terpilih:
                        </span>
                        <span class="font-mono text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                            {{ number_format((float) $currentStock, 2, ',', '.') }} {{ $selectedItem->unit }}
                        </span>
                    </div>
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <flux:input
                            wire:model.live.debounce.250ms="quantity"
                            type="number"
                            step="0.01"
                            min="0.01"
                            label="Jumlah{{ $selectedItem ? ' ('.$selectedItem->unit.')' : '' }}"
                            placeholder="Contoh: 10 atau 2.50"
                        />
                        <flux:error name="quantity" />

                        @if ($exceedsStock)
                            <p class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">
                                Jumlah melebihi stok tersedia ({{ number_format((float) $currentStock, 2, ',', '.') }} {{ $selectedItem?->unit }}).
                            </p>
                        @endif
                    </div>

                    <div>
                        <flux:textarea
                            wire:model="notes"
                            rows="2"
                            label="Catatan (Opsional)"
                            placeholder="No. surat jalan, keterangan kondisi barang, dll."
                        />
                        <flux:error name="notes" />
                    </div>
                </div>
            </div>

            {{-- Bukti Media Foto & Video --}}
            <div class="space-y-5 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <div>
                    <div class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">3. Bukti Visual (Foto & Video)</div>
                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                        Foto wajib minimal 1 berkas (JPG, PNG, WEBP; maks. 5 MB/foto). Video pendek opsional (MP4, MOV, WEBM; maks. 30 MB).
                    </p>
                </div>

                {{-- Progress Bar Upload Livewire --}}
                <div x-show="isUploading" x-cloak class="space-y-1.5 rounded-lg border border-sky-200 bg-sky-50 p-3 dark:border-sky-800/60 dark:bg-sky-950/40">
                    <div class="flex items-center justify-between text-xs font-medium text-sky-800 dark:text-sky-200">
                        <span>Mengunggah media bukti...</span>
                        <span x-text="uploadProgress + '%'"></span>
                    </div>
                    <div class="h-2 w-full overflow-hidden rounded-full bg-sky-200 dark:bg-sky-900">
                        <div class="h-full bg-sky-600 transition-all duration-150" :style="'width: ' + uploadProgress + '%'"></div>
                    </div>
                </div>

                {{-- Input Foto --}}
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="text-sm font-medium text-zinc-800 dark:text-zinc-200">
                            Foto Bukti <span class="text-rose-500">*</span>
                            <span class="ml-1 text-xs font-normal text-zinc-500">({{ count($photos) }}/10 terunggah)</span>
                        </label>

                        <div class="flex flex-wrap gap-2">
                            <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-xs font-medium text-zinc-800 shadow-xs transition hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-100 dark:hover:bg-zinc-700">
                                <flux:icon.camera class="size-4" />
                                <span>Ambil Foto Kamera</span>
                                <input
                                    type="file"
                                    wire:model="newPhotos"
                                    accept="image/jpeg,image/png,image/webp"
                                    capture="environment"
                                    class="sr-only"
                                />
                            </label>

                            <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-xs font-medium text-zinc-800 shadow-xs transition hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-100 dark:hover:bg-zinc-700">
                                <flux:icon.photo class="size-4" />
                                <span>Pilih Foto dari Perangkat</span>
                                <input
                                    type="file"
                                    wire:model="newPhotos"
                                    accept="image/jpeg,image/png,image/webp"
                                    multiple
                                    class="sr-only"
                                />
                            </label>
                        </div>
                    </div>

                    <flux:error name="photos" />
                    <flux:error name="photos.*" />
                    <flux:error name="newPhotos" />
                    <flux:error name="newPhotos.*" />

                    @if (count($photos) > 0)
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4">
                            @foreach ($photos as $index => $photo)
                                <div wire:key="photo-preview-{{ $index }}" class="group relative overflow-hidden rounded-lg border border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800">
                                    @if (method_exists($photo, 'isPreviewable') && $photo->isPreviewable())
                                        <img
                                            src="{{ $photo->temporaryUrl() }}"
                                            alt="Pratinjau foto {{ $index + 1 }}"
                                            class="aspect-square w-full object-cover"
                                        />
                                    @else
                                        <div class="flex aspect-square items-center justify-center text-xs text-zinc-500">
                                            Foto #{{ $index + 1 }}
                                        </div>
                                    @endif

                                    <div class="flex items-center justify-between gap-1 px-2 py-1.5 text-[11px] text-zinc-600 dark:text-zinc-300">
                                        <span class="truncate">{{ number_format($photo->getSize() / 1024, 0) }} KB</span>
                                        <button
                                            type="button"
                                            wire:click="removePhoto({{ $index }})"
                                            class="font-medium text-rose-600 hover:underline dark:text-rose-400"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="rounded-lg border border-dashed border-zinc-300 px-4 py-6 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                            Belum ada foto diunggah. Gunakan tombol kamera atau pilih berkas foto di atas.
                        </div>
                    @endif
                </div>

                <div class="border-t border-zinc-200 pt-4 dark:border-zinc-700">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label class="text-sm font-medium text-zinc-800 dark:text-zinc-200">
                            Video Pendek (Opsional, maks. 30 MB)
                        </label>

                        <div class="flex flex-wrap gap-2">
                            <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-xs font-medium text-zinc-800 shadow-xs transition hover:bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-100 dark:hover:bg-zinc-700">
                                <flux:icon.video-camera class="size-4" />
                                <span>Rekam / Pilih Video</span>
                                <input
                                    type="file"
                                    wire:model="video"
                                    accept="video/mp4,video/quicktime,video/webm"
                                    capture="environment"
                                    class="sr-only"
                                />
                            </label>

                            @if ($video)
                                <flux:button size="xs" variant="ghost" wire:click="removeVideo">
                                    Hapus Video
                                </flux:button>
                            @endif
                        </div>
                    </div>

                    <flux:error name="video" />

                    @if ($video)
                        <div class="mt-3 overflow-hidden rounded-lg border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-800">
                            @if (method_exists($video, 'isPreviewable') && $video->isPreviewable())
                                <video
                                    src="{{ $video->temporaryUrl() }}"
                                    controls
                                    playsinline
                                    class="max-h-64 w-full rounded-md bg-black"
                                ></video>
                            @endif
                            <div class="mt-2 flex items-center justify-between text-xs text-zinc-600 dark:text-zinc-300">
                                <span class="truncate">{{ $video->getClientOriginalName() }}</span>
                                <span class="shrink-0 font-mono">{{ number_format($video->getSize() / (1024 * 1024), 2) }} MB</span>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Kolom Kanan: Panel GPS & Submit --}}
        <div class="space-y-6">
            <div class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <div class="flex items-center justify-between gap-2">
                    <div class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">4. Verifikasi Lokasi GPS</div>
                    <template x-if="gpsStatus === 'locked'">
                        <flux:badge size="sm" color="green">Terkunci</flux:badge>
                    </template>
                    <template x-if="gpsStatus === 'locating'">
                        <flux:badge size="sm" color="sky">Mencari...</flux:badge>
                    </template>
                    <template x-if="gpsStatus === 'error' || gpsStatus === 'idle'">
                        <flux:badge size="sm" color="amber">Belum Terkunci</flux:badge>
                    </template>
                </div>

                <div x-show="gpsStatus === 'locating'" class="rounded-lg border border-sky-200 bg-sky-50 p-3 text-xs text-sky-800 dark:border-sky-800/60 dark:bg-sky-950/40 dark:text-sky-200">
                    Mengambil koordinat GPS perangkat dengan akurasi tinggi...
                </div>

                <div x-show="gpsStatus === 'locked'" x-cloak class="space-y-2 rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-xs text-emerald-900 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-100">
                    <div class="flex justify-between gap-2">
                        <span class="text-emerald-700 dark:text-emerald-300">Latitude:</span>
                        <span class="font-mono font-semibold" x-text="gpsLatitude"></span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-emerald-700 dark:text-emerald-300">Longitude:</span>
                        <span class="font-mono font-semibold" x-text="gpsLongitude"></span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-emerald-700 dark:text-emerald-300">Akurasi:</span>
                        <span class="font-mono font-semibold" x-text="gpsAccuracy ? '± ' + gpsAccuracy + ' m' : '-'"></span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-emerald-700 dark:text-emerald-300">Waktu Tangkap:</span>
                        <span class="font-mono" x-text="gpsCapturedAt ? new Date(gpsCapturedAt).toLocaleTimeString('id-ID') : '-'"></span>
                    </div>
                </div>

                <div x-show="gpsStatus === 'error'" x-cloak class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-800 dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-200" x-text="gpsError"></div>

                <flux:error name="capturedLatitude" />
                <flux:error name="capturedLongitude" />
                <flux:error name="capturedAt" />

                <flux:button
                    type="button"
                    variant="filled"
                    class="w-full"
                    icon="map-pin"
                    x-on:click="captureGps()"
                    x-bind:disabled="gpsStatus === 'locating'"
                >
                    <span x-text="gpsStatus === 'locked' ? 'Perbarui Lokasi GPS' : 'Ambil / Coba GPS Lagi'"></span>
                </flux:button>
            </div>

            <div class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <div class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Kesiapan Penyimpanan</div>

                <ul class="space-y-2 text-xs text-zinc-600 dark:text-zinc-300">
                    <li class="flex items-center justify-between">
                        <span>Lokasi & Barang dipilih</span>
                        <span class="font-semibold {{ $location_id !== '' && $item_id !== '' ? 'text-emerald-600 dark:text-emerald-400' : 'text-zinc-400' }}">
                            {{ $location_id !== '' && $item_id !== '' ? 'Siap' : 'Belum' }}
                        </span>
                    </li>
                    <li class="flex items-center justify-between">
                        <span>Minimal 1 foto bukti</span>
                        <span class="font-semibold {{ count($photos) > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-zinc-400' }}">
                            {{ count($photos) > 0 ? count($photos).' foto' : 'Belum' }}
                        </span>
                    </li>
                    <li class="flex items-center justify-between">
                        <span>Koordinat GPS terkunci</span>
                        <span class="font-semibold" :class="gpsStatus === 'locked' ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'" x-text="gpsStatus === 'locked' ? 'Terkunci' : 'Menunggu'"></span>
                    </li>
                </ul>

                <flux:button
                    type="submit"
                    variant="primary"
                    class="w-full"
                    wire:loading.attr="disabled"
                    wire:target="submit,newPhotos,video"
                    x-bind:disabled="gpsStatus !== 'locked' || isUploading || ($wire.photos?.length ?? 0) === 0 || !hasLocations"
                >
                    <span wire:loading.remove wire:target="submit">Simpan Transaksi</span>
                    <span wire:loading wire:target="submit">Menyimpan Transaksi...</span>
                </flux:button>

                <p class="text-[11px] leading-relaxed text-zinc-500 dark:text-zinc-400">
                    Tombol simpan aktif otomatis setelah minimal 1 foto bukti terunggah dan koordinat GPS berhasil dikunci.
                </p>
            </div>
        </div>
    </form>
</div>
