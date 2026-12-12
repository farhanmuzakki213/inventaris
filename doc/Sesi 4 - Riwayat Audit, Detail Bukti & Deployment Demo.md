# Rencana Kerja Detail – Hari 2, Sesi 4: Riwayat Audit, Detail Bukti & Deployment Demo

**Referensi:** [PRD Inventaris.md](./PRD%20Inventaris.md) | [Riwayat Pengerjaan - Sesi 1.md](./Riwayat%20Pengerjaan%20-%20Sesi%201.md) | [Riwayat Pengerjaan - Sesi 2.md](./Riwayat%20Pengerjaan%20-%20Sesi%202.md) | [Riwayat Pengerjaan - Sesi 3.md](./Riwayat%20Pengerjaan%20-%20Sesi%203.md)  
**Sesi Sebelumnya:** [Sesi 3 - Form Transaksi Masuk-Keluar & Tangkap GPS.md](./Sesi%203%20-%20Form%20Transaksi%20Masuk-Keluar%20%26%20Tangkap%20GPS.md)  
**Target Waktu:** Jam 14–16 (3 Jam Efektif)  
**Tujuan Sesi 4:** Menyediakan halaman log & audit riwayat transaksi berbasis Livewire Volt + Flux UI dengan filter lokasi, jenis transaksi, dan tanggal serta modal/halaman detail bukti (pratinjau foto, pemutar video, info petugas, waktu, dan tautan koordinat peta), melaksanakan pengujian skenario ujung-ke-ujung (*end-to-end*), dan menyiapkan *deployment* ke lingkungan demo ber-HTTPS.

---

## Prasyarat & Konteks Hasil Sesi 1–3

1. **Data Transaksi & Bukti Media Siap Diaudit:** `StockMovementService` telah mencatat `stock_movements` lengkap beserta `movement_evidences` pada disk `public` (`storage/app/public/evidences/YYYY/MM/{reference_number}/...`) yang tersaji melalui `public/storage`.
2. **RBAC & Location Scoping:**
   - Peran `super-admin`, `location-admin`, dan `operator` sama-sama memiliki permission `movements.view`.
   - Pembatasan lokasi wajib menggunakan `User::accessibleLocations()` / `User::accessibleLocationIds()` dan `User::hasAccessToLocation()`.
   - `location-admin` juga memiliki permission `movements.verify` dan `movements.adjust`.
3. **Kompatibilitas Query PostgreSQL & SQLite:** Pencarian teks di Livewire wajib memakai `LOWER(kolom) LIKE ?` (bukan `ILIKE` atau `LIKE` sensitif huruf besar/kecil) agar perilaku identik antara PostgreSQL produksi dan SQLite `:memory:` pada PHPUnit.

---

## Tahap 1: Rute, Navigasi & Halaman Daftar Riwayat Transaksi (Estimasi: 45–60 Menit)

1. **Penataan Rute & Navigasi:**
   - Tambahkan rute di `routes/web.php` dalam grup `middleware(['auth', 'verified'])`:
     - `Volt::route('movements', 'movements.index')->middleware('permission:movements.view')->name('movements.index');`
   - Tambahkan menu navigasi **Riwayat Transaksi** pada `resources/views/components/layouts/app/sidebar.blade.php` di dalam `@can('movements.view')`.
   - Tambahkan tombol cepat menuju `route('movements.index')` pada:
     - Header atau kartu ringkasan `resources/views/livewire/dashboard/overview.blade.php` (`@can('movements.view')`),
     - Banner konfirmasi sukses transaksi pada `resources/views/livewire/movements/create.blade.php` agar petugas dapat langsung meninjau riwayat transaksi yang baru dicatat.

