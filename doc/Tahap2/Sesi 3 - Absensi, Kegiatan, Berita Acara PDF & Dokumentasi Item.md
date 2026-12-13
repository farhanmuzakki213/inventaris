# Rencana Kerja Detail – Tahap 2, Sesi 3: Absensi Harian, Kegiatan, Berita Acara PDF & Dokumentasi Item

**Referensi:** [PRD Inventaris lanjutan.md](./PRD%20Inventaris%20lanjutan.md) | [Rencana Kerja Tahap 2.md](./Rencana%20Kerja%20Tahap%202.md) | **Sesi Sebelumnya:** [Riwayat Pengerjaan - Sesi 2.md](./Riwayat%20Pengerjaan%20-%20Sesi%202.md)  
**Target Waktu:** Hari 2, Jam 9–13 (5 Jam Efektif)  
**Tujuan Sesi 3:** Membangun alur operasional lapangan untuk **Koordinator** dan **Pengawas**: pengelolaan anggota lapangan (tanpa akun login), absensi harian per orang (**1 foto + koordinat GPS**), pembuatan kegiatan, unggah **Berita Acara (PDF)**, serta unggah **dokumentasi seluruh item per kegiatan (minimal 1 foto + minimal 1 video + GPS)** hingga siap diajukan untuk pemeriksaan Pengawas.

---

## Tahap 0: Pembaruan Konfigurasi Upload & Helper GPS Bersama (Estimasi: 20 Menit)

1. **Pembaruan `config/livewire.php`:**
   * Perbarui `temporary_file_upload.rules` dari `mimes:jpg,jpeg,png,webp,mp4,mov,webm` menjadi `mimes:jpg,jpeg,png,webp,mp4,mov,webm,pdf` agar unggahan **Berita Acara PDF** diterima oleh endpoint upload sementara Livewire.
2. **Komponen/Helper GPS & Upload Alpine.js Bersama:**
   * Siapkan *partial* atau *Alpine data helper* (misal di `resources/views/components/gps-capture-box.blade.php` atau `resources/js/`) yang menggunakan pola HTML5 Geolocation (`navigator.geolocation.getCurrentPosition`) dengan:
     * Deteksi konteks aman (`window.isSecureContext` / HTTPS / `localhost`).
     * Pengambilan `latitude` (8 desimal), `longitude` (8 desimal), `accuracy_m` (meter), dan `captured_at` (ISO timestamp).
     * Tombol **Ambil / Perbarui GPS**, status visual (`locating`, `locked`, `error`), dan pesan diagnostik per kode error Geolocation.
     * Penguncian tombol submit ketika GPS belum terkunci atau proses upload Livewire masih berjalan.

---

## Tahap 1: Manajemen Anggota Lapangan (Koordinator) (Estimasi: 45 Menit)

Mengacu pada **PRD Tahap 2 Bagian 3.2**:

1. **Rute & Guard Akses (`routes/web.php`):**
   * `GET /field-members` (`field-members.index`, middleware `auth`, `verified`, `permission:field-members.manage`).
2. **Komponen Livewire Volt (`resources/views/livewire/field-members/index.blade.php`):**
   * Guard `mount()` dan seluruh aksi mutasi dengan `abort_unless(Auth::user()?->can('field-members.manage'), 403)`.
   * Scoping lokasi otomatis menggunakan `User::accessibleEventLocations(AssignmentRole::Coordinator)` (auto-pilih bila Koordinator hanya memiliki 1 titik lokasi tugas).
   * CRUD Anggota Lapangan (`event_location_id`, `name`, `position_label`, `phone`, `is_active`, `created_by_user_id`):
     * Validasi bahwa `event_location_id` termasuk lokasi tugas Koordinator.
     * Pencarian *case-insensitive* (`LOWER(name) LIKE ?` / `LOWER(position_label) LIKE ?`), filter titik lokasi & status aktif, serta toggle aktif/nonaktif.

---

## Tahap 2: Service & Halaman Absensi Harian (1 Foto + GPS) (Estimasi: 90 Menit)

Mengacu pada **PRD Tahap 2 Bagian 3.2 & 4 (`attendances`)**:

