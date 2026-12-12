# **Product Requirements Document (PRD)**

**Nama Produk:** Sistem Inventaris & Pencatatan Bukti Multi-Lokasi  
**Target Fase:** Fase 1 – Rapid Prototype (Estimasi 2 Hari Kerja)  
**Tech Stack:** TALL Stack (Tailwind CSS, Alpine.js, Laravel, Livewire) \+ PostgreSQL \+ spatie/laravel-permission

## **1\. Ringkasan Eksekutif & Tujuan Produk**

Aplikasi web berbasis TALL stack ini dirancang untuk mencatat pergerakan inventaris barang (masuk dan keluar) di beberapa lokasi/cabang secara akuntabel. Setiap transaksi wajib menyertakan bukti visual (foto dan/atau video) serta koordinat lokasi geografis saat bukti direkam untuk mencegah manipulasi pencatatan jarak jauh.

### **Tujuan Utama Prototype (2 Hari)**

1. Memvalidasi alur pencatatan barang masuk (*stock in*) dan barang keluar (*stock out*) dengan unggahan foto, video singkat, dan tangkapan GPS otomatis di peramban.  
2. Menyediakan pemisahan stok dan riwayat transaksi berdasarkan lokasi/cabang.  
3. Menerapkan dasar kontrol akses berbasis peran (*Role-Based Access Control*) yang siap dikembangkan menuju lingkungan *production*.

## **2\. Peran Pengguna & Hak Akses (RBAC)**

Menggunakan spatie/laravel-permission yang dipadukan dengan pengecekan penugasan lokasi (location\_id):

| Peran (Role) | Deskripsi | Hak Akses Utama (Fase Prototype) |
| :---- | :---- | :---- |
| **Super Admin** | Pengelola sistem pusat. | Kelola master lokasi, master barang, pengguna, peran, serta melihat seluruh transaksi dan stok lintas lokasi. |
| **Admin Lokasi / PIC** | Penanggung jawab gudang/cabang tertentu. | Melihat stok & riwayat transaksi pada lokasi yang ditugaskan, melakukan penyesuaian/koreksi stok, serta verifikasi bukti. |
| **Operator Lapangan** | Petugas yang mencatat fisik barang di lokasi. | Menginput transaksi barang masuk dan keluar (wajib bukti foto/video \+ GPS) khusus pada lokasi yang ditugaskan. |

## **3\. Ruang Lingkup Fitur (Scope)**

### **3.1 Termasuk dalam Prototype (In-Scope)**

* **Autentikasi & Otorisasi:** Login pengguna, proteksi rute berdasarkan *permission*, dan pembatasan akses data berdasarkan lokasi penugasan.  
* **Manajemen Master Data Dasar:**  
  * Master Lokasi (locations): Nama lokasi/cabang, alamat, status aktif.  
  * Master Barang (items): SKU/kode barang, nama barang, satuan (pcs, box, kg, dll.).  
* **Transaksi Barang Masuk & Keluar (**stock\_movements**):**  
  * Form Livewire terpadu untuk memilih jenis transaksi (IN / OUT), lokasi, barang, jumlah, dan catatan.  
  * Validasi stok: Transaksi OUT tidak boleh melebihi stok tersedia pada lokasi terkait.  
  * Pembaruan saldo stok per lokasi secara otomatis dalam satu transaksi database (DB::transaction).  
* **Perekaman Bukti Media & Geolokasi:**  
  * Unggah/ambil langsung dari kamera perangkat: minimal 1 foto (wajib) dan video pendek (opsional atau wajib sesuai kebijakan transaksi).  
  * Pengambilan koordinat GPS otomatis via HTML5 Geolocation API (latitude, longitude, accuracy\_meters, captured\_at) tepat saat form dikirim atau media diambil.  
* **Log & Detail Riwayat Transaksi:**  
  * Daftar riwayat transaksi dengan filter lokasi, jenis transaksi, dan tanggal.  
  * Halaman/modal detail transaksi yang menampilkan pratinjau foto, pemutar video, informasi petugas, waktu, serta tautan koordinat peta.

### **3.2 Di Luar Ruang Lingkup Prototype (Out-of-Scope – Fase Berikutnya)**

* Pemindaian barcode/QR code perangkat keras khusus.  
* Mode *offline-first* dengan sinkronisasi antrean lokal saat sinyal terputus.  
* Kompresi video asinkron di *background queue* dan integrasi *object storage* eksternal (S3/R2) — pada *prototype* menggunakan penyimpanan lokal terstruktur (storage/app/public).  
* Laporan analitik ekspor PDF/Excel tingkat lanjut.

## **4\. Alur Pengguna Utama (User Flow)**

```
[Login] 
   │
   ▼
[Dashboard Ringkasan Stok per Lokasi]
   │
   ├──► [Pilih "Catat Barang Masuk / Keluar"]
   │       │
   │       ├─► 1. Pilih Lokasi (otomatis terisi jika user hanya punya 1 lokasi)
   │       ├─► 2. Pilih Barang & Input Jumlah + Catatan
   │       ├─► 3. Ambil/Unggah Bukti Foto & Video
   │       ├─► 4. Sistem Mengunci Koordinat GPS & Akurasi dari Browser
   │       └─► 5. Submit ──► Validasi Stok & File ──► Simpan DB & Update Saldo
   │
   └──► [Riwayat & Audit Bukti] ──► Filter Lokasi ──► Lihat Foto, Video & Titik Koordinat
```

