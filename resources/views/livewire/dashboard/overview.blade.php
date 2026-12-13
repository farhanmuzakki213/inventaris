<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component {
    public function with(): array
    {
        $user = Auth::user();
        $roleName = $user?->roles->first()?->name ?? '-';

        $roleGuides = [
            'administrator' => [
                'label' => 'Administrator',
                'summary' => 'Kelola event, titik lokasi event, penugasan Koordinator & Pengawas, daftar item per titik lokasi, serta manajemen akun & role.',
                'tasks' => [
                    'Membuat data Event dan Titik Lokasi Event (Sesi 2)',
                    'Menetapkan daftar item wajib per titik lokasi (Sesi 2)',
                    'Menugaskan Koordinator dan Pengawas pada tiap titik lokasi (Sesi 2)',
                    'Mengelola akun pengguna dan peran RBAC (Sesi 2)',
                ],
            ],
            'pimpinan-bkn' => [
                'label' => 'Pimpinan BKN',
                'summary' => 'Pantau progres absensi harian, kelengkapan dokumentasi item, dan status Berita Acara & ACC per titik lokasi serta unduh rekap.',
                'tasks' => [
                    'Melihat ringkasan progres per titik lokasi event (Sesi 4)',
                    'Memantau progres absensi harian Pengawas, Koordinator, dan anggota lapangan (Sesi 4)',
                    'Mengunduh berkas foto, video, dan Berita Acara PDF atau paket ZIP (Sesi 4)',
                ],
            ],
            'inspektorat' => [
                'label' => 'Inspektorat',
                'summary' => 'Audit menyeluruh progres absensi, dokumentasi item (foto/video/GPS), dan Berita Acara ACC per titik lokasi beserta unduhan bukti.',
                'tasks' => [
                    'Meninjau progres kelengkapan bukti per titik lokasi (Sesi 4)',
                    'Memverifikasi kesesuaian status ACC kegiatan (Sesi 4)',
                    'Mengunduh bukti foto, video, Berita Acara PDF, atau arsip ZIP (Sesi 4)',
                ],
            ],
            'ppk' => [
                'label' => 'PPK',
                'summary' => 'Pantau kesiapan dan kelengkapan dokumentasi kegiatan serta Berita Acara ACC di seluruh titik lokasi event beserta unduhan data.',
                'tasks' => [
                    'Memantau status dokumentasi item dan Berita Acara tiap kegiatan (Sesi 4)',
                    'Melihat rekap kehadiran per titik lokasi (Sesi 4)',
                    'Mengunduh berkas Berita Acara PDF dan dokumentasi kegiatan (Sesi 4)',
                ],
            ],
            'pengawas' => [
                'label' => 'Pengawas',
                'summary' => 'Catat absensi harian mandiri (1 foto + GPS), periksa kehadiran tim lapangan, dan lakukan pemeriksaan Berita Acara PDF serta ACC/Revisi.',
                'tasks' => [
                    'Input absensi harian mandiri dengan 1 foto dan koordinat GPS (Sesi 3)',
                    'Memeriksa absensi Koordinator dan anggota lapangan pada lokasi tugas (Sesi 3)',
                    'Memeriksa Berita Acara PDF terhadap dokumentasi seluruh item lalu ACC atau Revisi (Sesi 4)',
                ],
            ],
            'koordinator' => [
                'label' => 'Koordinator',
                'summary' => 'Kelola anggota lapangan, catat absensi harian diri sendiri & tim (1 foto + GPS), buat kegiatan, unggah dokumentasi item & Berita Acara PDF.',
                'tasks' => [
                    'Mengelola daftar anggota lapangan tanpa akun login (Sesi 3)',
                    'Input absensi harian diri sendiri dan anggota lapangan dengan foto + GPS (Sesi 3)',
                    'Membuat kegiatan, mengunggah dokumentasi seluruh item (min. 1 foto + 1 video + GPS), dan Berita Acara PDF (Sesi 3)',
                    'Memperbaiki kegiatan berstatus Revisi dan mengajukan ulang ke Pengawas (Sesi 4)',
                ],
            ],
        ];

        $guide = $roleGuides[$roleName] ?? [
            'label' => $roleName,
            'summary' => 'Selamat datang di Sistem Monitoring Kegiatan & Dokumentasi Item Event Multi-Lokasi.',
            'tasks' => [
                'Akun Anda belum memiliki peran Tahap 2 yang aktif. Hubungi Administrator.',
            ],
        ];

        return [
            'roleName' => $roleName,
            'guide' => $guide,
            'permissions' => $user?->getAllPermissions()->pluck('name')->sort()->values() ?? collect(),
            'portalKey' => session('auth_portal'),
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">Dashboard {{ $guide['label'] }}</flux:heading>
            <flux:subheading>
                Halo, {{ auth()->user()->name }} (<span class="font-medium">{{ $roleName }}</span>). {{ $guide['summary'] }}
            </flux:subheading>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @can('events.manage')
                <flux:button variant="primary" size="sm" icon="calendar-days" :href="route('admin.events.index')" wire:navigate>
                    Manajemen Event
                </flux:button>
            @endcan
            @can('users.manage')
                <flux:button variant="filled" size="sm" icon="users" :href="route('admin.users.index')" wire:navigate>
                    Pengguna &amp; Role
                </flux:button>
            @endcan
            @can('field-members.manage')
                <flux:button variant="filled" size="sm" icon="user-group" :href="route('field-members.index')" wire:navigate>
                    Anggota Lapangan
                </flux:button>
            @endcan
            @can('attendances.view')
                <flux:button variant="filled" size="sm" icon="camera" :href="route('attendances.index')" wire:navigate>
                    Absensi Harian
                </flux:button>
            @endcan
            @can('activities.view')
                <flux:button variant="primary" size="sm" icon="clipboard-document-check" :href="route('activities.index')" wire:navigate>
                    Kegiatan &amp; Dokumentasi
                </flux:button>
            @endcan
            @can('activities.review')
                <flux:button variant="primary" size="sm" icon="document-check" :href="route('reviews.index')" wire:navigate>
                    Pemeriksaan Pengawas
                </flux:button>
            @endcan
            @can('monitoring.view')
                <flux:button variant="primary" size="sm" icon="chart-bar" :href="route('monitoring.index')" wire:navigate>
                    Monitoring &amp; Unduhan
                </flux:button>
            @endcan
            <flux:badge size="sm" color="zinc">Role: {{ $roleName }}</flux:badge>
            @if ($portalKey)
                <flux:badge size="sm" color="emerald">Portal: /auth/{{ $portalKey }}</flux:badge>
            @endif
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900 lg:col-span-2">
            <flux:heading size="lg">Alur Kerja &amp; Wewenang Peran</flux:heading>
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                Daftar tugas utama yang tersedia untuk peran {{ $guide['label'] }} pada Tahap 2:
            </p>

            <ul class="mt-4 space-y-2.5 text-sm text-zinc-700 dark:text-zinc-300">
                @foreach ($guide['tasks'] as $index => $task)
                    <li class="flex items-start gap-2.5">
                        <span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-xs font-semibold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                            {{ $index + 1 }}
                        </span>
                        <span>{{ $task }}</span>
                    </li>
                @endforeach
            </ul>
        </div>

        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:heading size="lg">Hak Akses Aktif</flux:heading>
            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                Permission yang terikat pada akun Anda saat ini:
            </p>

            <div class="mt-4 flex flex-wrap gap-1.5">
                @forelse ($permissions as $permission)
                    <flux:badge size="sm" color="zinc">{{ $permission }}</flux:badge>
                @empty
                    <span class="text-xs text-zinc-500 dark:text-zinc-400">Belum ada permission.</span>
                @endforelse
            </div>
        </div>
    </div>
</div>