1. **Layanan Atomik (`app/Services/AttendanceService.php`):**
   * Validasi izin `attendances.create` dan akses lokasi:
     * Koordinator: hanya pada lokasi penugasan `AssignmentRole::Coordinator`, boleh mencatat diri sendiri (`subject_type = user`, `user_id = Auth::id()`) atau anggota lapangan aktif milik titik lokasi tersebut (`subject_type = field_member`, `field_member_id`).
     * Pengawas: hanya pada lokasi penugasan `AssignmentRole::Supervisor`, boleh mencatat diri sendiri (`subject_type = user`, `user_id = Auth::id()`).
   * Validasi wajib:
     * **1 foto** (`image`, `mimes:jpg,jpeg,png,webp`, maks. `5120` KB / 5 MB).
     * **Koordinat GPS valid** (`latitude` `-90..90`, `longitude` `-180..180`, `accuracy_m >= 0`, `captured_at`).
     * `attendance_date` (default hari ini `Asia/Jakarta`) & `status` (`present` / `absent` / `permission`).
   * Simpan foto permanen ke disk `public` (`event-attendances/YYYY/MM/{location_code}/{uuid}.{ext}`) dalam `DB::transaction` dengan *cleanup* otomatis file jika transaksi gagal.
   * Mencegah duplikasi/menyediakan update atau aturan 1 entri per subjek per tanggal per titik lokasi (atau izinkan *update/replace* foto jika dicatat ulang pada hari yang sama — pastikan konsisten dan teruji).

2. **Rute & Halaman Livewire Volt (`resources/views/livewire/attendances/index.blade.php`):**
   * Rute `GET /attendances` (`attendances.index`, middleware `auth`, `verified`, `permission:attendances.view`).
   * **Panel Input Absensi (`@can('attendances.create')`):**
     * Pilih Titik Lokasi tugas (otomatis terisi jika hanya 1 lokasi), Tanggal Absensi, Subjek (untuk Koordinator: `Diri Sendiri` atau daftar `Anggota Lapangan`; untuk Pengawas: otomatis `Diri Sendiri`), Status (`Hadir`, `Izin`, `Tidak Hadir`), Catatan opsional, unggah/kamera **1 Foto** (`capture="environment"`) + pratinjau foto, dan tangkap **GPS** otomatis.
   * **Daftar & Pemeriksaan Absensi Harian:**
     * Filter titik lokasi terakses, tanggal, dan jenis subjek (`user` / `field_member`).
     * Menampilkan foto bukti (lightbox/pratinjau), status, waktu rekam, pencatat (`recordedBy`), dan koordinat GPS + tautan Google Maps/OSM (memungkinkan **Pengawas** memeriksa absensi Koordinator dan anggota lapangan di titik lokasinya).

---

## Tahap 3: Service & Halaman Kegiatan, Berita Acara PDF & Dokumentasi Item (Estimasi: 115 Menit)

Mengacu pada **PRD Tahap 2 Bagian 3.3 & 4 (`activities`, `activity_item_documentations`, `item_documentation_media`)**:

1. **Layanan Atomik Kegiatan & Dokumentasi (`app/Services/ActivityDocumentationService.php`):**
   * **`createActivity(...)` / `updateActivity(...)`:**
     * Memastikan user memiliki izin `activities.create` dan akses lokasi sebagai `AssignmentRole::Coordinator`.
     * Menyimpan kegiatan (`title`, `description`, `activity_date`, status awal `draft`).
   * **`uploadBeritaAcaraPdf(...)`:**
     * Hanya diizinkan bila status kegiatan `draft` atau `needs_revision` dan user adalah Koordinator lokasi tersebut.
     * Validasi berkas wajib **PDF** (`mimes:pdf`, `mimetypes:application/pdf`, maks. `10240` KB / 10 MB).
     * Simpan berkas ke disk `public` (`event-activities/{activity_id}/berita-acara/{uuid}.pdf`) dalam `DB::transaction`, hapus berkas PDF lama setelah commit bila diganti.
   * **`saveItemDocumentation(...)`:**
     * Validasi item (`event_location_item_id`) benar-benar milik `event_location_id` kegiatan tersebut.
     * Validasi status kegiatan `draft` atau `needs_revision`.
     * Validasi **minimal 1 foto** (maks. 10 foto, `jpg,jpeg,png,webp`, maks. 5 MB/foto), **minimal 1 video** (maks. 3 video, `mp4,mov,webm`, maks. 30 MB/video — atau mendukung tambah/hapus media per item selama mempertahankan minimal 1 foto + 1 video saat simpan/ajukan), dan **koordinat GPS valid** (`latitude`, `longitude`, `accuracy_m`, `captured_at`).
     * Upsert `activity_item_documentations` berdasarkan `(activity_id, event_location_item_id)` dan simpan baris `item_documentation_media` ke disk `public` (`event-activities/{activity_id}/items/{item_id}/{uuid}.{ext}`) dalam `DB::transaction` dengan *cleanup* file bila gagal.
   * **`submitActivity(...)`:**
     * Validasi izin `activities.submit`, akses Koordinator lokasi, dan status `draft` atau `needs_revision`.
     * **Validasi Kelengkapan Ketat:**
       1. `berita_acara_pdf_path` wajib terisi dan berkas PDF ada di storage.
       2. **Seluruh** item pada `event_location_items` milik titik lokasi tersebut (minimal 1 item harus ada di lokasi) wajib memiliki baris `activity_item_documentations` beserta **minimal 1 media `image`**, **minimal 1 media `video`**, serta `latitude` & `longitude` terisi.
     * Jika tidak lengkap, lempar `ValidationException` dengan daftar item/berkas yang masih kurang.
     * Jika lengkap, ubah status menjadi `submitted`.

