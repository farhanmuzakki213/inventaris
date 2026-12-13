# Rencana Kerja Detail – Tahap 3, Sesi 3: Peta Sebaran Interaktif & Unduh ZIP Agregat Event/Lokasi

**Referensi:** [Rencana Kerja Tahap 3.md](./Rencana%20Kerja%20Tahap%203.md) | [Riwayat Pengerjaan - Sesi 1.md](./Riwayat%20Pengerjaan%20-%20Sesi%201.md)  
**Status Sesi Sebelumnya:** Sesi 2 (Ekspor Rekap PDF & Excel) ditunda sementara sesuai instruksi; lanjut langsung ke Sesi 3.  
**Target Waktu:** Jam 9–12 (4 Jam Efektif)  
**Tujuan Sesi 3:** Menambahkan **Peta Sebaran Titik Lokasi Interaktif (Leaflet.js)** berkode warna status kesiapan pada halaman `/monitoring`, serta membangun fitur **Unduh ZIP Agregat per Titik Lokasi dan per Event** lengkap dengan tabel pelacakan `archive_export_jobs`, antrean `GenerateAggregateArchiveJob`, dan pencatatan audit `monitoring_download_logs`.

---

## Tahap 1: Instalasi Leaflet & Skema `archive_export_jobs` (Estimasi: 45 Menit)

1. **Instalasi & Bundling `leaflet` (`package.json`, `resources/js/app.js`, `resources/css/app.css`):**
   * Pasang paket `leaflet` via `npm install leaflet`.
   * Import `leaflet/dist/leaflet.css` pada `resources/css/app.css` dan ekspor `L` (`import L from 'leaflet'; window.L = L;`) pada `resources/js/app.js` agar terkompilasi rapi oleh Vite tanpa ketergantungan script CDN eksternal.

2. **Enum Status Arsip (`app/Enums/ArchiveExportStatus.php`):**
   * `Pending = 'pending'` (*Menunggu Antrean*)
   * `Processing = 'processing'` (*Sedang Dikemas*)
   * `Completed = 'completed'` (*Siap Unduh*)
   * `Failed = 'failed'` (*Gagal*)
   * Helper `label(): string` dan `badgeColor(): string`.

3. **Migrasi & Model `archive_export_jobs`:**
   * Migrasi `database/migrations/2026_12_13_210000_create_archive_export_jobs_table.php`:
     * `id`, `requested_by_user_id` (`foreignId` -> `users.id`, `cascadeOnDelete`)
     * `scope_type` (`string(20)`) — `'location'` atau `'event'`
     * `event_id` (`foreignId` -> `events.id`, `cascadeOnDelete`)
     * `event_location_id` (`foreignId` nullable -> `event_locations.id`, `cascadeOnDelete`)
     * `status` (`string(20)`, default `'pending'`)
     * `file_path` (`string`, nullable), `file_name` (`string`, nullable), `file_size_bytes` (`unsignedBigInteger`, nullable)
     * `error_message` (`text`, nullable), `completed_at` (`timestamp`, nullable), `timestamps`
     * Index `['requested_by_user_id', 'created_at']` dan `['event_id', 'status']`.
   * Model `App\Models\ArchiveExportJob`: relasi `requestedBy()`, `event()`, `eventLocation()`, cast `status` -> `ArchiveExportStatus`, `completed_at` -> `datetime`.

---

## Tahap 2: `ArchiveExportService`, `GenerateAggregateArchiveJob` & Status Kesiapan Peta (Estimasi: 90 Menit)

1. **Perluasan `MonitoringService` untuk Data Peta Sebaran (`app/Services/MonitoringService.php`):**
   * Hitung `readiness_status` tiap titik lokasi:
     * `'ready'` (Hijau): memiliki minimal 1 kegiatan dan seluruh kegiatannya berstatus `approved` (ACC).
     * `'in_progress'` (Biru/Kuning): sudah ada kegiatan (`draft` / `submitted` / `needs_revision`) atau sudah ada absensi/dokumentasi, namun belum semuanya `approved`.
     * `'empty'` (Merah): belum ada kegiatan maupun absensi tercatat.
   * Kembalikan `mapMarkers` pada `buildMonitoringOverview()` untuk seluruh lokasi terfilter yang memiliki `latitude` & `longitude` valid, memuat `id`, `location_code`, `location_name`, `event_code`, `event_name`, `latitude`, `longitude`, `readiness_status`, `readiness_label`, `attendances_total`, `activities_total`, `approved_activities`, dan `pdf_count`.
   * Kembalikan `recentArchiveJobs` milik pengguna atau sesuai filter lokasi/event untuk ditampilkan pada panel daftar unduhan arsip agregat.

