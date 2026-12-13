# Rencana Kerja: Perbaikan Menyeluruh UI/UX Halaman Monitoring & Unduhan

**Tanggal Penyusunan:** 14 Desember 2026  
**Status:** Selesai & Terverifikasi  
**Basis Terakhir:** [Rencana Kerja Tabel Prioritas Pengawasan & Konsolidasi Card Detail Kegiatan](./2026-12-14%20-%20Rencana%20Kerja%20Tabel%20Prioritas%20Pengawasan%20dan%20Konsolidasi%20Card%20Detail%20Kegiatan.md)

---

## 1. Hasil Audit UI/UX Halaman Monitoring & Unduhan (`/monitoring`)

Dari peninjauan menyeluruh terhadap [monitoring/index.blade.php](../../resources/views/livewire/monitoring/index.blade.php), ditemukan beberapa hal yang membuat tampilan kurang rapi, memakan banyak ruang, atau mengandung redundansi/sisa kode lama:

1. **Header & Subheading Kurang Akurat:**
   * Subheading masih menyebut *"Rincian dokumentasi kegiatan, absensi per lokasi..."* padahal rincian kegiatan dan absensi sudah dipindahkan ke `/activities?location={id}` dan `/activities/{activity}`.
   * Tombol `Ringkasan & Peta` di header lebih jelas jika dilabeli `Kembali ke Dashboard`.
2. **Tab 1 — Ringkasan Titik Lokasi Masih Berbentuk Kartu Bertumpuk & Redundan:**
   * Setiap lokasi dirender sebagai kartu besar tersendiri sehingga memakan ruang vertikal panjang.
   * **Duplikasi angka:** `<x-location-progress-bar>` sudah menampilkan `Item %`, `Berita Acara PDF X/Y`, dan `ACC X/Y`, lalu baris footer di bawahnya mengulang lagi `Kegiatan`, `ACC X/Y`, dan `PDF X/Y`.
   * Alamat singkat lokasi dan jumlah anggota aktif belum tampil pada ringkasan lokasi.
3. **Tab 2 — Paket Arsip ZIP Masih Berupa Kartu Bertumpuk & Teks Kosong Kedaluwarsa:**
   * Teks keadaan kosong masih menyebut nama tab lama (*"tab Detail Lokasi & Kegiatan"*).
   * Daftar arsip ZIP masih berupa susunan div bertumpuk, belum seragam dengan format tabel di Dashboard maupun Tab 3.
4. **Tab 3 — Riwayat Unduhan (`Administrator`):**
   * Gaya tabel belum seragam dengan tabel lain (`thead` polos tanpa latar belakang dan border tabel penuh), serta kolom `Jenis` masih menampilkan slug teknis mentah (`location_zip`, `berita_acara_pdf`, dll.).
5. **Dead Code Modal & Lightbox (~175 Baris Tidak Terpakai):**
   * Modal `showDetailModal` (*Detail Bukti Kegiatan*) dan lightbox foto di bagian bawah `monitoring/index.blade.php` sudah tidak memiliki tombol pemicu di UI karena detail kegiatan kini langsung dibuka pada halaman utuh `/activities/{activity}`. Menghapusnya membuat komponen lebih ringan dan bebas query yang tidak terpakai.

---

## 2. Rincian Perbaikan Menyeluruh (`monitoring/index.blade.php`)

### 2.1 Header & Bar Filter
* Memperbarui judul & subheading menjadi ringkas dan akurat: *"Ringkasan progres titik lokasi, pengemasan arsip ZIP agregat, serta riwayat unduhan sistem."*
* Mengubah label tombol `Ringkasan & Peta` menjadi **Kembali ke Dashboard**.
* Mempertahankan 3 kontrol filter (`Filter Event`, `Filter Titik Lokasi`, `Cari Event / Titik Lokasi`) beserta tombol `Reset Filter` dan tab navigasi URL (`Ringkasan Titik Lokasi`, `Paket Arsip ZIP`, dan `Riwayat Unduhan` khusus Admin).

### 2.2 Tab 1 — Tabel Ringkasan Titik Lokasi (4 Kolom, Tanpa Duplikasi)
Mengganti daftar kartu bertumpuk menjadi **tabel responsif** (`overflow-x-auto`) dengan 4 kolom:
1. **Titik Lokasi:** Kode Event • Badge Kode Lokasi • Badge Status Kesiapan (`Siap Penuh` / `Berjalan` / `Kosong`), Nama Lokasi, serta Alamat singkat (`line-clamp-1`).
2. **Petugas & Cakupan:** Nama **Pengawas**, Nama **Koordinator**, serta cakupan `{items_count} Item Wajib` • `{active_field_members} Anggota Aktif`.
3. **Progres & Absensi:**
   * `<x-location-progress-bar :progress="$entry['progress']" :compact="true" />` (satu-satunya sumber angka `Item %`, `Berita Acara PDF`, dan `ACC` — tanpa pengulangan).
   * 1 baris ringkas di bawahnya: `Kegiatan: {total}` • `Absensi: {total} entri (Hadir {present}, Izin {permission}, Tidak Hadir {absent})`.
