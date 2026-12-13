# Rencana Kerja: Pembaruan Prioritas Pengawasan Dashboard & Informasi Detail Kegiatan

**Tanggal Penyusunan:** 13 Desember 2026  
**Status:** Selesai & Terverifikasi  
**Basis Terakhir:** [Rencana Kerja Penyederhanaan Tabel Dashboard, Monitoring & Detail Kegiatan](./2026-12-13%20-%20Rencana%20Kerja%20Penyederhanaan%20Tabel%20Dashboard%20Monitoring%20dan%20Detail%20Kegiatan.md)

---

## 1. Latar Belakang & Tujuan

1. **Dashboard Inspektorat (`Prioritas Pengawasan & Tindak Lanjut`):**
   * Saat ini setiap item kegiatan pada panel **Prioritas Pengawasan & Tindak Lanjut** di `/dashboard` masih mengarahkan ke `/monitoring` (`Tinjau di Monitoring`) dan belum menampilkan nama Pengawas serta Koordinator lokasi terkait.
   * **Target:** Mengarahkan setiap kegiatan langsung ke halaman **detail kegiatan terkait** (`/activities/{activity}`) serta menampilkan informasi **nama Pengawas** dan **nama Koordinator** pada masing-masing baris kegiatan.
2. **Halaman Detail Kegiatan (`/activities/{activity}`):**
   * Saat ini header detail kegiatan hanya menampilkan nama event, nama lokasi, dan tanggal kegiatan.
   * **Target:**
     * Menambahkan panel informasi lengkap yang menampilkan **Nama Pengawas**, **Nama Koordinator**, **Daftar Anggota Lapangan Aktif beserta posisi/tugasnya** (`is_active = true`), **Lokasi**, dan **Alamat** titik lokasi.
     * Menambahkan informasi **Kehadiran Tim Lapangan** (Pengawas, Koordinator, dan Anggota Lapangan aktif) pada tanggal kegiatan terkait (atau indikator *Belum Absen* bila belum tercatat), lengkap dengan status kehadiran, waktu rekam, foto bukti, dan tautan GPS.

---

## 2. Rincian Perubahan per File

### 2.1 Dashboard — Prioritas Pengawasan & Tindak Lanjut (`Inspektorat`)
1. **[app/Services/DashboardService.php](../../app/Services/DashboardService.php):**
   * Pada blok `$roleName === 'inspektorat'`, saat menyusun `$attentionActivities` dari `$locationsData`, sisipkan data petugas dari `$entry['location']` ke setiap baris kegiatan (tanpa query tambahan):
     * `'supervisors' => $entry['location']->supervisors->pluck('name')->join(', ') ?: '-'`
     * `'coordinators' => $entry['location']->coordinators->pluck('name')->join(', ') ?: '-'`
2. **[resources/views/livewire/dashboard/overview.blade.php](../../resources/views/livewire/dashboard/overview.blade.php):**
   * Pada bagian **Prioritas Pengawasan & Tindak Lanjut**:
     * Menampilkan baris informasi **Pengawas** dan **Koordinator** (`Pengawas: ... • Koordinator: ...`) di bawah judul kegiatan.
     * Mengubah tombol aksi dari `route('monitoring.index', ...)` (*Tinjau di Monitoring*) menjadi **`route('activities.show', $act)`** (*Detail Kegiatan*) dengan `wire:navigate` agar langsung membuka halaman detail kegiatan terkait.

### 2.2 Halaman Detail Kegiatan (`/activities/{activity}`)
1. **[resources/views/livewire/activities/show.blade.php](../../resources/views/livewire/activities/show.blade.php):**
   * Pada method `with()`, memuat data pendukung berikut:
     * Relasi lokasi & petugas: `eventLocation.supervisors`, `eventLocation.coordinators`, dan `eventLocation.fieldMembers` (difilter hanya `is_active = true`, diurutkan berdasarkan `name`).
     * Data kehadiran (`Attendance::query()`) untuk `event_location_id` pada `activity_date` kegiatan (dengan fallback ke absensi terbaru di lokasi jika pada tanggal tersebut belum ada entri, serta memetakan status kehadiran masing-masing Pengawas, Koordinator, dan Anggota Lapangan aktif).
   * Menambahkan kartu **Informasi Lokasi, Petugas & Kehadiran Tim Lapangan** di bawah header/catatan revisi (sebelum bagian Berita Acara PDF) yang menampilkan:
     * **Lokasi & Alamat:** `{location_code} — {location_name}` beserta `{address}` (atau `-` jika kosong).
     * **Daftar Tim & Status Kehadiran (Pengawas, Koordinator, Anggota Lapangan Aktif):**
       * Menampilkan peran (`Pengawas`, `Koordinator`, atau `Anggota` + `position_label` jika ada), nama lengkap, dan status kehadiran pada tanggal kegiatan (`Hadir`, `Izin`, `Tidak Hadir`, atau `Belum Absen`).
       * Untuk anggota yang sudah memiliki entri absensi: tampilkan thumbnail/pratinjau foto, waktu rekam (`H:i WIB`), tautan koordinat **GPS**, serta tautan **Unduh Foto** bagi role dengan izin `monitoring.download`.
       * Anggota nonaktif (`is_active = false`) tidak ditampilkan pada daftar anggota aktif.

---

## 3. Penyesuaian Pengujian Otomatis (`tests/Feature/`)

1. **[tests/Feature/DashboardTest.php](../../tests/Feature/DashboardTest.php):**
   * Pada `test_each_role_sees_tailored_general_dashboard_content` (bagian `Inspektorat`):
     * Memastikan tampilan **Prioritas Pengawasan & Tindak Lanjut** menampilkan nama Pengawas & Koordinator (`Pengawas Lapangan`, `Koordinator Lapangan`) serta tautan langsung menuju `route('activities.show', $revisionActivity)` (`Detail Kegiatan`).
2. **[tests/Feature/ExecutiveViewOnlyAccessTest.php](../../tests/Feature/ExecutiveViewOnlyAccessTest.php):**
   * Menambahkan data anggota aktif & nonaktif serta entri absensi Pengawas/Koordinator/Anggota pada lokasi `PKU-01`, lalu memverifikasi bahwa halaman `/activities/{activity}` menampilkan:
     * Nama lokasi & alamat (`PKU-01`, `address`)
     * Nama Pengawas & Koordinator
     * Nama & posisi/tugas anggota aktif, serta **tidak** menampilkan anggota nonaktif
     * Status kehadiran tim lapangan (termasuk status `Hadir` bagi yang sudah absen dan `Belum Absen` bagi yang belum tercatat).

---

## 4. Hasil Verifikasi Setelah Eksekusi

1. **`php artisan view:cache`:** Berhasil mengompilasi seluruh template Blade tanpa error (`Blade templates cached successfully.`).
2. **`npm run build`:** Build produksi Vite (`vite v6.1.1`) selesai tanpa error dalam `1.71s`.
3. **`php artisan test`:** Seluruh **54 test lulus (773 assertions)** dalam `49.83s`.
