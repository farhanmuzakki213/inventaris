# **Product Requirements Document (PRD) — Versi Final Alur Event**

**Nama Produk:** Sistem Monitoring Kegiatan & Dokumentasi Item Event Multi-Lokasi  
**Target Fase:** Fase 1 – Rapid Prototype (Estimasi 2 Hari Kerja)  
**Tech Stack:** TALL Stack (Tailwind CSS, Alpine.js, Laravel, Livewire) \+ PostgreSQL \+ spatie/laravel-permission

## **1\. Ringkasan Eksekutif & Tujuan Produk**

Aplikasi web berbasis TALL stack ini dirancang untuk mendukung pengelolaan dan pemantauan kegiatan *event* (seperti pelaksanaan tes CPNS di satu atau beberapa titik lokasi) secara terstruktur dan terverifikasi bukti. Setiap titik lokasi event memiliki petugas dan daftar item tersendiri yang wajib didokumentasikan pada setiap kegiatan beserta bukti foto, video, koordinat GPS, absensi harian per orang, dan berkas berita acara PDF hingga memperoleh persetujuan (ACC) Pengawas.

### **Tujuan Utama Prototype (2 Hari)**

> 1. Memvalidasi struktur **Event per Titik Lokasi** (event\_locations) dengan penugasan **Koordinator**, **Pengawas**, dan daftar **Item** yang berbeda antar-titik.  
> 2. Menerapkan alur kerja inti: **Absensi Harian (1 Foto \+ GPS per orang)**, **Pembuatan Kegiatan**, **Dokumentasi Seluruh Item per Kegiatan (minimal 1 Foto \+ 1 Video \+ GPS per item)**, **Upload Berita Acara (PDF)**, serta **Pemeriksaan / Revisi / ACC Kegiatan oleh Pengawas**.  
> 3. Menyediakan **URL Autentikasi terpisah per *role*** serta tampilan **progress dan unduhan** per titik lokasi untuk **Pimpinan BKN, Inspektorat, dan PPK**.

## **2\. Peran Pengguna (6 Role), URL Auth & Hak Akses**

Setiap *role* memiliki endpoint/URL autentikasi tersendiri (misalnya /auth/admin, /auth/pimpinan-bkn, /auth/inspektorat, /auth/ppk, /auth/pengawas, /auth/koordinator). Akses tetap divalidasi di sisi *backend* berdasarkan *role* akun yang terautentikasi.

| No | Role | URL Auth (Contoh) | Hak Akses Utama |
| :---- | :---- | :---- | :---- |
| 1 | **Administrator** | /auth/admin | Akses penuh: manajemen event, titik lokasi event, penetapan item per titik lokasi, penugasan Koordinator & Pengawas, data master, user, dan *role/permission*. |
| 2 | **Pimpinan BKN** | /auth/pimpinan-bkn | Akses baca & unduh menyeluruh (tanpa manajemen/mutasi data): melihat progres absensi, dokumentasi, dan berita acara per titik lokasi serta mengunduh berkas/rekap. |
| 3 | **Inspektorat** | /auth/inspektorat | Sama seperti Pimpinan BKN: melihat progres & bukti per titik lokasi serta mengunduh data/berkas tanpa hak ubah/manajemen data. |
| 4 | **PPK** | /auth/ppk | Sama seperti Pimpinan BKN: melihat progres & bukti per titik lokasi serta mengunduh data/berkas tanpa hak ubah/manajemen data. |
| 5 | **Pengawas** | /auth/pengawas | Khusus titik lokasi yang ditugaskan: absensi harian mandiri (1 foto \+ GPS), memeriksa absensi Koordinator & anggota lapangan, memeriksa berkas berita acara PDF beserta dokumentasi seluruh item pada kegiatan, lalu **ACC** atau kembalikan untuk **Revisi**. |
| 6 | **Koordinator** | /auth/koordinator | Khusus titik lokasi yang ditugaskan: mengelola daftar anggota lapangan (tanpa akun login), absensi harian diri sendiri & anggota lapangan (1 foto \+ GPS per orang), membuat kegiatan, mengunggah dokumentasi seluruh item (minimal 1 foto \+ 1 video \+ GPS per item), mengunggah berita acara (PDF), dan memperbaiki kegiatan berstatus **Revisi**. |

## **3\. Aturan Bisnis & Alur Sistem Inti**

### **3.1 Event dan Titik Lokasi (event\_locations)**

