# Riwayat Pengerjaan – Hari 2, Sesi 3: Form Transaksi Masuk/Keluar & Tangkap GPS

**Tanggal Pengerjaan:** 12 Desember 2026  
**Referensi:** [PRD Inventaris.md](./PRD%20Inventaris.md) | [Sesi 3 - Form Transaksi Masuk-Keluar & Tangkap GPS.md](./Sesi%203%20-%20Form%20Transaksi%20Masuk-Keluar%20%26%20Tangkap%20GPS.md)  
**Sesi Sebelumnya:** [Riwayat Pengerjaan - Sesi 2.md](./Riwayat%20Pengerjaan%20-%20Sesi%202.md)  
**Status:** Selesai & Terverifikasi  

---

## 1. Ringkasan Eksekusi

Sesi 3 telah menyelesaikan seluruh fitur pencatatan transaksi **Barang Masuk (`IN`)** dan **Barang Keluar (`OUT`)** secara atomik dengan unggahan multi-foto & video pendek beserta pratinjau langsung, penangkapan koordinat GPS perangkat melalui HTML5 Geolocation API (`Alpine.js`), serta pembaruan saldo stok berbasis *row-level locking* (`lockForUpdate()`) dan `DB::transaction()`.

---

## 2. Rincian Perubahan & File Terkait

### 2.1 Layanan Transaksi Stok Atomik
* **[app/Services/StockMovementService.php](../app/Services/StockMovementService.php):**
  * Memvalidasi izin `movements.create`, akses lokasi aktif pengguna (`User::hasAccessToLocation(..., onlyActive: true)`), keberadaan barang, validitas koordinat GPS (`latitude` `-90..90`, `longitude` `-180..180`), serta kewajiban minimal 1 foto bukti.
  * Menjalankan mutasi dalam `DB::transaction(..., attempts: 3)` dengan *row-level locking* (`lockForUpdate()`) pada `item_stocks`.
  * Menggunakan *savepoint* nested transaction saat inisialisasi baris `ItemStock` pertama untuk transaksi `IN` agar aman terhadap konflik *unique constraint* `(location_id, item_id)` di PostgreSQL.
  * Menggunakan perhitungan desimal presisi (`bcadd`, `bcsub`, `bccomp` skala 2 desimal) dan menolak transaksi `OUT` apabila stok kurang atau `0,00`.
  * Menghasilkan nomor referensi unik berformat `MOV-YYYYMMDD-XXXXXX` (zona waktu `Asia/Jakarta`).
  * Memindahkan media bukti dari disk sementara Livewire ke disk `public` (`storage/app/public/evidences/YYYY/MM/{reference_number}/{uuid}.{ext}`) dan mencatat baris di `movement_evidences`, lengkap dengan mekanisme penghapusan otomatis (*cleanup*) bila transaksi gagal sebelum commit.

### 2.2 Rute, Navigasi & Dashboard
* **[routes/web.php](../routes/web.php):**
  * Menambahkan rute `movements.create` (`/movements/create`) dengan middleware `auth`, `verified`, dan `permission:movements.create`.
* **[resources/views/components/layouts/app/sidebar.blade.php](../resources/views/components/layouts/app/sidebar.blade.php):**
  * Menambahkan menu navigasi **Catat Transaksi** di bawah `@can('movements.create')`.
* **[resources/views/livewire/dashboard/overview.blade.php](../resources/views/livewire/dashboard/overview.blade.php):**
  * Menambahkan tombol cepat **Catat Transaksi** pada header dashboard (`@can('movements.create')`) dan memperbarui teks *empty state* tabel stok.

