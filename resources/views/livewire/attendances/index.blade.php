<?php

use App\Enums\AssignmentRole;
use App\Enums\AttendanceStatus;
use App\Enums\AttendanceSubjectType;
use App\Models\Attendance;
use App\Models\FieldMember;
use App\Services\AttendanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component {
    use WithFileUploads, WithPagination;

    public string $event_location_id = '';

    public string $attendance_date = '';

    public string $subjectSelection = 'self';

    public string $status = 'present';

    public string $notes = '';

    public mixed $photo = null;

    public string $capturedLatitude = '';

    public string $capturedLongitude = '';

    public string $locationAccuracyM = '';

    public string $capturedAt = '';

    public string $filterLocationId = '';

    public string $filterDate = '';

    public string $filterSubjectType = '';

    public string $search = '';

    public ?string $lightboxPhotoUrl = null;

    public string $lightboxCaption = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('attendances.view'), 403);

        $this->attendance_date = now('Asia/Jakarta')->toDateString();

        $locations = Auth::user()
            ->accessibleEventLocations()
            ->orderBy('location_code')
            ->get();

        if ($locations->count() === 1) {
            $firstId = (string) $locations->first()->id;
            $this->event_location_id = $firstId;
            $this->filterLocationId = $firstId;
        }
    }

    public function updatedEventLocationId(): void
    {
        $this->subjectSelection = 'self';
        $this->resetValidation('subjectSelection');
    }

    public function updatedPhoto(): void
    {
        if ($this->photo === null) {
            return;
        }

        $this->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'photo.image' => 'Bukti absensi harus berupa gambar yang valid.',
            'photo.mimes' => 'Format foto harus JPG, JPEG, PNG, atau WEBP.',
            'photo.max' => 'Ukuran foto maksimal 5 MB.',
        ]);
    }

    public function updatedFilterLocationId(): void
    {
        $this->resetPage();
    }

    public function updatedFilterDate(): void
    {
        $this->resetPage();
    }

    public function updatedFilterSubjectType(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function submit(AttendanceService $service): void
    {
        $user = Auth::user();
        abort_unless($user?->can('attendances.create'), 403);

        $accessibleIds = $this->formAccessibleLocations()->pluck('id')->all();

        $validated = $this->validate([
            'event_location_id' => ['required', 'integer', Rule::in($accessibleIds)],
            'attendance_date' => ['required', 'date'],
            'subjectSelection' => ['required', 'string'],
            'status' => ['required', Rule::in(array_column(AttendanceStatus::cases(), 'value'))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'capturedLatitude' => ['required', 'numeric', 'between:-90,90'],
            'capturedLongitude' => ['required', 'numeric', 'between:-180,180'],
            'locationAccuracyM' => ['nullable', 'numeric', 'min:0'],
            'capturedAt' => ['nullable', 'date'],
        ], [
            'event_location_id.in' => 'Titik lokasi tidak termasuk penugasan Anda.',
            'photo.required' => 'Foto bukti absensi wajib dilampirkan.',
            'capturedLatitude.required' => 'Koordinat GPS wajib dikunci sebelum menyimpan absensi.',
            'capturedLongitude.required' => 'Koordinat GPS wajib dikunci sebelum menyimpan absensi.',
        ]);

        $subjectType = AttendanceSubjectType::User;
        $fieldMemberId = null;

        if ($validated['subjectSelection'] !== 'self') {
            $subjectType = AttendanceSubjectType::FieldMember;
            $fieldMemberId = (int) str_replace('member:', '', $validated['subjectSelection']);
        }

        $service->record($user, [
            'event_location_id' => (int) $validated['event_location_id'],
            'attendance_date' => $validated['attendance_date'],
            'subject_type' => $subjectType,
            'field_member_id' => $fieldMemberId,
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? null,
            'photo' => $this->photo,
            'latitude' => $validated['capturedLatitude'],
            'longitude' => $validated['capturedLongitude'],
            'accuracy_m' => $validated['locationAccuracyM'] ?? null,
            'captured_at' => $validated['capturedAt'] ?: now()->toIso8601String(),
        ]);

        $this->photo = null;
        $this->notes = '';
        $this->subjectSelection = 'self';
        $this->resetValidation();

        session()->flash('status', 'Absensi harian beserta bukti foto dan GPS berhasil disimpan.');
        $this->dispatch('gps-refresh-requested');
    }

    public function openLightbox(string $url, string $caption): void
    {
        $this->lightboxPhotoUrl = $url;
        $this->lightboxCaption = $caption;
    }

    public function closeLightbox(): void
    {
        $this->lightboxPhotoUrl = null;
        $this->lightboxCaption = '';
    }

    public function with(): array
    {
        $user = Auth::user();
        $accessibleLocations = $user->accessibleEventLocations()
            ->with('event')
            ->orderBy('location_code')
            ->get();

        $accessibleIds = $accessibleLocations->pluck('id');
        $selectedFilterLocation = $this->filterLocationId !== '' && $accessibleIds->contains((int) $this->filterLocationId)
            ? (int) $this->filterLocationId
            : null;

        $scopedIds = $selectedFilterLocation ? collect([$selectedFilterLocation]) : $accessibleIds;
        $searchTerm = mb_strtolower(trim($this->search));

        $attendances = Attendance::query()
            ->with(['eventLocation', 'user.roles', 'fieldMember', 'recordedBy'])
            ->whereIn('event_location_id', $scopedIds)
            ->when($this->filterDate !== '', fn (Builder $q) => $q->whereDate('attendance_date', $this->filterDate))
            ->when($this->filterSubjectType !== '', fn (Builder $q) => $q->where('subject_type', $this->filterSubjectType))
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $like = "%{$searchTerm}%";
                $query->where(function (Builder $subQuery) use ($like): void {
                    $subQuery->whereHas('user', fn (Builder $u) => $u->whereRaw('LOWER(name) LIKE ?', [$like]))
                        ->orWhereHas('fieldMember', fn (Builder $m) => $m->whereRaw('LOWER(name) LIKE ?', [$like]));
                });
            })
            ->orderByDesc('attendance_date')
            ->orderByDesc('captured_at')
            ->paginate(15);

        $isCoordinator = $user->hasRole('koordinator');
        $formLocations = $this->formAccessibleLocations();
        $fieldMembers = ($isCoordinator && $this->event_location_id !== '' && $formLocations->contains('id', (int) $this->event_location_id))
            ? FieldMember::query()
                ->where('event_location_id', (int) $this->event_location_id)
                ->active()
                ->orderBy('name')
                ->get()
            : collect();

        return [
            'accessibleLocations' => $accessibleLocations,
            'formLocations' => $formLocations,
            'fieldMembers' => $fieldMembers,
            'isCoordinator' => $isCoordinator,
            'attendances' => $attendances,
            'statuses' => AttendanceStatus::cases(),
        ];
    }

    protected function formAccessibleLocations()
    {
        $user = Auth::user();

        if ($user->hasRole('koordinator')) {
            return $user->accessibleEventLocations(AssignmentRole::Coordinator)->orderBy('location_code')->get();
        }

        if ($user->hasRole('pengawas')) {
            return $user->accessibleEventLocations(AssignmentRole::Supervisor)->orderBy('location_code')->get();
        }

        return collect();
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
    <div>
        <flux:heading size="xl">Absensi Harian</flux:heading>
        <flux:subheading>
            Pencatatan kehadiran harian per orang wajib melampirkan 1 foto bukti dan koordinat GPS perangkat.
        </flux:subheading>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-200">
            {{ session('status') }}
        </div>
    @endif

    @can('attendances.create')
        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:heading size="lg">Catat Absensi Harian</flux:heading>
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                {{ $isCoordinator ? 'Koordinator dapat mencatat absensi diri sendiri dan anggota lapangan di titik lokasi tugas.' : 'Pengawas mencatat absensi harian mandiri pada titik lokasi tugas.' }}
            </p>

            @if ($formLocations->isEmpty())
                <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-200">
                    Anda belum ditugaskan pada titik lokasi event mana pun. Hubungi Administrator.
                </div>
            @else
                <form wire:submit="submit" class="mt-4 space-y-4">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <flux:select wire:model.live="event_location_id" label="Titik Lokasi" required>
                            <option value="">Pilih Titik Lokasi...</option>
                            @foreach ($formLocations as $location)
                                <option value="{{ $location->id }}">{{ $location->location_code }} — {{ $location->location_name }}</option>
                            @endforeach
                        </flux:select>

                        <flux:input wire:model="attendance_date" label="Tanggal Absensi" type="date" required />

                        <flux:select wire:model="subjectSelection" label="Subjek Absensi" required>
                            <option value="self">Diri Sendiri ({{ auth()->user()->name }})</option>
                            @if ($isCoordinator)
                                @foreach ($fieldMembers as $member)
                                    <option value="member:{{ $member->id }}">
                                        Anggota: {{ $member->name }}{{ $member->position_label ? " ({$member->position_label})" : '' }}
                                    </option>
                                @endforeach
                            @endif
                        </flux:select>

                        <flux:select wire:model="status" label="Status Kehadiran" required>
                            @foreach ($statuses as $attendanceStatus)
                                <option value="{{ $attendanceStatus->value }}">{{ $attendanceStatus->label() }}</option>
                            @endforeach
                        </flux:select>
                    </div>

                    <div class="grid gap-4 lg:grid-cols-2">
                        <div class="space-y-3 rounded-xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/40">
                            <div>
                                <label class="block text-sm font-medium text-zinc-900 dark:text-zinc-100">
                                    Foto Bukti Absensi (Wajib 1 Foto, Maks. 5 MB)
                                </label>
                                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                    Ambil langsung dari kamera atau unggah berkas JPG, JPEG, PNG, WEBP.
                                </p>
                            </div>

                            <input
                                type="file"
                                wire:model="photo"
                                accept="image/jpeg,image/png,image/webp"
                                capture="environment"
                                class="block w-full text-xs text-zinc-600 file:mr-3 file:rounded-lg file:border-0 file:bg-zinc-900 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-white hover:file:bg-zinc-700 dark:text-zinc-300 dark:file:bg-zinc-100 dark:file:text-zinc-900"
                            />

                            <div x-show="isUploading" x-cloak class="space-y-1">
                                <div class="h-1.5 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                                    <div class="h-full bg-emerald-600 transition-all" :style="`width: ${uploadProgress}%`"></div>
                                </div>
                                <div class="text-[11px] text-zinc-500">Mengunggah foto... <span x-text="uploadProgress"></span>%</div>
                            </div>

                            @error('photo')
                                <p class="text-xs text-rose-600">{{ $message }}</p>
                            @enderror

                            @if ($photo && ! $errors->has('photo'))
                                <div class="overflow-hidden rounded-lg border border-zinc-200 bg-white p-2 dark:border-zinc-700 dark:bg-zinc-900">
                                    <img src="{{ $photo->temporaryUrl() }}" alt="Pratinjau foto absensi" class="h-40 w-full rounded object-cover" />
                                </div>
                            @endif
                        </div>

                        <div class="space-y-3">
                            <x-gps-capture-box title="Koordinat GPS Absensi" />
                            <flux:input wire:model="notes" label="Catatan (Opsional)" placeholder="Keterangan tambahan kehadiran" />
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <flux:button variant="primary" type="submit" x-bind:disabled="isUploading">
                            Simpan Absensi
                        </flux:button>
                    </div>
                </form>
            @endif
        </div>
    @endcan

    <div class="space-y-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <flux:heading size="lg">Daftar Absensi Harian</flux:heading>
            <div class="text-xs text-zinc-500 dark:text-zinc-400">
                Total tercatat: {{ $attendances->total() }} entri
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <flux:input
                wire:model.live.debounce.300ms="search"
                icon="magnifying-glass"
                placeholder="Cari nama petugas / anggota..."
            />

            <flux:select wire:model.live="filterLocationId">
                <option value="">Semua Titik Lokasi Terakses</option>
                @foreach ($accessibleLocations as $location)
                    <option value="{{ $location->id }}">{{ $location->location_code }} — {{ $location->location_name }}</option>
                @endforeach
            </flux:select>

            <flux:input wire:model.live="filterDate" type="date" />

            <flux:select wire:model.live="filterSubjectType">
                <option value="">Semua Subjek</option>
                <option value="user">Petugas Akun (Pengawas/Koordinator)</option>
                <option value="field_member">Anggota Lapangan</option>
            </flux:select>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 text-left text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                    <tr>
                        <th class="px-3 py-2.5">Tanggal</th>
                        <th class="px-3 py-2.5">Titik Lokasi</th>
                        <th class="px-3 py-2.5">Nama &amp; Peran</th>
                        <th class="px-3 py-2.5">Status</th>
                        <th class="px-3 py-2.5">Foto</th>
                        <th class="px-3 py-2.5">GPS</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse ($attendances as $attendance)
                        @php
                            $subjectName = $attendance->subject_type === \App\Enums\AttendanceSubjectType::User
                                ? ($attendance->user?->name ?? '-')
                                : ($attendance->fieldMember?->name ?? '-');
                            $subjectRole = $attendance->subject_type === \App\Enums\AttendanceSubjectType::User
                                ? ($attendance->user?->roles->first()?->name ?? 'Petugas')
                                : ($attendance->fieldMember?->position_label ?: 'Anggota Lapangan');
                            $photoUrl = asset('storage/'.ltrim($attendance->photo_path, '/'));
                        @endphp
                        <tr wire:key="att-{{ $attendance->id }}" class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                            <td class="px-3 py-2.5 text-xs">
                                <div class="font-medium text-zinc-900 dark:text-zinc-100">{{ $attendance->attendance_date?->format('d M Y') }}</div>
                                <div class="text-zinc-500">{{ $attendance->captured_at?->timezone('Asia/Jakarta')->format('H:i') }} WIB</div>
                            </td>
                            <td class="px-3 py-2.5 text-xs">
                                <div class="font-mono font-semibold">{{ $attendance->eventLocation?->location_code }}</div>
                                <div class="text-zinc-500">{{ $attendance->eventLocation?->location_name }}</div>
                            </td>
                            <td class="px-3 py-2.5">
                                <div class="font-medium text-zinc-900 dark:text-zinc-100">{{ $subjectName }}</div>
                                <div class="text-xs text-zinc-500">{{ $subjectRole }} &bull; dicatat oleh {{ $attendance->recordedBy?->name }}</div>
                                @if ($attendance->notes)
                                    <div class="mt-0.5 text-xs text-zinc-600 dark:text-zinc-400">{{ $attendance->notes }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-2.5">
                                <flux:badge size="sm" :color="$attendance->status->badgeColor()">
                                    {{ $attendance->status->label() }}
                                </flux:badge>
                            </td>
                            <td class="px-3 py-2.5">
                                <button
                                    type="button"
                                    wire:click="openLightbox('{{ $photoUrl }}', '{{ addslashes($subjectName) }} ({{ $attendance->attendance_date?->format('d M Y') }})')"
                                    class="overflow-hidden rounded border border-zinc-200 dark:border-zinc-700"
                                >
                                    <img src="{{ $photoUrl }}" alt="Foto absensi {{ $subjectName }}" class="h-12 w-12 object-cover" />
                                </button>
                            </td>
                            <td class="px-3 py-2.5 font-mono text-[11px] text-zinc-600 dark:text-zinc-300">
                                <div>{{ $attendance->latitude }}, {{ $attendance->longitude }}</div>
                                <div class="mt-0.5 flex gap-2">
                                    <a
                                        href="https://www.google.com/maps?q={{ $attendance->latitude }},{{ $attendance->longitude }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="text-blue-600 underline dark:text-blue-400"
                                    >
                                        Maps
                                    </a>
                                    <a
                                        href="https://www.openstreetmap.org/?mlat={{ $attendance->latitude }}&mlon={{ $attendance->longitude }}#map=17/{{ $attendance->latitude }}/{{ $attendance->longitude }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="text-zinc-600 underline dark:text-zinc-400"
                                    >
                                        OSM
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-zinc-500 dark:text-zinc-400">
                                Belum ada catatan absensi harian yang sesuai filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div>
            {{ $attendances->links() }}
        </div>
    </div>

    @if ($lightboxPhotoUrl)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4" wire:click="closeLightbox">
            <div class="max-w-2xl space-y-3 rounded-xl bg-white p-4 dark:bg-zinc-900" wire:click.stop>
                <div class="flex items-center justify-between gap-4">
                    <div class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $lightboxCaption }}</div>
                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="closeLightbox" />
                </div>
                <img src="{{ $lightboxPhotoUrl }}" alt="{{ $lightboxCaption }}" class="max-h-[75vh] w-full rounded-lg object-contain" />
            </div>
        </div>
    @endif
</div>
