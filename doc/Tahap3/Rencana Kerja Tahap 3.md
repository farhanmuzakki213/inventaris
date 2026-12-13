# Rencana Kerja Tahap 3: Audit Log Revisi & Peningkatan Pelaporan Monitoring

**Tanggal Penyusunan:** 13 Desember 2026  
**Referensi Basis:** [PRD Inventaris lanjutan.md](../Tahap2/PRD%20Inventaris%20lanjutan.md) | [Rencana Kerja Tahap 2.md](../Tahap2/Rencana%20Kerja%20Tahap%202.md) | [Riwayat Pembersihan Tahap 1.md](../Tahap2/Riwayat%20Pembersihan%20Tahap%201.md)  
**Basis Codebase:** Laravel 12, Livewire 4 + Volt + Flux UI, Tailwind CSS v4, Alpine.js, PostgreSQL (`inventaris_db`, 13 migrasi aktif, 46 test lulus)  
**Target Fase:** Tahap 3 – Penguatan Audit Trail & Pelaporan Eksekutif (3 Sesi / 12 Jam Efektif)

---

## 1. Latar Belakang & Tujuan Tahap 3

Pada akhir Tahap 2 dan pembersihan kode Tahap 1, alur inti operasional lapangan (absensi foto+GPS, dokumentasi item foto+video+GPS, Berita Acara PDF, ACC/Revisi Pengawas, serta monitoring & unduhan ZIP per kegiatan) telah berjalan solid. Namun terdapat dua kebutuhan lanjutan yang diprioritaskan untuk mendukung audit **Inspektorat**, pelaporan **Pimpinan BKN & PPK**, serta kemudahan kerja **Koordinator & Pengawas**:

1. **Riwayat Log Revisi & Aktivitas (*Activity Audit Log*):**
   * Saat ini kolom `review_notes` dan `reviewed_at` pada tabel `activities` hanya menyimpan keputusan terakhir, sehingga catatan revisi putaran sebelumnya tertimpa ketika kegiatan diajukan ulang atau di-ACC.
   * Tahap 3 menambahkan pencatatan riwayat kronologis penuh (*append-only audit trail*) untuk setiap perubahan status, catatan revisi, unggah ulang PDF, dan persetujuan akhir, sekaligus mencatat log unduhan bukti pada modul monitoring.
2. **Pelaporan, Ekspor & Pengalaman Monitoring:**
   * Menambahkan ekspor laporan rekap formal dalam format **Excel (`.xlsx`)** dan **PDF** per Event / per Titik Lokasi, fitur **Generate Draft Berita Acara PDF** bagi Koordinator, **Peta Sebaran Titik Lokasi Interaktif** pada halaman `/monitoring`, serta **Unduh ZIP Agregat per Titik Lokasi dan per Event** (dengan dukungan *background queue* agar aman dari timeout untuk paket media berukuran besar).

---

## 2. Kebutuhan Paket Tambahan

1. **Ekspor PDF (`barryvdh/laravel-dompdf`):** Untuk merender laporan rekapitulasi monitoring (Event / Titik Lokasi) dan draft Berita Acara kegiatan berformat PDF.
2. **Ekspor Excel (`openspout/openspout`):** Pustaka ringan dan cepat (kompatibel PHP 8.2+ dengan ekstensi `zip` dan `xml` yang sudah aktif) untuk menghasilkan berkas `.xlsx` multi-sheet tanpa membebani memori.
3. **Peta Interaktif (`leaflet` via npm/Vite):** Visualisasi geospasial titik lokasi event pada halaman `/monitoring` menggunakan koordinat `latitude`/`longitude` dari `event_locations`.

---

## 3. Pembagian Rencana Kerja (3 Sesi / 12 Jam Efektif)

### Sesi 1 (Jam 1–4): Riwayat Log Revisi & Audit Aktivitas (*Activity Audit Log*)
**Rincian:** [Sesi 1 - Riwayat Log Revisi & Audit Aktivitas.md](./Sesi%201%20-%20Riwayat%20Log%20Revisi%20%26%20Audit%20Aktivitas.md)
**Fokus:** Memastikan seluruh siklus pengajuan, revisi berulang, persetujuan ACC, dan aktivitas penting terdokumentasi secara kronologis dan tidak saling menimpa.

1. **Skema Database & Model Baru:**
   * Migrasi `create_activity_review_logs_table`:
     * `id`, `activity_id` (`cascadeOnDelete`), `actor_user_id` (`nullOnDelete`)
     * `action` (`string(40)`) — enum `ActivityAuditAction`: `created`, `berita_acara_uploaded`, `item_documented`, `submitted`, `resubmitted`, `revision_requested`, `approved`
     * `from_status` (`string(32)`, nullable), `to_status` (`string(32)`, nullable)
     * `notes` (`text`, nullable), `metadata` (`json`, nullable), `created_at` (`timestamp`)
     * Index pada `['activity_id', 'created_at']`.
   * Migrasi `create_monitoring_download_logs_table` (untuk jejak audit Inspektorat):
     * `id`, `user_id` (`nullOnDelete`), `event_id` (nullable), `event_location_id` (nullable), `activity_id` (nullable), `download_type` (`berita_acara_pdf`, `item_media`, `attendance_photo`, `activity_zip`, `location_zip`, `event_zip`, `report_pdf`, `report_xlsx`), `file_name`, `ip_address` (nullable), `created_at`.
   * Model `ActivityReviewLog` & `MonitoringDownloadLog` beserta relasi `auditLogs()` pada model `Activity`.
