# Rencana Kerja: Tabel Prioritas Pengawasan Dashboard & Konsolidasi Card Detail Kegiatan

**Tanggal Penyusunan:** 14 Desember 2026  
**Status:** Selesai & Terverifikasi  
**Basis Terakhir:** [Rencana Kerja Prioritas Pengawasan & Detail Informasi Kegiatan](./2026-12-13%20-%20Rencana%20Kerja%20Prioritas%20Pengawasan%20dan%20Detail%20Informasi%20Kegiatan.md)

---

## 1. Latar Belakang & Tujuan

1. **Dashboard (`Inspektorat` & `PPK` — `Prioritas Pengawasan & Tindak Lanjut`):**
   * Saat ini daftar kegiatan pada panel **Prioritas Pengawasan & Tindak Lanjut** baru tersedia untuk `Inspektorat` dan masih berbentuk susunan kartu/baris bertumpuk sehingga kurang seragam dengan tabel progres lokasi.
   * **Target:** Mengubah tampilan tersebut menjadi **tabel yang rapi, simpel, dan lengkap** dengan kolom yang terstruktur, serta **memberikan akses tampilan ini juga kepada role `PPK`** agar PPK dapat memantau kegiatan yang belum selesai/perlu tindak lanjut langsung dari Dashboard.
2. **Halaman Detail Kegiatan (`/activities/{activity}`):**
   * Saat ini informasi kegiatan (judul kegiatan, status, nama event, nama lokasi, tanggal) masih tampil di header atas halaman, sementara informasi lokasi, alamat, pengawas, koordinator, dan kehadiran tim berada di dalam card terpisah—menyebabkan duplikasi data (`location_name`, `activity_date`).
   * **Target:** Memusatkan **seluruh informasi kegiatan** (nama kegiatan, status kegiatan, nama event, tanggal, deskripsi, lokasi, alamat, pengawas, koordinator, dan kehadiran tim) ke dalam satu card **Informasi Kegiatan, Lokasi, Petugas & Kehadiran Tim** tanpa ada data yang terduplikasi di header atas.

---

## 2. Rincian Perubahan per File

### 2.1 Dashboard — Tabel Prioritas Pengawasan & Tindak Lanjut (`Inspektorat` & `PPK`)
1. **[app/Services/DashboardService.php](../../app/Services/DashboardService.php):**
   * Mengekstrak helper `buildAttentionActivities(Collection $locationsData)` agar dapat dipakai bersama oleh role `inspektorat` dan `ppk`, serta menyertakan `'attentionActivities'` (dan `'emptyLocations'`) ke payload dashboard `ppk`.
2. **[resources/views/components/dashboard/attention-activities-table.blade.php](../../resources/views/components/dashboard/attention-activities-table.blade.php) & [resources/views/livewire/dashboard/overview.blade.php](../../resources/views/livewire/dashboard/overview.blade.php):**
   * Membuat komponen Blade bersama `attention-activities-table` berbentuk **tabel responsif** (`overflow-x-auto`) dengan 4 kolom:
     * **Kegiatan & Lokasi:** Kode Lokasi (`location_code`) + Judul Kegiatan (`$act->title`) + Tanggal Kegiatan (`activity_date`).
     * **Pengawas & Koordinator:** Nama `Pengawas` dan `Koordinator` lokasi terkait.
     * **Status & Kelengkapan:** Badge status kegiatan (`needs_revision`, `submitted`, dll.), indikator kelengkapan PDF (`PDF Ada` / `PDF Belum Ada`), progres item (`Item: X/Y`), serta catatan revisi aktif (jika berstatus `needs_revision`).
     * **Aksi:** Tombol **Detail Kegiatan** menuju `route('activities.show', $act)` (`wire:navigate`).
   * Menampilkan komponen tabel ini pada Dashboard role `inspektorat` dan `ppk`.

### 2.2 Halaman Detail Kegiatan (`/activities/{activity}`) — Konsolidasi Informasi Tanpa Duplikasi
1. **[resources/views/livewire/activities/show.blade.php](../../resources/views/livewire/activities/show.blade.php):**
   * **Menyederhanakan Header Atas Halaman:**
     * Header atas hanya berisi tombol **Kembali** (`route('activities.index', ['location' => $activityModel->event_location_id])`) di sisi kiri (beserta label singkat `Detail Kegiatan`) dan tombol aksi di sisi kanan (**Unduh PDF**, **Unduh ZIP Kegiatan**, dan **Ajukan ke Pengawas** sesuai hak akses).
     * Menghapus judul kegiatan, badge status, nama event, nama lokasi, dan tanggal kegiatan dari header atas agar tidak duplikat dengan isi card utama.
   * **Mengonsolidasikan Card `Informasi Kegiatan, Lokasi, Petugas & Kehadiran Tim`:**
     * Bagian atas card menampilkan ringkasan identitas kegiatan secara lengkap:
       * **Nama Kegiatan** (`$activityModel->title`) & **Status Kegiatan** (badge status)
       * **Event** (`event->code — event->name`)
       * **Tanggal Kegiatan** (`activity_date`) & **Deskripsi** (jika diisi)
       * **Lokasi** (`location_code — location_name`) & **Alamat** (`address ?: '-'`)
       * **Pengawas** & **Koordinator**
       * **Dibuat oleh / Diperiksa oleh** (bila sudah ada pemeriksa)
     * Bagian bawah card tetap menampilkan tabel **Kehadiran Tim Lapangan & Anggota Aktif** (Pengawas, Koordinator, Anggota Aktif beserta posisi/tugas, status kehadiran, waktu rekam, foto bukti, tautan GPS, dan tombol Unduh Foto).

---

## 3. Penyesuaian & Verifikasi Pengujian Otomatis (`tests/Feature/`)

1. **[tests/Feature/DashboardTest.php](../../tests/Feature/DashboardTest.php):**
   * Memastikan tampilan tabel **Prioritas Pengawasan & Tindak Lanjut** untuk `Inspektorat` dan `PPK` memuat header kolom tabel, judul kegiatan, pengawas, koordinator, status/kelengkapan, dan tautan langsung ke `route('activities.show', $revisionActivity)`.
2. **[tests/Feature/ExecutiveViewOnlyAccessTest.php](../../tests/Feature/ExecutiveViewOnlyAccessTest.php) & seluruh suite test terkait:**
   * Memastikan halaman `/activities/{activity}` menampilkan seluruh informasi terkonsolidasi (judul kegiatan, status, nama event, lokasi, alamat, pengawas, koordinator, anggota aktif, kehadiran tim) tanpa regresi pada fitur PDF/item/audit/unduhan.

---

## 4. Hasil Verifikasi Setelah Eksekusi

1. **`php artisan view:cache`:** Berhasil mengompilasi seluruh template Blade tanpa error (`Blade templates cached successfully.`).
2. **`npm run build`:** Build produksi Vite (`vite v6.1.1`) selesai tanpa error dalam `1.51s`.
3. **`php artisan test`:** Seluruh **54 test lulus (781 assertions)** dalam `51.98s`.
