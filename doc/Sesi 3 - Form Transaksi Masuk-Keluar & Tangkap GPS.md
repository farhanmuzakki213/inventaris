# Rencana Kerja Detail – Hari 2, Sesi 3: Form Transaksi Masuk/Keluar & Tangkap GPS

**Referensi:** [PRD Inventaris.md](./PRD%20Inventaris.md) | [Riwayat Pengerjaan - Sesi 1.md](./Riwayat%20Pengerjaan%20-%20Sesi%201.md) | [Riwayat Pengerjaan - Sesi 2.md](./Riwayat%20Pengerjaan%20-%20Sesi%202.md)  
**Sesi Sebelumnya:** [Sesi 2 - Skema Inventaris & Master Data.md](./Sesi%202%20-%20Skema%20Inventaris%20%26%20Master%20Data.md)  
**Target Waktu:** Jam 9–13 (5 Jam Efektif)  
**Tujuan Sesi 3:** Membangun alur pencatatan transaksi Barang Masuk (`IN`) dan Barang Keluar (`OUT`) berbasis Livewire Volt + Flux UI lengkap dengan unggah/kamera multi-foto & video beserta pratinjau langsung, penangkapan koordinat GPS otomatis via HTML5 Geolocation API (`Alpine.js`), serta pembaruan saldo stok per lokasi secara atomik menggunakan `DB::transaction()` dan *row-level locking* (`lockForUpdate()`).

---

## Prasyarat & Konteks Hasil Sesi 1–2

Berdasarkan kondisi codebase setelah Sesi 2:
1. **Skema Database & Model Siap Pakai:** Tabel `locations`, `location_user`, `items`, `item_stocks`, `stock_movements`, dan `movement_evidences` sudah tersedia di PostgreSQL (`inventaris_db`), lengkap dengan model `Location`, `Item`, `ItemStock`, `StockMovement`, `MovementEvidence`, serta enum `MovementType` (`IN`, `OUT`) dan `EvidenceMediaType` (`image`, `video`).
2. **RBAC & Location Scoping:**
   - Permission `movements.create` dimiliki oleh peran `super-admin` dan `operator` (sementara `location-admin` memiliki `movements.view`, `movements.adjust`, `movements.verify`).
   - Helper `User::accessibleLocations(onlyActive: true)` dan `User::hasAccessToLocation($location, onlyActive: true)` sudah tersedia untuk membatasi pilihan lokasi.
3. **Konfigurasi Upload & Storage:**
   - `php.ini`: `upload_max_filesize = 40M`, `post_max_size = 40M`.
   - `config/livewire.php`: `temporary_file_upload.disk` menggunakan `'local'` (privat), `rules` mendukung hingga `30720` KB (`jpg, jpeg, png, webp, mp4, mov, webm`), `preview_mimes` sudah mencakup format foto dan video tersebut.
   - `FILESYSTEM_DISK=public` dengan symlink `public/storage` → `storage/app/public`.
4. **Saldo Stok Awal Kosong:** `item_stocks` sengaja belum diisi pada seeder agar alur `IN` awal dan validasi `OUT` dapat diuji langsung pada Sesi 3.

---

## Tahap 1: Layanan Transaksi Stok Atomik & Penyimpanan Bukti (Estimasi: 60–75 Menit)

Pisahkan logika inti pencatatan transaksi ke dalam *service/action class* (misalnya `app/Services/StockMovementService.php`) agar bersih, terenkapsulasi, dan mudah diuji secara otomatis:

1. **Validasi Otorisasi & Integritas di Layer Layanan:**
   - Pastikan pengguna memiliki izin `movements.create` dan berhak mengakses lokasi aktif tujuan via `$user->hasAccessToLocation($locationId, onlyActive: true)` (tolak dengan `AuthorizationException` jika lokasi nonaktif atau tidak ditugaskan).
   - Validasi integritas payload:
     - `type`: wajib `MovementType::IN` atau `MovementType::OUT`.
     - `quantity`: angka desimal positif (`> 0`, skala 2 desimal sesuai kolom `decimal(15, 2)`).
     - `captured_latitude` (`-90` s.d. `90`), `captured_longitude` (`-180` s.d. `180`), `location_accuracy_m` (`>= 0`, nullable), dan `captured_at` (wajib timestamp valid).
     - Minimal 1 lampiran foto (`EvidenceMediaType::Image`) wajib tersedia sebelum transaksi diproses.

