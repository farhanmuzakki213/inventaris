<?php

use App\Models\Item;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    public string $search = '';

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $sku = '';

    public string $name = '';

    public string $unit = 'pcs';

    public string $description = '';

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

    public function openEdit(int $itemId): void
    {
        $this->authorizeManage();

        $item = Item::findOrFail($itemId);
        $this->resetValidation();

        $this->editingId = $item->id;
        $this->sku = $item->sku;
        $this->name = $item->name;
        $this->unit = $item->unit;
        $this->description = $item->description ?? '';
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->authorizeManage();

        $this->sku = strtoupper(trim($this->sku));
        $this->name = trim($this->name);
        $this->unit = strtolower(trim($this->unit));
        $this->description = trim($this->description);

        $validated = $this->validate([
            'sku' => ['required', 'string', 'max:64', Rule::unique('items', 'sku')->ignore($this->editingId)],
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:32'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [], [
            'sku' => 'SKU / Kode Barang',
            'name' => 'Nama Barang',
            'unit' => 'Satuan',
            'description' => 'Deskripsi',
        ]);

        $payload = [
            'sku' => $validated['sku'],
            'name' => $validated['name'],
            'unit' => $validated['unit'],
            'description' => $validated['description'] !== '' ? $validated['description'] : null,
        ];

        if ($this->editingId) {
            Item::findOrFail($this->editingId)->update($payload);
            session()->flash('status', 'Data barang berhasil diperbarui.');
        } else {
            Item::create($payload);
            session()->flash('status', 'Barang baru berhasil ditambahkan.');
        }

        $this->showModal = false;
        $this->resetForm();
    }

    public function delete(int $itemId): void
    {
        $this->authorizeManage();

        $item = Item::findOrFail($itemId);

        if ($item->itemStocks()->exists() || $item->stockMovements()->exists()) {
            session()->flash('error', "Barang {$item->name} tidak dapat dihapus karena sudah tercatat pada stok atau riwayat transaksi.");

            return;
        }

        $item->delete();
        session()->flash('status', "Barang {$item->name} berhasil dihapus.");
    }

    public function with(): array
    {
        $user = Auth::user();
        $accessibleLocationIds = $user->accessibleLocationIds();
        $searchTerm = mb_strtolower(trim($this->search));

        $items = Item::query()
            ->withSum([
                'itemStocks as accessible_stock' => fn (Builder $query) => $query->whereIn('location_id', $accessibleLocationIds),
            ], 'quantity')
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $like = "%{$searchTerm}%";
                $query->where(function (Builder $subQuery) use ($like): void {
                    $subQuery->whereRaw('LOWER(sku) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(unit) LIKE ?', [$like]);
                });
            })
            ->orderBy('name')
            ->paginate(10);

        return [
            'items' => $items,
            'canManage' => $user->can('items.manage'),
        ];
    }

    protected function authorizeManage(): void
    {
        abort_unless(Auth::user()?->can('items.manage'), 403);
    }

    protected function resetForm(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->sku = '';
        $this->name = '';
        $this->unit = 'pcs';
        $this->description = '';
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Master Barang</flux:heading>
            <flux:subheading>
                {{ $canManage ? 'Kelola daftar SKU barang beserta satuan pengukuran.' : 'Daftar barang dan total saldo stok di lokasi Anda.' }}
            </flux:subheading>
        </div>

        @if ($canManage)
            <flux:button variant="primary" icon="plus" wire:click="openCreate">
                Tambah Barang
            </flux:button>
        @endif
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

    <div>
        <flux:input
            wire:model.live.debounce.300ms="search"
            icon="magnifying-glass"
            placeholder="Cari SKU, nama barang, atau satuan..."
        />
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 text-left text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-3">SKU</th>
                        <th class="px-4 py-3">Nama Barang</th>
                        <th class="px-4 py-3">Satuan</th>
                        <th class="px-4 py-3 text-right">Total Stok (Akses Anda)</th>
                        <th class="px-4 py-3">Deskripsi</th>
                        @if ($canManage)
                            <th class="px-4 py-3 text-right">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse ($items as $item)
                        <tr wire:key="item-{{ $item->id }}" class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                            <td class="px-4 py-3 font-mono text-xs font-semibold text-zinc-900 dark:text-zinc-100">
                                {{ $item->sku }}
                            </td>
                            <td class="px-4 py-3 font-medium text-zinc-900 dark:text-zinc-100">
                                {{ $item->name }}
                            </td>
                            <td class="px-4 py-3">
                                <flux:badge size="sm" color="zinc">{{ $item->unit }}</flux:badge>
                            </td>
                            <td class="px-4 py-3 text-right font-mono text-zinc-900 dark:text-zinc-100">
                                {{ number_format((float) ($item->accessible_stock ?? 0), 2, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-zinc-600 dark:text-zinc-400">
                                {{ $item->description ?: '-' }}
                            </td>
                            @if ($canManage)
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openEdit({{ $item->id }})">
                                            Edit
                                        </flux:button>
                                        <flux:button
                                            size="sm"
                                            variant="ghost"
                                            icon="trash"
                                            wire:click="delete({{ $item->id }})"
                                            wire:confirm="Hapus barang {{ $item->name }}?"
                                        >
                                            Hapus
                                        </flux:button>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canManage ? 6 : 5 }}" class="px-4 py-8 text-center text-zinc-500 dark:text-zinc-400">
                                Belum ada data barang yang sesuai.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div>
        {{ $items->links() }}
    </div>

    @if ($canManage)
        <flux:modal wire:model="showModal" class="max-w-lg">
            <form wire:submit="save" class="space-y-5">
                <div>
                    <flux:heading size="lg">
                        {{ $editingId ? 'Edit Barang' : 'Tambah Barang Baru' }}
                    </flux:heading>
                    <flux:subheading>
                        Pastikan SKU bersifat unik untuk setiap jenis barang.
                    </flux:subheading>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input
                        wire:model="sku"
                        label="SKU / Kode Barang"
                        placeholder="BRG-001"
                        required
                    />

                    <flux:input
                        wire:model="unit"
                        label="Satuan"
                        placeholder="pcs, box, kg, unit"
                        required
                    />
                </div>

                <flux:input
                    wire:model="name"
                    label="Nama Barang"
                    placeholder="Kertas A4 80gsm"
                    required
                />

                <flux:textarea
                    wire:model="description"
                    label="Deskripsi (Opsional)"
                    rows="3"
                    placeholder="Catatan spesifikasi atau kemasan barang"
                />

                <div class="flex justify-end gap-2 pt-2">
                    <flux:modal.close>
                        <flux:button variant="filled">Batal</flux:button>
                    </flux:modal.close>
                    <flux:button variant="primary" type="submit">
                        {{ $editingId ? 'Simpan Perubahan' : 'Simpan Barang' }}
                    </flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
