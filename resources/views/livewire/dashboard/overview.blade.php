<?php

use App\Models\Item;
use App\Models\ItemStock;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component {
    public string $locationFilter = '';

    public string $search = '';

    public function mount(): void
    {
        $accessibleLocations = Auth::user()->accessibleLocations(onlyActive: true)->orderBy('name')->get();

        if ($accessibleLocations->count() === 1) {
            $this->locationFilter = (string) $accessibleLocations->first()->id;
        }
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

        $stocks = ItemStock::query()
            ->with(['location', 'item'])
            ->whereIn('location_id', $scopedLocationIds)
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $like = "%{$searchTerm}%";
                $query->whereHas('item', function (Builder $itemQuery) use ($like): void {
                    $itemQuery->whereRaw('LOWER(sku) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(name) LIKE ?', [$like]);
                });
            })
            ->orderBy('location_id')
            ->orderByDesc('updated_at')
            ->limit(25)
            ->get();

        return [
            'roleName' => $user->roles->first()?->name ?? '-',
            'accessibleLocations' => $accessibleLocations,
            'stocks' => $stocks,
            'totalAccessibleLocations' => $accessibleLocations->where('is_active', true)->count(),
            'totalMasterItems' => Item::count(),
            'totalStockRows' => ItemStock::whereIn('location_id', $scopedLocationIds)->where('quantity', '>', 0)->count(),
            'totalMovements' => StockMovement::whereIn('location_id', $scopedLocationIds)->count(),
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Ringkasan Stok per Lokasi</flux:heading>
            <flux:subheading>
                Halo, {{ auth()->user()->name }} (<span class="font-medium">{{ $roleName }}</span>). Pantau ketersediaan stok pada lokasi yang ditugaskan.
            </flux:subheading>
        </div>

        <div class="flex flex-wrap gap-2">
            @can('movements.create')
                <flux:button variant="primary" size="sm" icon="plus" :href="route('movements.create')" wire:navigate>
                    Catat Transaksi
                </flux:button>
            @endcan
            @can('movements.view')
                <flux:button variant="filled" size="sm" icon="clipboard-document-list" :href="route('movements.index')" wire:navigate>
                    Riwayat Transaksi
                </flux:button>
            @endcan
            @can('locations.view')
                <flux:button variant="filled" size="sm" :href="route('locations.index')" wire:navigate>
                    Master Lokasi
                </flux:button>
            @endcan
            @can('items.view')
                <flux:button variant="filled" size="sm" :href="route('items.index')" wire:navigate>
                    Master Barang
                </flux:button>
            @endcan
            @can('users.manage')
                <flux:button variant="filled" size="sm" :href="route('users.index')" wire:navigate>
                    Kelola Pengguna
                </flux:button>
            @endcan
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Lokasi Aktif Terakses</div>
            <div class="mt-2 text-2xl font-semibold text-zinc-900 dark:text-zinc-100">{{ $totalAccessibleLocations }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Master Barang (SKU)</div>
            <div class="mt-2 text-2xl font-semibold text-zinc-900 dark:text-zinc-100">{{ $totalMasterItems }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Item Berstok (&gt; 0)</div>
            <div class="mt-2 text-2xl font-semibold text-zinc-900 dark:text-zinc-100">{{ $totalStockRows }}</div>
        </div>
        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Riwayat Transaksi</div>
            <div class="mt-2 text-2xl font-semibold text-zinc-900 dark:text-zinc-100">{{ $totalMovements }}</div>
        </div>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="w-full sm:w-64">
            <flux:select wire:model.live="locationFilter">
                <option value="">Semua Lokasi Terakses</option>
                @foreach ($accessibleLocations as $location)
                    <option value="{{ $location->id }}">{{ $location->code }} — {{ $location->name }}</option>
                @endforeach
            </flux:select>
        </div>
        <div class="flex-1">
            <flux:input
                wire:model.live.debounce.300ms="search"
                icon="magnifying-glass"
                placeholder="Cari SKU atau nama barang pada saldo stok..."
            />
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 text-left text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-3">Lokasi</th>
                        <th class="px-4 py-3">SKU</th>
                        <th class="px-4 py-3">Nama Barang</th>
                        <th class="px-4 py-3 text-right">Saldo Stok</th>
                        <th class="px-4 py-3">Satuan</th>
                        <th class="px-4 py-3">Terakhir Diperbarui</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse ($stocks as $stock)
                        <tr wire:key="stock-{{ $stock->id }}" class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                            <td class="px-4 py-3">
                                <span class="font-mono text-xs font-semibold">{{ $stock->location?->code }}</span>
                                <span class="text-zinc-600 dark:text-zinc-300"> — {{ $stock->location?->name }}</span>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs font-semibold">{{ $stock->item?->sku }}</td>
                            <td class="px-4 py-3 font-medium text-zinc-900 dark:text-zinc-100">{{ $stock->item?->name }}</td>
                            <td class="px-4 py-3 text-right font-mono font-semibold text-zinc-900 dark:text-zinc-100">
                                {{ number_format((float) $stock->quantity, 2, ',', '.') }}
                            </td>
                            <td class="px-4 py-3">
                                <flux:badge size="sm" color="zinc">{{ $stock->item?->unit }}</flux:badge>
                            </td>
                            <td class="px-4 py-3 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $stock->updated_at?->format('d M Y H:i') ?? '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-zinc-500 dark:text-zinc-400">
                                Belum ada saldo stok pada lokasi terpilih. Silakan catat transaksi barang masuk untuk mulai mengisi stok.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