2. **Pembaruan Saldo Stok Atomik (`DB::transaction` + `lockForUpdate()`):**
   - Jalankan seluruh mutasi database dalam `DB::transaction(function () { ... }, attempts: 3)`:
   - **Penguncian Baris Stok:**
     - Ambil baris stok menggunakan:
       `ItemStock::query()->where('location_id', $locationId)->where('item_id', $itemId)->lockForUpdate()->first()`
     - **Penanganan Baris Stok Baru untuk Transaksi `IN`:** Jika baris `ItemStock` belum ada, buat baris awal (`quantity = 0`) secara aman terhadap *unique constraint* `(location_id, item_id)` (mis. dengan `firstOrCreate` + tangkap potensi konflik konkurensi / `QueryException`, lalu lakukan `lockForUpdate()` ulang pada baris tersebut sebelum menghitung saldo baru).
   - **Validasi & Kalkulasi Saldo:**
     - Gunakan aritmetika presisi desimal (`bccomp`, `bcadd`, `bcsub` dengan skala `2` karena ekstensi `bcmath` aktif dan kolom `quantity` bertipe `decimal(15, 2)`).
     - Untuk **`MovementType::OUT`**: jika baris `ItemStock` belum ada atau `bccomp((string) $stock->quantity, (string) $quantity, 2) < 0`, batalkan transaksi dengan melempar `ValidationException` pada field `quantity` (sertakan informasi saldo tersedia saat ini).
     - Untuk **`MovementType::IN`**: hitung `$newQuantity = bcadd((string) $stock->quantity, (string) $quantity, 2)`.
     - Untuk **`MovementType::OUT`**: hitung `$newQuantity = bcsub((string) $stock->quantity, (string) $quantity, 2)`.
     - Simpan pembaruan `ItemStock` (`quantity` dan `updated_at`).

3. **Pembuatan Nomor Referensi & Pencatatan `stock_movements`:**
   - Generate `reference_number` unik dan mudah dibaca untuk audit, misalnya `MOV-YYYYMMDD-XXXXXX` (menggunakan tanggal zona `Asia/Jakarta` + segmen acak huruf/angka *uppercase*, dipastikan belum ada di database sebelum insert, panjang < 64 karakter).
   - Simpan record `StockMovement` dengan `user_id` pengguna yang terautentikasi, data barang/lokasi, `notes`, serta metadata geolokasi (`captured_latitude`, `captured_longitude`, `location_accuracy_m`, `captured_at`).

4. **Pemindahan Media Sementara ke Disk `public` (`movement_evidences`):**
   - Pindahkan setiap file `TemporaryUploadedFile` (dari disk sementara `local`) ke disk permanen `public` dengan struktur terorganisir, misalnya:
     `evidences/{YYYY}/{MM}/{reference_number}/{uuid}.{ext}`
   - Catat masing-masing file ke tabel `movement_evidences` (`stock_movement_id`, `media_type` = `image` / `video`, `file_path`, `mime_type`, `file_size_bytes`).
   - **Pembersihan saat Rollback (*Cleanup*):** Catat seluruh path yang berhasil ditulis ke disk `public` dalam array `$storedPaths`; apabila terjadi exception sebelum transaksi commit (mis. error database atau stok kurang), hapus seluruh file dalam `$storedPaths` via `Storage::disk('public')->delete($storedPaths)` agar tidak meninggalkan *orphan file*.

---

## Tahap 2: Rute, Navigasi & Komponen Form Transaksi Livewire Volt (Estimasi: 75–90 Menit)

Mengikuti konvensi `components.layouts.app` dan pola Livewire Volt + Flux UI pada Sesi 2:

1. **Rute & Navigasi (`routes/web.php` & `sidebar.blade.php`):**
   - Tambahkan rute di dalam grup `middleware(['auth', 'verified'])`:
     - `Volt::route('movements/create', 'movements.create')->middleware('permission:movements.create')->name('movements.create');`
   - Tambahkan tautan pada `resources/views/components/layouts/app/sidebar.blade.php` di dalam `@can('movements.create')` (mis. label `Catat Transaksi`, ikon `arrows-right-left` atau `plus-circle`).
   - Tambahkan tombol aksi cepat `"Catat Transaksi"` di header `resources/views/livewire/dashboard/overview.blade.php` (dalam `@can('movements.create')`) dan perbarui teks *empty state* tabel stok dashboard agar mengarah ke alur pencatatan transaksi (tidak lagi menyebut "akan tersedia pada Sesi 3").

