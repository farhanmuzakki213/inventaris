<x-layouts.app>
    @if (auth()->user()?->hasAnyRole(['super-admin', 'location-admin', 'operator']) && ! auth()->user()?->hasAnyRole(['administrator', 'pimpinan-bkn', 'inspektorat', 'ppk', 'pengawas', 'koordinator']))
        <livewire:dashboard.legacy-stock-overview />
    @else
        <livewire:dashboard.overview />
    @endif
</x-layouts.app>
