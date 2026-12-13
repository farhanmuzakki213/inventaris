# Riwayat Pengerjaan – Tahap 2, Sesi 3: Absensi Harian, Kegiatan, Berita Acara PDF & Dokumentasi Item

**Tanggal Pengerjaan:** 13 Desember 2026  
**Referensi:** [PRD Inventaris lanjutan.md](./PRD%20Inventaris%20lanjutan.md) | [Rencana Kerja Tahap 2.md](./Rencana%20Kerja%20Tahap%202.md) | [Sesi 3 - Absensi, Kegiatan, Berita Acara PDF & Dokumentasi Item.md](./Sesi%203%20-%20Absensi%2C%20Kegiatan%2C%20Berita%20Acara%20PDF%20%26%20Dokumentasi%20Item.md)  
**Sesi Sebelumnya:** [Riwayat Pengerjaan - Sesi 2.md](./Riwayat%20Pengerjaan%20-%20Sesi%202.md)  
**Status:** Selesai & Terverifikasi  

---

## 1. Ringkasan Eksekusi

Sesi 3 Tahap 2 telah menyelesaikan seluruh alur operasional lapangan bagi **Koordinator** dan **Pengawas**: pembaruan konfigurasi unggah sementara Livewire agar mendukung PDF, helper tangkap GPS & penyimpanan publik bersama, pengelolaan Anggota Lapangan tanpa akun login, Absensi Harian wajib **1 foto + koordinat GPS**, serta manajemen Kegiatan, unggah **Berita Acara PDF**, dan unggah **dokumentasi seluruh item** wajib (**minimal 1 foto + minimal 1 video + koordinat GPS**) sebelum diajukan untuk pemeriksaan Pengawas.

---

## 2. Rincian Perubahan & File Terkait

### 2.1 Konfigurasi Upload & Helper Bersama
* **[config/livewire.php](../../config/livewire.php):**
  * Menambahkan `pdf` ke `temporary_file_upload.rules` (`mimes:jpg,jpeg,png,webp,mp4,mov,webm,pdf`, `max:30720`).
* **[app/Services/Concerns/HandlesGpsAndPublicStorage.php](../../app/Services/Concerns/HandlesGpsAndPublicStorage.php):**
  * Trait bersama untuk validasi/normalisasi koordinat GPS (`validateAndNormalizeGps`), penyimpanan file ke disk `public` (`storePublicFile`), dan pembersihan berkas otomatis (`deletePublicFiles`).
* **[resources/views/components/gps-capture-box.blade.php](../../resources/views/components/gps-capture-box.blade.php):**
  * Komponen UI + Alpine.js tangkap GPS (`navigator.geolocation`) yang dapat dipakai ulang pada form Absensi Harian dan Dokumentasi Item.

### 2.2 Manajemen Anggota Lapangan & Absensi Harian
* **[resources/views/livewire/field-members/index.blade.php](../../resources/views/livewire/field-members/index.blade.php):**
  * Halaman CRUD Anggota Lapangan (tanpa akun login) khusus Koordinator (`permission:field-members.manage`), di-scope ke lokasi penugasan `AssignmentRole::Coordinator`.
* **[app/Services/AttendanceService.php](../../app/Services/AttendanceService.php):**
  * Layanan pencatatan absensi harian atomik (`DB::transaction`) dengan kewajiban **1 foto** (`jpg/jpeg/png/webp`, maks. 5 MB) dan **koordinat GPS**, mendukung Koordinator (diri sendiri & anggota lapangan aktif di lokasinya) dan Pengawas (diri sendiri di lokasinya), lengkap dengan *cleanup* file bila gagal.
* **[resources/views/livewire/attendances/index.blade.php](../../resources/views/livewire/attendances/index.blade.php):**
  * Form absensi harian dengan kamera/unggah foto, pratinjau langsung, tangkap GPS otomatis, serta daftar riwayat absensi ter-scope lokasi penugasan lengkap dengan *lightbox* foto dan tautan Google Maps/OpenStreetMap untuk pemeriksaan Pengawas.

### 2.3 Kegiatan, Berita Acara PDF & Dokumentasi Seluruh Item
* **[app/Services/ActivityDocumentationService.php](../../app/Services/ActivityDocumentationService.php):**
  * `createActivity()`: membuat kegiatan `draft` pada lokasi penugasan Koordinator.
  * `uploadBeritaAcaraPdf()`: memvalidasi dan menyimpan berkas **Berita Acara PDF** (`application/pdf`) ke disk `public`, serta menghapus PDF lama setelah diganti.
  * `saveItemDocumentation()`: menyimpan/memperbarui dokumentasi per item (`activity_item_documentations` + `item_documentation_media`) dengan kewajiban **minimal 1 foto**, **minimal 1 video**, dan **koordinat GPS**.
  * `submitActivity()` & `completenessSummary()`: memverifikasi bahwa Berita Acara PDF sudah terunggah dan **seluruh item** pada `event_location_items` lokasi tersebut sudah terdokumentasi lengkap sebelum status diubah menjadi `submitted`.
* **[resources/views/livewire/activities/index.blade.php](../../resources/views/livewire/activities/index.blade.php) & [resources/views/livewire/activities/show.blade.php](../../resources/views/livewire/activities/show.blade.php):**
  * Halaman daftar kegiatan (filter lokasi, status, pencarian teks, ringkasan kelengkapan item & PDF) dan halaman detail kegiatan untuk mengunggah Berita Acara PDF, mendokumentasikan setiap item (multi-foto, multi-video, pemutar video pratinjau, GPS), menampilkan catatan revisi Pengawas bila berstatus `needs_revision`, serta tombol **Ajukan ke Pengawas**.
* **[routes/web.php](../../routes/web.php) & [resources/views/livewire/dashboard/overview.blade.php](../../resources/views/livewire/dashboard/overview.blade.php):**
  * Menambahkan rute `field-members.index` (`/field-members`), `attendances.index` (`/attendances`), `activities.index` (`/activities`), dan `activities.show` (`/activities/{activity}`), serta tombol pintas dashboard.

### 2.4 Pengujian Otomatis
* **[tests/Feature/AttendanceWorkflowTest.php](../../tests/Feature/AttendanceWorkflowTest.php):**
  * Menguji CRUD anggota lapangan & *location scoping* Koordinator, penolakan `403` untuk non-Koordinator, pencatatan absensi diri sendiri & anggota lapangan (1 foto + GPS), penolakan foto/GPS kosong, serta akses Pengawas mencatat absensi mandiri dan melihat daftar absensi lokasinya.
* **[tests/Feature/ActivityDocumentationTest.php](../../tests/Feature/ActivityDocumentationTest.php):**
  * Menguji pembuatan kegiatan ter-scope lokasi, penolakan upload non-PDF untuk Berita Acara, kewajiban min. 1 foto + min. 1 video + GPS per item, penolakan `submitForReview()` jika baru sebagian item terdokumentasi, dan pengajuan sukses menjadi `submitted` setelah PDF + seluruh item lengkap.

---

## 3. Hasil Verifikasi Akhir Sesi 3

1. **Build Aset Frontend (`npm run build`):** Sukses (`public/build/manifest.json`) dalam 1.13s.
2. **Suite Pengujian (`php artisan test`):** Seluruh **60 test lulus (571 assertions)** pada `phpunit.xml` (SQLite `:memory:`), mencakup seluruh suite Tahap 1 serta Tahap 2 Sesi 1, Sesi 2, dan Sesi 3.
