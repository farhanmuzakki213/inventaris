# Rencana Kerja Detail – Hari 1, Sesi 1: Setup Proyek & Database

**Referensi:** [PRD Inventaris.md](./PRD%20Inventaris.md)  
**Target Waktu:** Jam 1–4 (4 Jam Efektif)  
**Tujuan Sesi 1:** Menyiapkan fondasi proyek Laravel (TALL Stack: Tailwind CSS, Alpine.js, Laravel, Livewire), menghubungkan database PostgreSQL, mengaktifkan autentikasi dengan status pengguna aktif (`is_active`), serta mengonfigurasi RBAC menggunakan `spatie/laravel-permission` lengkap dengan *seeder* peran dan pengguna uji coba.

---

## Tahap 0: Audit Environment Lokal (Estimasi: 15–20 Menit)

Sebelum inisialisasi proyek, lakukan pengecekan kesiapan perangkat lunak pada mesin pengembangan:

1. **Cek Runtime & Package Manager:**
   - Cek versi PHP (`php -v`), pastikan memenuhi kebutuhan versi Laravel terbaru (minimal PHP 8.2+).
   - Cek versi Composer (`composer --version`).
   - Cek versi Node.js dan npm (`node -v`, `npm -v`) untuk kompilasi aset Vite + Tailwind CSS.
2. **Cek Ekstensi PHP Wajib:**
   - Pastikan ekstensi `pdo_pgsql` dan `pgsql` aktif (`php -m`) agar Laravel dapat terhubung ke PostgreSQL.
   - Pastikan ekstensi standar Laravel aktif (`mbstring`, `openssl`, `fileinfo`, `gd` atau `imagick`, `ctype`, `xml`, `curl`).
3. **Cek Database PostgreSQL:**
   - Pastikan layanan PostgreSQL berjalan dan dapat diakses (`psql --version` / uji koneksi ke server lokal).
4. **Cek Konfigurasi Upload PHP (`php.ini`):**
   - Catat nilai `upload_max_filesize` dan `post_max_size` saat ini untuk memastikan dukungan unggahan foto maks. 5 MB dan video maks. 30 MB (sesuai PRD Bagian 5.2).

---

## Tahap 1: Inisialisasi Proyek Laravel + Livewire Starter Kit (Estimasi: 45 Menit)

Karena direktori root workspace saat ini sudah berisi `.git/` dan `doc/`, inisialisasi harus menjaga kedua folder tersebut tetap utuh.

1. **Inisialisasi Proyek:**
   - Buat proyek Laravel menggunakan Livewire Starter Kit (yang sudah membawa Tailwind CSS, Alpine.js, dan Livewire) pada direktori sementara, lalu pindahkan isinya ke root workspace agar tidak terjadi konflik dengan folder `doc/` dan `.git/` yang sudah ada.
   - Pastikan `.git/` dan `doc/PRD Inventaris.md` tidak tertimpa.
2. **Instalasi & Build Aset Frontend:**
   - Jalankan `npm install` dan `npm run build` untuk memastikan Tailwind CSS, Alpine.js, dan Vite terkompilasi tanpa error.
3. **Penyesuaian `.gitignore` & Struktur Awal:**
   - Pastikan `.env`, `/vendor`, `/node_modules`, `/public/storage` terabaikan dengan benar, sementara folder `doc/` tetap tercatat di Git.

---

## Tahap 2: Konfigurasi PostgreSQL & Environment Aplikasi (Estimasi: 45 Menit)

1. **Pembuatan Database PostgreSQL:**
   - Buat database baru di PostgreSQL (misalnya `inventaris_db`) beserta kredensial/hak akses yang sesuai.
2. **Konfigurasi `.env`:**
   - Atur `APP_NAME="Sistem Inventaris Multi-Lokasi"` dan `APP_TIMEZONE=Asia/Jakarta` (atau timezone operasional yang digunakan).
   - Atur koneksi database ke PostgreSQL:
     - `DB_CONNECTION=pgsql`
     - `DB_HOST=127.0.0.1`
     - `DB_PORT=5432`
     - `DB_DATABASE=inventaris_db`
     - `DB_USERNAME=...`
     - `DB_PASSWORD=...`
   - Atur `FILESYSTEM_DISK=public` atau siapkan *symbolic link* `php artisan storage:link` untuk kebutuhan penyimpanan bukti foto/video di `storage/app/public`.
3. **Konfigurasi Upload Livewire (Persiapan Bukti Media):**
   - Publikasikan `config/livewire.php` (`php artisan livewire:publish --config`) jika belum tersedia.
   - Sesuaikan `temporary_file_upload.rules` agar mendukung unggahan sementara hingga 30 MB (`max:30720` dalam KB) serta MIME video/gambar yang dibutuhkan pada fase transaksi nanti.
4. **Uji Koneksi Awal:**
   - Jalankan `php artisan migrate:status` atau uji koneksi untuk memastikan Laravel berhasil berkomunikasi dengan PostgreSQL.

---

## Tahap 3: Penyesuaian Skema `users` & Autentikasi (Estimasi: 45 Menit)

Mengacu pada **PRD Bagian 5.1 (Struktur Tabel Inti)** dan **Bagian 3.1 (Autentikasi & Otorisasi)**:

1. **Penambahan Kolom `is_active` pada Tabel `users`:**
   - Sesuaikan migrasi tabel `users` agar memiliki struktur:
     - `id`, `name`, `email` (unique), `password`, `is_active` (`boolean`, default `true`), `timestamps` (serta kolom standar Laravel seperti `email_verified_at`, `remember_token` bila dibutuhkan starter kit).