2. **Komponen Daftar Riwayat (`resources/views/livewire/movements/index.blade.php`):**
   - **Guard Keamanan:** Panggil `abort_unless(Auth::user()?->can('movements.view'), 403)` pada `mount()` dan method aksi Livewire.
   - **Location Scoping Ketat:**
     - Ambil daftar lokasi terakses dari `$user->accessibleLocations()->orderBy('name')->get()`.
     - Jika user memilih filter `$locationFilter`, pastikan ID lokasi tersebut benar-benar termasuk dalam `$accessibleIds` sebelum diterapkan ke query (abaikan/tolak bila di luar akses user).
     - Jika `$accessibleIds` kosong (akun belum ditugaskan ke lokasi mana pun), kembalikan hasil kosong secara aman.
   - **Filter & Pencarian Multi-Kriteria:**
     - **Pencarian Teks (`search`):** Cari berdasarkan `reference_number`, `item.sku`, `item.name`, atau `user.name` dengan `LOWER(...) LIKE ?` (gunakan `wire:model.live.debounce.300ms="search"`).
     - **Filter Lokasi (`locationFilter`):** `Semua Lokasi Terakses` atau lokasi spesifik (auto-terpilih bila user hanya memiliki 1 lokasi? Bisa disediakan opsi default `"Semua Lokasi Terakses"` atau auto-pilih bila hanya 1 lokasi, konsisten dengan dashboard).
     - **Filter Jenis (`typeFilter`):** `Semua`, `IN` (`Barang Masuk`), `OUT` (`Barang Keluar`).
     - **Filter Rentang Tanggal (`dateFrom`, `dateTo`):** Filter `created_at` (atau `captured_at`) menggunakan batas awal/akhir hari pada timezone aplikasi (`Asia/Jakarta`), dilengkapi tombol `"Reset Filter"` dan `$this->resetPage()` pada setiap hook `updated*()`.
   - **Optimasi Query & Tampilan Tabel:**
     - Gunakan eager loading `with(['location', 'item', 'user'])` dan `withCount(['imageEvidences', 'videoEvidences'])` serta `paginate(15)` agar ringan di PostgreSQL.
     - Kolom tabel:
       1. Nomor Referensi (`MOV-...`) + badge `MovementType` (`IN` hijau / `OUT` amber),
       2. Waktu Transaksi (`created_at` dan ringkasan `captured_at`),
       3. Lokasi (`code — name`),
       4. Barang (`sku — name`) & Jumlah (`quantity` + `unit`),
       5. Petugas (`user.name`),
       6. Ringkasan Bukti (badge jumlah foto & indikator ada/tidaknya video),
       7. Koordinat singkat + tombol aksi **Detail Bukti**.

---

## Tahap 2: Modal / Panel Detail Audit Bukti, Media & Tautan Peta (Estimasi: 45–60 Menit)

1. **Tampilan Detail Transaksi (`openDetail(int $movementId)` pada `movements.index`):**
   - **Validasi Akses Per Baris:** Saat `openDetail($movementId)` dipanggil, ambil `StockMovement::with(['location', 'item', 'user', 'evidences'])->findOrFail($movementId)` dan wajib cek `abort_unless($user->can('movements.view') && $user->hasAccessToLocation($movement->location_id), 403)` agar payload Livewire `/livewire/update` tidak dapat digunakan untuk mengintip transaksi lokasi lain.
   - **Metadata Audit Lengkap:**
     - Nomor referensi, badge tipe transaksi, lokasi, barang, jumlah + satuan, catatan transaksi.
     - Identitas petugas (`user.name`, `user.email`), waktu pencatatan server (`created_at`), dan waktu tangkap GPS perangkat (`captured_at`).
   - **Galeri Pratinjau Foto (`imageEvidences`):**
     - Render grid foto menggunakan `Storage::disk('public')->url($evidence->file_path)` (lengkapi pengecekan `Storage::disk('public')->exists(...)` untuk fallback aman bila file terhapus manual).
     - Tampilkan nama/ukuran file (`KB`) dan fitur klik untuk memperbesar foto (*lightbox* ringan menggunakan Alpine.js) serta tautan buka gambar ukuran penuh di tab baru.
   - **Pemutar Video (`videoEvidences`):**
     - Tampilkan pemutar `<video controls playsinline preload="metadata">` dengan `<source src="..." type="{{ $evidence->mime_type }}">` untuk setiap lampiran video, ukuran file (`MB`), serta tombol unduh sebagai fallback bila browser desktop tidak mendukung codec `.mov`.
   - **Informasi Geolokasi & Tautan Peta:**
     - Tampilkan `captured_latitude`, `captured_longitude`, dan tingkat akurasi (`location_accuracy_m` dalam `± meter`).
     - Apabila master `Location` memiliki koordinat referensi (`latitude` & `longitude`), tampilkan perbandingannya (opsional: hitung jarak perkiraan menggunakan rumus Haversine dalam meter/km sebagai indikator audit tambahan bagi PIC).
     - Sediakan tautan eksternal sekali klik (`target="_blank" rel="noopener noreferrer"`):
       - **Buka di Google Maps:** `https://www.google.com/maps?q={lat},{lng}`
       - **Buka di OpenStreetMap:** `https://www.openstreetmap.org/?mlat={lat}&mlon={lng}#map=18/{lat}/{lng}`

