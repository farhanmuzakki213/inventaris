# Rencana Kerja Detail – Tahap 3, Sesi 1: Riwayat Log Revisi & Audit Aktivitas (*Activity Audit Log*)

**Referensi:** [Rencana Kerja Tahap 3.md](./Rencana%20Kerja%20Tahap%203.md) | [PRD Inventaris lanjutan.md](../Tahap2/PRD%20Inventaris%20lanjutan.md)  
**Target Waktu:** Jam 1–4 (4 Jam Efektif)  
**Tujuan Sesi 1:** Membangun sistem pencatatan histori kronologis (*append-only audit trail*) untuk setiap aktivitas, revisi berulang, pengajuan ulang, persetujuan ACC, serta jejak unduhan bukti monitoring agar seluruh riwayat tetap utuh dan dapat diaudit oleh Pengawas, Koordinator, Pimpinan BKN, Inspektorat, PPK, dan Administrator.

---

## Tahap 1: Skema Database, Enum & Model Audit Log (Estimasi: 45 Menit)

1. **Enum Aksi Audit (`app/Enums/ActivityAuditAction.php`):**
   * `Created = 'created'` (*Kegiatan Dibuat*)
   * `BeritaAcaraUploaded = 'berita_acara_uploaded'` (*Berita Acara PDF Diunggah*)
   * `ItemDocumented = 'item_documented'` (*Dokumentasi Item Disimpan*)
   * `Submitted = 'submitted'` (*Diajukan ke Pengawas*)
   * `Resubmitted = 'resubmitted'` (*Diajukan Ulang Setelah Revisi*)
   * `RevisionRequested = 'revision_requested'` (*Diminta Revisi oleh Pengawas*)
   * `Approved = 'approved'` (*Disetujui (ACC) Pengawas*)
   * Helper `label(): string` dan `badgeColor(): string`.

2. **Migrasi Tabel `activity_review_logs` (`database/migrations/2026_12_13_200000_create_activity_review_logs_table.php`):**
   * `id` (primary key)
   * `activity_id` (`foreignId` -> `activities.id`, `cascadeOnDelete`)
   * `actor_user_id` (`foreignId` nullable -> `users.id`, `nullOnDelete`)
   * `action` (`string(40)`)
   * `from_status` (`string(32)`, nullable)
   * `to_status` (`string(32)`, nullable)
   * `notes` (`text`, nullable)
   * `metadata` (`json`, nullable)
   * `created_at` (`timestamp`)
   * Index pada `['activity_id', 'created_at']`.

3. **Migrasi Tabel `monitoring_download_logs` (`database/migrations/2026_12_13_200010_create_monitoring_download_logs_table.php`):**
   * `id` (primary key)
   * `user_id` (`foreignId` nullable -> `users.id`, `nullOnDelete`)
   * `event_id` (`foreignId` nullable -> `events.id`, `nullOnDelete`)
   * `event_location_id` (`foreignId` nullable -> `event_locations.id`, `nullOnDelete`)
   * `activity_id` (`foreignId` nullable -> `activities.id`, `nullOnDelete`)
   * `download_type` (`string(40)`) — misal `berita_acara_pdf`, `item_media`, `attendance_photo`, `activity_zip`
   * `file_name` (`string`)
   * `ip_address` (`string(45)`, nullable)
   * `created_at` (`timestamp`)
   * Index pada `['event_location_id', 'created_at']` dan `['user_id', 'created_at']`.

4. **Model Eloquent (`app/Models/`):**
   * `ActivityReviewLog`: `UPDATED_AT = null`, casts `action` (`ActivityAuditAction`), `from_status`/`to_status` (`ActivityStatus`), `metadata` (`array`), `created_at` (`datetime`); relasi `activity()` dan `actor()`.
   * `MonitoringDownloadLog`: `UPDATED_AT = null`, casts `created_at` (`datetime`); relasi `user()`, `event()`, `eventLocation()`, `activity()`.
   * Perbarui `App\Models\Activity`: tambahkan relasi `auditLogs(): HasMany` (urut `created_at` desc, `id` desc).

---

## Tahap 2: Integrasi Pencatatan Otomatis pada Service & Controller (Estimasi: 75 Menit)

