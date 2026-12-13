# Riwayat Pengerjaan – Tahap 3, Sesi 3: Peta Sebaran Interaktif & Unduh ZIP Agregat Event/Lokasi

**Tanggal Pengerjaan:** 13 Desember 2026  
**Referensi:** [Rencana Kerja Tahap 3.md](./Rencana%20Kerja%20Tahap%203.md) | [Sesi 3 - Peta Sebaran Interaktif & Unduh ZIP Agregat Event-Lokasi.md](./Sesi%203%20-%20Peta%20Sebaran%20Interaktif%20%26%20Unduh%20ZIP%20Agregat%20Event-Lokasi.md)  
**Status:** Selesai & Terverifikasi (Sesi 2 ditunda sesuai prioritas)

---

## 1. Ringkasan Eksekusi

Sesi 3 Tahap 3 telah menyelesaikan implementasi **Peta Sebaran Titik Lokasi Interaktif (Leaflet.js)** pada halaman `/monitoring` beserta fitur **Unduh ZIP Agregat per Titik Lokasi dan per Event** lengkap dengan antrean `archive_export_jobs`, background job `GenerateAggregateArchiveJob`, pencatatan log unduhan `monitoring_download_logs`, serta pembersihan otomatis berkas arsip kedaluwarsa (`archives:cleanup`).

---

## 2. Rincian Perubahan & File Terkait

### 2.1 Bundling Leaflet.js & Aset Frontend
* **[package.json](../../package.json), [resources/css/app.css](../../resources/css/app.css), [resources/js/app.js](../../resources/js/app.js):**
  * Memasang paket `leaflet` (`^1.9.4`) melalui npm, mengimpor `leaflet/dist/leaflet.css`, dan mengekspos `window.L` agar terkompilasi lewat Vite (`public/build/manifest.json`) tanpa ketergantungan CDN JS/CSS eksternal.

### 2.2 Skema Database, Enum & Model Arsip Agregat
* **[app/Enums/ArchiveExportStatus.php](../../app/Enums/ArchiveExportStatus.php):**
  * Enum status pengemasan arsip (`pending`, `processing`, `completed`, `failed`) lengkap dengan `label()` dan `badgeColor()`.
* **[2026_12_13_210000_create_archive_export_jobs_table.php](../../database/migrations/2026_12_13_210000_create_archive_export_jobs_table.php) & [app/Models/ArchiveExportJob.php](../../app/Models/ArchiveExportJob.php):**
  * Menyimpan riwayat permintaan dan antrean ZIP agregat (`requested_by_user_id`, `scope_type`, `event_id`, `event_location_id`, `status`, `file_path`, `file_name`, `file_size_bytes`, `error_message`, `completed_at`).

### 2.3 Layanan, Antrean Job, Controller & Console Schedule
* **[app/Services/ArchiveExportService.php](../../app/Services/ArchiveExportService.php) & [app/Jobs/GenerateAggregateArchiveJob.php](../../app/Jobs/GenerateAggregateArchiveJob.php):**
  * Menangani `requestLocationArchive()`, `requestEventArchive()`, dan `buildArchiveFile()` untuk menyusun struktur ZIP agregat (`00-ringkasan-arsip.txt`, folder per titik lokasi `{location_code}-{slug}/absensi/...`, serta subfolder kegiatan dan dokumentasi item) di `storage/app/private/aggregate-archives/`.
  * Menggunakan `Illuminate\Database\Eloquent\Collection` (`EloquentCollection`) pada cakupan titik lokasi tunggal agar relasi dapat di-eager-load dengan aman, membersihkan berkas sementara bila pengemasan gagal, serta menyediakan `cleanupExpiredArchives(int $olderThanHours = 24)` untuk menghapus arsip kedaluwarsa.
* **[routes/console.php](../../routes/console.php):**
  * Menambahkan perintah Artisan `archives:cleanup` (opsi `--hours=24`) dan menjadwalkannya berjalan harian via `Schedule::command('archives:cleanup')->daily()`.
* **[app/Services/MonitoringService.php](../../app/Services/MonitoringService.php):**
  * Memperluas `buildMonitoringOverview()` dengan perhitungan `readinessStatus` (`ready`, `in_progress`, `empty`), payload `mapMarkers`, `recentArchiveJobs` ter-scope event yang dapat diakses, serta memperbaiki kueri `recentDownloadLogs` agar mencatat dan menampilkan unduhan `event_zip` (yang memiliki `event_location_id = null`) saat filter lokasi tidak dikunci.
* **[app/Http/Controllers/MonitoringDownloadController.php](../../app/Http/Controllers/MonitoringDownloadController.php) & [routes/web.php](../../routes/web.php):**
  * Menyediakan endpoint `monitoring.download.location-zip`, `monitoring.download.event-zip`, dan `monitoring.download.archive-job` dengan validasi izin `monitoring.download`, verifikasi akses titik lokasi/event, serta pencatatan log ke `monitoring_download_logs` (`location_zip` / `event_zip`).

### 2.4 Antarmuka Peta & Panel Arsip Agregat (`/monitoring`)
* **[resources/views/livewire/monitoring/index.blade.php](../../resources/views/livewire/monitoring/index.blade.php):**
  * Panel **Peta Sebaran Titik Lokasi Event** berbasis Alpine.js + Leaflet (`L.circleMarker` berkode warna Hijau/Biru/Merah, legenda status, auto-fit bounds, popup info + tombol **Fokus Lokasi** via `$wire.focusLocation()`, serta sinkronisasi real-time via event `monitoring-map-updated`).
  * Tombol **Antrekan ZIP Lokasi** / **Unduh ZIP Lokasi** pada tiap kartu lokasi, tombol **Antrekan ZIP Event** / **Unduh ZIP Event** pada header monitoring, serta panel **Antrean & Paket Arsip ZIP Agregat** (aksi **Proses Sekarang**, **Unduh ZIP**, dan indikator **Kedaluwarsa** bila berkas telah dibersihkan).

### 2.5 Pengujian Otomatis
* **[tests/Feature/MonitoringMapAndAggregateArchiveTest.php](../../tests/Feature/MonitoringMapAndAggregateArchiveTest.php):**
  * Menguji status kesiapan peta (`ready`, `in_progress`, `empty`) dan aksi `focusLocation()`.
  * Menguji unduhan langsung ZIP agregat titik lokasi & event, verifikasi struktur `ZipArchive`, kemunculan log `location_zip` dan `event_zip` pada `/monitoring`, alur antrean `GenerateAggregateArchiveJob` (`queueEventArchive`, `processPendingArchiveJob`, `monitoring.download.archive-job`), penolakan `403` untuk role tidak berwenang, serta pembersihan file kedaluwarsa lewat `archives:cleanup`.

---

## 3. Hasil Verifikasi Akhir Sesi 3

1. **Migrasi PostgreSQL (`php artisan migrate --force` & `migrate:status`):** Seluruh **16 file migrasi** (termasuk `2026_12_13_210000_create_archive_export_jobs_table`) berstatus `Ran` pada database `inventaris_db` (`127.0.0.1:5434`).
2. **Build Frontend & Cache Blade (`npm run build` & `php artisan view:cache`):** Sukses tanpa error (`public/build/manifest.json` ter-build dalam 1.58s, aset Leaflet terbundel rapi).
3. **Suite Pengujian (`php artisan test`):** Seluruh **51 test lulus (557 assertions)** dalam 48.81s.
