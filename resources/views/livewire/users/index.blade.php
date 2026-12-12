<?php

use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    public string $search = '';

    public string $roleFilter = '';

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $role = 'operator';

    public bool $is_active = true;

    /** @var array<int, int|string> */
    public array $selectedLocations = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRoleFilter(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->authorizeManage();
        $this->resetForm();
        $this->showModal = true;
    }

    public function openEdit(int $userId): void
    {
        $this->authorizeManage();

        $user = User::with(['roles', 'locations'])->findOrFail($userId);
        $this->resetValidation();

        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->password = '';
        $this->role = $user->roles->first()?->name ?? 'operator';
        $this->is_active = $user->is_active;
        $this->selectedLocations = $user->locations->pluck('id')->map(fn (int $id) => (string) $id)->all();
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->authorizeManage();

        $this->name = trim($this->name);
        $this->email = mb_strtolower(trim($this->email));

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->editingId)],
            'password' => $this->editingId ? ['nullable', 'string', 'min:8'] : ['required', 'string', 'min:8'],
            'role' => ['required', 'string', Rule::exists('roles', 'name')],
            'is_active' => ['boolean'],
            'selectedLocations' => ['array'],
            'selectedLocations.*' => ['integer', Rule::exists('locations', 'id')],
        ], [], [
            'name' => 'Nama',
            'email' => 'Email',
            'password' => 'Password',
            'role' => 'Peran',
            'selectedLocations' => 'Lokasi Penugasan',
        ]);

        if ($this->editingId === Auth::id() && ! (bool) $validated['is_active']) {
            $this->addError('is_active', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');

            return;
        }

        $locationIds = array_values(array_unique(array_map('intval', $validated['selectedLocations'] ?? [])));

        DB::transaction(function () use ($validated, $locationIds): void {
            if ($this->editingId) {
                $user = User::findOrFail($this->editingId);
                $updateData = [
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'is_active' => (bool) $validated['is_active'],
                ];

                if (! empty($validated['password'])) {
                    $updateData['password'] = Hash::make($validated['password']);
                }

                $user->update($updateData);
            } else {
                $user = User::create([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'password' => Hash::make($validated['password']),
                    'is_active' => (bool) $validated['is_active'],
                    'email_verified_at' => now(),
                ]);
            }

            $user->syncRoles([$validated['role']]);
            $user->locations()->sync($locationIds);
        });

        session()->flash(
            'status',
            $this->editingId ? 'Data pengguna & penugasan lokasi diperbarui.' : 'Pengguna baru berhasil ditambahkan.',
        );

        $this->showModal = false;
        $this->resetForm();
    }

    public function toggleActive(int $userId): void
    {
        $this->authorizeManage();

        if ($userId === Auth::id()) {
            session()->flash('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');

            return;
        }

        $user = User::findOrFail($userId);
        $user->update([
            'is_active' => ! $user->is_active,
        ]);

        session()->flash(
            'status',
            $user->is_active
                ? "Akun {$user->name} diaktifkan."
                : "Akun {$user->name} dinonaktifkan.",
        );
    }

    public function with(): array
    {
        $searchTerm = mb_strtolower(trim($this->search));

        $users = User::query()
            ->with(['roles', 'locations'])
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $like = "%{$searchTerm}%";
                $query->where(function (Builder $subQuery) use ($like): void {
                    $subQuery->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
                });
            })
            ->when($this->roleFilter !== '', function (Builder $query): void {
                $query->role($this->roleFilter);
            })
            ->orderBy('name')
            ->paginate(10);

        return [
            'users' => $users,
            'roles' => Role::orderBy('name')->get(),
            'locations' => Location::orderBy('name')->get(),
        ];
    }

    protected function authorizeManage(): void
    {
        abort_unless(Auth::user()?->can('users.manage'), 403);
    }

    protected function resetForm(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->name = '';
        $this->email = '';
        $this->password = '';
        $this->role = 'operator';
        $this->is_active = true;
        $this->selectedLocations = [];
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Pengguna & Penugasan Lokasi</flux:heading>
            <flux:subheading>
                Kelola akun pengguna, peran RBAC, status aktif, dan pembatasan akses lokasi.
            </flux:subheading>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="openCreate">
            Tambah Pengguna
        </flux:button>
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

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="flex-1">
            <flux:input
                wire:model.live.debounce.300ms="search"
                icon="magnifying-glass"
                placeholder="Cari nama atau email pengguna..."
            />
        </div>

        <div class="w-full sm:w-56">
            <flux:select wire:model.live="roleFilter">
                <option value="">Semua Peran</option>
                @foreach ($roles as $availableRole)
                    <option value="{{ $availableRole->name }}">{{ $availableRole->name }}</option>
                @endforeach
            </flux:select>
        </div>
    </div>

    <div class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 text-left text-xs font-semibold uppercase tracking-wider text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                    <tr>
                        <th class="px-4 py-3">Pengguna</th>
                        <th class="px-4 py-3">Peran</th>
                        <th class="px-4 py-3">Lokasi Penugasan</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse ($users as $managedUser)
                        @php
                            $roleName = $managedUser->roles->first()?->name ?? '-';
                        @endphp
                        <tr wire:key="user-{{ $managedUser->id }}" class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                            <td class="px-4 py-3">
                                <div class="font-medium text-zinc-900 dark:text-zinc-100">{{ $managedUser->name }}</div>
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $managedUser->email }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <flux:badge size="sm" :color="$roleName === 'super-admin' ? 'blue' : ($roleName === 'location-admin' ? 'amber' : 'zinc')">
                                    {{ $roleName }}
                                </flux:badge>
                            </td>
                            <td class="px-4 py-3">
                                @if ($roleName === 'super-admin')
                                    <span class="text-xs text-zinc-500 dark:text-zinc-400">Akses semua lokasi</span>
                                @elseif ($managedUser->locations->isEmpty())
                                    <span class="text-xs text-amber-600 dark:text-amber-400">Belum ada lokasi</span>
                                @else
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($managedUser->locations as $assignedLocation)
                                            <flux:badge size="sm" color="zinc">
                                                {{ $assignedLocation->code }}
                                            </flux:badge>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <flux:badge size="sm" :color="$managedUser->is_active ? 'green' : 'zinc'">
                                    {{ $managedUser->is_active ? 'Aktif' : 'Nonaktif' }}
                                </flux:badge>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex items-center gap-2">
                                    <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openEdit({{ $managedUser->id }})">
                                        Edit
                                    </flux:button>
                                    @if ($managedUser->id !== auth()->id())
                                        <flux:button size="sm" variant="ghost" wire:click="toggleActive({{ $managedUser->id }})">
                                            {{ $managedUser->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </flux:button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-zinc-500 dark:text-zinc-400">
                                Belum ada pengguna yang sesuai filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div>
        {{ $users->links() }}
    </div>

    <flux:modal wire:model="showModal" class="max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <div>
                <flux:heading size="lg">
                    {{ $editingId ? 'Edit Pengguna & Lokasi' : 'Tambah Pengguna Baru' }}
                </flux:heading>
                <flux:subheading>
                    Tetapkan peran dan lokasi yang diizinkan untuk diakses pengguna ini.
                </flux:subheading>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="name" label="Nama Lengkap" required />
                <flux:input wire:model="email" label="Email" type="email" required />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input
                    wire:model="password"
                    label="{{ $editingId ? 'Password Baru (Opsional)' : 'Password' }}"
                    type="password"
                    :required="! $editingId"
                />

                <flux:select wire:model="role" label="Peran (Role)">
                    @foreach ($roles as $availableRole)
                        <option value="{{ $availableRole->name }}">{{ $availableRole->name }}</option>
                    @endforeach
                </flux:select>
            </div>

            <div class="space-y-2">
                <div class="text-sm font-medium text-zinc-800 dark:text-zinc-200">
                    Lokasi Penugasan
                </div>
                <p class="text-xs text-zinc-500 dark:text-zinc-400">
                    Wajib diisi untuk <code>location-admin</code> dan <code>operator</code>. Peran <code>super-admin</code> otomatis mengakses semua lokasi.
                </p>

                <div class="max-h-44 space-y-2 overflow-y-auto rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                    @forelse ($locations as $location)
                        <label class="flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-200">
                            <input
                                type="checkbox"
                                wire:model="selectedLocations"
                                value="{{ $location->id }}"
                                class="rounded border-zinc-300 text-zinc-900 focus:ring-zinc-500 dark:border-zinc-600 dark:bg-zinc-800"
                            />
                            <span class="font-mono text-xs font-semibold">{{ $location->code }}</span>
                            <span>— {{ $location->name }}</span>
                            @if (! $location->is_active)
                                <span class="text-xs text-zinc-400">(Nonaktif)</span>
                            @endif
                        </label>
                    @empty
                        <p class="text-xs text-zinc-500">Belum ada lokasi tersedia.</p>
                    @endforelse
                </div>
                @error('selectedLocations')
                    <p class="text-xs text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <flux:checkbox wire:model="is_active" label="Akun pengguna aktif" />
            @error('is_active')
                <p class="text-xs text-rose-600">{{ $message }}</p>
            @enderror

            <div class="flex justify-end gap-2 pt-2">
                <flux:modal.close>
                    <flux:button variant="filled">Batal</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit">
                    {{ $editingId ? 'Simpan Perubahan' : 'Simpan Pengguna' }}
                </flux:button>
            </div>
        </form>
    </flux:modal>
</div>
