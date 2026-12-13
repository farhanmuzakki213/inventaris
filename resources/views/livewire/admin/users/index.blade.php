<?php

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    /** @var array<int, string> */
    private array $eventRoles = [
        'administrator',
        'pimpinan-bkn',
        'inspektorat',
        'ppk',
        'pengawas',
        'koordinator',
    ];

    public string $search = '';

    public string $roleFilter = '';

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $role = 'koordinator';

    public bool $is_active = true;

    public function mount(): void
    {
        $this->authorizeManage();
    }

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

        $user = User::with('roles')->findOrFail($userId);
        $this->resetValidation();

        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->password = '';
        $this->role = $user->roles->first()?->name ?? 'koordinator';
        $this->is_active = $user->is_active;
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->authorizeManage();

        $this->name = trim($this->name);
        $this->email = mb_strtolower(trim($this->email));

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->editingId),
            ],
            'password' => [
                $this->editingId ? 'nullable' : 'required',
                'string',
                'min:8',
            ],
            'role' => ['required', 'string', Rule::in($this->eventRoles)],
            'is_active' => ['boolean'],
        ]);

        if ($this->editingId === Auth::id() && ! $this->is_active) {
            $this->addError('is_active', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');

            return;
        }

        if ($this->editingId) {
            $user = User::findOrFail($this->editingId);
            $user->name = $validated['name'];
            $user->email = $validated['email'];
            $user->is_active = (bool) $validated['is_active'];

            if (! empty($validated['password'])) {
                $user->password = Hash::make($validated['password']);
            }

            $user->save();
            session()->flash('status', 'Data pengguna berhasil diperbarui.');
        } else {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'is_active' => (bool) $validated['is_active'],
                'email_verified_at' => now(),
            ]);
            session()->flash('status', 'Pengguna baru berhasil ditambahkan.');
        }

        $user->syncRoles([$validated['role']]);

        $this->showModal = false;
        $this->resetForm();
    }

    public function toggleActive(int $userId): void
    {
        $this->authorizeManage();

        if ($userId === Auth::id()) {
            session()->flash('error', 'Anda tidak dapat menonaktifkan akun yang sedang digunakan.');

            return;
        }

        $user = User::findOrFail($userId);
        $user->update([
            'is_active' => ! $user->is_active,
        ]);

        session()->flash('status', "Status akun {$user->name} berhasil diperbarui.");
    }

    public function with(): array
    {
        $searchTerm = mb_strtolower(trim($this->search));

        $users = User::query()
            ->with(['roles', 'assignedEventLocations'])
            ->when($searchTerm !== '', function (Builder $query) use ($searchTerm): void {
                $like = "%{$searchTerm}%";
                $query->where(function (Builder $subQuery) use ($like): void {
                    $subQuery->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
                });
            })
            ->when($this->roleFilter !== '', function (Builder $query): void {
                $query->whereHas('roles', fn (Builder $roleQuery) => $roleQuery->where('name', $this->roleFilter));
            })
            ->orderBy('name')
            ->paginate(10);

        $roles = Role::query()
            ->whereIn('name', $this->eventRoles)
            ->orderBy('name')
            ->get();

        return [
            'users' => $users,
            'roles' => $roles,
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
        $this->role = 'koordinator';
        $this->is_active = true;
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Pengguna &amp; Role Event</flux:heading>
            <flux:subheading>
                Kelola akun pengguna, 6 peran RBAC Tahap 2, dan status aktif akun.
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
                <option value="">Semua Role</option>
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
                        <th class="px-4 py-3">Role</th>
                        <th class="px-4 py-3">Penugasan Titik Lokasi</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-800">
                    @forelse ($users as $managedUser)
                        @php
                            $roleName = $managedUser->roles->first()?->name ?? '-';
                        @endphp
                        <tr wire:key="admin-user-{{ $managedUser->id }}" class="hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                            <td class="px-4 py-3">
                                <div class="font-medium text-zinc-900 dark:text-zinc-100">{{ $managedUser->name }}</div>
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $managedUser->email }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <flux:badge size="sm" :color="$roleName === 'administrator' ? 'blue' : ($roleName === 'pengawas' ? 'emerald' : 'zinc')">
                                    {{ $roleName }}
                                </flux:badge>
                            </td>
                            <td class="px-4 py-3">
                                @if (in_array($roleName, ['administrator', 'pimpinan-bkn', 'inspektorat', 'ppk'], true))
                                    <span class="text-xs text-zinc-500 dark:text-zinc-400">Semua titik lokasi</span>
                                @elseif ($managedUser->assignedEventLocations->isEmpty())
                                    <span class="text-xs text-amber-600 dark:text-amber-400">Belum ditugaskan</span>
                                @else
                                    <div class="flex flex-wrap gap-1">
                                        @foreach ($managedUser->assignedEventLocations as $assignedLocation)
                                            <flux:badge size="sm" color="zinc">{{ $assignedLocation->location_code }}</flux:badge>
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
                    {{ $editingId ? 'Edit Pengguna' : 'Tambah Pengguna Baru' }}
                </flux:heading>
                <flux:subheading>
                    Tetapkan role akun. Penugasan Koordinator dan Pengawas ke titik lokasi diatur pada halaman Titik Lokasi Event.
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

                <flux:select wire:model="role" label="Role">
                    @foreach ($roles as $availableRole)
                        <option value="{{ $availableRole->name }}">{{ $availableRole->name }}</option>
                    @endforeach
                </flux:select>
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