1. **`app/Services/ActivityDocumentationService.php`:**
   * `createActivity()`: catat log `ActivityAuditAction::Created` (`to_status = draft`) dalam `DB::transaction`.
   * `uploadBeritaAcaraPdf()`: catat log `ActivityAuditAction::BeritaAcaraUploaded` (`from_status` & `to_status` tetap status saat ini, `metadata` berisi `file_path`).
   * `saveItemDocumentation()`: catat log `ActivityAuditAction::ItemDocumented` dalam transaksi penyimpanan dokumentasi item (`notes` menyebut kode/nama item, `metadata` memuat `item_id`, `item_code`, jumlah foto & video).
   * `submitActivity()`: bungkus pembaruan status + pencatatan log dalam `DB::transaction`; tentukan `Resubmitted` bila status sebelumnya `needs_revision` atau `Submitted` bila dari `draft`.

2. **`app/Services/ActivityReviewService.php`:**
   * `approveActivity()`: catat log `ActivityAuditAction::Approved` (`from_status = submitted`, `to_status = approved`, `notes` catatan ACC jika diisi) di dalam `DB::transaction`.
   * `requestRevision()`: catat log `ActivityAuditAction::RevisionRequested` (`from_status = submitted`, `to_status = needs_revision`, `notes` catatan revisi wajib) di dalam `DB::transaction`.

3. **`app/Http/Controllers/MonitoringDownloadController.php`:**
   * Tambahkan helper internal `recordDownloadLog(...)` untuk mencatat setiap unduhan sukses pada endpoint `beritaAcara`, `media`, `attendancePhoto`, dan `activityZip` ke tabel `monitoring_download_logs`.

4. **`app/Services/MonitoringService.php`:**
   * Sertakan `recentDownloadLogs` (ter-scope filter event/lokasi dan pencarian aktif) pada hasil `buildMonitoringOverview()` untuk ditampilkan di halaman `/monitoring`.

---

## Tahap 3: Komponen Timeline Audit & Pembaruan Tampilan UI (Estimasi: 75 Menit)

1. **Komponen Blade Bersama (`resources/views/components/activity-audit-timeline.blade.php`):**
   * Menerima koleksi `logs` (`ActivityReviewLog` dengan `actor`) dan menampilkan timeline kronologis berisi badge aksi (`ActivityAuditAction::label()` & `badgeColor()`), transisi status (`from_status` → `to_status`), nama aktor + role, waktu (`Asia/Jakarta` WIB), dan catatan (`notes`).

2. **Integrasi pada 3 Halaman Utama:**
   * **Koordinator ([activities/show.blade.php](../../resources/views/livewire/activities/show.blade.php)):** tampilkan panel **Riwayat Aktivitas & Revisi** di bawah daftar item agar Koordinator dapat melihat histori setiap putaran revisi dan pengajuan ulang.
   * **Pengawas ([reviews/show.blade.php](../../resources/views/livewire/reviews/show.blade.php)):** tampilkan panel **Riwayat Pemeriksaan & Aktivitas** sehingga Pengawas dapat memeriksa catatan revisi sebelumnya dan kapan Koordinator memperbaiki berkas.
   * **Monitoring ([monitoring/index.blade.php](../../resources/views/livewire/monitoring/index.blade.php)):**
     * Tampilkan `<x-activity-audit-timeline>` di dalam modal detail bukti (`openActivityDetail`).
     * Tampilkan panel **Riwayat Unduhan Bukti Terbaru** agar Inspektorat, Pimpinan BKN, PPK, dan Administrator dapat memantau aktivitas unduhan PDF, media, foto absensi, dan paket ZIP.

---

## Tahap 4: Pengujian Otomatis & Verifikasi Sesi 1 (Estimasi: 45 Menit)

1. **Feature Test Audit Log (`tests/Feature/ActivityAuditLogTest.php`):**
   * Menguji siklus revisi ganda (`draft` → `submitted` → `needs_revision` #1 → perbaiki item/PDF → `resubmitted` → `needs_revision` #2 → `resubmitted` → `approved`) dan memverifikasi seluruh entri `activity_review_logs` (termasuk catatan revisi #1 dan #2) tersimpan utuh tanpa tertimpa.
   * Menguji timeline audit log tampil pada halaman `/activities/{activity}`, `/reviews/{activity}`, dan modal detail `/monitoring`.
   * Menguji pencatatan `monitoring_download_logs` saat mengunduh Berita Acara PDF, media item, foto absensi, dan arsip ZIP, serta tampilannya pada halaman `/monitoring`.
2. **Verifikasi Akhir:**
   * Jalankan `php artisan migrate --force` pada PostgreSQL (`inventaris_db`).
   * Jalankan `npm run build`.
   * Jalankan `php artisan view:cache` dan `php artisan test` serta pastikan 100% suite lulus.
   * Buat `doc/Tahap3/Riwayat Pengerjaan - Sesi 1.md`.
