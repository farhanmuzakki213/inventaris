# Rencana Kerja: Perbaikan Menu Ringkasan & Paket Arsip ZIP pada Monitoring

Tanggal: 16 Desember 2026

## 1. Tujuan
1. Menyederhanakan tab **Ringkasan Titik Lokasi** pada halaman Monitoring & Unduhan (`resources/views/livewire/monitoring/index.blade.php`):
   - Menghapus tombol **Antrekan ZIP** dan **Unduh ZIP Lokasi** pada tabel titik lokasi (hanya menyisakan **Detail Kegiatan**).
   - Menghapus tombol **Antrekan ZIP Event** dan **Unduh ZIP Event** pada header halaman Monitoring.
2. Meningkatkan tab **Paket Arsip ZIP** agar menampilkan **semua data Event dan Titik Lokasi** yang dapat diakses oleh user:
   - Jika arsip ZIP sudah tersedia (`Completed` dan file fisik ada di storage): tampilkan tombol **Unduh ZIP** langsung (`monitoring.download.archive-job`).
   - Jika arsip ZIP belum tersedia/kedaluwarsa namun memiliki berkas dokumentasi/absensi: tampilkan tombol **Buat & Unduh ZIP** secara langsung (`monitoring.download.event-zip` / `monitoring.download.location-zip`).
   - Jika belum ada berkas sama sekali: tampilkan status **Belum Ada Berkas**.
3. Menambahkan **filter khusus pada tab Paket Arsip ZIP** (selain filter Event, Lokasi, dan Pencarian di atas):
   - **Jenis Arsip**: `Semua Jenis`, `ZIP Event`, `ZIP Lokasi`.
   - **Status ZIP**: `Semua Status`, `ZIP Tersedia`, `Siap Dibuat`, `Belum Ada Berkas`.

---

## 2. Rincian Perubahan Teknis

### Tahap A: `app/Services/MonitoringService.php`
1. Pada `buildMonitoringOverview()`:
   - Bangun koleksi `archiveEntries` yang berisi seluruh **Event** (jika tidak sedang memfilter satu lokasi spesifik) dan seluruh **Titik Lokasi** terakses sesuai `eventFilter`, `locationFilter`, dan `search`.
   - Untuk setiap entri (Event / Lokasi), tentukan:
     - `latestJob`: `ArchiveExportJob` terbaru untuk target tersebut (`scope_type = 'event'` atau `'location'`).
     - `hasValidFile`: apakah `$latestJob` berstatus `Completed` dan file fisiknya masih ada (`is_file(storage_path('app/private/'.$latestJob->file_path))`).
     - `hasDownloadableFiles`: apakah Event/Lokasi memiliki minimal 1 berkas (foto absensi, Berita Acara PDF, atau media item).
     - `zipStatus`: `'available'` (ZIP Tersedia), `'ready_to_build'` (Siap Dibuat), `'pending'` (Dalam Antrean/Gagal), atau `'empty'` (Belum Ada Berkas).
   - Kembalikan `archiveEntries` dalam array hasil `buildMonitoringOverview()` (tetap pertahankan `recentArchiveJobs` untuk kompatibilitas).

### Tahap B: `resources/views/livewire/monitoring/index.blade.php`
1. Tambahkan properti filter Livewire:
   - `public string $archiveTypeFilter = '';` (`''`, `'event'`, `'location'`)
   - `public string $archiveStatusFilter = '';` (`''`, `'available'`, `'ready_to_build'`, `'empty'`)
2. Header halaman Monitoring:
   - Hapus tombol **Antrekan ZIP Event** dan **Unduh ZIP Event**.
3. Tab **Ringkasan Titik Lokasi**:
   - Hapus tombol **Antrekan ZIP** dan **Unduh ZIP Lokasi** pada kolom **Aksi** tabel (sisakan tombol **Detail Kegiatan**).
4. Tab **Paket Arsip ZIP**:
   - Tambahkan bar filter **Jenis Arsip** (`archiveTypeFilter`) dan **Status ZIP** (`archiveStatusFilter`) + tombol reset filter bila aktif.
   - Tampilkan tabel daftar seluruh Event dan Titik Lokasi hasil filter dengan kolom:
     - **Jenis & Target** (`ZIP Event` / `ZIP Lokasi`, kode & nama)
     - **Status Arsip** (`ZIP Tersedia`, `Siap Dibuat`, `Belum Ada Berkas`, atau status job `Pending`/`Failed`)
     - **Detail Arsip** (waktu pembuatan & ukuran file jika ada, atau keterangan kesiapan berkas)
     - **Aksi** (`Unduh ZIP` jika tersedia, `Buat & Unduh ZIP` jika belum tersedia tapi ada berkas, `Proses Sekarang` jika job masih Pending/Failed, atau `-` jika belum ada berkas)
   - Perbarui label count pada tombol tab **Paket Arsip ZIP** menjadi jumlah entri Event & Lokasi (`$archiveEntries->count()`).

### Tahap C: Pembaruan & Eksekusi Automated Tests
1. Perbarui `tests/Feature/MonitoringMapAndAggregateArchiveTest.php` agar sesuai dengan perubahan UI Ringkasan & Paket Arsip ZIP (termasuk menguji filter Jenis & Status pada tab Paket Arsip ZIP, `Buat & Unduh ZIP`, dan `Unduh ZIP`).
2. Jalankan `php artisan test` untuk memverifikasi seluruh skenario terkait.