2. **Catatan Opsional – Status Verifikasi Bukti (`movements.verify`):**
   - Sesuai PRD Bagian 2, `location-admin` memiliki peran *verifikasi bukti* (`movements.verify`).
   - Apabila waktu memungkinkan pada Sesi 4, tambahkan migrasi ringan kolom nullable (`verified_by` foreignId -> `users`, `verified_at` timestamp, `verification_notes` text) pada `stock_movements`, lalu sediakan tombol `"Tandai Terverifikasi"` di modal detail khusus untuk `@can('movements.verify')` (dengan guard `abort_unless($user->can('movements.verify') && $user->hasAccessToLocation($movement->location_id), 403)`). Jika diputuskan tetap berpegang pada skema inti PRD Bagian 5.1 untuk prototype 2 hari, pastikan alur audit baca + inspeksi peta/media sudah lengkap 100%.

---

## Tahap 3: Pengujian Otomatis & Uji Skenario Ujung-ke-Ujung (Estimasi: 45–60 Menit)

1. **Pembuatan Feature Test (`tests/Feature/MovementHistoryAuditTest.php`):**
   - **Otorisasi & Location Scoping:**
     - Guest diarahkan ke `/login`.
     - `operator` (`GDG-JKT`), `location-admin` (`GDG-JKT` + `CBG-BDG`), dan `super-admin` dapat mengakses `/movements` dan hanya melihat transaksi dari lokasi yang diizinkan.
     - Memanggil `openDetail($otherLocationMovementId)` oleh `operator` atau `location-admin` terhadap transaksi di `CBG-SBY` menghasilkan `403 Forbidden`.
   - **Filter & Pencarian:**
     - Uji filter berdasarkan `locationFilter`, `typeFilter` (`IN`/`OUT`), rentang tanggal (`dateFrom`, `dateTo`), dan pencarian teks (`reference_number`, `sku`, `name`, nama petugas).
   - **Detail Bukti & Tautan Peta:**
     - Uji bahwa modal/detail menampilkan informasi petugas, waktu tangkap, URL media foto/video dari disk `public`, koordinat lintang/bujur, akurasi GPS, serta tautan koordinat peta (`google.com/maps` / `openstreetmap.org`).