2. **Struktur Form Livewire Volt (`resources/views/livewire/movements/create.blade.php`):**
   - **Guard Keamanan Livewire:** Setiap method mutasi (terutama `submit()`) wajib memanggil `abort_unless(Auth::user()?->can('movements.create'), 403);` dan memverifikasi akses lokasi agar tidak bisa dibypass lewat payload `/livewire/update`.
   - **Jenis Transaksi (`type`):**
     - Pilihan yang jelas dan ramah sentuhan (*mobile-friendly*) antara **Barang Masuk (`IN`)** dan **Barang Keluar (`OUT`)**, lengkap dengan perbedaan warna indikator (hijau untuk `IN`, amber untuk `OUT` sesuai `MovementType::badgeColor()`).
   - **Pilihan Lokasi (`location_id`):**
     - Sumber data hanya dari `Auth::user()->accessibleLocations(onlyActive: true)->orderBy('name')->get()`.
     - **Auto-isi Lokasi:** Pada `mount()`, jika pengguna hanya memiliki 1 lokasi aktif, otomatis pilih lokasi tersebut (sesuai PRD Bagian 4).
     - Jika pengguna tidak memiliki satu pun lokasi aktif yang ditugaskan, tampilkan pesan peringatan informatif dan nonaktifkan pengiriman form.
   - **Pilihan Barang, Info Stok Real-Time & Jumlah (`item_id`, `quantity`, `notes`):**
     - Daftar barang dari `Item::query()->orderBy('name')->get()` menampilkan format `SKU — Nama Barang (satuan)`.
     - Hitung dan tampilkan **Saldo Stok Tersedia** secara langsung (*computed property*) setiap kali `location_id` atau `item_id` berubah.
     - Untuk transaksi `OUT`, tampilkan peringatan visual dini apabila stok `0` atau `quantity` melebihi saldo tersedia (sebagai bantu UX di samping validasi keras backend).
     - Input `quantity` (`numeric`, `min:0.01`, `step:0.01`) dan `notes` (`textarea`, opsional, maks. 1000 karakter).

3. **Unggah Bukti Foto/Video & Pratinjau Langsung (`photos`, `video`):**
   - **Foto Bukti (Wajib minimal 1, mendukung multi-foto):**
     - Gunakan properti Livewire untuk menampung daftar foto (mis. `$photos = []` serta `$newPhotos = []` yang di-append via `updatedNewPhotos()` agar operator lapangan bisa mengambil beberapa foto berturut-turut tanpa menimpa foto sebelumnya).
     - Sediakan input file dengan filter `accept="image/jpeg,image/png,image/webp"` (dan opsi tombol kamera langsung `capture="environment"` untuk perangkat seluler serta pilih galeri untuk fleksibilitas desktop/mobile).
     - Validasi per file: `image`, `mimes:jpg,jpeg,png,webp`, `max:5120` (maks. 5 MB per foto sesuai PRD Bagian 5.2), misalnya dibatasi hingga maks. 5–10 foto per transaksi agar wajar untuk prototype.
     - Tampilkan *grid* pratinjau foto (`$photo->temporaryUrl()`), ukuran file, serta tombol hapus (`removePhoto($index)`) sebelum submit.
   - **Video Pendek (Opsional, maks. 30 MB):**
     - Input file `accept="video/mp4,video/quicktime,video/webm"` (mendukung `capture="environment"`).
     - Validasi: `nullable`, `file`, `mimes:mp4,mov,webm`, `max:30720` (maks. 30 MB sesuai PRD Bagian 5.2 dan `config/livewire.php`).
     - Tampilkan pratinjau `<video controls playsinline>` jika `$video->isPreviewable()` (dengan fallback info nama & ukuran file bila format tertentu tidak didukung pemutar browser), beserta tombol hapus (`removeVideo()`).
   - **Indikator Progres Upload:**
     - Gunakan event Livewire (`livewire-upload-start`, `livewire-upload-finish`, `livewire-upload-error`, `livewire-upload-progress`) untuk menampilkan progress bar persentase upload dan mencegah submit saat upload media masih berjalan.

