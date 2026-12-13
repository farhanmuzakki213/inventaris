<?php

use App\Enums\ActivityStatus;
use App\Enums\AssignmentRole;
use App\Enums\AttendanceSubjectType;
use App\Models\Activity;
use App\Models\ActivityItemDocumentation;
use App\Models\Attendance;
use App\Models\EventLocationItem;
use App\Services\ActivityDocumentationService;
use App\Services\ActivityReviewService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public Activity $activity;

    public string $review_notes = '';

    public function mount(Activity $activity): void
    {
        $user = Auth::user();
        abort_unless($user?->can('activities.review'), 403);
        abort_unless($user->hasAccessToEventLocation($activity->event_location_id, AssignmentRole::Supervisor), 403);

        $this->activity = $activity;
    }

    public function approve(ActivityReviewService $reviewService): void
    {
        $user = Auth::user();
        abort_unless($user?->can('activities.review'), 403);
        abort_unless($user->hasAccessToEventLocation($this->activity->event_location_id, AssignmentRole::Supervisor), 403);

        $this->validate([
            'review_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->activity = $reviewService->approveActivity($user, $this->activity->fresh(), $this->review_notes);
            $this->review_notes = '';
            session()->flash('status', 'Kegiatan telah disetujui (ACC).');
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
        }
    }

    public function requestRevision(ActivityReviewService $reviewService): void
    {
        $user = Auth::user();
        abort_unless($user?->can('activities.review'), 403);
        abort_unless($user->hasAccessToEventLocation($this->activity->event_location_id, AssignmentRole::Supervisor), 403);

        $this->validate([
            'review_notes' => ['required', 'string', 'min:5', 'max:2000'],
        ], [
            'review_notes.required' => 'Catatan revisi wajib diisi sebelum mengembalikan kegiatan ke Koordinator.',
            'review_notes.min' => 'Catatan revisi minimal 5 karakter.',
        ]);

        try {
            $this->activity = $reviewService->requestRevision($user, $this->activity->fresh(), $this->review_notes);
            $this->review_notes = '';
            session()->flash('status', 'Kegiatan dikembalikan kepada Koordinator dengan status Perlu Revisi.');
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
        }
    }

    public function with(ActivityDocumentationService $documentationService): array
    {
        $user = Auth::user();
        $canViewAuditLog = (bool) $user?->hasRole('administrator');

        $relations = [
            'eventLocation.event',
            'createdBy',
            'reviewedBy',
        ];

        if ($canViewAuditLog) {
            $relations[] = 'auditLogs.actor.roles';
        }

        $activity = $this->activity->fresh($relations);

        $items = EventLocationItem::query()
            ->where('event_location_id', $activity->event_location_id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $docsByItemId = ActivityItemDocumentation::query()
            ->with(['media', 'imageMedia', 'videoMedia', 'uploadedBy'])
            ->where('activity_id', $activity->id)
            ->get()
            ->keyBy('event_location_item_id');

        $attendanceDate = $activity->activity_date?->toDateString();
        $attendances = Attendance::query()
            ->with(['user', 'fieldMember', 'recordedBy'])
            ->where('event_location_id', $activity->event_location_id)
            ->when($attendanceDate !== null, fn ($q) => $q->whereDate('attendance_date', $attendanceDate))
            ->orderByDesc('captured_at')
            ->orderByDesc('id')
            ->get();

        $showingLatestAttendances = false;
        if ($attendances->isEmpty()) {
            $attendances = Attendance::query()
                ->with(['user', 'fieldMember', 'recordedBy'])
                ->where('event_location_id', $activity->event_location_id)
                ->orderByDesc('attendance_date')
                ->orderByDesc('id')
                ->limit(10)
                ->get();
            $showingLatestAttendances = $attendances->isNotEmpty();
        }

        return [
            'activityModel' => $activity,
            'items' => $items,
            'docsByItemId' => $docsByItemId,
            'summary' => $documentationService->completenessSummary($activity),
            'attendances' => $attendances,
            'showingLatestAttendances' => $showingLatestAttendances,
            'canDecide' => $activity->status === ActivityStatus::Submitted,
            'canViewAuditLog' => $canViewAuditLog,
        ];
    }
}; ?>

<div class="space-y-6" x-data="{ lightboxUrl: null, lightboxTitle: '' }">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <flux:button size="sm" variant="ghost" icon="arrow-left" :href="route('reviews.index')" wire:navigate>
                    Daftar Pemeriksaan
                </flux:button>
                <flux:badge size="sm" color="zinc">{{ $activityModel->eventLocation?->location_code }}</flux:badge>
                <flux:badge size="sm" :color="$activityModel->status->badgeColor()">
                    {{ $activityModel->status->label() }}
                </flux:badge>
            </div>
            <flux:heading size="xl" class="mt-2">{{ $activityModel->title }}</flux:heading>
            <flux:subheading>
                {{ $activityModel->eventLocation?->event?->name }} &bull;
                {{ $activityModel->eventLocation?->location_name }} &bull;
                Tanggal: {{ $activityModel->activity_date?->format('d M Y') ?? '-' }} &bull;
                Koordinator: {{ $activityModel->createdBy?->name ?? '-' }}
            </flux:subheading>
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @error('status')
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-200">
            {{ $message }}
        </div>
    @enderror

    @if ($activityModel->description)
        <div class="rounded-xl border border-zinc-200 bg-white p-4 text-sm text-zinc-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300">
            <div class="text-xs font-semibold uppercase tracking-wide text-zinc-500">Deskripsi Kegiatan</div>
            <p class="mt-1">{{ $activityModel->description }}</p>
        </div>
    @endif

    @if ($activityModel->reviewed_at)
        <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 text-sm dark:border-zinc-700 dark:bg-zinc-800/40">
            <div class="font-semibold text-zinc-900 dark:text-zinc-100">
                Riwayat Keputusan Terakhir ({{ $activityModel->status->label() }})
            </div>
            <div class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                Oleh {{ $activityModel->reviewedBy?->name ?? 'Pengawas' }} pada {{ $activityModel->reviewed_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
            </div>
            @if ($activityModel->review_notes)
                <p class="mt-2 text-zinc-700 dark:text-zinc-300">{{ $activityModel->review_notes }}</p>
            @endif
        </div>
    @endif

    <!-- Panel Berita Acara PDF -->
    <div class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <flux:heading size="lg">Berita Acara Kegiatan (PDF)</flux:heading>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    Bandingkan berkas Berita Acara PDF dengan dokumentasi foto, video, dan GPS seluruh item di bawah.
                </p>
            </div>
            @if ($summary['has_pdf'])
                <div class="flex flex-wrap gap-2">
                    <flux:button
                        size="sm"
                        variant="filled"
                        icon="arrow-top-right-on-square"
                        :href="asset('storage/'.ltrim($activityModel->berita_acara_pdf_path, '/'))"
                        target="_blank"
                    >
                        Buka PDF di Tab Baru
                    </flux:button>
                </div>
            @endif
        </div>

        @if ($summary['has_pdf'])
            <div class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700">
                <iframe
                    src="{{ asset('storage/'.ltrim($activityModel->berita_acara_pdf_path, '/')) }}"
                    class="h-[420px] w-full bg-zinc-100 dark:bg-zinc-800"
                    title="Pratinjau Berita Acara PDF"
                ></iframe>
            </div>
        @else
            <div class="rounded-lg border border-dashed border-amber-300 bg-amber-50 p-4 text-xs text-amber-800 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">
                Berkas Berita Acara PDF belum tersedia pada disk publik.
            </div>
        @endif
    </div>

    <!-- Panel Ringkasan Absensi Harian Lokasi -->
    <div class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <flux:heading size="lg">Ringkasan Absensi Harian Lokasi</flux:heading>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    @if ($showingLatestAttendances)
                        Belum ada entri absensi tepat pada tanggal kegiatan; menampilkan {{ $attendances->count() }} absensi terbaru di titik lokasi ini.
                    @else
                        Kehadiran tercatat pada tanggal {{ $activityModel->activity_date?->format('d M Y') ?? '-' }} untuk titik lokasi {{ $activityModel->eventLocation?->location_code }}.
                    @endif
                </p>
            </div>
            <flux:button size="sm" variant="ghost" icon="camera" :href="route('attendances.index')" wire:navigate>
                Lihat Semua Absensi
            </flux:button>
        </div>

        @if ($attendances->isEmpty())
            <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-center text-xs text-zinc-500 dark:border-zinc-700">
                Belum ada data absensi harian tercatat pada titik lokasi ini.
            </div>
        @else
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($attendances as $att)
                    @php
                        $subjectName = $att->subject_type === AttendanceSubjectType::User
                            ? ($att->user?->name ?? 'Pengguna')
                            : ($att->fieldMember?->name ?? 'Anggota Lapangan');
                        $photoUrl = asset('storage/'.ltrim($att->photo_path, '/'));
                    @endphp
                    <div wire:key="rev-att-{{ $att->id }}" class="flex gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                        <button
                            type="button"
                            @click="lightboxUrl = @js($photoUrl); lightboxTitle = @js($subjectName)"
                            class="shrink-0"
                        >
                            <img src="{{ $photoUrl }}" alt="Absensi {{ $subjectName }}" class="h-14 w-14 rounded object-cover" />
                        </button>
                        <div class="min-w-0 flex-1 text-xs">
                            <div class="truncate font-semibold text-zinc-900 dark:text-zinc-100">{{ $subjectName }}</div>
                            <div class="mt-0.5 flex flex-wrap items-center gap-1.5">
                                <flux:badge size="sm" color="zinc">{{ $att->subject_type->label() }}</flux:badge>
                                <flux:badge size="sm" :color="$att->status->badgeColor()">{{ $att->status->label() }}</flux:badge>
                            </div>
                            <div class="mt-1 text-[11px] text-zinc-500">
                                {{ $att->attendance_date?->format('d M Y') }} &bull; {{ $att->captured_at?->timezone('Asia/Jakarta')->format('H:i') }} WIB
                            </div>
                            <a
                                href="https://www.google.com/maps?q={{ $att->latitude }},{{ $att->longitude }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-[11px] text-blue-600 underline dark:text-blue-400"
                            >
                                {{ $att->latitude }}, {{ $att->longitude }}
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- Panel Dokumentasi Seluruh Item -->
    <div class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <flux:heading size="lg">Dokumentasi Seluruh Item Titik Lokasi</flux:heading>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    Kelengkapan item: {{ $summary['completed_items'] }} / {{ $summary['total_items'] }} item lengkap (min. 1 foto + 1 video + GPS).
                </p>
            </div>
            <flux:badge size="sm" :color="$summary['is_ready_to_submit'] ? 'green' : 'amber'">
                {{ $summary['is_ready_to_submit'] ? 'Seluruh Syarat Lengkap' : 'Belum Lengkap' }}
            </flux:badge>
        </div>

        <div class="space-y-4">
            @forelse ($items as $item)
                @php
                    $doc = $docsByItemId->get($item->id);
                    $imgCount = $doc ? $doc->imageMedia->count() : 0;
                    $vidCount = $doc ? $doc->videoMedia->count() : 0;
                    $isComplete = $doc !== null && $imgCount >= 1 && $vidCount >= 1 && $doc->latitude !== null;
                @endphp
                <div wire:key="rev-item-{{ $item->id }}" class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs font-semibold text-zinc-700 dark:text-zinc-300">{{ $item->item_code }}</span>
                            <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $item->item_name }}</span>
                            @if ($item->unit)
                                <flux:badge size="sm" color="zinc">{{ $item->unit }}</flux:badge>
                            @endif
                        </div>
                        <flux:badge size="sm" :color="$isComplete ? 'green' : 'amber'">
                            {{ $isComplete ? 'Lengkap' : 'Belum Lengkap' }}
                        </flux:badge>
                    </div>

                    @if ($doc)
                        <div class="mt-2 flex flex-wrap items-center gap-3 text-xs text-zinc-600 dark:text-zinc-400">
                            <span>Foto: <strong>{{ $imgCount }}</strong></span>
                            <span>Video: <strong>{{ $vidCount }}</strong></span>
                            @if ($doc->status_label)
                                <span>Kondisi: <strong>{{ $doc->status_label }}</strong></span>
                            @endif
                            <span>
                                GPS: <span class="font-mono">{{ $doc->latitude }}, {{ $doc->longitude }}</span>
                                @if ($doc->accuracy_m !== null)
                                    (&plusmn;{{ round($doc->accuracy_m) }} m)
                                @endif
                            </span>
                            <a
                                href="https://www.google.com/maps?q={{ $doc->latitude }},{{ $doc->longitude }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-blue-600 underline dark:text-blue-400"
                            >
                                Google Maps
                            </a>
                            <a
                                href="https://www.openstreetmap.org/?mlat={{ $doc->latitude }}&mlon={{ $doc->longitude }}#map=17/{{ $doc->latitude }}/{{ $doc->longitude }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-blue-600 underline dark:text-blue-400"
                            >
                                OpenStreetMap
                            </a>
                        </div>

                        @if ($doc->notes)
                            <p class="mt-2 text-xs text-zinc-600 dark:text-zinc-300">Catatan Koordinator: {{ $doc->notes }}</p>
                        @endif

                        <div class="mt-3 grid gap-3 border-t border-zinc-100 pt-3 dark:border-zinc-800 sm:grid-cols-2">
                            <div class="flex flex-wrap gap-2">
                                @foreach ($doc->imageMedia as $img)
                                    @php
                                        $imgUrl = asset('storage/'.ltrim($img->file_path, '/'));
                                    @endphp
                                    <button
                                        type="button"
                                        @click="lightboxUrl = @js($imgUrl); lightboxTitle = @js($item->item_name)"
                                    >
                                        <img
                                            src="{{ $imgUrl }}"
                                            alt="Foto {{ $item->item_name }}"
                                            class="h-20 w-20 rounded border border-zinc-200 object-cover transition hover:opacity-80 dark:border-zinc-700"
                                        />
                                    </button>
                                @endforeach
                            </div>
                            <div class="space-y-2">
                                @foreach ($doc->videoMedia as $vid)
                                    <video controls preload="metadata" class="h-36 w-full rounded border border-zinc-200 bg-black dark:border-zinc-700">
                                        <source src="{{ asset('storage/'.ltrim($vid->file_path, '/')) }}" type="{{ $vid->mime_type }}" />
                                    </video>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <p class="mt-2 text-xs text-rose-600 dark:text-rose-400">Dokumentasi item ini belum diunggah.</p>
                    @endif
                </div>
            @empty
                <div class="rounded-lg border border-dashed border-zinc-300 p-6 text-center text-sm text-zinc-500 dark:border-zinc-700">
                    Belum ada daftar item pada titik lokasi ini.
                </div>
            @endforelse
        </div>
    </div>

    <!-- Panel Keputusan Pengawas -->
    <div class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:heading size="lg">Keputusan Pemeriksaan Pengawas</flux:heading>

        @if ($canDecide)
            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                Pilih <strong>ACC Kegiatan</strong> jika Berita Acara PDF dan dokumentasi seluruh item telah sesuai, atau isi catatan lalu pilih <strong>Kembalikan untuk Revisi</strong>.
            </p>

            <flux:textarea
                wire:model="review_notes"
                label="Catatan Pemeriksaan / Revisi"
                placeholder="Wajib diisi jika mengembalikan untuk revisi (contoh: Video item ke-2 kurang jelas / PDF belum ditandatangani). Opsional untuk ACC."
                rows="3"
            />
            @error('review_notes')
                <p class="text-xs text-rose-600">{{ $message }}</p>
            @enderror

            <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
                <flux:button
                    variant="danger"
                    icon="arrow-uturn-left"
                    wire:click="requestRevision"
                >
                    Kembalikan untuk Revisi
                </flux:button>
                <flux:button
                    variant="primary"
                    icon="check-circle"
                    wire:click="approve"
                >
                    ACC Kegiatan
                </flux:button>
            </div>
        @else
            <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-4 text-sm text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800/40 dark:text-zinc-300">
                Kegiatan saat ini berstatus <strong>{{ $activityModel->status->label() }}</strong>.
                @if ($activityModel->status === ActivityStatus::NeedsRevision)
                    Menunggu Koordinator memperbaiki berkas dan mengajukan ulang.
                @elseif ($activityModel->status === ActivityStatus::Approved)
                    Kegiatan telah selesai disetujui (ACC) dan terkunci dari perubahan.
                @else
                    Menunggu Koordinator melengkapi dokumentasi dan mengajukan kegiatan.
                @endif
            </div>
        @endif
    </div>

    @if ($canViewAuditLog)
        <x-activity-audit-timeline :logs="$activityModel->auditLogs" title="Riwayat Pemeriksaan &amp; Aktivitas (Audit Log)" />
    @endif

    <!-- Lightbox Modal Foto -->
    <div
        x-show="lightboxUrl !== null"
        x-cloak
        @keydown.escape.window="lightboxUrl = null"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4"
        @click.self="lightboxUrl = null"
    >
        <div class="relative max-h-[90vh] max-w-4xl overflow-hidden rounded-xl bg-zinc-900 p-3">
            <div class="mb-2 flex items-center justify-between gap-4 text-xs text-zinc-200">
                <span x-text="lightboxTitle" class="font-semibold"></span>
                <button type="button" @click="lightboxUrl = null" class="rounded bg-zinc-700 px-2 py-1 hover:bg-zinc-600">Tutup</button>
            </div>
            <img :src="lightboxUrl" class="max-h-[80vh] w-auto rounded object-contain" />
        </div>
    </div>
</div>