2. **Integrasi Otomatis di Layer Service:**
   * Perbarui `ActivityDocumentationService`: catat log `created`, `berita_acara_uploaded`, `submitted` (saat dari `draft`), dan `resubmitted` (saat dari `needs_revision`).
   * Perbarui `ActivityReviewService`: catat log `revision_requested` (menyimpan catatan revisi secara permanen) dan `approved` (menyimpan catatan ACC).
   * Perbarui `MonitoringDownloadController`: catat log unduhan ke `monitoring_download_logs`.
3. **Antarmuka Timeline Audit Log:**
   * Tambahkan komponen/partial timeline kronologis yang dipakai bersama di:
     * `/activities/{activity}` (Koordinator melihat histori revisi & pengajuan ulang).
     * `/reviews/{activity}` (Pengawas membandingkan catatan revisi putaran sebelumnya dengan perbaikan Koordinator).
     * `/monitoring` modal detail bukti + bagian ringkas riwayat unduhan (untuk Inspektorat, Pimpinan BKN, PPK, Administrator).
4. **Pengujian Otomatis (`tests/Feature/ActivityAuditLogTest.php`):**
   * Uji siklus revisi ganda (`draft` → `submitted` → `needs_revision` #1 → `resubmitted` → `needs_revision` #2 → `resubmitted` → `approved`) dan verifikasi seluruh catatan log tersimpan utuh berurutan tanpa tertimpa.
   * Uji pencatatan log unduhan pada `monitoring_download_logs`.

---

### Sesi 2 (Jam 5–8): Ekspor Rekap PDF & Excel + Draft Berita Acara Otomatis *(Ditunda / Dilewati)*
**Status:** Dilewati sementara sesuai prioritas pengerjaan; fokus langsung dialihkan ke Sesi 3.
**Fokus:** Menyediakan output pelaporan resmi siap cetak/olah untuk Pimpinan BKN, Inspektorat, dan PPK serta mempermudah Koordinator menyusun draft Berita Acara.

1. **Instalasi Paket & Konfigurasi:**
   * Pasang `barryvdh/laravel-dompdf` dan `openspout/openspout` via Composer.
2. **Layanan Pelaporan (`app/Services/ReportExportService.php`):**
   * **`exportEventOrLocationExcel(User $actor, ?int $eventId, ?int $locationId)`:**
     * Menghasilkan berkas `.xlsx` multi-sheet:
       * *Sheet 1 — Ringkasan Titik Lokasi:* Event, Kode & Nama Lokasi, Koordinator, Pengawas, jumlah absensi, jumlah kegiatan, persentase kelengkapan item, status ACC.
       * *Sheet 2 — Rekap Absensi Harian:* Tanggal, Lokasi, Nama Subjek, Tipe (`Pengguna`/`Anggota Lapangan`), Status (`Hadir`/`Izin`/`Tidak Hadir`), Pencatat, Koordinat GPS, Waktu Rekam.
       * *Sheet 3 — Rekap Kegiatan & Audit ACC:* Judul Kegiatan, Lokasi, Tanggal, Kelengkapan Item (`X/Y`), Status PDF, Status Akhir, Pemeriksa, Jumlah Putaran Revisi, Catatan Terakhir.
   * **`exportEventOrLocationPdf(User $actor, ?int $eventId, ?int $locationId)`:**
     * Merender template Blade PDF (`resources/views/reports/monitoring-summary-pdf.blade.php`) berisi ringkasan KPI, tabel progres absensi per lokasi, serta tabel status kegiatan, dokumentasi item, dan ACC.
   * **`generateDraftBeritaAcaraPdf(User $actor, Activity $activity)`:**
     * Khusus Koordinator (`activities.create`) pada lokasi tugasnya: merender template Blade (`resources/views/reports/draft-berita-acara-pdf.blade.php`) berisi kop kegiatan, daftar petugas hadir pada tanggal kegiatan, daftar item terdokumentasi beserta label kondisi & koordinat GPS, serta blok tanda tangan Koordinator & Pengawas agar dapat dicetak, ditandatangani, lalu diunggah sebagai Berita Acara resmi.
3. **Endpoint & Tombol UI:**
   * Tambahkan rute unduhan `monitoring.download.report-xlsx` & `monitoring.download.report-pdf` (proteksi `permission:monitoring.download`) pada `MonitoringDownloadController` dan tombol ekspor di `/monitoring` (mengikuti filter Event & Titik Lokasi yang sedang aktif).
   * Tambahkan rute `activities.draft-berita-acara` (proteksi `permission:activities.create` + `Coordinator` lokasi) dan tombol **Unduh Draft Berita Acara (PDF)** di `/activities/{activity}`.
4. **Pengujian Otomatis (`tests/Feature/ReportExportTest.php`):**
   * Uji unduhan `.xlsx` dan validasi isi sheet menggunakan reader `OpenSpout`.
   * Uji unduhan laporan rekap PDF dan draft Berita Acara PDF (`application/pdf` non-kosong), serta penolakan `403` untuk role yang tidak berwenang.

---

### Sesi 3 (Jam 9–12): Peta Sebaran Interaktif & Unduh ZIP Agregat Event/Lokasi
**Rincian:** [Sesi 3 - Peta Sebaran Interaktif & Unduh ZIP Agregat Event-Lokasi.md](./Sesi%203%20-%20Peta%20Sebaran%20Interaktif%20%26%20Unduh%20ZIP%20Agregat%20Event-Lokasi.md)
**Fokus:** Memberikan visualisasi geospasial progres seluruh titik lokasi serta paket unduhan arsip menyeluruh per Titik Lokasi maupun per Event secara skalabel.

1. **Peta Sebaran Titik Lokasi Interaktif di `/monitoring`:**
   * Pasang `leaflet` melalui npm (`package.json`) dan bundle CSS/JS-nya lewat Vite (`resources/js/app.js` / `resources/css/app.css`).
   * Perluas `MonitoringService::buildMonitoringOverview()` untuk menghitung `readiness_status` tiap titik lokasi (`ready` / hijau, `in_progress` / kuning-biru, `empty` / merah) serta menyertakan payload marker JSON (nama lokasi, kode, koordinat, ringkasan absensi, progres kegiatan & ACC).
   * Tambahkan panel **Peta Sebaran Titik Lokasi** di atas daftar kartu lokasi pada `/monitoring`: klik marker menampilkan popup ringkas dan tombol **Fokus ke Lokasi** yang otomatis mem-filter atau menggulir ke kartu lokasi terkait.
2. **Unduh ZIP Agregat per Titik Lokasi & per Event (`ArchiveExportService` & Queue Job):**
   * Skema tabel `archive_export_jobs`:
     * `id`, `requested_by_user_id` (`cascadeOnDelete`), `scope_type` (`location` / `event`), `event_id`, `event_location_id` (nullable), `status` (`pending`, `processing`, `completed`, `failed`), `file_path` (nullable), `file_size_bytes` (nullable), `error_message` (nullable), `completed_at` (nullable), `timestamps`.
   * Job antrean `GenerateAggregateArchiveJob` (menggunakan `QUEUE_CONNECTION` / tabel `jobs` Laravel; mendukung eksekusi sinkron untuk ukuran kecil atau *background queue* untuk paket Event besar):
     * Menyusun struktur folder ZIP rapi: `{event_code}/{location_code}/absensi/...` + `{location_code}/kegiatan-{id}/00-ringkasan.txt`, `01-berita-acara.pdf`, `02-dokumentasi-item/...`.
   * Endpoint & UI pada `/monitoring`:
     * Tombol **Buat & Unduh ZIP Lokasi** pada header tiap kartu titik lokasi dan **Buat & Unduh ZIP Event** pada toolbar filter event, disertai daftar status antrean arsip (*Siap Unduh* / *Sedang Diproses*) dan pembersihan otomatis file arsip kedaluwarsa.
3. **Pengujian Otomatis & Verifikasi Akhir Tahap 3 (`tests/Feature/MonitoringMapAndAggregateArchiveTest.php`):**
   * Uji payload marker peta dan status kesiapan titik lokasi (`ready`, `in_progress`, `empty`) pada `/monitoring`.
   * Uji pembuatan dan pengunduhan ZIP agregat tingkat Titik Lokasi dan tingkat Event (memverifikasi struktur folder dan isi `ZipArchive`), termasuk proteksi `403`.
   * Verifikasi akhir: `php artisan migrate --force`, `npm run build`, dan seluruh suite `php artisan test`.

---

## 4. Kriteria Keberhasilan Tahap 3

1. Setiap pengajuan, catatan revisi berulang, perbaikan Koordinator, dan ACC Pengawas tercatat permanen dalam `activity_review_logs` dan dapat dilihat di halaman Koordinator, Pengawas, serta Monitoring Inspektorat/Pimpinan/PPK.
2. Setiap unduhan bukti dan laporan pada `/monitoring` tercatat pada `monitoring_download_logs`.
3. Pimpinan BKN, Inspektorat, PPK, dan Administrator dapat mengekspor laporan rekap **Excel (`.xlsx`)** dan **PDF** sesuai filter Event/Titik Lokasi, melihat **Peta Sebaran Titik Lokasi** berkode warna status, serta mengunduh arsip **ZIP Agregat per Lokasi maupun per Event**.
4. Koordinator dapat mengunduh **Draft Berita Acara PDF** terisi otomatis dari data absensi dan checklist item kegiatannya sebagai bahan cetak/tanda tangan sebelum mengunggah PDF resmi.
