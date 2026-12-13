@props([
    'progress',
    'compact' => false,
    'simple' => false,
])

@php
    $pct = (int) ($progress['progress_pct'] ?? 0);
    $itemPct = (int) ($progress['item_pct'] ?? 0);
    $pdfPct = (int) ($progress['pdf_pct'] ?? 0);
    $accPct = (int) ($progress['acc_pct'] ?? 0);
    $pdfCount = (int) ($progress['pdf_count'] ?? 0);
    $approvedActivities = (int) ($progress['approved_activities'] ?? 0);
    $totalActivities = (int) ($progress['total_activities'] ?? 0);
    $barColor = $pct === 100 ? 'bg-emerald-600' : ($pct > 0 ? 'bg-blue-600' : 'bg-zinc-400');
    $pctTextColor = $pct === 100
        ? 'text-emerald-700 dark:text-emerald-400'
        : ($pct > 0 ? 'text-blue-700 dark:text-blue-400' : 'text-zinc-500 dark:text-zinc-400');
@endphp

@if ($simple)
    <div class="flex items-center gap-2.5">
        <div class="h-2 min-w-24 flex-1 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
            <div class="h-full transition-all duration-300 {{ $barColor }}" style="width: {{ $pct }}%"></div>
        </div>
        <span class="w-10 shrink-0 text-right text-xs font-semibold {{ $pctTextColor }}">
            {{ $pct }}%
        </span>
    </div>
@else
    <div class="space-y-1.5">
        @if ($compact)
            <div class="flex items-center justify-between gap-2 text-xs">
                <span class="font-medium text-zinc-700 dark:text-zinc-300">Progres Kesiapan Lokasi</span>
                <span class="font-semibold {{ $pctTextColor }}">
                    {{ $pct }}%
                </span>
            </div>
        @endif

        <div class="h-2 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
            <div class="h-full transition-all duration-300 {{ $barColor }}" style="width: {{ $pct }}%"></div>
        </div>

        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-zinc-600 dark:text-zinc-300">
            <span>Item: <strong>{{ $itemPct }}%</strong></span>
            <span>Berita Acara PDF: <strong>{{ $pdfCount }}/{{ $totalActivities }}</strong> ({{ $pdfPct }}%)</span>
            <span>ACC: <strong>{{ $approvedActivities }}/{{ $totalActivities }}</strong> ({{ $accPct }}%)</span>
        </div>
    </div>
@endif
