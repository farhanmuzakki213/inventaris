# Rencana Kerja: Penyederhanaan Tabel Dashboard, Ringkasan Monitoring, dan Navigasi ke Detail Kegiatan

**Tanggal Penyusunan:** 13 Desember 2026  
**Status:** Selesai & Terverifikasi  
**Basis Terakhir:** [Pemisahan Dashboard Per Role, Penyederhanaan Monitoring & Bar Progres](./2026-12-13%20-%20Pemisahan%20Dashboard%20Per%20Role%20Penyederhanaan%20Monitoring%20dan%20Bar%20Progres%20Event.md)

---

## 1. Latar Belakang & Tujuan

1. **Dashboard (`/dashboard` — Progres Kesiapan per Titik Lokasi):**
   * Saat ini komponen `location-progress-cards` menampilkan grid kartu yang cukup padat (2 badge status, bar progres, rincian persentase bobot `40% / 30% / 30%`, serta subjudul rumus).
   * **Target:** Mengubahnya menjadi **tabel simpel** yang hanya memuat informasi esensial untuk pemantauan dasar: **Nama & Kode Lokasi**, **Nama Pengawas & Koordinator**, **Progress Bar (`%`)**, dan **tautan aksi**.
2. **Halaman Monitoring & Unduhan (`/monitoring`):**
   * Saat ini tab `Detail Lokasi & Kegiatan` langsung membentangkan daftar kegiatan dan grid kartu absensi di dalam setiap kartu titik lokasi, sehingga halaman menjadi panjang saat lokasi bertambah.
   * **Target:** Menghilangkan daftar kegiatan dan grid absensi dari tampilan awal `/monitoring`. Setiap titik lokasi tampil ringkas dengan informasi progres yang cukup, tombol **Detail / Lihat Kegiatan** (mengarah ke `/activities?location={id}`), serta tombol **Unduh ZIP Lokasi** / **Antrekan ZIP** untuk merekap data titik lokasi.
3. **Halaman Kegiatan Titik Lokasi (`/activities`) & Detail Kegiatan (`/activities/{activity}`):**
   * **Target:** Memastikan tautan dari `/monitoring` langsung memfilter daftar kegiatan sesuai titik lokasi yang dipilih (`/activities?location={id}`), dan halaman detail kegiatan utuh (`/activities/{activity}`) dilengkapi fitur **Unduh Berita Acara (PDF)** serta **Unduh ZIP Kegiatan** bagi role yang memiliki izin `monitoring.download`.

---

## 2. Rincian Perubahan per Modul & File

### 2.1 Dashboard — Tabel Progres Kesiapan per Titik Lokasi
1. **[resources/views/components/dashboard/location-progress-cards.blade.php](../../resources/views/components/dashboard/location-progress-cards.blade.php):**
   * Mengubah subjudul header menjadi ringkas (tanpa penjelasan rumus bobot teknis).
   * Mengganti layout grid kartu menjadi **tabel responsif** (`overflow-x-auto`) dengan 4 kolom:
     * **Titik Lokasi:** Kode Event & Kode Lokasi (`event_code • location_code`) + Nama Lokasi (`location_name`).
     * **Pengawas / Koordinator:** Menampilkan nama `Pengawas` dan `Koordinator` yang ditugaskan (`$loc['supervisors']` dan `$loc['coordinators']` yang sudah tersedia dari `DashboardService::mapLocationSummaries()`).
     * **Progres Kesiapan:** Progress bar bersih (`<x-location-progress-bar :progress="$loc['progress']" :simple="true" />`) disertai angka persentase (`0%`–`100%`).
     * **Aksi:** Tautan langsung ke **Detail Kegiatan** (`/activities?location={id}`) atau **Monitoring** (`/monitoring?event={event_id}&location={id}`).
2. **[resources/views/components/location-progress-bar.blade.php](../../resources/views/components/location-progress-bar.blade.php):**
   * Menambahkan prop opsional `'simple' => false`.
   * Saat `simple = true` (dipakai di tabel Dashboard), komponen hanya merender bar progres + persentase tanpa teks rincian `Item / Berita Acara PDF / ACC` di bawahnya, sehingga baris tabel tetap ringkas dan rapi.

### 2.2 Halaman Monitoring & Unduhan (`/monitoring`) — Tampilan Awal Ringkas
1. **[resources/views/livewire/monitoring/index.blade.php](../../resources/views/livewire/monitoring/index.blade.php):**
   * **Menghilangkan** sub-tab & daftar kegiatan maupun grid foto absensi dari tampilan awal kartu titik lokasi pada tab `locations`.
   * Mempertahankan modal detail / komponen lain hanya jika masih diperlukan, atau menyederhanakan state komponen Livewire agar tidak membebani tampilan awal.
   * Setiap entri titik lokasi pada tab `locations` menampilkan ringkasan yang cukup:
     * Kode Event, Kode Lokasi (`location_code`), Nama Lokasi (`location_name`), dan Badge Status Kesiapan (`Siap Penuh` / `Berjalan` / `Kosong`).
     * Info singkat Pengawas, Koordinator, jumlah item wajib, serta ringkasan statistik: jumlah Kegiatan (`ACC X/Y`, `PDF X/Y`) dan Absensi (`N entri`).
     * Bar Progres Kesiapan Lokasi (`<x-location-progress-bar :progress="$entry['progress']" :compact="true" />`).
     * **Tombol Aksi per Titik Lokasi:**
       * **Lihat Kegiatan** (`route('activities.index', ['location' => $location->id])`) untuk membuka daftar kegiatan titik lokasi tersebut.
       * **Antrekan ZIP** (`wire:click="queueLocationArchive({{ $location->id }})"`) & **Unduh ZIP Lokasi** (`route('monitoring.download.location-zip', $location)`) bagi pengguna dengan izin `monitoring.download` ketika terdapat berkas yang dapat diunduh.
   * Tab `Paket Arsip ZIP` (`archives`) dan tab `Riwayat Unduhan` (`downloads`, khusus `administrator`) tetap dipertahankan.

