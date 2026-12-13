# Rencana Kerja Detail – Tahap 2, Sesi 4: Pemeriksaan Pengawas (ACC/Revisi) & Monitoring Unduhan

**Referensi:** [PRD Inventaris lanjutan.md](./PRD%20Inventaris%20lanjutan.md) | [Rencana Kerja Tahap 2.md](./Rencana%20Kerja%20Tahap%202.md) | **Sesi Sebelumnya:** [Riwayat Pengerjaan - Sesi 3.md](./Riwayat%20Pengerjaan%20-%20Sesi%203.md)  
**Target Waktu:** Hari 2, Jam 14–16 (3 Jam Efektif)  
**Tujuan Sesi 4:** Menyelesaikan alur pemeriksaan kegiatan oleh **Pengawas** (**ACC** / **Revisi** berdasarkan perbandingan Berita Acara PDF, dokumentasi foto/video/GPS seluruh item, dan ringkasan absensi), memastikan alur perbaikan & pengajuan ulang **Koordinator** untuk kegiatan berstatus `needs_revision`, serta membangun halaman **Monitoring & Unduhan** per Event dan Titik Lokasi untuk **Pimpinan BKN, Inspektorat, PPK, dan Administrator** (termasuk unduhan berkas individual dan arsip ZIP per kegiatan).

---

## Tahap 0: Audit Kesiapan & Kontrak Antar-Komponen (Estimasi: 15 Menit)

1. **Verifikasi Kontrak yang Sudah Ada dari Sesi 1–3:**
   * **Navigasi Sidebar ([sidebar.blade.php](../../resources/views/components/layouts/app/sidebar.blade.php)):** Sudah menyiapkan `@can('activities.review')` menuju `route('reviews.index')` (`reviews.*`) dan `@can('monitoring.view')` menuju `route('monitoring.index')` (`monitoring.*`).
   * **RBAC ([RolePermissionSeeder.php](../../database/seeders/RolePermissionSeeder.php)):**
     * `activities.review` dimiliki oleh `pengawas`.
     * `monitoring.view` dan `monitoring.download` dimiliki oleh `pimpinan-bkn`, `inspektorat`, `ppk`, dan `administrator`.
   * **Service Sesi 3 ([ActivityDocumentationService.php](../../app/Services/ActivityDocumentationService.php)):**
     * `uploadBeritaAcaraPdf()`, `saveItemDocumentation()`, dan `submitActivity()` sudah mengizinkan status `draft` maupun `needs_revision` untuk diedit/diajukan ulang oleh Koordinator lokasi terkait.
     * `completenessSummary()` sudah menyediakan metrik kelengkapan item dan status PDF per kegiatan.
2. **Verifikasi Ekstensi PHP `zip`:**
   * Pastikan kelas `ZipArchive` tersedia di PHP runtime (`8.2.12`) untuk pembuatan paket arsip ZIP per kegiatan pada fitur unduhan monitoring.

---

## Tahap 1: Service Pemeriksaan Pengawas & Alur Revisi Koordinator (Estimasi: 45 Menit)

Mengacu pada **PRD Tahap 2 Bagian 3.4 & 4 (`activities`)**:

1. **Layanan Pemeriksaan Kegiatan (`app/Services/ActivityReviewService.php`):**
   * **`approveActivity(User $supervisor, Activity $activity, ?string $notes = null): Activity`:**
     * Guard otorisasi:
       1. Wajib memiliki izin `activities.review` (`AuthorizationException` jika gagal).
       2. Wajib ditugaskan sebagai `AssignmentRole::Supervisor` pada `$activity->event_location_id` via `User::hasAccessToEventLocation(..., AssignmentRole::Supervisor)`.
     * Validasi status & kelengkapan:
       1. Status `$activity` wajib `ActivityStatus::Submitted` (tolak `draft`, `needs_revision`, atau `approved` dengan `ValidationException`).
       2. Verifikasi ulang via `ActivityDocumentationService::completenessSummary($activity)` bahwa `is_ready_to_submit === true` (Berita Acara PDF ada di disk `public` + seluruh item titik lokasi lengkap min. 1 foto, min. 1 video, dan GPS) untuk mencegah ACC atas data yang tidak lengkap.
     * Mutasi dalam `DB::transaction`:
       * Set `status = ActivityStatus::Approved`, `reviewed_by_user_id = $supervisor->id`, `reviewed_at = now()`, dan `review_notes` (isi trim catatan jika ada, atau `null` bila dikosongkan).
   * **`requestRevision(User $supervisor, Activity $activity, string $notes): Activity`:**
     * Guard otorisasi sama seperti `approveActivity()` (`activities.review` + `AssignmentRole::Supervisor` pada lokasi kegiatan).
     * Validasi status: hanya kegiatan berstatus `ActivityStatus::Submitted` yang dapat dikembalikan untuk revisi.
     * Validasi catatan: `$notes` (setelah `trim`) **wajib diisi** (minimal 5 karakter, maksimal 2000 karakter) agar Koordinator mendapat alasan revisi yang jelas.
     * Mutasi dalam `DB::transaction`:
       * Set `status = ActivityStatus::NeedsRevision`, `reviewed_by_user_id = $supervisor->id`, `reviewed_at = now()`, `review_notes = $trimmedNotes`.
