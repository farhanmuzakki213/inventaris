# Panduan & Ringkasan Data Uji Manual

Data uji dibuat melalui [ManualTestSeeder.php](../database/seeders/ManualTestSeeder.php) dan menggunakan berkas sampel media eksternal valid di folder [storage/app/manual-test-samples](../storage/app/manual-test-samples):
* `foto-lokasi-1.jpg` (`image/jpeg`)
* `foto-perangkat-2.jpg` (`image/jpeg`)
* `foto-absensi-3.jpg` (`image/jpeg`)
* `video-sampel.mp4` (`video/mp4`)
* `berita-acara-sampel.pdf` (`application/pdf`)

> **Reset ulang kapan saja:**
> ```bash
> php artisan migrate:fresh --seed --seeder=ManualTestSeeder --force
> ```

---

## 1. Akun Pengujian (Password Semua Akun: `password`)

| Role | Email | Status | Cakupan Tugas / Akses |
| :--- | :--- | :--- | :--- |
| `administrator` | `admin@event.test` | Aktif | Manajemen Event, Lokasi, Penugasan, User, & Monitoring |
| `pimpinan-bkn` | `pimpinan@event.test` | Aktif | Monitoring, Peta Sebaran, Unduhan ZIP & Log Audit |
| `inspektorat` | `inspektorat@event.test` | Aktif | Monitoring, Peta Sebaran, Audit Log Revisi & Log Unduhan |
| `ppk` | `ppk@event.test` | Aktif | Monitoring, Peta Sebaran, Unduhan ZIP & Log Audit |
| `pengawas` | `pengawas@event.test` | Aktif | Pengawas di `PKU-01`, `PKU-02`, dan `SBY-01` |
| `pengawas` | `pengawas2@event.test` | Aktif | Pengawas di `JKT-01` |
| `koordinator` | `koordinator@event.test` | Aktif | Koordinator di `PKU-01` dan `SBY-01` |
| `koordinator` | `koordinator2@event.test` | Aktif | Koordinator di `PKU-02` dan `JKT-01` |
| `koordinator` | `inactive.event@event.test` | **Nonaktif** | Untuk uji penolakan login akun nonaktif |

---

## 2. Kondisi Data Uji per Event & Titik Lokasi

1. **Event `EV-CPNS-2026` (Pelaksanaan Seleksi CPNS 2026):**
   * **`PKU-01` (Status Peta: Hijau / Siap ACC):**
     * 3 item wajib, 3 anggota lapangan (2 aktif, 1 nonaktif), 4 absensi.
     * 1 kegiatan (`Persiapan Ruang CAT & Registrasi Hari 1`) berstatus **`approved` (ACC)** lengkap dengan histori **2 putaran revisi** di `activity_review_logs`.
   * **`PKU-02` (Status Peta: Biru / Dalam Progres):**
     * 2 item wajib, 2 anggota lapangan aktif, 2 absensi.
     * 3 kegiatan dengan 3 status berbeda untuk diuji langsung:
       * `Instalasi Tenda & Genset Sesi Pagi` (**`submitted`**) → siap di-**ACC** atau **Minta Revisi** oleh `pengawas@event.test`.
       * `Pengecekan Ulang Kelistrikan Cadangan` (**`needs_revision`**) → siap diperbaiki & diajukan ulang oleh `koordinator2@event.test`.
       * `Draft Persiapan Hari Ke-2 Kampus B` (**`draft`**, baru 1/2 item & tanpa PDF) → siap dilengkapi oleh `koordinator2@event.test`.

2. **Event `EV-PPPK-2026` (Uji Kompetensi PPPK Tahap II 2026):**
   * **`JKT-01` (Status Peta: Biru / Dalam Progres):**
     * 2 item wajib, 1 anggota lapangan, 2 absensi.
     * 1 kegiatan **`approved`** + 1 kegiatan **`submitted`** (`Monitoring Pelaksanaan Sesi I Jakarta` siap di-review `pengawas2@event.test`).
   * **`SBY-01` (Status Peta: Merah / Belum Ada Data):**
     * 2 item wajib, **0 absensi & 0 kegiatan** → siap dipakai `koordinator@event.test` untuk tes input absensi & buat kegiatan baru dari awal.

---

## 3. Skenario Uji Manual Cepat

1. **Login Portal & Isolasi Role (`/` & `/login/{role}`):** Uji login lintas portal (harus ditolak) dan login `inactive.event@event.test` (harus ditolak).
2. **Admin Event & User (`/admin/events`, `/admin/users`):** Login `admin@event.test`, cek manajemen event, lokasi, penugasan, dan proteksi nonaktifkan diri sendiri.
3. **Anggota Lapangan & Absensi (`/field-members`, `/attendances`):** Login `koordinator@event.test`, rekam absensi di `SBY-01` memakai `foto-absensi-3.jpg` + GPS.
4. **Dokumentasi, Upload Sampel & Revisi (`/activities`):**
   * Login `koordinator2@event.test` → buka kegiatan **`needs_revision`** atau **`draft`** di `PKU-02`, unggah berkas dari `storage/app/manual-test-samples/` lalu ajukan.
   * Login `admin@event.test` → buka kegiatan **`approved`** di `PKU-01` untuk mengecek timeline **Riwayat Aktivitas & Revisi (Audit Log)** 2 putaran revisi (khusus Admin).
5. **Pemeriksaan Pengawas (`/reviews`):** Login `pengawas@event.test` → cek isolasi lokasi (tidak bisa akses `JKT-01`), lakukan **ACC** / **Minta Revisi** pada kegiatan `PKU-02`.
6. **Monitoring, Peta Interaktif & ZIP Agregat (`/monitoring`):**
   * Login `pimpinan@event.test` / `inspektorat@event.test` / `ppk@event.test`.
   * Verifikasi marker peta (**1 Hijau**, **2 Biru**, **1 Merah**), klik marker → **Fokus Lokasi**.
   * Cek modal **Lihat Bukti** (foto, video MP4, pratinjau PDF) — pastikan timeline audit log tidak tampil untuk non-Admin.
   * Uji **Unduh ZIP Lokasi**, **Unduh ZIP Event**, tombol **Proses Sekarang** pada antrean `EV-CPNS-2026`, serta **Unduh ZIP** pada `PKU-01`.
   * Login `admin@event.test` → buka `/monitoring` untuk memverifikasi **Riwayat Aktivitas & Revisi (Audit Log)** di modal bukti dan tabel **Riwayat Unduhan Bukti Terbaru** (khusus Admin).