2. **Daftar Uji Manual Ujung-ke-Ujung di Browser (Sesuai PRD Bagian 6 & 7):**
   - [ ] **Alur Masuk & Audit Lengkap:** Login `operator@inventaris.test` → catat transaksi `IN` dengan 2 foto + 1 video + GPS → verifikasi saldo bertambah di `/dashboard` → login `pic@inventaris.test` → buka `/movements` → filter lokasi & tanggal → buka detail → verifikasi foto tampil, video diputar, dan tautan peta akurat.
   - [ ] **Skenario Stok Kurang:** Coba input `OUT` melebihi stok tersedia → peringatan muncul di form dan transaksi ditolak di server tanpa mengubah saldo maupun menyimpan bukti yatim.
   - [ ] **Skenario Izin GPS Ditolak:** Tolak izin lokasi di pengaturan browser → verifikasi pesan error informatif muncul dan tombol **Simpan Transaksi** tetap nonaktif.
   - [ ] **Skenario File Video/Foto Besar:** Unggah foto > 5 MB atau video > 30 MB → verifikasi pesan validasi batas ukuran muncul dengan rapi.
   - [ ] **Skenario Isolasi Lokasi:** Verifikasi `operator@inventaris.test` (`GDG-JKT`) tidak dapat melihat stok maupun riwayat transaksi `CBG-BDG` dan `CBG-SBY`.

3. **Verifikasi Kode & Build Akhir:**
   - Jalankan `php artisan test` — pastikan seluruh suite test (Sesi 1–4) lulus 100%.
   - Jalankan `npm run build` — pastikan kompilasi aset frontend sukses tanpa error.

---

## Tahap 4: Persiapan & Deployment Lingkungan Demo Ber-HTTPS (Estimasi: 30–45 Menit)

Karena `navigator.geolocation` dan akses kamera perangkat (`capture="environment"`) diblokir peramban pada konteks non-HTTPS selain `localhost` (PRD Bagian 5.2), siapkan lingkungan demo ber-HTTPS:

1. **Konfigurasi Reverse Proxy / Tunnel & Laravel untuk HTTPS:**
   - Siapkan endpoint demo ber-HTTPS (mis. VPS dengan Nginx/Caddy + Let's Encrypt, atau Cloudflare Tunnel / ngrok ber-HTTPS untuk demo cepat).
   - Pastikan reverse proxy mengizinkan unggahan hingga minimal `40M` (mis. Nginx `client_max_body_size 45m;`) dan PHP (`upload_max_filesize = 40M`, `post_max_size = 40M`) agar video 30 MB tidak gagal dengan `413 Payload Too Large`.
   - Jika aplikasi berjalan di belakang reverse proxy / tunnel HTTPS, aktifkan `$middleware->trustProxies(at: '*');` (atau IP proxy spesifik) di `bootstrap/app.php` agar Livewire mengenali skema `https://` saat membuat signed URL upload sementara (`livewire/upload-file`).

2. **Checklist Deployment Server Demo:**
   - Atur `.env` lingkungan demo:
     - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<domain-demo>`
     - `APP_TIMEZONE=Asia/Jakarta`, `APP_LOCALE=id`
     - `FILESYSTEM_DISK=public` dan koneksi PostgreSQL produksi/demo.
   - Jalankan perintah deploy:
     - `composer install --no-dev --optimize-autoloader`
     - `npm ci && npm run build`
     - `php artisan migrate --force`
     - `php artisan db:seed --force` (atau seeder master awal sesuai kebutuhan demo)
     - `php artisan storage:link`
     - `php artisan optimize` (`config:cache`, `route:cache`, `view:cache`)
   - Pastikan izin direktori `storage/` dan `bootstrap/cache/` dapat ditulis oleh web server/PHP-FPM.

3. **Smoke Test Pasca-Deployment & Penutupan Prototype:**
   - Uji akses dari smartphone melalui URL `https://<domain-demo>`: login, izinkan kamera & GPS browser, kirim 1 transaksi `IN` dan 1 transaksi `OUT`, lalu buka `/movements` untuk memastikan foto, video, dan koordinat GPS tampil serta tautan peta terbuka akurat.
   - Pastikan seluruh 3 poin **Kriteria Keberhasilan Prototype (PRD Bagian 7)** terpenuhi dan dokumentasikan hasil akhir pada `doc/Riwayat Pengerjaan - Sesi 4.md`.
