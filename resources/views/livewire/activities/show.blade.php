<?php

use App\Enums\ActivityStatus;
use App\Enums\AssignmentRole;
use App\Enums\AttendanceSubjectType;
use App\Models\Activity;
use App\Models\ActivityItemDocumentation;
use App\Models\Attendance;
use App\Models\EventLocationItem;
use App\Services\ActivityDocumentationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('components.layouts.app')] class extends Component {
    use WithFileUploads;

    public Activity $activity;

    public mixed $beritaAcaraPdf = null;

    public bool $showItemModal = false;

    public ?int $activeItemId = null;

    public string $activeItemTitle = '';

    public string $status_label = '';

    public string $notes = '';

    /** @var array<int, mixed> */
    public array $photos = [];

    /** @var array<int, mixed> */
    public array $videos = [];

    public mixed $uploadFile = null;

    /** @var array<int, int> */
    public array $removeMediaIds = [];

    public function mount(Activity $activity): void
    {
        $user = Auth::user();
        abort_unless($user?->can('activities.view'), 403);
        abort_unless($user->hasAccessToEventLocation($activity->event_location_id), 403);

        $this->activity = $activity;
    }

    public function updatedBeritaAcaraPdf(): void
    {
        if ($this->beritaAcaraPdf === null) {
            return;
        }

        $this->validate([
            'beritaAcaraPdf' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ], [
            'beritaAcaraPdf.mimes' => 'Berita Acara harus berupa berkas PDF.',
            'beritaAcaraPdf.max' => 'Ukuran berkas PDF maksimal 10 MB.',
        ]);
    }

    public function saveBeritaAcaraPdf(ActivityDocumentationService $service): void
    {
        abort_unless($this->canEditActivity(), 403);

        $this->validate([
            'beritaAcaraPdf' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ], [
            'beritaAcaraPdf.required' => 'Pilih berkas Berita Acara PDF terlebih dahulu.',
            'beritaAcaraPdf.mimes' => 'Berita Acara harus berupa berkas PDF.',
            'beritaAcaraPdf.max' => 'Ukuran berkas PDF maksimal 10 MB.',
        ]);

        $this->activity = $service->uploadBeritaAcaraPdf(Auth::user(), $this->activity, $this->beritaAcaraPdf);
        $this->beritaAcaraPdf = null;

        session()->flash('status', 'Berkas Berita Acara PDF berhasil disimpan.');
    }

    public function openItemModal(int $itemId): void
    {
        abort_unless($this->canEditActivity(), 403);

        $item = EventLocationItem::query()
            ->where('event_location_id', $this->activity->event_location_id)
            ->findOrFail($itemId);

        $existing = ActivityItemDocumentation::query()
            ->with('media')
            ->where('activity_id', $this->activity->id)
            ->where('event_location_item_id', $item->id)
            ->first();

        $this->resetValidation();
        $this->activeItemId = $item->id;
        $qtyUnit = trim($item->quantity.' '.($item->unit ?? ''));
        $this->activeItemTitle = "{$item->item_code} — {$item->item_name} ({$qtyUnit})";
        $this->status_label = (string) ($existing?->status_label ?? 'Lengkap / Baik');
        $this->notes = (string) ($existing?->notes ?? '');
        $this->photos = [];
        $this->videos = [];
        $this->uploadFile = null;
        $this->removeMediaIds = [];
        $this->showItemModal = true;
    }

    public function updatedUploadFile(): void
    {
        if ($this->uploadFile === null) {
            return;
        }

        $this->resetValidation('uploadFile');
        $file = $this->uploadFile;
        $mime = strtolower((string) $file->getMimeType());
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $isImage = str_starts_with($mime, 'image/') || in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true);
        $isVideo = str_starts_with($mime, 'video/') || in_array($ext, ['mp4', 'mov', 'webm'], true);

        if ($isImage) {
            $this->validate([
                'uploadFile' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            ], [
                'uploadFile.image' => 'File foto harus berupa gambar yang valid.',
                'uploadFile.mimes' => 'Format foto harus JPG, JPEG, PNG, atau WEBP.',
                'uploadFile.max' => 'Ukuran setiap foto maksimal 5 MB.',
            ]);

            if (count($this->photos) >= 10) {
                $this->uploadFile = null;
                $this->addError('photos', 'Maksimal 10 foto per item.');

                return;
            }

            $this->photos[] = $file;
            $this->uploadFile = null;
            $this->resetValidation('photos');

            return;
        }

        if ($isVideo) {
            $this->validate([
                'uploadFile' => ['required', 'file', 'mimes:mp4,mov,webm', 'max:30720'],
            ], [
                'uploadFile.mimes' => 'Format video harus MP4, MOV, atau WEBM.',
                'uploadFile.max' => 'Ukuran setiap video maksimal 30 MB.',
            ]);

            if (count($this->videos) >= 3) {
                $this->uploadFile = null;
                $this->addError('videos', 'Maksimal 3 video per item.');

                return;
            }

            $this->videos[] = $file;
            $this->uploadFile = null;
            $this->resetValidation('videos');

            return;
        }

        $this->uploadFile = null;
        $this->addError('uploadFile', 'Format file tidak didukung. Gunakan foto (JPG/PNG/WEBP) atau video (MP4/MOV/WEBM).');
    }

    public function removePendingPhoto(int $index): void
    {
        if (array_key_exists($index, $this->photos)) {
            unset($this->photos[$index]);
            $this->photos = array_values($this->photos);
        }
    }

    public function removePendingVideo(int $index): void
    {
        if (array_key_exists($index, $this->videos)) {
            unset($this->videos[$index]);
            $this->videos = array_values($this->videos);
        }
    }

    public function toggleRemoveExistingMedia(int $mediaId): void
    {
        if (in_array($mediaId, $this->removeMediaIds, true)) {
            $this->removeMediaIds = array_values(array_diff($this->removeMediaIds, [$mediaId]));
        } else {
            $this->removeMediaIds[] = $mediaId;
        }
    }

    public function saveItemDocumentation(ActivityDocumentationService $service): void
    {
        abort_unless($this->canEditActivity(), 403);

        $item = EventLocationItem::query()
            ->where('event_location_id', $this->activity->event_location_id)
            ->findOrFail((int) $this->activeItemId);

        $this->validate([
            'status_label' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'videos.*' => ['file', 'mimes:mp4,mov,webm', 'max:30720'],
        ]);

        $service->saveItemDocumentation(Auth::user(), $this->activity, $item, [
            'status_label' => $this->status_label,
            'notes' => $this->notes,
            'photos' => $this->photos,
            'videos' => $this->videos,
            'remove_media_ids' => $this->removeMediaIds,
        ]);

        $this->showItemModal = false;
        $this->photos = [];
        $this->videos = [];
        $this->uploadFile = null;
        $this->removeMediaIds = [];
        session()->flash('status', "Dokumentasi item {$item->item_code} berhasil disimpan.");
    }

    public function submitForReview(ActivityDocumentationService $service): void
    {
        abort_unless($this->canEditActivity() && Auth::user()?->can('activities.submit'), 403);

        try {
            $this->activity = $service->submitActivity(Auth::user(), $this->activity);
            session()->flash('status', 'Kegiatan berhasil diajukan untuk pemeriksaan Pengawas.');
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->errors());
        }
    }

    public function with(ActivityDocumentationService $service): array
    {
        $user = Auth::user();
        $canViewAuditLog = (bool) $user?->hasRole('administrator');

        $relations = [
            'eventLocation.event',
            'eventLocation.supervisors',
            'eventLocation.coordinators',
            'eventLocation.fieldMembers' => fn ($query) => $query->where('is_active', true)->orderBy('name'),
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
            ->with(['media', 'imageMedia', 'videoMedia'])
            ->where('activity_id', $activity->id)
            ->get()
            ->keyBy('event_location_item_id');

        $attendanceDate = $activity->activity_date?->toDateString();
        $attendances = Attendance::query()
            ->with(['user', 'fieldMember'])
            ->where('event_location_id', $activity->event_location_id)
            ->when($attendanceDate !== null, fn ($q) => $q->whereDate('attendance_date', $attendanceDate))
            ->orderByDesc('captured_at')
            ->orderByDesc('id')
            ->get();

        $showingLatestAttendances = false;
        if ($attendances->isEmpty()) {
            $attendances = Attendance::query()
                ->with(['user', 'fieldMember'])
                ->where('event_location_id', $activity->event_location_id)
                ->orderByDesc('attendance_date')
                ->orderByDesc('id')
                ->limit(20)
                ->get();
            $showingLatestAttendances = $attendances->isNotEmpty();
        }

        $userAttendances = $attendances
            ->where('subject_type', AttendanceSubjectType::User)
            ->keyBy('user_id');
        $memberAttendances = $attendances
            ->where('subject_type', AttendanceSubjectType::FieldMember)
            ->keyBy('field_member_id');

        $teamMembers = collect();
        foreach ($activity->eventLocation?->supervisors ?? collect() as $supervisor) {
            $teamMembers->push([
                'role' => 'Pengawas',
                'role_color' => 'purple',
                'name' => $supervisor->name,
                'position' => null,
                'attendance' => $userAttendances->get($supervisor->id),
            ]);
        }
        foreach ($activity->eventLocation?->coordinators ?? collect() as $coordinator) {
            $teamMembers->push([
                'role' => 'Koordinator',
                'role_color' => 'blue',
                'name' => $coordinator->name,
                'position' => null,
                'attendance' => $userAttendances->get($coordinator->id),
            ]);
        }
        foreach ($activity->eventLocation?->fieldMembers ?? collect() as $member) {
            $teamMembers->push([
                'role' => 'Anggota',
                'role_color' => 'zinc',
                'name' => $member->name,
                'position' => $member->position_label,
                'attendance' => $memberAttendances->get($member->id),
            ]);
        }

        $activeExistingDoc = $this->activeItemId ? $docsByItemId->get($this->activeItemId) : null;
        $hasDownloadableFiles = $activity->berita_acara_pdf_path !== null
            || $docsByItemId->contains(fn (ActivityItemDocumentation $doc) => $doc->media->isNotEmpty());

        return [
            'activityModel' => $activity,
            'items' => $items,
            'docsByItemId' => $docsByItemId,
            'summary' => $service->completenessSummary($activity),
            'canEdit' => $this->canEditActivity(),
            'canViewAuditLog' => $canViewAuditLog,
            'activeExistingDoc' => $activeExistingDoc,
            'hasDownloadableFiles' => $hasDownloadableFiles,
            'teamMembers' => $teamMembers,
            'showingLatestAttendances' => $showingLatestAttendances,
        ];
    }

    protected function canEditActivity(): bool
    {
        $user = Auth::user();

        return (bool) ($user?->can('activities.create')
            && $user->hasAccessToEventLocation($this->activity->event_location_id, AssignmentRole::Coordinator)
            && in_array($this->activity->status, [ActivityStatus::Draft, ActivityStatus::NeedsRevision], true));
    }
}; ?>

