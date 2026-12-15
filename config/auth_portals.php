<?php

return [
    'portals' => [
        'admin' => [
            'role' => 'administrator',
            'show_in_portal' => false,
            'title' => 'Portal Login Administrator',
            'subtitle' => 'Manajemen event, titik lokasi, item, penugasan, dan pengguna.',
            'badge' => 'Administrator',
            'description' => 'Akses penuh manajemen event, titik lokasi, item, penugasan petugas, dan akun pengguna.',
        ],
        'pimpinan-bkn' => [
            'role' => 'pimpinan-bkn',
            'title' => 'Portal Login Pimpinan BKN',
            'subtitle' => 'Pemantauan progres event & unduhan rekap per titik lokasi.',
            'badge' => 'Pimpinan BKN',
            'description' => 'Melihat progres absensi, dokumentasi, dan berita acara serta mengunduh rekap.',
        ],
        'inspektorat' => [
            'role' => 'inspektorat',
            'title' => 'Portal Login Inspektorat',
            'subtitle' => 'Audit progres kegiatan & unduhan bukti dokumentasi.',
            'badge' => 'Inspektorat',
            'description' => 'Memantau progres pelaksanaan per titik lokasi dan mengunduh berkas bukti.',
        ],
        'ppk' => [
            'role' => 'ppk',
            'title' => 'Portal Login PPK',
            'subtitle' => 'Pemantauan progres pelaksanaan & berita acara kegiatan.',
            'badge' => 'PPK',
            'description' => 'Memantau kelengkapan dokumentasi dan berita acara ACC serta mengunduh data.',
        ],
        'pengawas' => [
            'role' => 'pengawas',
            'title' => 'Portal Login Pengawas',
            'subtitle' => 'Absensi harian, pemeriksaan bukti item, dan ACC/Revisi kegiatan.',
            'badge' => 'Pengawas',
            'description' => 'Absensi harian mandiri, cek kehadiran tim, dan pemeriksaan berita acara PDF.',
        ],
        'koordinator' => [
            'role' => 'koordinator',
            'title' => 'Portal Login Koordinator',
            'subtitle' => 'Absensi lapangan, dokumentasi item, dan unggah berita acara.',
            'badge' => 'Koordinator',
            'description' => 'Kelola anggota lapangan, absensi harian, dokumentasi item, dan perbaikan revisi.',
        ],
    ],
];