* Satu *event* dapat berjalan di beberapa titik lokasi (contoh: di Kota Pekanbaru terdapat 2 titik lokasi event).  
* Setiap titik lokasi event memiliki:  
  * **Penugasan petugas** sendiri (Koordinator dan Pengawas yang ditentukan Admin).  
  * **Daftar item** sendiri yang ditetapkan Admin (event\_location\_items).

### **3.2 Anggota Lapangan & Absensi Harian**

* **Anggota lapangan** tidak memiliki akun login sistem; datanya dikelola oleh Koordinator (terikat pada titik lokasi/Koordinator).  
* **Absensi dilakukan per hari per orang** (berlaku untuk Pengawas, Koordinator, dan Anggota Lapangan):  
  * Setiap entri absensi 1 orang wajib memuat **1 foto** dan **koordinat GPS** (latitude, longitude, accuracy\_m, captured\_at).  
  * Koordinator menginput absensi dirinya dan anggota lapangan; Pengawas menginput absensi dirinya sendiri dan memeriksa kehadiran Koordinator beserta anggota lapangan.

### **3.3 Kegiatan, Dokumentasi Item & Berita Acara**

* Satu titik lokasi event dapat memiliki beberapa **kegiatan** (activities).  
* Pada **setiap kegiatan**, **seluruh item** yang ditetapkan Admin pada titik lokasi tersebut wajib didokumentasikan.  
* Setiap **dokumentasi per item** pada suatu kegiatan wajib memuat:  
  * **Minimal 1 foto** (gambar).  
  * **Minimal 1 video**.  
  * **Koordinat GPS** (latitude, longitude, accuracy\_m, captured\_at).  
* Setiap **kegiatan** wajib memiliki **berkas Berita Acara berformat PDF** (application/pdf).

### **3.4 Alur Pemeriksaan, Revisi & ACC oleh Pengawas**

* Pengawas meninjau satu kegiatan secara menyeluruh dengan membandingkan **berkas berita acara PDF** terhadap **dokumentasi seluruh item** pada kegiatan tersebut.  
* Keputusan Pengawas:  
  * **ACC (approved):** Seluruh item terdokumentasi sesuai ketentuan dan berita acara PDF telah sesuai.  
  * **Revisi (needs\_revision):** Terdapat kekurangan/ketidaksesuaian; Pengawas mengisi catatan revisi, lalu Koordinator memperbaiki item/berita acara dan mengajukan ulang sebelum di-ACC.

### **3.5 Pemantauan Progres (Pimpinan BKN, Inspektorat, PPK)**

* Ditampilkan terkelompok berdasarkan **titik lokasi event**, mencakup:  
  1. **Progres Absensi** (kehadiran harian Pengawas, Koordinator, dan anggota lapangan beserta bukti foto & titik GPS).  
  2. **Progres Dokumentasi** (kelengkapan dokumentasi seluruh item pada tiap kegiatan: foto, video, dan GPS).  
  3. **Progres Berita Acara & ACC** (status unggah PDF berita acara serta status *draft/submitted/needs\_revision/approved* tiap kegiatan).  
* Mendukung fitur **unduh** berkas bukti (foto, video, PDF berita acara) dan/atau rekap data sesuai hak akses baca-unduh.

## **4\. Rancangan Skema Basis Data (PostgreSQL)**

> 1. **users**: id, name, email, password, is\_active, timestamps *(role dikelola via tabel spatie/laravel-permission)*  
> 2. **events**: id, code (unique), name, start\_date, end\_date, description, timestamps  
> 3. **event\_locations**: id, event\_id, location\_code, location\_name, address, latitude (DECIMAL(10,8)), longitude (DECIMAL(11,8)), timestamps  
> 4. **event\_location\_assignments**: id, event\_location\_id, user\_id, assignment\_role (coordinator / supervisor), timestamps — *Unique pada (event\_location\_id, user\_id, assignment\_role)*  
> 5. **event\_location\_items**: id, event\_location\_id, item\_code, item\_name, unit (nullable), sort\_order, timestamps  
> 6. **field\_members** *(anggota lapangan tanpa akun login)*: id, event\_location\_id, created\_by\_user\_id, name, position\_label (nullable), phone (nullable), is\_active, timestamps  
> 7. **attendances** *(absensi harian per orang)*:  
   * id, event\_location\_id, attendance\_date (DATE)  
   * subject\_type (user / field\_member), user\_id (nullable), field\_member\_id (nullable), recorded\_by\_user\_id  
   * status (present / absent / permission), notes (nullable)  
   * photo\_path, latitude (DECIMAL(10,8)), longitude (DECIMAL(11,8)), accuracy\_m (FLOAT nullable), captured\_at (TIMESTAMP)  
   * timestamps  