---

## Tahap 3: Integrasi Alpine.js & HTML5 Geolocation API (Estimasi: 60–75 Menit)

Sesuai **PRD Bagian 4 & 5.2** serta **Rencana PRD Sesi 3**, tombol simpan baru aktif setelah koordinat GPS terkunci:

1. **Komponen Alpine.js Penangkap GPS (`navigator.geolocation`):**
   - Buat state reaktif Alpine (`status`: `idle` | `locating` | `locked` | `error`, `latitude`, `longitude`, `accuracy`, `capturedAt`, `errorMessage`, `isInsecureContext`).
   - Cek konteks keamanan browser: jika `!window.isSecureContext` dan hostname bukan `localhost` / `127.0.0.1`, tampilkan peringatan bahwa Geolocation memerlukan **HTTPS**.
   - Panggil `navigator.geolocation.getCurrentPosition(success, error, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 })`:
     - **Otomatis saat form dimuat** (`x-init="captureGps()"`), dan
     - **Manual lewat tombol `"Perbarui Lokasi GPS"` / `"Coba Ambil GPS Lagi"`** agar operator bisa memperbarui akurasi sebelum mengirim form.
   - Saat berhasil (`success`):
     - Simpan `coords.latitude` (pembulatan 8 desimal), `coords.longitude` (pembulatan 8 desimal), `coords.accuracy` (meter), dan `new Date(position.timestamp).toISOString()` (atau waktu lokal ISO).
     - Sinkronkan ke properti Livewire (`capturedLatitude`, `capturedLongitude`, `locationAccuracyM`, `capturedAt`) menggunakan `$wire.set(...)` atau `wire:model`.
   - Saat gagal (`error`), tampilkan pesan diagnostik spesifik dalam Bahasa Indonesia:
     - `PERMISSION_DENIED` (kode 1): Izin lokasi ditolak oleh browser — berikan panduan singkat mengaktifkan izin lokasi pada situs ini.
     - `POSITION_UNAVAILABLE` (kode 2): Sinyal lokasi/GPS perangkat tidak tersedia.
     - `TIMEOUT` (kode 3): Waktu pengambilan koordinat habis — anjurkan mencoba ulang di area dengan sinyal lebih baik.

2. **Tampilan Panel Status GPS & Penguncian Tombol Submit:**
   - Tampilkan kartu status GPS yang jelas:
     - **Sedang Mencari:** Indikator loading + pesan *"Mengambil koordinat GPS perangkat..."*.
     - **Terkunci:** Badge hijau, angka `Latitude, Longitude`, akurasi (`± X m`, dengan penanda visual bila akurasi > 100 m), dan timestamp tangkap.
     - **Gagal / Belum Terkunci:** Banner peringatan merah/amber dan tombol coba ulang.
   - **Kunci Tombol Simpan (`Simpan Transaksi`):**
     - Nonaktifkan tombol simpan di UI (`:disabled` / `wire:loading.attr="disabled"`) apabila:
       1. Koordinat GPS belum terkunci (`status !== 'locked'` atau koordinat kosong),
       2. Proses unggah file Livewire sedang berjalan (`isUploading === true`),
       3. Proses submit Livewire sedang berlangsung (`wire:loading`), atau
       4. Belum ada minimal 1 foto terunggah.
   - **Validasi Backend Tetap Ketat:** Validasi Livewire tetap mewajibkan `capturedLatitude`, `capturedLongitude`, dan `capturedAt` agar penonaktifan di UI tidak bisa dilewati melalui manipulasi request.

---

## Tahap 4: Umpan Balik Hasil Transaksi & Pembaruan Dashboard (Estimasi: 30–45 Menit)

1. **Konfirmasi Transaksi Berhasil:**
   - Setelah `StockMovementService` selesai menyimpan:
     - Reset input transaksi (`item_id`, `quantity`, `notes`, `photos`, `newPhotos`, `video`), pertahankan `location_id` jika hanya ada 1 lokasi aktif, dan tetap tampilkan status GPS (atau anjurkan refresh GPS untuk transaksi berikutnya).
     - Tampilkan banner ringkasan sukses berisi **Nomor Referensi (`MOV-...`)**, nama lokasi, nama barang, jenis transaksi (`Barang Masuk` / `Barang Keluar`), jumlah, serta **Saldo Stok Terbaru** setelah transaksi.
     - Sediakan tombol cepat menuju `/dashboard` (dan disiapkan tautan ke halaman riwayat transaksi pada Sesi 4).