2. **Penyelarasan Alur Perbaikan Koordinator (`ActivityDocumentationService` & `activities.show`):**
   * Verifikasi bahwa saat kegiatan berstatus `needs_revision`, Koordinator di titik lokasi terkait dapat:
     1. Melihat banner catatan revisi Pengawas (`review_notes`, `reviewedBy->name`, `reviewed_at`) pada halaman `/activities/{activity}`.
     2. Memperbarui/mengganti **Berita Acara PDF** maupun **dokumentasi item** (menambah/menghapus foto/video, memperbarui koordinat GPS).
     3. Mengajukan ulang (`submitActivity()`) sehingga status kembali ke `submitted` dan siap diperiksa ulang oleh Pengawas (hingga di-ACC).

---

## Tahap 2: Halaman Pemeriksaan Pengawas (`/reviews` & `/reviews/{activity}`) (Estimasi: 50 Menit)

Mengacu pada **PRD Tahap 2 Bagian 2 & 3.4**:

1. **Rute Pemeriksaan Pengawas (`routes/web.php`):**
   * `GET /reviews` (`reviews.index`, middleware `auth`, `verified`, `permission:activities.review`).
   * `GET /reviews/{activity}` (`reviews.show`, middleware `auth`, `verified`, `permission:activities.review`).
2. **Daftar Kegiatan untuk Diperiksa (`resources/views/livewire/reviews/index.blade.php`):**
   * Guard `mount()` dengan `abort_unless(Auth::user()?->can('activities.review'), 403)`.
   * Scope query ke lokasi tugas `AssignmentRole::Supervisor` milik Pengawas (`accessibleEventLocations(AssignmentRole::Supervisor)`).
   * Filter titik lokasi tugas, status (`submitted` default atau semua status), dan pencarian teks *case-insensitive* (`LOWER(title) LIKE ?`).
   * Tampilkan ringkasan antrean (Menunggu Pemeriksaan / `submitted`, Perlu Revisi / `needs_revision`, Disetujui / `approved`), progres kelengkapan item (`X / Y item`), status PDF Berita Acara, serta tombol **Periksa Kegiatan** menuju `/reviews/{activity}`.
3. **Halaman Detail Pemeriksaan Kegiatan (`resources/views/livewire/reviews/show.blade.php`):**
   * Guard `mount(Activity $activity)` dan seluruh aksi (`approve()`, `requestRevision()`) dengan:
     * `abort_unless(Auth::user()?->can('activities.review'), 403)`
     * `abort_unless(Auth::user()->hasAccessToEventLocation($activity->event_location_id, AssignmentRole::Supervisor), 403)`
   * **Panel 1 — Ringkasan Kegiatan & Status Pemeriksaan:** Info Event, Titik Lokasi, pembuat (Koordinator), tanggal kegiatan, badge status, dan riwayat catatan review sebelumnya (jika pernah direvisi).
   * **Panel 2 — Ringkasan Absensi Harian Lokasi:** Menampilkan daftar/ringkasan absensi harian pada titik lokasi & tanggal kegiatan (atau tanggal terbaru di lokasi tersebut) mencakup Pengawas, Koordinator, dan Anggota Lapangan beserta foto bukti dan tautan koordinat GPS (dengan tautan ke `/attendances` untuk rincian lengkap).
   * **Panel 3 — Pemeriksaan Berita Acara PDF:** Pratinjau PDF tertanam (`<iframe>` / `<object>` responsif) + tombol buka tab baru & unduh PDF, agar Pengawas dapat membandingkan langsung isi Berita Acara terhadap bukti dokumentasi item.
   * **Panel 4 — Dokumentasi Seluruh Item:** Daftar seluruh `event_location_items` lokasi tersebut beserta status kelengkapan, catatan Koordinator, koordinat GPS (`latitude`, `longitude`, akurasi `± m`, tautan Google Maps & OpenStreetMap), galeri foto (dengan modal lightbox Alpine.js), dan pemutar `<video controls>` untuk setiap video bukti.
   * **Panel 5 — Panel Keputusan Pengawas (tampil aktif saat status `submitted`):**
     * Input `review_notes` (opsional untuk ACC, wajib diisi untuk Revisi).
     * Tombol **ACC Kegiatan** (`approve()`) → memanggil `ActivityReviewService::approveActivity()`.
     * Tombol **Kembalikan untuk Revisi** (`requestRevision()`) → memanggil `ActivityReviewService::requestRevision()`.

