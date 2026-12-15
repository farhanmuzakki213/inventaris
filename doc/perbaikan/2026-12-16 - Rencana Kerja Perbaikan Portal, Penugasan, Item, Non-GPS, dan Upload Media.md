# Rencana Kerja Perbaikan Portal, Penugasan, Item, Non-GPS, dan Upload Media

**Tanggal:** 16 Desember 2026  
**Referensi Diskusi:** Permintaan perbaikan lanjutan pasca-deploy Render + Supabase.

---

## Ringkasan Ruang Lingkup

1. **Portal Login Tanpa Menu Admin:**
   - Menghilangkan kartu/menu portal **Administrator** dari halaman portal (`welcome.blade.php` dan `login.blade.php`).
   - Endpoint `/auth/admin` tetap aktif dan dapat diakses langsung melalui URL.
2. **Pembatasan Penugasan Petugas (1 Pengawas & 1 Koordinator Global):**
   - Setiap titik lokasi maksimal hanya memiliki **1 Pengawas** dan **1 Koordinator**.
   - Akun Pengawas atau Koordinator yang sudah memiliki penugasan di titik lokasi mana pun secara keseluruhan tidak dapat dipilih/ditugaskan ke titik lokasi lain.
3. **Penghapusan GPS Absensi & Dokumentasi + Wajib Koordinat & Map Picker Titik Lokasi:**
   - Kolom `latitude`, `longitude`, `accuracy_m`, dan `captured_at` pada `attendances` serta `activity_item_documentations` dibuat `nullable()` agar data lama di database tetap aman.
   - Seluruh input, skrip geolokasi, validasi, dan tampilan koordinat GPS pada form/detail Absensi dan Dokumentasi Item dihapus.
   - Peta Sebaran Titik Lokasi di `/monitoring` tetap dipertahankan (mengambil koordinat dari master `event_locations`).
   - Pada form Tambah/Edit Titik Lokasi (`admin/events/locations`), input `latitude` dan `longitude` dibuat **wajib** dan dilengkapi **Map Picker interaktif (Leaflet)** agar Admin dapat mengisi koordinat manual atau memilih titik langsung di peta.
4. **Pembaruan Master Item (`quantity`, `description`, & Kode Otomatis `read-only`):**
   - Menambahkan kolom `quantity` (integer wajib, minimal `1`) dan `description` (teks opsional) pada tabel `event_location_items`.
   - Kode item dibuat otomatis di backend dengan format `ITM-{KODE_TITIK_LOKASI}-001`, `002`, dst. dan ditampilkan sebagai field **read-only**.
   - Informasi `quantity` dan `description` ditampilkan pada Pengaturan Item (`admin/events/locations`), Dokumentasi Kegiatan (`activities/show`), Pemeriksaan Pengawas (`reviews/show`), serta ringkasan teks ZIP (`ArchiveExportService`).
5. **Upload Media Terpadu Drag & Drop + Minimal 3 Foto & 1 Video:**
   - Menggabungkan input upload foto dan video menjadi **1 zona Drag & Drop terpadu** dengan antrean upload per file di belakang layar (`$wire.upload(...)`) sehingga batas **5 MB per foto** dan **30 MB per video** berlaku murni per file.
   - Menegakkan syarat minimal **3 foto** (maks. 10) dan minimal **1 video** (maks. 3) per item, tetap mendukung edit parsial (mis. ubah catatan saja atau ganti 1 foto).
6. **Penyesuaian Seeder & Pengujian:**
   - Menyesuaikan `EventDemoSeeder` dan `ManualTestSeeder` dengan seluruh aturan terbaru (1 pengawas & 1 koordinator unik global, item `ITM-{KODE}-001` dengan `quantity` & `description`, tanpa GPS di absensi/dokumentasi, minimal 3 foto + 1 video per item).
   - Memperbarui dan memverifikasi test suite serta `npm run build`.