4. **Aksi:**
   * Tombol **Detail Kegiatan** (`route('activities.index', ['location' => $location->id])`, `wire:navigate`).
   * Tombol **Unduh ZIP Lokasi** & **Antrekan ZIP** (khusus `monitoring.download` bila tersedia berkas).

### 2.3 Tab 2 — Tabel Antrean & Paket Arsip ZIP Agregat
* Memperbarui teks keadaan kosong agar merujuk ke tab **Ringkasan Titik Lokasi**.
* Mengubah daftar div `$recentArchiveJobs` menjadi **tabel responsif** yang seragam dengan 4 kolom:
  1. **Jenis & Target:** Badge `ZIP Lokasi` / `ZIP Event` + Kode Event & Lokasi.
  2. **Status:** Badge status (`Menunggu`, `Diproses`, `Selesai`, `Gagal`) beserta pesan error jika gagal.
  3. **Peminta & Detail:** Nama peminta, waktu permintaan (`WIB`), dan ukuran berkas (`KB`).
  4. **Aksi:** Tombol **Proses Sekarang**, **Unduh ZIP**, atau badge **Kedaluwarsa**.

### 2.4 Tab 3 — Tabel Riwayat Unduhan Bukti Terbaru (Khusus `Administrator`)
* Menyeragamkan gaya tabel (`border`, `bg-zinc-50` pada `thead`, `divide-y`) agar konsisten dengan Tab 1 dan Tab 2.
* Memetakan slug `download_type` ke label yang ramah pengguna (misal: `Berita Acara PDF`, `Media Item`, `Foto Absensi`, `ZIP Kegiatan`, `ZIP Lokasi`, `ZIP Event`) agar mudah dipahami tanpa mengerti istilah teknis database.

### 2.5 Pembersihan Dead Code Modal & Lightbox
* Menghapus state dan method yang tidak lagi dipicu dari UI (`$showDetailModal`, `$selectedActivityId`, `openActivityDetail()`, blok modal `showDetailModal`, serta `lightboxUrl` / lightbox modal) dari [monitoring/index.blade.php](../../resources/views/livewire/monitoring/index.blade.php) sehingga komponen lebih bersih dan ringan.

---

## 3. Penyesuaian Pengujian Otomatis (`tests/Feature/`)

1. **[tests/Feature/MonitoringDashboardAndDownloadTest.php](../../tests/Feature/MonitoringDashboardAndDownloadTest.php):**
   * Memastikan tabel **Ringkasan Titik Lokasi** menampilkan header kolom tabel (`Titik Lokasi`, `Petugas & Cakupan`, `Progres & Absensi`, `Aksi`), data `PKU-01` & `PKU-02`, nama Pengawas/Koordinator, progres `100%` / `0%`, tombol **Detail Kegiatan**, serta tombol **Unduh ZIP Lokasi** tanpa duplikasi.
2. **[tests/Feature/MonitoringMapAndAggregateArchiveTest.php](../../tests/Feature/MonitoringMapAndAggregateArchiveTest.php):**
   * Memastikan tabel **Paket Arsip ZIP** (`queueLocationArchive`, `queueEventArchive`, `processPendingArchiveJob`, `Unduh ZIP`, `Kedaluwarsa`) serta label jenis unduhan pada tab `downloads` terverifikasi lulus.
3. **[tests/Feature/ActivityAuditLogTest.php](../../tests/Feature/ActivityAuditLogTest.php):**
   * Menghapus pemanggilan usang `openActivityDetail` pada `monitoring.index` (karena modal tersebut sudah dihapus dari UI), dan tetap menguji visibilitas timeline audit log pada `/activities/{activity}` & `/reviews/{activity}` serta tab `?tab=downloads` pada `/monitoring` khusus untuk `administrator`.

---

## 4. Hasil Verifikasi Setelah Eksekusi

1. **`php artisan view:cache`:** Berhasil mengompilasi seluruh template Blade tanpa error (`Blade templates cached successfully.`).
2. **`npm run build`:** Build produksi Vite (`vite v6.1.1`) selesai tanpa error dalam `1.54s`.
3. **`php artisan test`:** Seluruh **54 test lulus (784 assertions)** dalam `52.92s`.