2. **Pembaruan Model `App\Models\User`:**
   - Tambahkan `is_active` ke properti `$fillable`.
   - Tambahkan `'is_active' => 'boolean'` ke `casts()`.
   - Tambahkan *scope* atau helper sederhana seperti `scopeActive()` untuk mempermudah filter pengguna aktif.
3. **Validasi Status Aktif Saat Login:**
   - Pastikan logika autentikasi (Fortify/Breeze/Volt/Livewire Login component bawaan starter kit) menolak pengguna dengan `is_active = false` dan menampilkan pesan error yang jelas.
4. **Verifikasi Alur Autentikasi:**
   - Pastikan halaman login, logout, dan pengalihan ke dashboard terproteksi middleware `auth` berfungsi normal.

---

## Tahap 4: Instalasi & Konfigurasi `spatie/laravel-permission` (Estimasi: 60 Menit)

Mengacu pada **PRD Bagian 2 (Peran Pengguna & Hak Akses)** dan **Bagian 6 (Sesi 1)**:

1. **Instalasi Package:**
   - Jalankan `composer require spatie/laravel-permission`.
   - Publikasikan konfigurasi dan file migrasi Spatie:
     `php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"`
2. **Integrasi Trait pada Model `User`:**
   - Tambahkan trait `Spatie\Permission\Traits\HasRoles` pada `App\Models\User`.
3. **Registrasi Middleware RBAC:**
   - Daftarkan alias middleware Spatie (`role`, `permission`, `role_or_permission`) pada `bootstrap/app.php` agar rute dan komponen dapat diproteksi secara deklaratif.
4. **Perancangan Matriks Role & Permission (Fase Prototype):**
   - **Roles (3 peran utama sesuai PRD):**
     - `super-admin` (*Super Admin*)
     - `location-admin` (*Admin Lokasi / PIC*)
     - `operator` (*Operator Lapangan*)
   - **Permissions awal yang terstruktur:**
     - `locations.view` — Melihat daftar lokasi (dibatasi `location_user` di Sesi 2 untuk non-super-admin)
     - `locations.manage` — CRUD master lokasi
     - `items.view` — Melihat daftar barang
     - `items.manage` — CRUD master barang
     - `users.view` — Melihat daftar pengguna & penugasan lokasi
     - `users.manage` — Mengelola pengguna, peran, dan penugasan lokasi
     - `stocks.view` — Melihat saldo stok
     - `movements.view` — Melihat riwayat transaksi & bukti
     - `movements.create` — Mencatat transaksi barang masuk/keluar (`IN`/`OUT`)
     - `movements.adjust` — Melakukan penyesuaian/koreksi stok
     - `movements.verify` — Melakukan verifikasi bukti transaksi
   - **Pemetaan Role ke Permission:**
     - `super-admin`: Memiliki seluruh permission (mengelola master lokasi, master barang, pengguna, peran, dan melihat seluruh transaksi/stok lintas lokasi).
     - `location-admin`: `locations.view`, `items.view`, `stocks.view`, `movements.view`, `movements.adjust`, `movements.verify`.
     - `operator`: `locations.view`, `items.view`, `stocks.view`, `movements.view`, `movements.create`.

   > **Catatan Ruang Lingkup Sesi 1 vs Sesi 2:** Pengecekan penugasan lokasi (`location_id` melalui tabel pivot `location_user`) akan diimplementasikan setelah skema tabel `locations` dan `location_user` dibuat pada Sesi 2.

---

## Tahap 5: Seeder Peran, Pengguna Uji Coba & Verifikasi Sesi 1 (Estimasi: 45 Menit)

1. **Pembuatan `RolePermissionSeeder`:**
   - Bersihkan cache permission Spatie di awal seeder (`PermissionRegistrar::class -> forgetCachedPermissions()`).
   - Buat seluruh permission dan role secara idempoten (`firstOrCreate` + `syncPermissions`).
2. **Pembuatan `UserSeeder`:**
   - Buat akun uji coba untuk setiap peran agar langsung siap dipakai pengujian di sesi berikutnya:
     - **Super Admin:** mis. `superadmin@inventaris.test` (role: `super-admin`, `is_active: true`)
     - **Admin Lokasi / PIC:** mis. `pic@inventaris.test` (role: `location-admin`, `is_active: true`)
     - **Operator Lapangan:** mis. `operator@inventaris.test` (role: `operator`, `is_active: true`)
     - **Pengguna Nonaktif (untuk uji validasi):** mis. `inactive@inventaris.test` (`is_active: false`)
3. **Registrasi di `DatabaseSeeder` & Eksekusi Migrasi:**
   - Panggil `RolePermissionSeeder` terlebih dahulu, lalu `UserSeeder`.
   - Jalankan `php artisan migrate:fresh --seed`.
4. **Pengujian & Kriteria Selesai (Definition of Done Sesi 1):**
   - [ ] Seluruh tabel inti Laravel + kolom `users.is_active` + tabel `spatie/laravel-permission` (`roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`) terbentuk di PostgreSQL tanpa error.
   - [ ] Aset Tailwind CSS & Alpine.js ter-build bersih (`npm run build`).
   - [ ] Login berhasil untuk akun `super-admin`, `location-admin`, dan `operator`, serta ditolak untuk akun `is_active = false`.
   - [ ] Uji proteksi rute berbasis middleware `role`/`permission` berjalan sesuai hak akses (mengembalikan `403 Forbidden` bagi peran yang tidak berhak).
   - [ ] Test fitur otomatis (Pest/PHPUnit) untuk autentikasi, status `is_active`, dan seeder RBAC berjalan dan lulus seluruhnya.
   - [ ] Perubahan Sesi 1 siap di-*commit* ke repositori Git sebelum masuk ke **Sesi 2 (Skema Inventaris & Master Data)**.