<div
    class="space-y-6"
    x-data="{ isUploading: false, uploadProgress: 0 }"
    x-on:livewire-upload-start="isUploading = true; uploadProgress = 0"
    x-on:livewire-upload-progress="uploadProgress = $event.detail.progress"
    x-on:livewire-upload-finish="isUploading = false; uploadProgress = 100"
    x-on:livewire-upload-cancel="isUploading = false; uploadProgress = 0"
    x-on:livewire-upload-error="isUploading = false; uploadProgress = 0"
>
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-3">
            <flux:button size="sm" variant="ghost" icon="arrow-left" :href="route('activities.index', ['location' => $activityModel->event_location_id])" wire:navigate>
                Kembali
            </flux:button>
            <flux:heading size="lg">Detail Kegiatan</flux:heading>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if (auth()->user()?->canAny(['monitoring.download', 'activities.download-zip']) && $hasDownloadableFiles)
                <flux:button
                    size="sm"
                    variant="filled"
                    icon="archive-box-arrow-down"
                    :href="route('monitoring.download.activity-zip', $activityModel)"
                >
                    Unduh ZIP Kegiatan
                </flux:button>
            @endif

            @if ($canEdit && auth()->user()?->can('activities.submit'))
                <flux:button
                    variant="primary"
                    icon="paper-airplane"
                    wire:click="submitForReview"
                    :disabled="! $summary['is_ready_to_submit']"
                >
                    Ajukan ke Pengawas
                </flux:button>
            @endif
        </div>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @error('submit')
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-200">
            {{ $message }}
        </div>
    @enderror

    @if ($activityModel->status === ActivityStatus::NeedsRevision && $activityModel->review_notes)
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-100">
            <div class="font-semibold">Catatan Revisi dari Pengawas ({{ $activityModel->reviewedBy?->name ?? 'Pengawas' }}):</div>
            <p class="mt-1">{{ $activityModel->review_notes }}</p>
        </div>
    @endif

    <!-- Informasi Kegiatan, Lokasi, Petugas & Kehadiran Tim Lapangan -->
    <div class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <flux:heading size="lg">{{ $activityModel->title }}</flux:heading>
                    <flux:badge size="sm" :color="$activityModel->status->badgeColor()">
                        {{ $activityModel->status->label() }}
                    </flux:badge>
                </div>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    Informasi lengkap kegiatan, lokasi, petugas aktif, dan kehadiran tim lapangan.
                </p>
            </div>
            @can('attendances.view')
                <flux:button size="xs" variant="ghost" icon="camera" :href="route('attendances.index')" wire:navigate>
                    Semua Absensi
                </flux:button>
            @endcan
        </div>

        <div class="grid gap-3 rounded-lg bg-zinc-50 p-3.5 text-xs dark:bg-zinc-800/50 sm:grid-cols-2">
            <div>
                <div class="text-zinc-500 dark:text-zinc-400">Event</div>
                <div class="mt-0.5 font-semibold text-zinc-900 dark:text-zinc-100">
                    {{ $activityModel->eventLocation?->event?->code }} &mdash; {{ $activityModel->eventLocation?->event?->name }}
                </div>
            </div>
            <div>
                <div class="text-zinc-500 dark:text-zinc-400">Tanggal Kegiatan</div>
                <div class="mt-0.5 font-semibold text-zinc-900 dark:text-zinc-100">
                    {{ $activityModel->activity_date?->format('d M Y') ?? '-' }}
                </div>
            </div>
            <div>
                <div class="text-zinc-500 dark:text-zinc-400">Lokasi</div>
                <div class="mt-0.5 font-semibold text-zinc-900 dark:text-zinc-100">
                    {{ $activityModel->eventLocation?->location_code }} &mdash; {{ $activityModel->eventLocation?->location_name }}
                </div>
            </div>
            <div>
                <div class="text-zinc-500 dark:text-zinc-400">Alamat</div>
                <div class="mt-0.5 font-medium text-zinc-800 dark:text-zinc-200">
                    {{ $activityModel->eventLocation?->address ?: '-' }}
                </div>
            </div>
            <div>
                <div class="text-zinc-500 dark:text-zinc-400">Pengawas</div>
                <div class="mt-0.5 font-semibold text-zinc-900 dark:text-zinc-100">
                    {{ $activityModel->eventLocation?->supervisors->pluck('name')->join(', ') ?: '-' }}
                </div>
            </div>
            <div>
                <div class="text-zinc-500 dark:text-zinc-400">Koordinator</div>
                <div class="mt-0.5 font-semibold text-zinc-900 dark:text-zinc-100">
                    {{ $activityModel->eventLocation?->coordinators->pluck('name')->join(', ') ?: '-' }}
                </div>
            </div>
            @if ($activityModel->description)
                <div class="sm:col-span-2 border-t border-zinc-200/70 pt-2 dark:border-zinc-700/70">
                    <div class="text-zinc-500 dark:text-zinc-400">Deskripsi Kegiatan</div>
                    <div class="mt-0.5 text-zinc-800 dark:text-zinc-200">{{ $activityModel->description }}</div>
                </div>
            @endif
        </div>

        <div>
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                <span class="font-semibold text-zinc-700 dark:text-zinc-300">
                    Kehadiran Tim Lapangan &amp; Anggota Aktif ({{ $teamMembers->count() }})
                </span>
                @if ($showingLatestAttendances)
                    <span class="text-[11px] text-amber-700 dark:text-amber-400">
                        Menampilkan catatan kehadiran terbaru di lokasi (belum ada entri pada tanggal {{ $activityModel->activity_date?->format('d M Y') ?? '-' }}).
                    </span>
                @endif
            </div>

            @if ($teamMembers->isEmpty())
                <div class="rounded-lg border border-dashed border-zinc-300 p-3 text-center text-xs text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                    Belum ada petugas atau anggota aktif terdaftar di titik lokasi ini.
                </div>
            @else
                <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                    <table class="min-w-full divide-y divide-zinc-200 text-xs dark:divide-zinc-700">
                        <thead class="bg-zinc-50 text-left font-semibold uppercase tracking-wide text-zinc-500 dark:bg-zinc-800/70 dark:text-zinc-400">
                            <tr>
                                <th class="px-3 py-2">Nama</th>
                                <th class="px-3 py-2">Peran / Tugas</th>
                                <th class="px-3 py-2">Status Kehadiran</th>
                                <th class="px-3 py-2">Bukti Absensi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 bg-white dark:divide-zinc-800 dark:bg-zinc-900">
                            @foreach ($teamMembers as $member)
                                @php
                                    $att = $member['attendance'];
                                    $photoUrl = $att ? asset('storage/'.ltrim($att->photo_path, '/')) : null;
                                @endphp
                                <tr>
                                    <td class="px-3 py-2.5 font-medium text-zinc-900 dark:text-zinc-100">
                                        {{ $member['name'] }}
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <flux:badge size="sm" :color="$member['role_color']">{{ $member['role'] }}</flux:badge>
                                            @if ($member['position'])
                                                <span class="text-zinc-600 dark:text-zinc-300">{{ $member['position'] }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        @if ($att)
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <flux:badge size="sm" :color="$att->status->badgeColor()">{{ $att->status->label() }}</flux:badge>
                                                <span class="text-[11px] text-zinc-500 dark:text-zinc-400">
                                                    {{ $att->attendance_date?->format('d M Y') }} &bull; {{ ($att->captured_at ?? $att->created_at)?->timezone('Asia/Jakarta')->format('H:i') }} WIB
                                                </span>
                                            </div>
                                        @else
                                            <flux:badge size="sm" color="zinc">Belum Absen</flux:badge>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5">
                                        @if ($att)
                                            <div class="flex flex-wrap items-center gap-2.5">
                                                <a href="{{ $photoUrl }}" target="_blank" rel="noopener noreferrer" class="shrink-0">
                                                    <img src="{{ $photoUrl }}" alt="Absensi {{ $member['name'] }}" class="h-8 w-8 rounded object-cover" />
                                                </a>
                                                @can('monitoring.download')
                                                    <a
                                                        href="{{ route('monitoring.download.attendance-photo', $att) }}"
                                                        class="font-medium text-emerald-700 underline dark:text-emerald-400"
                                                    >
                                                        Unduh Foto
                                                    </a>
                                                @endcan
                                            </div>
                                        @else
                                            <span class="text-zinc-400">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <!-- Berita Acara PDF -->
    <div class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <flux:heading size="lg">Berkas Berita Acara (PDF)</flux:heading>
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    Setiap kegiatan wajib melampirkan berkas Berita Acara berformat PDF (maks. 10 MB).
                </p>

                @if ($summary['has_pdf'])
                    <div class="mt-3 flex flex-wrap items-center gap-3 text-xs">
                        <flux:badge size="sm" color="green">PDF Tersimpan</flux:badge>
                        <span class="text-zinc-500">
                            Diunggah {{ $activityModel->berita_acara_uploaded_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
                        </span>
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
                @else
                    <div class="mt-2 text-xs text-amber-600 dark:text-amber-400">
                        Berita Acara PDF belum diunggah.
                    </div>
                @endif
            </div>

            @if ($canEdit)
                <form wire:submit="saveBeritaAcaraPdf" class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <div>
                        <input
                            type="file"
                            wire:model="beritaAcaraPdf"
                            accept="application/pdf,.pdf"
                            class="block w-full text-xs text-zinc-600 file:mr-3 file:rounded-lg file:border-0 file:bg-zinc-900 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-white hover:file:bg-zinc-700 dark:text-zinc-300 dark:file:bg-zinc-100 dark:file:text-zinc-900"
                        />
                        @error('beritaAcaraPdf')
                            <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>
                    <flux:button variant="filled" size="sm" type="submit" x-bind:disabled="isUploading">
                        {{ $summary['has_pdf'] ? 'Ganti PDF' : 'Unggah PDF' }}
                    </flux:button>
                </form>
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
        @endif
    </div>

    <!-- Daftar Item Wajib Dokumentasi -->
    <div class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <flux:heading size="lg">Dokumentasi Seluruh Item Titik Lokasi</flux:heading>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    Setiap item wajib memiliki minimal 3 foto dan minimal 1 video bukti.
                </p>
            </div>
            <flux:badge size="sm" :color="$summary['total_items'] > 0 && $summary['completed_items'] === $summary['total_items'] ? 'green' : 'amber'">
                {{ $summary['completed_items'] }} / {{ $summary['total_items'] }} Item Lengkap
            </flux:badge>
        </div>

        <div class="space-y-3">
            @forelse ($items as $item)
                @php
                    $doc = $docsByItemId->get($item->id);
                    $imgCount = $doc ? $doc->imageMedia->count() : 0;
                    $vidCount = $doc ? $doc->videoMedia->count() : 0;
                    $isComplete = $doc !== null && $imgCount >= 3 && $vidCount >= 1;
                @endphp
                <div wire:key="act-item-{{ $item->id }}" class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-xs font-semibold text-zinc-700 dark:text-zinc-300">{{ $item->item_code }}</span>
                                <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $item->item_name }}</span>
                                <flux:badge size="sm" color="zinc">
                                    Qty: {{ $item->quantity }}{{ $item->unit ? ' '.$item->unit : '' }}
                                </flux:badge>
                                <flux:badge size="sm" :color="$isComplete ? 'green' : 'amber'">
                                    {{ $isComplete ? 'Lengkap' : 'Belum Lengkap' }}
                                </flux:badge>
                            </div>

                            @if ($item->description)
                                <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">{{ $item->description }}</p>
                            @endif

                            @if ($doc)
                                <div class="mt-2 flex flex-wrap gap-3 text-xs text-zinc-600 dark:text-zinc-400">
                                    <span>Foto: <strong>{{ $imgCount }}/3</strong></span>
                                    <span>Video: <strong>{{ $vidCount }}/1</strong></span>
                                    @if ($doc->status_label)
                                        <span>Kondisi: <strong>{{ $doc->status_label }}</strong></span>
                                    @endif
                                </div>
                                @if ($doc->notes)
                                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $doc->notes }}</p>
                                @endif
                            @else
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Belum ada dokumentasi diunggah.</p>
                            @endif
                        </div>

                        @if ($canEdit)
                            <flux:button size="sm" variant="filled" icon="camera" wire:click="openItemModal({{ $item->id }})">
                                {{ $doc ? 'Perbarui Bukti' : 'Dokumentasikan' }}
                            </flux:button>
                        @endif
                    </div>

                    @if ($doc && ($doc->imageMedia->isNotEmpty() || $doc->videoMedia->isNotEmpty()))
                        <div class="mt-3 grid gap-3 border-t border-zinc-100 pt-3 dark:border-zinc-800 sm:grid-cols-2">
                            <div class="flex flex-wrap gap-2">
                                @foreach ($doc->imageMedia as $img)
                                    <a href="{{ asset('storage/'.ltrim($img->file_path, '/')) }}" target="_blank" rel="noopener noreferrer">
                                        <img
                                            src="{{ asset('storage/'.ltrim($img->file_path, '/')) }}"
                                            alt="Foto {{ $item->item_name }}"
                                            class="h-16 w-16 rounded border border-zinc-200 object-cover dark:border-zinc-700"
                                        />
                                    </a>
                                @endforeach
                            </div>
                            <div class="space-y-2">
                                @foreach ($doc->videoMedia as $vid)
                                    <video controls preload="metadata" class="h-28 w-full rounded border border-zinc-200 bg-black dark:border-zinc-700">
                                        <source src="{{ asset('storage/'.ltrim($vid->file_path, '/')) }}" type="{{ $vid->mime_type }}" />
                                    </video>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            @empty
                <div class="rounded-lg border border-dashed border-zinc-300 p-6 text-center text-sm text-zinc-500 dark:border-zinc-700">
                    Administrator belum menetapkan item untuk titik lokasi ini.
                </div>
            @endforelse
        </div>
    </div>

    @if ($canViewAuditLog)
        <x-activity-audit-timeline :logs="$activityModel->auditLogs" />
    @endif

    @if ($canEdit)
        <!-- Modal Dokumentasi Per Item -->
        <flux:modal wire:model="showItemModal" class="max-w-2xl">
        <form wire:submit="saveItemDocumentation" class="space-y-5">
            <div>
                <flux:heading size="lg">Dokumentasi Item</flux:heading>
                <flux:subheading>{{ $activeItemTitle }}</flux:subheading>
            </div>

            @if ($activeExistingDoc && $activeExistingDoc->media->isNotEmpty())
                <div class="space-y-3 rounded-xl border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-800/40">
                    <div class="text-xs font-semibold text-zinc-700 dark:text-zinc-300">Media Tersimpan Saat Ini (klik untuk tandai hapus):</div>
                    <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                        @foreach ($activeExistingDoc->media as $media)
                            @php
                                $markedForRemoval = in_array($media->id, $removeMediaIds, true);
                                $mediaUrl = asset('storage/'.ltrim($media->file_path, '/'));
                                $isImage = $media->media_type === \App\Enums\DocumentationMediaType::Image;
                            @endphp

                            @if ($isImage)
                                <button
                                    type="button"
                                    wire:key="existing-media-{{ $media->id }}"
                                    wire:click="toggleRemoveExistingMedia({{ $media->id }})"
                                    class="group relative flex flex-col overflow-hidden rounded-lg border text-left transition {{ $markedForRemoval ? 'border-rose-500 bg-rose-50 dark:bg-rose-950/50' : 'border-zinc-300 bg-white hover:border-zinc-400 dark:border-zinc-600 dark:bg-zinc-900' }}"
                                >
                                    <div class="relative aspect-video w-full overflow-hidden bg-zinc-100 dark:bg-zinc-800">
                                        <img
                                            src="{{ $mediaUrl }}"
                                            alt="Foto #{{ $media->id }}"
                                            class="h-full w-full object-cover transition {{ $markedForRemoval ? 'opacity-40 grayscale' : 'group-hover:scale-105' }}"
                                        />
                                        @if ($markedForRemoval)
                                            <span class="absolute inset-0 flex items-center justify-center bg-rose-950/40 text-[11px] font-semibold text-white">
                                                Akan Dihapus
                                            </span>
                                        @endif
                                    </div>
                                    <div class="flex items-center justify-between gap-1 px-2 py-1.5 text-[11px] {{ $markedForRemoval ? 'text-rose-700 line-through dark:text-rose-300' : 'text-zinc-700 dark:text-zinc-200' }}">
                                        <span class="truncate font-medium">{{ $media->media_type->label() }} #{{ $media->id }}</span>
                                        <span class="shrink-0 text-[10px] {{ $markedForRemoval ? 'text-rose-600 dark:text-rose-300' : 'text-zinc-400' }}">
                                            {{ $markedForRemoval ? 'Batal' : 'Hapus' }}
                                        </span>
                                    </div>
                                </button>
                            @else
                                <div
                                    wire:key="existing-media-{{ $media->id }}"
                                    class="flex flex-col overflow-hidden rounded-lg border transition {{ $markedForRemoval ? 'border-rose-500 bg-rose-50 dark:bg-rose-950/50' : 'border-zinc-300 bg-white dark:border-zinc-600 dark:bg-zinc-900' }}"
                                >
                                    <div class="relative aspect-video w-full bg-black">
                                        <video
                                            controls
                                            preload="metadata"
                                            class="h-full w-full {{ $markedForRemoval ? 'opacity-45' : '' }}"
                                        >
                                            <source src="{{ $mediaUrl }}" type="{{ $media->mime_type }}" />
                                        </video>
                                    </div>
                                    <button
                                        type="button"
                                        wire:click="toggleRemoveExistingMedia({{ $media->id }})"
                                        class="flex w-full items-center justify-between gap-1 px-2 py-1.5 text-left text-[11px] transition {{ $markedForRemoval ? 'text-rose-700 line-through dark:text-rose-300' : 'text-zinc-700 hover:bg-zinc-50 dark:text-zinc-200 dark:hover:bg-zinc-800' }}"
                                    >
                                        <span class="truncate font-medium">{{ $media->media_type->label() }} #{{ $media->id }}</span>
                                        <span class="shrink-0 text-[10px] font-semibold {{ $markedForRemoval ? 'text-rose-600 dark:text-rose-300' : 'text-rose-600 dark:text-rose-400' }}">
                                            {{ $markedForRemoval ? 'Batal Hapus' : 'Tandai Hapus' }}
                                        </span>
                                    </button>
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif

            @php
                $existingPhotoCount = $activeExistingDoc
                    ? $activeExistingDoc->media->where('media_type', \App\Enums\DocumentationMediaType::Image)->whereNotIn('id', $removeMediaIds)->count()
                    : 0;
                $existingVideoCount = $activeExistingDoc
                    ? $activeExistingDoc->media->where('media_type', \App\Enums\DocumentationMediaType::Video)->whereNotIn('id', $removeMediaIds)->count()
                    : 0;
                $totalPhotos = $existingPhotoCount + count($photos);
                $totalVideos = $existingVideoCount + count($videos);
            @endphp

            <div class="flex flex-wrap gap-2">
                <flux:badge size="sm" :color="$totalPhotos >= 3 ? 'green' : 'amber'">
                    Foto: {{ $totalPhotos }} / 3 minimal
                </flux:badge>
                <flux:badge size="sm" :color="$totalVideos >= 1 ? 'green' : 'amber'">
                    Video: {{ $totalVideos }} / 1 minimal
                </flux:badge>
            </div>

            <div
                x-data="{
                    isDragging: false,
                    queueUploading: false,
                    queueIndex: 0,
                    queueTotal: 0,
                    currentFileProgress: 0,
                    handleFiles(fileList) {
                        const files = Array.from(fileList || []);
                        if (!files.length || this.queueUploading) return;
                        this.queueUploading = true;
                        this.queueTotal = files.length;
                        this.queueIndex = 0;

                        const uploadNext = (idx) => {
                            if (idx >= files.length) {
                                this.queueUploading = false;
                                this.currentFileProgress = 0;
                                return;
                            }
                            this.queueIndex = idx + 1;
                            this.currentFileProgress = 0;
                            $wire.upload(
                                'uploadFile',
                                files[idx],
                                () => uploadNext(idx + 1),
                                () => uploadNext(idx + 1),
                                (event) => {
                                    this.currentFileProgress = event.detail.progress;
                                }
                            );
                        };
                        uploadNext(0);
                    }
                }"
                class="space-y-3"
            >
                <label
                    @dragover.prevent="isDragging = true"
                    @dragleave.prevent="isDragging = false"
                    @drop.prevent="isDragging = false; handleFiles($event.dataTransfer.files)"
                    :class="isDragging ? 'border-zinc-900 bg-zinc-100 dark:border-zinc-200 dark:bg-zinc-800' : 'border-zinc-300 bg-zinc-50 hover:bg-zinc-100/70 dark:border-zinc-700 dark:bg-zinc-800/40 dark:hover:bg-zinc-800/70'"
                    class="flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-xl border-2 border-dashed p-5 text-center transition"
                >
                    <input
                        type="file"
                        multiple
                        accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime,video/webm"
                        class="hidden"
                        @change="handleFiles($event.target.files); $event.target.value = ''"
                    />
                    <div class="text-xs font-semibold text-zinc-800 dark:text-zinc-200">
                        Seret &amp; lepas Foto + Video di sini, atau klik untuk memilih file
                    </div>
                    <div class="text-[11px] text-zinc-500 dark:text-zinc-400">
                        Foto: JPG/PNG/WEBP (maks. 5 MB/foto, min. 3) &bull; Video: MP4/MOV/WEBM (maks. 30 MB/video, min. 1)
                    </div>
                </label>

                <div x-show="queueUploading" x-cloak class="space-y-1">
                    <div class="h-1.5 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                        <div class="h-full bg-emerald-600 transition-all" :style="`width: ${currentFileProgress}%`"></div>
                    </div>
                    <div class="text-[11px] text-zinc-500">
                        Mengunggah file <span x-text="queueIndex"></span> dari <span x-text="queueTotal"></span> (<span x-text="currentFileProgress"></span>%)...
                    </div>
                </div>

                @error('uploadFile') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                @error('photos') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                @error('photos.*') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                @error('videos') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                @error('videos.*') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror

                @if ($photos !== [] || $videos !== [])
                    <div class="grid gap-3 rounded-xl border border-zinc-200 p-3 dark:border-zinc-700 sm:grid-cols-2">
                        <div>
                            <div class="mb-2 text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                                Foto Baru ({{ count($photos) }})
                            </div>
                            @if ($photos !== [])
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($photos as $idx => $photoFile)
                                        <div class="relative">
                                            <img src="{{ $photoFile->temporaryUrl() }}" class="h-14 w-14 rounded object-cover" />
                                            <button
                                                type="button"
                                                wire:click="removePendingPhoto({{ $idx }})"
                                                class="absolute -right-1 -top-1 flex size-4 items-center justify-center rounded-full bg-rose-600 text-[10px] text-white"
                                            >
                                                &times;
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <p class="text-[11px] text-zinc-400">Belum ada foto baru ditambahkan.</p>
                            @endif
                        </div>

                        <div>
                            <div class="mb-2 text-xs font-semibold text-zinc-700 dark:text-zinc-300">
                                Video Baru ({{ count($videos) }})
                            </div>
                            @if ($videos !== [])
                                <div class="space-y-1">
                                    @foreach ($videos as $idx => $videoFile)
                                        <div class="flex items-center justify-between rounded bg-zinc-100 px-2 py-1 text-xs dark:bg-zinc-800">
                                            <span class="truncate">{{ $videoFile->getClientOriginalName() }}</span>
                                            <button type="button" wire:click="removePendingVideo({{ $idx }})" class="ml-2 text-rose-600">Hapus</button>
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <p class="text-[11px] text-zinc-400">Belum ada video baru ditambahkan.</p>
                            @endif
                        </div>
                    </div>
                @endif
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="status_label" label="Label Kondisi Item (Opsional)" placeholder="Lengkap / Terpasang" />
                <flux:input wire:model="notes" label="Catatan Item (Opsional)" placeholder="Keterangan tambahan kondisi item" />
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <flux:modal.close>
                    <flux:button variant="filled">Batal</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit" x-bind:disabled="isUploading">
                    Simpan Dokumentasi Item
                </flux:button>
            </div>
        </form>
    </flux:modal>
    @endif
</div>
