# Riwayat Perbaikan: Pemisahan Dashboard per Role, Penyederhanaan Monitoring & Unduhan, dan Bar Progres per Titik Lokasi

**Tanggal Perbaikan:** 13 Desember 2026  
**Status:** Selesai & Terverifikasi  

---

## 1. Latar Belakang & Hasil Analisis UI/UX

### 1.1 Penumpukan Informasi pada Halaman Monitoring & Unduhan (`/monitoring`)
* Halaman [resources/views/livewire/monitoring/index.blade.php](../../resources/views/livewire/monitoring/index.blade.php) sebelumnya menggabungkan seluruh informasi umum dan detail dalam satu scroll panjang: 4 kartu KPI makro, bar filter, peta interaktif Leaflet, daftar seluruh titik lokasi (masing-masing langsung menampilkan 6 kartu foto absensi, banyak badge statistik, dan daftar lengkap kegiatan), panel antrean arsip ZIP, serta panel riwayat unduhan.
* Ketika jumlah titik lokasi bertambah, pengguna harus melewati peta dan deretan kartu foto absensi sebelum mencapai daftar kegiatan atau tombol unduh berkas.

### 1.2 Dashboard (`/dashboard`) Belum Kontekstual per Role
* Halaman [resources/views/livewire/dashboard/overview.blade.php](../../resources/views/livewire/dashboard/overview.blade.php) sebelumnya hanya memuat teks panduan statis per peran dan daftar permission mentah, sehingga belum menyajikan ringkasan kondisi data lapangan secara real-time sesuai kebutuhan masing-masing dari 6 role.

### 1.3 Kebutuhan Bar Progres per Titik Lokasi yang Akurat
* Bar progres sebelumnya dihitung per event berbasis rasio lokasi siap penuh (`ready_locations / total_locations`). Selain tidak menampilkan progres dokumen yang sedang berjalan sebelum ACC, kebutuhan operasional memerlukan pemantauan progres **per titik lokasi** agar kesiapan masing-masing lokasi terlihat jelas pada Dashboard maupun pada kartu lokasi di Monitoring & Unduhan.

---

## 2. Rincian Perubahan

### 2.1 Pemisahan Informasi Umum ke Dashboard per Role
* **[app/Services/DashboardService.php](../../app/Services/DashboardService.php):**
  * Menambahkan service khusus untuk menyusun data ringkasan umum sesuai peran aktif pengguna (`buildForUser()`), plus fallback aman untuk akun tanpa peran aktif.
* **[resources/views/livewire/dashboard/overview.blade.php](../../resources/views/livewire/dashboard/overview.blade.php)** dan komponen modular di `resources/views/components/`:
  * [kpi-grid.blade.php](../../resources/views/components/dashboard/kpi-grid.blade.php): Kartu KPI 4 kolom dengan pewarnaan status.
  * [location-map.blade.php](../../resources/views/components/dashboard/location-map.blade.php): Peta sebaran titik lokasi interaktif (Leaflet) dengan tautan langsung `Detail & Unduhan` ke `/monitoring?event=...&location=...`.
  * [location-progress-bar.blade.php](../../resources/views/components/location-progress-bar.blade.php): Komponen bar progres siap pakai per titik lokasi (`0%`–`100%`) beserta rincian indikator item, Berita Acara PDF, dan ACC.
  * [location-progress-cards.blade.php](../../resources/views/components/dashboard/location-progress-cards.blade.php): Kartu **Progres Kesiapan per Titik Lokasi** yang menggantikan kartu progres per event dan tabel ringkas terpisah agar tidak terjadi duplikasi daftar lokasi pada Dashboard.
* **Penyesuaian konten tiap role di Dashboard:**
  1. **`pimpinan-bkn`:** KPI makro, filter event, Peta Sebaran Titik Lokasi, dan kartu **Progres Kesiapan per Titik Lokasi**.
  2. **`inspektorat`:** KPI kepatuhan (tingkat ACC, revisi, kelengkapan PDF, lokasi kosong), filter event, Peta Sebaran, panel **Prioritas Pengawasan & Tindak Lanjut** (kegiatan `needs_revision`, `submitted`, atau tanpa PDF), dan kartu **Progres Kesiapan per Titik Lokasi**.
  3. **`ppk`:** KPI kesiapan dokumen pertanggungjawaban, filter event, Peta Sebaran, daftar **Paket Arsip ZIP Siap Unduh**, dan kartu **Kesiapan Dokumen & Progres per Titik Lokasi**.
  4. **`administrator`:** KPI sistem (event & lokasi, kelengkapan konfigurasi, akun aktif, kegiatan ACC), filter event, Peta Sebaran, panel **Kesiapan Konfigurasi Lokasi** (lokasi yang belum memiliki Koordinator, Pengawas, atau Item Wajib), ringkasan **Aktivitas Unduhan Terbaru**, dan kartu **Progres Kesiapan per Titik Lokasi**.
  5. **`pengawas`:** KPI penugasan pengawas, panel **Antrean Menunggu Pemeriksaan** (tombol langsung ke `reviews.show`), dan panel **Absensi Hari Ini** pada lokasi penugasan.
  6. **`koordinator`:** KPI penugasan lapangan, panel **Kegiatan Perlu Tindak Lanjut** (`needs_revision` beserta catatan revisi aktif dan `draft`), serta checklist **Absensi Harian Tim** (mandiri & anggota lapangan).