2. **Sinkronisasi Tampilan Dashboard (`/dashboard`):**
   - Verifikasi metrik `Item Berstok (> 0)`, `Riwayat Transaksi`, dan tabel `item_stocks` di `resources/views/livewire/dashboard/overview.blade.php` langsung menampilkan data terbaru setelah transaksi Sesi 3 dicatat.

---

## Tahap 5: Pengujian Otomatis & Verifikasi Sesi 3 (Estimasi: 45–60 Menit)

1. **Pembuatan Feature Test Komprehensif (`tests/Feature/StockMovementTransactionTest.php`):**
   Gunakan `Storage::fake('public')` dan `UploadedFile::fake()` (dengan `->image()` dan `->create('video.mp4', ..., 'video/mp4')`) untuk menguji seluruh skenario:
   - **Akses & Otorisasi RBAC:**
     - Pengguna belum login diarahkan ke `/login`.
     - `operator` dan `super-admin` dapat mengakses `/movements/create`.
     - `location-admin` (tanpa permission `movements.create`) mendapat `403 Forbidden` pada `GET /movements/create` maupun saat memanggil aksi Livewire `submit`.
   - **Location Scoping & Status Lokasi:**
     - `operator` (ditugaskan ke `GDG-JKT`) otomatis terisi `location_id = GDG-JKT` saat `mount()`.
     - `operator` ditolak (`403` atau error otorisasi) bila memaksa mengirim transaksi ke `CBG-BDG` atau lokasi nonaktif (`is_active = false`).
   - **Transaksi Barang Masuk (`IN`) & Multi-Bukti:**
     - Submit `IN` dengan 2 foto + 1 video + koordinat GPS -> menghasilkan 1 record `stock_movements`, 3 record `movement_evidences` (`2 image`, `1 video`), file tersimpan di `Storage::disk('public')`, `reference_number` terisi unik, dan `item_stocks.quantity` bertambah sesuai jumlah (baik membuat baris baru maupun menambah saldo eksisting).
   - **Transaksi Barang Keluar (`OUT`) & Proteksi Stok Kurang:**
     - Submit `OUT` <= stok tersedia -> saldo berkurang akurat.
     - Submit `OUT` > stok tersedia atau saat stok `0` -> gagal dengan validation error pada `quantity`, saldo `item_stocks` tetap utuh, tidak ada record `stock_movements` baru, dan tidak ada file tersisa di `Storage::disk('public')`.
   - **Validasi Media & GPS:**
     - Gagal jika foto kosong (`0` foto), ukuran foto > 5 MB (`> 5120` KB), ukuran video > 30 MB (`> 30720` KB), ekstensi file tidak diizinkan (mis. `.pdf`), atau koordinat GPS kosong / di luar batas (`latitude > 90` / `longitude < -180`).
   - **Integritas Konsistensi Stok:**
     - Uji beberapa transaksi `IN` dan `OUT` berurutan hingga saldo tepat `0.00` (berhasil) dan penarikan lanjutan ditolak.

2. **Verifikasi Akhir & Kesiapan Sesi 4:**
   - Jalankan `php artisan test` — pastikan seluruh test Sesi 1, Sesi 2, dan Sesi 3 lulus 100%.
   - Jalankan `npm run build` — pastikan kompilasi aset Tailwind CSS + Alpine.js sukses tanpa error.
   - Uji manual di peramban (`http://localhost` / HTTPS):
     - Login sebagai `operator@inventaris.test` (lokasi otomatis `GDG-JKT`).
     - Verifikasi `navigator.geolocation` mengunci koordinat & tombol simpan aktif hanya setelah GPS terkunci dan minimal 1 foto diunggah.
     - Verifikasi file bukti tersimpan di `storage/app/public/evidences/...` dan dapat diakses melalui `/storage/evidences/...`, serta data `stock_movements`, `movement_evidences`, dan `item_stocks` tercatat di PostgreSQL (`inventaris_db`).
   - Dokumentasikan hasil pengerjaan ke `doc/Riwayat Pengerjaan - Sesi 3.md` sebelum berlanjut ke **Hari 2 – Sesi 4 (Riwayat Audit, Detail Bukti & Deployment Demo)**.