---

## Tahap 3: Service & Halaman Monitoring + Unduhan (`/monitoring` & Download Endpoints) (Estimasi: 60 Menit)

Mengacu pada **PRD Tahap 2 Bagian 3.5 & Keputusan Arsitektur (ZIP per kegiatan + unduh individual)**:

1. **Layanan Agregasi & Arsip Monitoring (`app/Services/MonitoringService.php`):**
   * **Query Terkelompok per Event & Titik Lokasi (`buildLocationMonitoringData(...)`):**
     * Mendukung filter `event_id` (opsional), `event_location_id` (opsional), dan pencarian teks *case-insensitive* (`LOWER(location_name) LIKE ?` / `LOWER(location_code) LIKE ?`).
     * Untuk setiap `EventLocation`:
       1. **Info Petugas:** daftar Koordinator dan Pengawas yang ditugaskan.
       2. **Progres Absensi:** total entri absensi tercatat (terperinci berdasarkan Pengawas, Koordinator, dan Anggota Lapangan, jumlah hadir/izin/tidak hadir, daftar entri terbaru lengkap dengan foto, status, dan koordinat GPS).
       3. **Progres Dokumentasi Item:** jumlah item wajib (`event_location_items`), rincian kegiatan di lokasi tersebut, serta per kegiatan: jumlah item terdokumentasi lengkap (`completed_items / total_items`) + persentase kelengkapan.
       4. **Progres Berita Acara & ACC:** status unggah PDF Berita Acara (`has_pdf`) serta rekap status kegiatan (`draft`, `submitted`, `needs_revision`, `approved`).
   * **Pembuatan Arsip ZIP per Kegiatan (`createActivityZipArchive(Activity $activity): string`):**
     * Menggunakan `ZipArchive` PHP untuk membungkus seluruh berkas yang ada di disk `public`:
       * `01-berita-acara/{location_code}-{activity_id}-berita-acara.pdf` (jika ada).
       * `02-dokumentasi-item/{item_code}-{item_name}/foto-...` & `video-...` untuk seluruh media dokumentasi item.
       * `00-ringkasan-kegiatan.txt` (atau `.json`) berisi metadata event, titik lokasi, status ACC, catatan review, daftar absensi di tanggal kegiatan, dan koordinat GPS per item.
     * Simpan sementara pada `storage/app/private/temp-zips/` (atau `sys_get_temp_dir()`), pastikan folder dibuat aman, dan hapus otomatis setelah respons dikirim (`deleteFileAfterSend(true)`).
     * Jika tidak ada berkas sama sekali untuk diarsipkan, lempar `ValidationException` yang informatif (atau tetap sertakan `00-ringkasan-kegiatan.txt` hanya jika diminta; lebih aman wajib ada minimal 1 berkas media/PDF atau beri pesan jelas bila kegiatan belum punya berkas).

2. **Controller & Rute Unduhan Terproteksi (`app/Http/Controllers/MonitoringDownloadController.php` & `routes/web.php`):**
   * Middleware: `['auth', 'verified', 'permission:monitoring.download']` (dan pengecekan `$user->hasAccessToEventLocation(...)`).
   * Endpoint unduhan individual & arsip:
     * `GET /monitoring/activities/{activity}/berita-acara` (`monitoring.download.berita-acara`) — unduh Berita Acara PDF dengan nama berkas rapi (`berita-acara-{location_code}-{activity_id}.pdf`).
     * `GET /monitoring/media/{media}` (`monitoring.download.media`) — unduh satu berkas foto/video dari `ItemDocumentationMedia`.
     * `GET /monitoring/attendances/{attendance}/photo` (`monitoring.download.attendance-photo`) — unduh foto bukti absensi harian.
     * `GET /monitoring/activities/{activity}/zip` (`monitoring.download.activity-zip`) — unduh paket arsip ZIP lengkap satu kegiatan (`kegiatan-{location_code}-{activity_id}.zip`).