### 2.3 Form Transaksi Livewire Volt & Integrasi GPS Alpine.js
* **[resources/views/livewire/movements/create.blade.php](../resources/views/livewire/movements/create.blade.php):**
  * **Guard Akses:** Melindungi `mount()` dan `submit()` dengan `abort_unless(Auth::user()?->can('movements.create'), 403)` serta verifikasi `hasAccessToLocation($locationId, onlyActive: true)`.
  * **Form Transaksi:** Pilihan jenis `IN` / `OUT`, dropdown lokasi ter-scope aktif (otomatis terisi bila pengguna hanya memiliki 1 lokasi aktif), pilihan barang (`SKU — Nama Barang (satuan)`), info **Saldo Stok Tersedia** secara *real-time*, peringatan dini bila jumlah `OUT` melebihi stok, input jumlah desimal (`min:0.01`, maks. 2 angka desimal), dan catatan opsional.
  * **Bukti Foto & Video:** Mendukung unggah multi-foto bertahap (`newPhotos` → `photos`, wajib min. 1 maks. 10 foto, `jpg/jpeg/png/webp`, maks. 5 MB/foto) dengan tombol kamera (`capture="environment"`) maupun pilih file perangkat, video pendek opsional (`mp4/mov/webm`, maks. 30 MB), *progress bar* upload Livewire, serta pratinjau foto & pemutar video langsung beserta tombol hapus sebelum submit.
  * **Tangkap GPS (`navigator.geolocation`):** Mengambil koordinat `latitude`, `longitude`, `accuracy` (meter), dan `captured_at` secara otomatis saat halaman dibuka maupun via tombol refresh manual, memeriksa konteks aman HTTPS/`localhost`, menampilkan pesan diagnostik spesifik per kode error Geolocation, dan mengunci tombol **Simpan Transaksi** sampai GPS terkunci, minimal 1 foto terunggah, dan tidak ada upload yang sedang berjalan.
  * **Umpan Balik Hasil:** Menampilkan banner konfirmasi berisi nomor referensi `MOV-...`, jumlah bukti, koordinat GPS, dan saldo stok terbaru, lalu mereset input form dan memicu penyegaran koordinat GPS (`gps-refresh-requested`).

### 2.4 Pengujian Otomatis
* **[tests/Feature/StockMovementTransactionTest.php](../tests/Feature/StockMovementTransactionTest.php):**
  * Menguji otorisasi rute & aksi Livewire (`guest` redirect, `location-admin` ditolak `403`, `operator` & `super-admin` diizinkan).
  * Menguji auto-seleksi lokasi `operator` (`GDG-JKT`) serta penolakan `403` untuk lokasi lain (`CBG-SBY`) maupun lokasi nonaktif.
  * Menguji alur Barang Masuk (`IN`) dengan 2 foto + 1 video + koordinat GPS, verifikasi file tersimpan di disk `public`, dan akumulasi saldo pada transaksi `IN` berikutnya.
  * Menguji alur Barang Keluar (`OUT`) yang mengurangi saldo akurat hingga `0.00`, serta penolakan stok kurang tanpa meninggalkan record `stock_movements` maupun *orphan file*.
  * Menguji validasi foto wajib, batas ukuran foto (> 5 MB) & video (> 30 MB), tipe MIME tidak valid (`.pdf`), dan koordinat GPS kosong / di luar rentang.

---

## 3. Hasil Verifikasi Akhir Sesi 3

1. **Build Aset Frontend (`npm run build`):** Sukses (`public/build/manifest.json` ter-build dalam 1.88s).
2. **Status Migrasi PostgreSQL (`php artisan migrate:status`):** Seluruh **10 file migrasi** berstatus `Ran` pada database `inventaris_db` (`127.0.0.1:5434`).
3. **Suite Pengujian (`php artisan test`):**
   * Seluruh **43 test lulus (206 assertions)** pada environment testing `phpunit.xml` (SQLite `:memory:`), mencakup seluruh suite Sesi 1, Sesi 2, dan 5 test komprehensif baru pada `StockMovementTransactionTest`.

---

## 4. Catatan Teknis untuk Pengembangan Sesi 4 (Riwayat Audit & Deployment Demo)

1. **Penyimpanan Bukti Media:** Seluruh berkas bukti tersimpan di disk `public` (`storage/app/public/evidences/YYYY/MM/{reference_number}/...`) dan siap ditampilkan pada halaman/modal detail riwayat transaksi Sesi 4 via `Storage::url($evidence->file_path)` (melalui symlink `public/storage`).
2. **Uji Manual Browser Ber-HTTPS:** Pengujian HTML5 Geolocation dan kamera perangkat seluler pada kondisi nyata perlu dilakukan saat Sesi 4 melalui `localhost` atau lingkungan demo ber-HTTPS (sesuai PRD Bagian 5.2 & 6).
3. **Akses Riwayat & Verifikasi (`location-admin`):** Untuk halaman riwayat transaksi Sesi 4, perhatikan bahwa `super-admin`, `location-admin`, dan `operator` sama-sama memiliki permission `movements.view` dengan *location scoping* via `User::accessibleLocationIds()`.
