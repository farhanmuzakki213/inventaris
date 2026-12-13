@props([
    'kpis' => [],
])

@php
    $toneStyles = [
        'neutral' => [
            'card' => 'border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900',
            'label' => 'text-zinc-500 dark:text-zinc-400',
            'value' => 'text-zinc-900 dark:text-zinc-100',
        ],
        'emerald' => [
            'card' => 'border-emerald-200 bg-emerald-50/60 dark:border-emerald-800/60 dark:bg-emerald-950/25',
            'label' => 'text-emerald-700 dark:text-emerald-300',
            'value' => 'text-emerald-950 dark:text-emerald-100',
        ],
        'blue' => [
            'card' => 'border-blue-200 bg-blue-50/60 dark:border-blue-800/60 dark:bg-blue-950/25',
            'label' => 'text-blue-700 dark:text-blue-300',
            'value' => 'text-blue-950 dark:text-blue-100',
        ],
        'amber' => [
            'card' => 'border-amber-200 bg-amber-50/60 dark:border-amber-800/60 dark:bg-amber-950/25',
            'label' => 'text-amber-700 dark:text-amber-300',
            'value' => 'text-amber-950 dark:text-amber-100',
        ],
        'rose' => [
            'card' => 'border-rose-200 bg-rose-50/60 dark:border-rose-800/60 dark:bg-rose-950/25',
            'label' => 'text-rose-700 dark:text-rose-300',
            'value' => 'text-rose-950 dark:text-rose-100',
        ],
    ];
@endphp

@if (count($kpis) > 0)
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($kpis as $kpi)
            @php
                $style = $toneStyles[$kpi['tone'] ?? 'neutral'] ?? $toneStyles['neutral'];
            @endphp
            <div class="rounded-xl border p-4 {{ $style['card'] }}">
                <div class="text-xs font-medium {{ $style['label'] }}">{{ $kpi['label'] }}</div>
                <div class="mt-1 text-2xl font-bold {{ $style['value'] }}">{{ $kpi['value'] }}</div>
                @if (! empty($kpi['hint']))
                    <div class="mt-1 text-[11px] text-zinc-500 dark:text-zinc-400">{{ $kpi['hint'] }}</div>
                @endif
            </div>
        @endforeach
    </div>
@endif
