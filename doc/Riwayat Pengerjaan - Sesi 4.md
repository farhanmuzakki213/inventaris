# Riwayat Pengerjaan – Hari 2, Sesi 4: Riwayat Audit, Detail Bukti & Verifikasi

**Tanggal Pengerjaan:** 12 Desember 2026  
**Referensi:** [PRD Inventaris.md](./PRD%20Inventaris.md) | [Sesi 4 - Riwayat Audit, Detail Bukti & Deployment Demo.md](./Sesi%204%20-%20Riwayat%20Audit%2C%20Detail%20Bukti%20%26%20Deployment%20Demo.md)  
**Sesi Sebelumnya:** [Riwayat Pengerjaan - Sesi 3.md](./Riwayat%20Pengerjaan%20-%20Sesi%203.md)  
**Status:** Selesai & Terverifikasi (Lingkup Aplikasi & Pengujian Otomatis; Uji Manual Browser & Deployment Demo HTTPS ditunda sesuai permintaan)  

---

## 1. Ringkasan Eksekusi

Sesi 4 telah menyelesaikan halaman daftar riwayat & audit transaksi beserta filter multi-kriteria, modal detail bukti visual (galeri foto + lightbox, pemutar video HTML5, info petugas, koordinat GPS, jarak Haversine ke titik cabang, tautan Google Maps & OpenStreetMap), fitur verifikasi bukti oleh PIC/Admin (`movements.verify`), serta pengujian otomatis lengkap.

---

## 2. Rincian Perubahan & File Terkait

### 2.1 Skema & Model Verifikasi Bukti
* **[database/migrations/2026_12_12_235000_add_verification_columns_to_stock_movements_table.php](../database/migrations/2026_12_12_235000_add_verification_columns_to_stock_movements_table.php):**
  * Menambahkan kolom nullable `verified_by` (`foreignId` ke `users`, `nullOnDelete`), `verified_at` (`timestamp`), dan `verification_notes` (`text`) pada tabel `stock_movements`.
* **[app/Models/StockMovement.php](../app/Models/StockMovement.php):**
  * Menambahkan `verified_by`, `verified_at`, dan `verification_notes` ke `$fillable` serta cast `verified_at => 'datetime'`.
  * Menambahkan relasi `verifiedBy()`, helper `isVerified()`, dan `distanceFromLocationMeters()` untuk menghitung perkiraan jarak Haversine dari koordinat referensi lokasi master.

### 2.2 Rute, Navigasi & Tautan Cepat
* **[routes/web.php](../routes/web.php):**
  * Menambahkan rute `movements.index` (`/movements`) dengan middleware `auth`, `verified`, dan `permission:movements.view`.
* **[resources/views/components/layouts/app/sidebar.blade.php](../resources/views/components/layouts/app/sidebar.blade.php):**
  * Menambahkan menu **Riwayat Transaksi** di bawah `@can('movements.view')`.
* **[resources/views/livewire/dashboard/overview.blade.php](../resources/views/livewire/dashboard/overview.blade.php) & [resources/views/livewire/movements/create.blade.php](../resources/views/livewire/movements/create.blade.php):**
  * Menambahkan tombol cepat **Riwayat Transaksi** serta tautan langsung pada banner konfirmasi transaksi berhasil.

### 2.3 Halaman Riwayat & Modal Detail Audit Bukti
* **[resources/views/livewire/movements/index.blade.php](../resources/views/livewire/movements/index.blade.php):**
  * **Guard Akses & Scoping:** Melindungi `mount()`, `openDetail()`, dan `verifySelectedMovement()` dengan `abort_unless` pada permission (`movements.view` / `movements.verify`) dan `User::hasAccessToLocation()`.
  * **Filter Multi-Kriteria:** Pencarian *case-insensitive* (`LOWER(...) LIKE ?`) pada `reference_number`, `item.sku`, `item.name`, dan `user.name`; filter lokasi terakses; filter jenis (`IN` / `OUT`); filter rentang tanggal (`dateFrom` – `dateTo`, timezone `Asia/Jakarta`); tombol reset filter; eager loading `with(['location', 'item', 'user', 'verifiedBy'])` + `withCount(['imageEvidences', 'videoEvidences'])`; dan pagination (`15` baris).
  * **Modal Detail Audit:** Menampilkan detail transaksi, identitas petugas, koordinat GPS, akurasi (`± m`), jarak perkiraan ke titik cabang, tautan Google Maps & OpenStreetMap, galeri foto & pemutar `<video controls>` beserta *lightbox* Alpine.js dan tautan unduh, serta form verifikasi bukti untuk pengguna berizin `movements.verify`.

### 2.4 Perbaikan Bug URL Asset Bukti Media
* **Masalah:** Penggunaan awal `Storage::disk('public')->url(...)` menghasilkan URL statis berbasis `APP_URL=http://localhost` (tanpa port), sehingga saat aplikasi dijalankan lewat `php artisan serve` (`127.0.0.1:8000` / `localhost:8000`) akses foto & video bukti gagal dengan `net::ERR_CONNECTION_REFUSED`.
* **Solusi:** Mengubah pembangkitan URL foto dan video pada [resources/views/livewire/movements/index.blade.php](../resources/views/livewire/movements/index.blade.php) menjadi `asset('storage/'.ltrim($file_path, '/'))` agar otomatis mengikuti skema, host, port, dan *base path* dari request yang sedang aktif.

### 2.5 Pengujian Otomatis
* **[tests/Feature/MovementHistoryAuditTest.php](../tests/Feature/MovementHistoryAuditTest.php):**
  * Menguji redirect guest ke `/login` dan *location scoping* pada `/movements` untuk `operator` (`GDG-JKT`), `location-admin` (`GDG-JKT` + `CBG-BDG`), dan `super-admin` (semua lokasi).
  * Menguji penolakan `403 Forbidden` saat `openDetail()` dipanggil untuk transaksi milik lokasi yang tidak ditugaskan.
  * Menguji filter lokasi, jenis transaksi (`IN`/`OUT`), rentang tanggal, pencarian teks, dan `resetFilters()`.
  * Menguji tampilan metadata petugas, koordinat GPS, URL bukti foto & video, tautan Google Maps dan OpenStreetMap pada modal detail, serta verifikasi bahwa URL asset mengikuti host dan port request aktif (`http://127.0.0.1:8000/storage/...` alih-alih `http://localhost/storage/...`).
  * Menguji aksi `verifySelectedMovement()` oleh `location-admin` beserta penolakan `403` untuk `operator`.

---

## 3. Hasil Verifikasi Akhir Sesi 4

1. **Migrasi PostgreSQL (`php artisan migrate --force` & `migrate:status`):** Seluruh **11 file migrasi** berstatus `Ran` di database `inventaris_db` (`127.0.0.1:5434`).
2. **Suite Pengujian (`php artisan test`):**
   * Seluruh **49 test lulus (249 assertions)** pada environment `phpunit.xml` (SQLite `:memory:`), termasuk 6 test baru pada `MovementHistoryAuditTest`.
3. **Build Aset Frontend (`npm run build`):** Sukses menghasilkan bundle Vite terbaru (`public/build/manifest.json`) dalam 1.04s.

---

## 4. Lingkup yang Dikecualikan / Ditunda

Sesuai instruksi pengerjaan Sesi 4, dua bagian berikut tidak dijalankan pada sesi ini:
1. **Tahap 3 Nomor 2:** Daftar uji manual ujung-ke-ujung di browser.
2. **Tahap 4:** Persiapan & *deployment* ke lingkungan demo ber-HTTPS.