### 2.2 Perhitungan Bar Progres per Titik Lokasi (Dashboard & Monitoring)
* **[app/Services/MonitoringService.php](../../app/Services/MonitoringService.php) (`computeLocationProgress()`):**
  * Menghitung skor kesiapan tiap titik lokasi (lokasi tanpa kegiatan bernilai `0%`; lokasi dengan kegiatan dirata-ratakan dari seluruh kegiatannya) menggunakan komposisi 3 komponen:
    * **Kelengkapan dokumentasi item (`item_pct`):** bobot **40%** (rasio item terdokumentasi lengkap foto, video, dan GPS terhadap total item wajib lokasi).
    * **Berita Acara PDF diunggah (`pdf_pct`):** bobot **30%** (ketersediaan berkas Berita Acara PDF yang tersimpan).
    * **Status kegiatan Disetujui / ACC (`acc_pct`):** bobot **30%** (status kegiatan `ActivityStatus::Approved`).
  * Nilai `progress_pct` mencapai `100%` hanya apabila seluruh kegiatan pada titik lokasi tersebut memiliki kelengkapan item `100%`, Berita Acara PDF terunggah, dan status **Disetujui (ACC)**.
* **[app/Services/DashboardService.php](../../app/Services/DashboardService.php) (`mapLocationSummaries()`):**
  * Meneruskan metrik `progress` (`item_pct`, `pdf_pct`, `acc_pct`, `progress_pct`) langsung ke komponen `<x-dashboard.location-progress-cards>`.

### 2.3 Penyederhanaan Halaman Monitoring & Unduhan (`/monitoring`)
* **[app/Services/MonitoringService.php](../../app/Services/MonitoringService.php):**
  * Menambahkan `event_id` pada data `mapMarkers` untuk mendukung tautan filter langsung dari peta Dashboard ke halaman `/monitoring`, serta menyertakan `progress` pada setiap entri `$locationsData`.
* **[resources/views/livewire/monitoring/index.blade.php](../../resources/views/livewire/monitoring/index.blade.php):**
  * Memindahkan kartu KPI makro dan peta sebaran Leaflet ke Dashboard; menambahkan tombol `Ringkasan & Peta` pada header untuk kembali ke Dashboard.
  * Menampilkan `<x-location-progress-bar :progress="$entry['progress']" :compact="true" />` di dalam masing-masing kartu titik lokasi pada tab **Detail Lokasi & Kegiatan**.
  * Memecah tampilan menjadi tab navigasi tersinkron URL (`?event=`, `?location=`, `?tab=`):
    * **Detail Lokasi & Kegiatan (`locations`):** Header lokasi ringkas + bar progres lokasi + sub-tab instan (Alpine.js) antara **Kegiatan & Berita Acara** dan **Absensi Harian** agar daftar kegiatan dan tombol unduh PDF/ZIP langsung terlihat rapi tanpa tertumpuk foto absensi.
    * **Paket Arsip ZIP (`archives`):** Antrean dan riwayat arsip ZIP agregat lokasi/event.
    * **Riwayat Unduhan (`downloads`):** Tetap dibatasi **khusus untuk role `administrator`** baik pada query maupun kontrol tab URL.

---

## 3. Pembaruan Pengujian Otomatis

* **[tests/Feature/DashboardTest.php](../../tests/Feature/DashboardTest.php):**
  * Menambahkan `test_each_role_sees_tailored_general_dashboard_content` untuk memverifikasi tampilan Dashboard pada seluruh 6 role.
  * Menambahkan `test_location_progress_bar_reflects_item_completeness_pdf_and_acc_status` untuk memverifikasi progres bertahap per titik lokasi (`PKU-01`: `0%` -> `13%` [1/3 item] -> `70%` [item lengkap + PDF] -> `100%` [ACC], sementara `PKU-02` tetap `0%` hingga dilengkapi dan di-ACC menjadi `100%`).
* **[tests/Feature/MonitoringDashboardAndDownloadTest.php](../../tests/Feature/MonitoringDashboardAndDownloadTest.php):**
  * Memverifikasi bar **Progres Kesiapan Lokasi** (`100%` pada `PKU-01` yang ACC dan `0%` pada `PKU-02` yang kosong) tampil pada halaman `monitoring.index` dan berubah sesuai filter lokasi.
* **[tests/Feature/MonitoringMapAndAggregateArchiveTest.php](../../tests/Feature/MonitoringMapAndAggregateArchiveTest.php):**
  * Menyesuaikan pengujian peta sebaran pada `dashboard.overview` serta pengujian tab `archives` dan `downloads` pada `monitoring.index`.
* **[tests/Feature/ActivityAuditLogTest.php](../../tests/Feature/ActivityAuditLogTest.php):**
  * Memverifikasi `?tab=downloads` pada `/monitoring` tetap tersembunyi bagi non-admin (`inspektorat`, `ppk`) dan hanya menampilkan riwayat unduhan bagi `administrator`.

---

## 4. Hasil Verifikasi

1. **`php artisan view:cache`:** Berhasil mengompilasi seluruh template Blade tanpa error (`Blade templates cached successfully`).
2. **`npm run build`:** Build produksi Vite (`vite v6.1.1`) selesai tanpa error dalam `1.68s`.
3. **`php artisan test`:** Seluruh **54 test lulus (722 assertions)** dalam `51.16s`.