2. **Layanan Pengemasan Arsip Agregat (`app/Services/ArchiveExportService.php`):**
   * `requestLocationArchive(User $actor, EventLocation $location, bool $queued = false): ArchiveExportJob`:
     * Validasi izin `monitoring.download` & `hasAccessToEventLocation($location)`.
     * Pastikan lokasi memiliki minimal 1 berkas (PDF Berita Acara, media dokumentasi item, atau foto absensi).
     * Buat baris `ArchiveExportJob` (`scope_type = 'location'`) lalu jalankan `GenerateAggregateArchiveJob::dispatch(...)` (bila `$queued = true`) atau `dispatchSync(...)` (bila immediate).
   * `requestEventArchive(User $actor, Event $event, bool $queued = false): ArchiveExportJob`:
     * Validasi izin `monitoring.download` & akses lokasi dalam event.
     * Pastikan event memiliki minimal 1 berkas pada titik lokasinya.
     * Buat baris `ArchiveExportJob` (`scope_type = 'event'`) lalu jalankan `GenerateAggregateArchiveJob`.
   * `buildArchiveFile(ArchiveExportJob $job): ArchiveExportJob`:
     * Bangun arsip ZIP menggunakan `ZipArchive` di `storage/app/private/aggregate-archives/`:
       * `00-ringkasan-arsip.txt` (metadata Event/Lokasi, ringkasan absensi & status kegiatan).
       * Folder per titik lokasi (`{location_code}-{location_slug}/`):
         * `absensi/` → seluruh foto absensi harian di lokasi tersebut.
         * `kegiatan-{id}-{title_slug}/00-ringkasan-kegiatan.txt`
         * `kegiatan-{id}-{title_slug}/01-berita-acara/...pdf`
         * `kegiatan-{id}-{title_slug}/02-dokumentasi-item/{item_code}-{item_name}/...`
     * Update status menjadi `completed` beserta `file_path`, `file_name`, `file_size_bytes`, dan `completed_at` (atau `failed` + `error_message` bila terjadi error).

3. **Queue Job (`app/Jobs/GenerateAggregateArchiveJob.php`):**
   * Implements `ShouldQueue` (`$tries = 2`, `$timeout = 300`), memanggil `ArchiveExportService::buildArchiveFile($job)`.

4. **Controller & Rute Unduhan (`MonitoringDownloadController` & `routes/web.php`):**
   * `GET /monitoring/locations/{location}/zip` (`monitoring.download.location-zip`) — buat/unduh langsung ZIP titik lokasi & catat log `location_zip`.
   * `GET /monitoring/events/{event}/zip` (`monitoring.download.event-zip`) — buat/unduh langsung ZIP event & catat log `event_zip`.
   * `GET /monitoring/archives/{archiveExportJob}/download` (`monitoring.download.archive-job`) — unduh berkas ZIP dari antrean `archive_export_jobs` berstatus `completed` & catat log `location_zip`/`event_zip`.

---

## Tahap 3: Peta Sebaran Interaktif & Panel Arsip Agregat di `/monitoring` (Estimasi: 60 Menit)

1. **Panel Peta Sebaran Titik Lokasi (`resources/views/livewire/monitoring/index.blade.php`):**
   * Container peta (`wire:ignore`) dengan inisialisasi Alpine.js + `window.L` (Leaflet) dan tile OpenStreetMap + fallback styling rapi bila tile tidak dimuat.
   * Marker lingkaran berwarna (`L.circleMarker`) sesuai `readiness_status`: Hijau (`ready`), Kuning/Biru (`in_progress`), Merah (`empty`), lengkap dengan legenda status dan *auto-fit bounds*.
   * Popup setiap marker memuat info event, kode & nama lokasi, jumlah absensi, jumlah kegiatan & ACC, serta tombol interaktif **Fokus Lokasi** (`$wire.focusLocation(id)`) yang langsung mem-filter ke lokasi tersebut.
   * Listener Livewire event `monitoring-map-updated` agar marker otomatis diperbarui saat pengguna mengubah filter Event, Titik Lokasi, atau pencarian teks.

2. **Tombol & Panel Antrean Arsip ZIP Agregat (`resources/views/livewire/monitoring/index.blade.php`):**
   * Tombol **Unduh ZIP Lokasi** pada header setiap kartu titik lokasi (`route('monitoring.download.location-zip', $location)`).
   * Toolbar aksi arsip tingkat Event saat filter Event dipilih (atau daftar event tersedia):
     * **Unduh ZIP Event** (`route('monitoring.download.event-zip', $selectedEvent)`) untuk unduhan langsung.
     * **Antrekan ZIP Event (Background)** (`wire:click="queueEventArchive($eventId)"`) yang membuat `ArchiveExportJob` di latar belakang, disertai daftar **Antrean & Riwayat Arsip Agregat** lengkap dengan tombol **Proses Sekarang** (jika masih `pending`) dan **Unduh ZIP** (jika `completed`).

---

## Tahap 4: Pengujian Otomatis & Verifikasi Akhir Sesi 3 (Estimasi: 45 Menit)

1. **Feature Test (`tests/Feature/MonitoringMapAndAggregateArchiveTest.php`):**
   * Menguji `mapMarkers` dan `readiness_status` (`ready`, `in_progress`, `empty`) pada `/monitoring` sesuai progres kegiatan tiap lokasi.
   * Menguji tombol/aksi `focusLocation()` memperbarui filter lokasi.
   * Menguji endpoint unduh langsung ZIP agregat **Titik Lokasi** (`monitoring.download.location-zip`) dan **Event** (`monitoring.download.event-zip`), memverifikasi isi `ZipArchive` (ringkasan, foto absensi, PDF Berita Acara, foto & video item dari beberapa kegiatan/lokasi), serta pencatatan `monitoring_download_logs`.
   * Menguji alur antrean `ArchiveExportJob` (`queueEventArchive` + `GenerateAggregateArchiveJob` + unduh via `monitoring.download.archive-job`), termasuk penolakan `403` untuk role tanpa izin `monitoring.download`.
2. **Verifikasi Akhir:**
   * Jalankan `php artisan migrate --force` pada PostgreSQL (`inventaris_db`).
   * Jalankan `npm run build` dan `php artisan view:cache`.
   * Jalankan `php artisan test` dan pastikan seluruh suite lulus 100%.
   * Buat `doc/Tahap3/Riwayat Pengerjaan - Sesi 3.md`.
