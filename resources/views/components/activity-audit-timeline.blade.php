@props([
    'logs',
    'title' => 'Riwayat Aktivitas & Revisi (Audit Log)',
])

<div class="space-y-3 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
    <div class="flex items-center justify-between gap-2">
        <flux:heading size="lg">{{ $title }}</flux:heading>
        <flux:badge size="sm" color="zinc">{{ $logs->count() }} Entri</flux:badge>
    </div>

    @if ($logs->isEmpty())
        <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
            Belum ada riwayat log aktivitas tercatat.
        </div>
    @else
        <div class="space-y-2.5">
            @foreach ($logs as $log)
                <div wire:key="audit-log-{{ $log->id }}" class="rounded-lg border border-zinc-200 p-3 text-xs dark:border-zinc-700">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:badge size="sm" :color="$log->action->badgeColor()">
                                {{ $log->action->label() }}
                            </flux:badge>
                            @if ($log->from_status && $log->to_status && $log->from_status !== $log->to_status)
                                <span class="font-mono text-[11px] text-zinc-500 dark:text-zinc-400">
                                    {{ $log->from_status->label() }} &rarr; {{ $log->to_status->label() }}
                                </span>
                            @endif
                        </div>

                        <span class="text-[11px] text-zinc-500 dark:text-zinc-400">
                            {{ $log->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') }} WIB
                        </span>
                    </div>

                    <div class="mt-1.5 text-zinc-700 dark:text-zinc-300">
                        <span class="font-semibold">{{ $log->actor?->name ?? 'Sistem' }}</span>
                        @if ($log->actor && $log->actor->roles->isNotEmpty())
                            <span class="text-[11px] text-zinc-500">({{ $log->actor->roles->pluck('name')->join(', ') }})</span>
                        @endif
                    </div>

                    @if ($log->notes)
                        <p class="mt-1 rounded bg-zinc-50 px-2.5 py-1.5 text-zinc-700 dark:bg-zinc-800/50 dark:text-zinc-200">
                            {{ $log->notes }}
                        </p>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