### 2.3 Halaman Kegiatan Titik Lokasi (`/activities`) & Detail Kegiatan (`/activities/{activity}`)
1. **[resources/views/livewire/activities/index.blade.php](../../resources/views/livewire/activities/index.blade.php):**
   * Menambahkan atribut `#[Url(as: 'location')]` pada properti `$locationFilter` agar URL `/activities?location={id}` otomatis memfilter daftar kegiatan untuk titik lokasi tersebut.
   * Menjaga validasi keamanan agar jika ID lokasi di URL tidak termasuk dalam `accessibleEventLocations` milik pengguna, filter diabaikan secara aman (tidak membocorkan data lokasi lain).
   * Menampilkan tombol kembali ke `/monitoring` (`Monitoring & Unduhan`) saat diakses oleh pengguna yang memiliki izin `monitoring.view`.
2. **[resources/views/livewire/activities/show.blade.php](../../resources/views/livewire/activities/show.blade.php):**
   * Memperbarui tombol **Kembali** agar mengarah ke `route('activities.index', ['location' => $activityModel->event_location_id])` sehingga konteks filter titik lokasi tetap terjaga.
   * Menambahkan tombol unduh di header halaman (dibungkus `@can('monitoring.download')`):
     * **Unduh PDF Berita Acara** (`route('monitoring.download.berita-acara', $activityModel)`) — tampil jika `berita_acara_pdf_path` tersedia.
     * **Unduh ZIP Kegiatan** (`route('monitoring.download.activity-zip', $activityModel)`) — tampil jika kegiatan memiliki berkas yang dapat diunduh (Berita Acara PDF atau minimal 1 media dokumentasi item).
   * Memastikan seluruh fitur detail kegiatan (status, Berita Acara PDF, daftar item dengan foto/video/GPS, catatan revisi, serta audit timeline khusus admin) tetap berjalan normal dan aman (*view-only* bagi Pimpinan BKN, Inspektorat, dan PPK).

---

## 3. Penyesuaian Pengujian Otomatis (`tests/Feature/`)

Pengujian berikut akan diperbarui/ditambahkan untuk memverifikasi seluruh perubahan:
1. **[tests/Feature/DashboardTest.php](../../tests/Feature/DashboardTest.php):**
   * Memastikan tabel **Progres Kesiapan per Titik Lokasi** menampilkan kode & nama lokasi, nama pengawas & koordinator, persentase progres, serta tautan aksi.
   * Memastikan `test_location_progress_bar_reflects_item_completeness_pdf_and_acc_status` tetap lulus sesuai perhitungan progres lokasi.
2. **[tests/Feature/MonitoringDashboardAndDownloadTest.php](../../tests/Feature/MonitoringDashboardAndDownloadTest.php):**
   * Memastikan tampilan awal `/monitoring` menampilkan ringkasan titik lokasi, tombol **Lihat Kegiatan** (`/activities?location=...`), serta tombol **Unduh ZIP Lokasi**, tanpa merender daftar kegiatan/absensi panjang di tampilan awal.
   * Memastikan unduhan PDF Berita Acara dan ZIP kegiatan dari halaman `/activities/{activity}` berjalan lancar dan tetap memblokir (`403`) role tanpa `monitoring.download`.
3. **[tests/Feature/ExecutiveViewOnlyAccessTest.php](../../tests/Feature/ExecutiveViewOnlyAccessTest.php):**
   * Memastikan filter `?location=` pada `/activities` bekerja untuk Pimpinan BKN, Inspektorat, dan PPK, serta tombol mutasi tetap tersembunyi/terblokir (`403`) sementara tombol unduh PDF/ZIP pada `/activities/{activity}` tersedia.
4. **[tests/Feature/MonitoringMapAndAggregateArchiveTest.php](../../tests/Feature/MonitoringMapAndAggregateArchiveTest.php) & [tests/Feature/ActivityAuditLogTest.php](../../tests/Feature/ActivityAuditLogTest.php):**
   * Memastikan tidak ada regresi pada tab arsip ZIP, pencatatan log unduhan (`monitoring_download_logs`), maupun pembatasan audit log khusus admin.

---

## 4. Hasil Verifikasi Setelah Eksekusi

1. **`php artisan view:cache`:** Berhasil mengompilasi seluruh template Blade tanpa error (`Blade templates cached successfully.`).
2. **`npm run build`:** Build produksi Vite (`vite v6.1.1`) selesai tanpa error dalam `1.74s`.
3. **`php artisan test`:** Seluruh **54 test lulus (742 assertions)** dalam `49.30s`.