2. **Rute & Komponen Livewire Volt:**
   * `GET /activities` (`activities.index`, `permission:activities.view`) — `resources/views/livewire/activities/index.blade.php`:
     * Daftar kegiatan ter-scope akses lokasi pengguna (`accessibleEventLocations()`), filter titik lokasi dan status (`draft`, `submitted`, `needs_revision`, `approved`), indikator kelengkapan item (`X / Y item terdokumentasi`) & status PDF Berita Acara, serta modal/form **Buat Kegiatan Baru** (`@can('activities.create')`).
   * `GET /activities/{activity}` (`activities.show`, `permission:activities.view`) — `resources/views/livewire/activities/show.blade.php`:
     * Guard `mount()` dengan `hasAccessToEventLocation($activity->event_location_id)`.
     * **Bagian 1 — Info Kegiatan & Catatan Revisi:** menampilkan detail kegiatan, badge status, dan banner catatan Pengawas bila berstatus `needs_revision`.
     * **Bagian 2 — Berita Acara PDF:** unggah/ganti berkas PDF (untuk Koordinator saat `draft`/`needs_revision`) dan tautan pratinjau/unduh PDF.
     * **Bagian 3 — Daftar Item Wajib Dokumentasi:** menampilkan seluruh `event_location_items` lokasi tersebut dengan indikator status (`Lengkap` / `Belum Lengkap`), jumlah foto, jumlah video, titik GPS, dan tombol **Dokumentasikan / Perbarui** untuk membuka form/modal per item (upload multi-foto + kamera, upload video + pemutar pratinjau, tangkap GPS otomatis via Alpine.js).
     * **Bagian 4 — Tombol Ajukan ke Pengawas:** memanggil `submitActivity` ketika Berita Acara PDF dan seluruh item telah lengkap.

3. **Pembaruan Pintasan Dashboard (`resources/views/livewire/dashboard/overview.blade.php`):**
   * Tambahkan tombol pintas untuk Koordinator & Pengawas menuju `Anggota Lapangan`, `Absensi Harian`, dan `Kegiatan & Dokumentasi`.

---

## Tahap 4: Pengujian Otomatis & Verifikasi Sesi 3 (Estimasi: 30 Menit)

1. **Feature Test Anggota Lapangan & Absensi (`tests/Feature/AttendanceWorkflowTest.php`):**
   * Menguji Koordinator dapat CRUD anggota lapangan pada lokasi tugasnya dan ditolak `403` pada lokasi lain.
   * Menguji Koordinator dapat mencatat absensi diri sendiri dan anggota lapangan dengan 1 foto + GPS, file foto tersimpan di disk `public`, serta penolakan bila foto atau GPS kosong.
   * Menguji Pengawas dapat mencatat absensi mandiri (1 foto + GPS) dan melihat daftar absensi Koordinator & anggota lapangan pada lokasinya, serta ditolak mencatat absensi anggota lapangan/lokasi lain.

2. **Feature Test Kegiatan, PDF & Dokumentasi Item (`tests/Feature/ActivityDocumentationTest.php`):**
   * Menguji Koordinator membuat kegiatan pada lokasi tugasnya (dan ditolak `403` untuk lokasi lain).
   * Menguji unggah Berita Acara PDF (dan penolakan file non-PDF seperti `.jpg`/`.txt`).
   * Menguji dokumentasi item wajib memiliki minimal 1 foto + minimal 1 video + koordinat GPS (penolakan jika video atau foto atau GPS tidak ada).
   * Menguji tombol/aksi `submitActivity()` ditolak jika baru sebagian item terdokumentasi atau Berita Acara PDF belum diunggah, dan berhasil mengubah status menjadi `submitted` setelah **seluruh item** titik lokasi tersebut terdokumentasi lengkap beserta Berita Acara PDF.

3. **Verifikasi Akhir Sesi 3:**
   * Jalankan `npm run build`.
   * Jalankan `php artisan test` dan pastikan seluruh suite lulus.
