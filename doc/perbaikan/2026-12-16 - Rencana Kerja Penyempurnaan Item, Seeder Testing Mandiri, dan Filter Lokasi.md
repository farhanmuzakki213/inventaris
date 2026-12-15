# Rencana Kerja Penyempurnaan Item, Seeder Testing Mandiri, dan Filter Lokasi

**Tanggal:** 16 Desember 2026

## Langkah Pengerjaan
1. **Pemisahan Kolom Tabel Daftar Item Titik Lokasi (`admin/events/locations.blade.php`):**
   - Memisahkan kolom tabel menjadi `#`, `Kode`, `Nama Item`, `Quantity`, `Satuan`, `Deskripsi`, `Aksi` dengan lebar modal `max-w-4xl`.
2. **Audit Konsistensi Informasi Item di Seluruh Halaman:**
   - Memastikan `item_code`, `item_name`, `quantity`, `unit`, dan `description` tampil lengkap dan benar pada `admin/events/locations.blade.php`, `activities/show.blade.php`, `reviews/show.blade.php`, dan `MonitoringService::appendActivityEntriesToZip()`.
3. **Penggantian Filter Lokasi dengan Badge untuk Koordinator & Pengawas:**
   - Pada `attendances/index.blade.php`, `activities/index.blade.php`, `field-members/index.blade.php`, dan `reviews/index.blade.php`, khusus role `koordinator` dan `pengawas` dropdown filter titik lokasi disembunyikan dan diganti dengan badge titik lokasi tugasnya.
4. **Pembaruan `ManualTestSeeder` Menjadi Mandiri & Sesuai Alur Bisnis:**
   - Tidak memanggil `EventDemoSeeder`, membersihkan data event/lokasi/item/absensi/kegiatan/arsip uji sebelumnya sebelum seeding ulang.
   - Memastikan setiap kegiatan yang diajukan (`submitted` / `needs_revision`) atau di-ACC (`approved`) telah memenuhi syarat absensi petugas lokasi terkait, dokumentasi lengkap (min. 3 foto + 1 video per item tanpa GPS), serta Berita Acara PDF.
5. **Verifikasi Akhir:**
   - Pemeriksaan syntax PHP (`php -l`) dan kompilasi aset (`npm run build`).