> 8. **activities** *(kegiatan pada titik lokasi event)*:  
   * id, event\_location\_id, created\_by\_user\_id, title, description (nullable), activity\_date (nullable)  
   * status (draft / submitted / needs\_revision / approved)  
   * berita\_acara\_pdf\_path (nullable), berita\_acara\_uploaded\_at (TIMESTAMP nullable)  
   * reviewed\_by\_user\_id (nullable), review\_notes (TEXT nullable), reviewed\_at (TIMESTAMP nullable)  
   * timestamps  
> 9. **activity\_item\_documentations** *(dokumentasi per item pada tiap kegiatan)*:  
   * id, activity\_id, event\_location\_item\_id, uploaded\_by\_user\_id  
   * status\_label (nullable), notes (nullable)  
   * latitude (DECIMAL(10,8)), longitude (DECIMAL(11,8)), accuracy\_m (FLOAT nullable), captured\_at (TIMESTAMP)  
   * timestamps — *Unique pada (activity\_id, event\_location\_item\_id)*  
> 10. **item\_documentation\_media** *(lampiran foto & video per dokumentasi item)*:  
    * id, activity\_item\_documentation\_id  
    * media\_type (image / video), file\_path, mime\_type, file\_size\_bytes  
    * timestamps

## **5\. Rencana Pengerjaan Prototype (2 Hari / 16 Jam Efektif)**

### **Hari 1: Fondasi Auth Multi-URL, RBAC & Master Event–Lokasi–Item**

* **Sesi 1 (Jam 1–4):** Setup Laravel \+ Livewire \+ Tailwind \+ Alpine \+ PostgreSQL; pasang spatie/laravel-permission; buat *seeder* 6 *role*, akun uji coba, serta *routing/middleware* URL autentikasi terpisah per *role*.  
* **Sesi 2 (Jam 5–8):** Migrasi & model relasi database (events, event\_locations, event\_location\_assignments, event\_location\_items, field\_members, activities, attendances, activity\_item\_documentations, item\_documentation\_media); halaman CRUD Admin untuk Event, Titik Lokasi, Penugasan Koordinator/Pengawas, dan Item per Titik Lokasi.

### **Hari 2: Absensi, Kegiatan & Dokumentasi Item, ACC Pengawas, dan Monitoring**

* **Sesi 3 (Jam 9–13):**  
  * Form absensi harian per orang (1 foto \+ koordinat GPS via Alpine/Geolocation) untuk Koordinator, Anggota Lapangan, dan Pengawas.  
  * Form pembuatan kegiatan, unggah **Berita Acara (PDF)**, dan unggah **dokumentasi seluruh item** (validasi minimal 1 foto \+ 1 video \+ koordinat GPS per item).  
* **Sesi 4 (Jam 14–16):**  
  * Halaman pemeriksaan Pengawas (lihat absensi, tinjau PDF berita acara \+ foto/video/GPS seluruh item, aksi **ACC** atau **Revisi** dengan catatan).  
  * Halaman *monitoring* per titik lokasi untuk **Pimpinan BKN, Inspektorat, dan PPK** (progres absensi, dokumentasi, berita acara \+ fitur unduh), serta penyesuaian batas ukuran *upload* foto/video/PDF di PHP/Livewire dan pengujian skenario utama.

## **6\. Kriteria Penerimaan Prototype (Acceptance Criteria)**

> 1. Tiap *role* dapat masuk melalui URL autentikasi masing-masing dan hanya mengakses fitur/titik lokasi sesuai wewenangnya.  
> 2. Pada 1 event dengan 2 titik lokasi, tiap titik lokasi dapat memiliki Koordinator, Pengawas, dan daftar item yang berbeda sesuai input Admin.  
> 3. Absensi harian tersimpan per orang (Pengawas, Koordinator, Anggota Lapangan) dengan **1 foto** dan **koordinat GPS**; berita acara tersimpan sebagai berkas **PDF**.  
> 4. Pada setiap kegiatan, **seluruh item** di titik lokasi tersebut memiliki dokumentasi dengan **minimal 1 foto**, **minimal 1 video**, dan **koordinat GPS**.  
> 5. Pengawas dapat memberi status **ACC** atau **Revisi** per kegiatan berdasarkan pemeriksaan berita acara PDF dan dokumentasi item; status **Revisi** dapat diperbaiki kembali oleh Koordinator.  
> 6. Pimpinan BKN, Inspektorat, dan PPK dapat melihat progres absensi, dokumentasi, dan berita acara yang dikelompokkan berdasarkan titik lokasi event serta mengunduh data/berkas.