## **5\. Spesifikasi Teknis & Desain Basis Data (PostgreSQL)**

### **5.1 Struktur Tabel Inti**

1. users: id, name, email, password, is\_active, timestamps  
2. locations: id, code (unique), name, address, latitude (nullable), longitude (nullable), is\_active, timestamps  
3. location\_user *(pivot penugasan lokasi)*: user\_id, location\_id  
4. items: id, sku (unique), name, unit, description, timestamps  
5. item\_stocks *(saldo stok aktual per lokasi)*: id, location\_id, item\_id, quantity (numeric/integer, default 0), updated\_at — *Unique constraint pada* (location\_id, item\_id).  
6. stock\_movements *(log transaksi)*:  
   * id, reference\_number (unique), location\_id, item\_id, user\_id  
   * type (IN / OUT)  
   * quantity  
   * notes  
   * captured\_latitude (DECIMAL(10, 8\)), captured\_longitude (DECIMAL(11, 8\)), location\_accuracy\_m (FLOAT), captured\_at (TIMESTAMP)  
   * timestamps  
7. movement\_evidences *(lampiran bukti)*:  
   * id, stock\_movement\_id  
   * media\_type (image / video)  
   * file\_path, mime\_type, file\_size\_bytes  
   * timestamps

### **5.2 Aturan Validasi & Keamanan Teknis**

* **Konfigurasi Upload:** Batas ukuran unggahan untuk *prototype* disarankan maksimal **5 MB per foto** (jpg, jpeg, png, webp) dan **30 MB per video** (mp4, mov, webm), disesuaikan dengan upload\_max\_filesize dan post\_max\_size di php.ini serta konfigurasi livewire.temporary\_file\_upload.  
* **Konteks HTTPS:** Pengambilan lokasi via navigator.geolocation mewajibkan akses melalui **HTTPS** (atau localhost saat pengembangan) agar tidak diblokir kebijakan keamanan peramban.  
* **Integritas Stok:** Pembaruan pada item\_stocks saat transaksi OUT wajib menggunakan *row-level locking* (lockForUpdate()) di PostgreSQL untuk mencegah *race condition* jika dua petugas mencatat pengeluaran barang yang sama secara bersamaan.

## **6\. Rencana Pengerjaan Prototype (2 Hari / 16 Jam Efektif)**

### **Hari 1: Fondasi, Autentikasi, RBAC & Master Data**

* **Sesi 1 (Jam 1–4): Setup Proyek & Database**  
  * Inisialisasi proyek Laravel \+ Livewire Starter Kit (Tailwind \+ Alpine) \+ koneksi PostgreSQL.  
  * Instalasi dan konfigurasi spatie/laravel-permission beserta *seeder* peran (super-admin, location-admin, operator) dan pengguna uji coba.  
* **Sesi 2 (Jam 5–8): Skema Inventaris & Master Data**  
  * Pembuatan migrasi, model, dan relasi (locations, items, item\_stocks, stock\_movements, movement\_evidences).  
  * Pembuatan halaman CRUD Livewire sederhana untuk Master Lokasi, Master Barang, dan penugasan lokasi pengguna.

### **Hari 2: Transaksi Inti, Bukti Media/GPS, Audit & Uji Coba**

* **Sesi 3 (Jam 9–13): Form Transaksi Masuk/Keluar & Tangkap GPS**  
  * Membangun komponen Livewire transaksi dengan pratinjau foto/video langsung.  
  * Integrasi skrip Alpine.js untuk mengambil koordinat GPS dan tingkat akurasi sebelum tombol simpan aktif.  
  * Implementasi DB::transaction \+ lockForUpdate() untuk pembaruan stok.  
* **Sesi 4 (Jam 14–16): Riwayat Audit, Detail Bukti & Deployment Demo**  
  * Halaman daftar riwayat transaksi dengan filter lokasi & tanggal, serta modal/halaman detail untuk memutar video, melihat foto, dan membuka koordinat di peta.  
  * Pengujian skenario ujung-ke-ujung (stok kurang, izin GPS ditolak, file video besar) dan *deployment* ke lingkungan demo ber-HTTPS.

## **7\. Kriteria Keberhasilan Prototype (Acceptance Criteria)**

1. Pengguna dengan peran *Operator Lapangan* hanya dapat memilih lokasi yang ditugaskan kepadanya dan tidak dapat mengakses data lokasi lain.  
2. Transaksi barang masuk menambah saldo stok di lokasi terpilih, dan transaksi barang keluar mengurangi saldo stok serta ditolak jika jumlah melebihi stok tersedia.  
3. Setiap transaksi tersimpan lengkap beserta berkas foto, video (jika dilampirkan), dan koordinat lintang/bujur yang dapat diverifikasi kembali pada halaman riwayat transaksi.