3. **Halaman Monitoring & Unduhan (`resources/views/livewire/monitoring/index.blade.php`):**
   * Rute `GET /monitoring` (`monitoring.index`, middleware `auth`, `verified`, `permission:monitoring.view`).
   * Guard `mount()` dengan `abort_unless(Auth::user()?->can('monitoring.view'), 403)`.
   * **Filter:** Pilih Event, Titik Lokasi, dan pencarian teks *case-insensitive*.
   * **Ringkasan KPI Atas:** Total Titik Lokasi, Total Absensi Tercatat, Total Kegiatan, Kegiatan Berstatus `ACC (approved)` vs `Menunggu ACC / Revisi`.
   * **Kartu / Seksi per Titik Lokasi Event:**
     * Header lokasi + daftar Koordinator & Pengawas.
     * **Tab / Blok 1 — Progres Absensi Harian:** ringkasan jumlah hadir Pengawas/Koordinator/Anggota Lapangan + daftar foto & GPS + tombol unduh foto (`@can('monitoring.download')`).
     * **Tab / Blok 2 — Progres Kegiatan, Dokumentasi Item & Berita Acara:** tabel/daftar kegiatan di lokasi tersebut dengan progress bar item (`X / Y item`), status PDF Berita Acara, badge status ACC (`draft`/`submitted`/`needs_revision`/`approved`), tombol **Lihat Detail Bukti** (modal pratinjau foto, video, koordinat GPS, dan catatan review tanpa hak mutasi data), tombol unduh Berita Acara PDF, tombol unduh media individual, dan tombol **Unduh ZIP Kegiatan** (`@can('monitoring.download')`).
   * **Prinsip Read-Only:** Tidak ada tombol tambah, edit, hapus, atau ubah status untuk `pimpinan-bkn`, `inspektorat`, dan `ppk`.

4. **Pembaruan Pintasan Dashboard (`resources/views/livewire/dashboard/overview.blade.php`):**
   * Tambahkan tombol cepat `@can('activities.review')` menuju `route('reviews.index')` (*Pemeriksaan Pengawas*).
   * Tambahkan tombol cepat `@can('monitoring.view')` menuju `route('monitoring.index')` (*Monitoring & Unduhan*).

---

## Tahap 4: Pengujian Otomatis & Verifikasi Akhir Tahap 2 (Estimasi: 45 Menit)

1. **Feature Test Pemeriksaan Pengawas & Siklus Revisi (`tests/Feature/ActivityReviewWorkflowTest.php`):**
   * Menguji Pengawas dapat membuka `/reviews` dan `/reviews/{activity}` hanya untuk titik lokasi yang ditugaskan (`PKU-01`) dan ditolak `403` untuk lokasi lain (`PKU-02`).
   * Menguji penolakan `403` untuk role non-Pengawas (`koordinator`, `administrator`, `pimpinan-bkn`, `inspektorat`, `ppk`) pada rute `/reviews` dan aksi review.
   * Menguji **Revisi (`needs_revision`)**: wajib mengisi catatan revisi (gagal jika kosong), status berubah ke `needs_revision` dengan `reviewed_by_user_id` & `review_notes` tersimpan.
   * Menguji **Perbaikan oleh Koordinator**: kegiatan berstatus `needs_revision` dapat diperbarui (ganti PDF / tambah foto-video dokumentasi item) lalu diajukan ulang menjadi `submitted` oleh Koordinator.
   * Menguji **ACC (`approved`)**: Pengawas menyetujui kegiatan berstatus `submitted`, status berubah menjadi `approved`, dan Koordinator tidak dapat mengubah lagi kegiatan yang sudah `approved`.

2. **Feature Test Monitoring & Unduhan (`tests/Feature/MonitoringDashboardAndDownloadTest.php`):**
   * Menguji akses halaman `/monitoring` untuk `pimpinan-bkn`, `inspektorat`, `ppk`, dan `administrator`, serta penolakan `403` untuk `koordinator` dan `pengawas`.
   * Menguji tampilan progres per titik lokasi event (`PKU-01` vs `PKU-02`) mencakup progres absensi, kelengkapan dokumentasi item, status Berita Acara PDF, dan status ACC.
   * Menguji filter Event dan Titik Lokasi pada halaman `/monitoring`.
   * Menguji seluruh endpoint unduhan (`monitoring.download.berita-acara`, `monitoring.download.media`, `monitoring.download.attendance-photo`, dan `monitoring.download.activity-zip`) berhasil mengembalikan respons `200 OK` dengan header download yang benar, isi arsip ZIP valid (dapat dibuka `ZipArchive` dan memuat PDF + foto + video + ringkasan), serta ditolak `403` untuk role tanpa izin `monitoring.download`.

3. **Verifikasi Akhir Menyeluruh (Acceptance Criteria PRD Tahap 2):**
   * Pastikan migrasi PostgreSQL (`inventaris_db`, `127.0.0.1:5434`) dan seeder (`RolePermissionSeeder`, `UserSeeder`, `EventDemoSeeder`) sinkron dan bersih.
   * Jalankan `npm run build` dan pastikan aset Vite terkompilasi tanpa error.
   * Jalankan seluruh suite pengujian (`php artisan test`) dan pastikan seluruh test (Tahap 1 + Tahap 2 Sesi 1–4) lulus 100%.
   * Buat dokumen [Riwayat Pengerjaan - Sesi 4.md](./Riwayat%20Pengerjaan%20-%20Sesi%204.md) setelah implementasi Sesi 4 selesai dan terverifikasi.
