# Rencana Kerja Detail – Tahap 2, Sesi 2: Skema Event & Master Data Admin

**Referensi:** [PRD Inventaris lanjutan.md](./PRD%20Inventaris%20lanjutan.md) | [Rencana Kerja Tahap 2.md](./Rencana%20Kerja%20Tahap%202.md) | **Sesi Sebelumnya:** [Riwayat Pengerjaan - Sesi 1.md](./Riwayat%20Pengerjaan%20-%20Sesi%201.md)  
**Target Waktu:** Hari 1, Jam 5–8 (4 Jam Efektif)  
**Tujuan Sesi 2:** Membangun seluruh 9 tabel skema basis data domain event di PostgreSQL beserta enum, model Eloquent, relasi, dan mekanisme *location scoping* pada `User`, serta menyediakan halaman CRUD Admin (Livewire Volt + Flux UI) untuk Event, Titik Lokasi Event, Penugasan Koordinator/Pengawas, Daftar Item per Titik Lokasi, dan Manajemen Pengguna & 6 Role.

---

## Tahap 1: Migrasi 9 Tabel Domain Event (Estimasi: 60 Menit)

Mengacu pada **PRD Tahap 2 Bagian 4 (Rancangan Skema Basis Data)**, buat migrasi secara berurutan agar *foreign key constraint* di PostgreSQL dan SQLite `:memory:` berjalan bersih:

1. **Tabel `events`:**
   * `id` (primary key)
   * `code` (`string(64)`, unique) — kode event (contoh: `CPNS-2026-PKU`)
   * `name` (`string`) — nama event
   * `start_date` (`date`)
   * `end_date` (`date`)
   * `description` (`text`, nullable)
   * `timestamps`

2. **Tabel `event_locations`:**
   * `id` (primary key)
   * `event_id` (`foreignId` -> `events.id`, `cascadeOnDelete`)
   * `location_code` (`string(64)`) — kode titik lokasi
   * `location_name` (`string`) — nama titik lokasi
   * `address` (`text`, nullable)
   * `latitude` (`decimal(10, 8)`, nullable)
   * `longitude` (`decimal(11, 8)`, nullable)
   * `timestamps`
   * **Unique constraint** pada `['event_id', 'location_code']` agar kode lokasi unik di dalam satu event.

3. **Tabel `event_location_assignments`:**
   * `id` (primary key)
   * `event_location_id` (`foreignId` -> `event_locations.id`, `cascadeOnDelete`)
   * `user_id` (`foreignId` -> `users.id`, `cascadeOnDelete`)
   * `assignment_role` (`string(32)`) — `coordinator` / `supervisor`
   * `timestamps`
   * **Unique constraint** pada `['event_location_id', 'user_id', 'assignment_role']` (sesuai PRD).

4. **Tabel `event_location_items`:**
   * `id` (primary key)
   * `event_location_id` (`foreignId` -> `event_locations.id`, `cascadeOnDelete`)
   * `item_code` (`string(64)`)
   * `item_name` (`string`)
   * `unit` (`string(32)`, nullable)
   * `sort_order` (`unsignedInteger`, default `0`)
   * `timestamps`
   * **Unique constraint** pada `['event_location_id', 'item_code']` & index `['event_location_id', 'sort_order']`.

5. **Tabel `field_members` (Anggota Lapangan tanpa akun login):**
   * `id` (primary key)
   * `event_location_id` (`foreignId` -> `event_locations.id`, `cascadeOnDelete`)
   * `created_by_user_id` (`foreignId` -> `users.id`, `restrictOnDelete`)
   * `name` (`string`)
   * `position_label` (`string(100)`, nullable)
   * `phone` (`string(32)`, nullable)
   * `is_active` (`boolean`, default `true`)
   * `timestamps`
   * Index pada `['event_location_id', 'is_active']`.

6. **Tabel `attendances` (Absensi Harian per Orang):**
   * `id` (primary key)
   * `event_location_id` (`foreignId` -> `event_locations.id`, `cascadeOnDelete`)
   * `attendance_date` (`date`)
   * `subject_type` (`string(32)`) — `user` / `field_member`
   * `user_id` (`foreignId` nullable -> `users.id`, `restrictOnDelete`)
   * `field_member_id` (`foreignId` nullable -> `field_members.id`, `restrictOnDelete`)
   * `recorded_by_user_id` (`foreignId` -> `users.id`, `restrictOnDelete`)
   * `status` (`string(32)`) — `present` / `absent` / `permission`
   * `notes` (`text`, nullable)
   * `photo_path` (`string`)
   * `latitude` (`decimal(10, 8)`)
   * `longitude` (`decimal(11, 8)`)
   * `accuracy_m` (`double`, nullable)
   * `captured_at` (`timestamp`)
   * `timestamps`
   * Index pada `['event_location_id', 'attendance_date', 'subject_type']`.

7. **Tabel `activities` (Kegiatan pada Titik Lokasi Event):**
   * `id` (primary key)
   * `event_location_id` (`foreignId` -> `event_locations.id`, `cascadeOnDelete`)
   * `created_by_user_id` (`foreignId` -> `users.id`, `restrictOnDelete`)
   * `title` (`string`)
   * `description` (`text`, nullable)
   * `activity_date` (`date`, nullable)
   * `status` (`string(32)`, default `'draft'`) — `draft` / `submitted` / `needs_revision` / `approved`
   * `berita_acara_pdf_path` (`string`, nullable)
   * `berita_acara_uploaded_at` (`timestamp`, nullable)
   * `reviewed_by_user_id` (`foreignId` nullable -> `users.id`, `nullOnDelete`)
   * `review_notes` (`text`, nullable)
   * `reviewed_at` (`timestamp`, nullable)
   * `timestamps`
   * Index pada `['event_location_id', 'status', 'activity_date']`.

8. **Tabel `activity_item_documentations` (Dokumentasi per Item pada Tiap Kegiatan):**
   * `id` (primary key)
   * `activity_id` (`foreignId` -> `activities.id`, `cascadeOnDelete`)
   * `event_location_item_id` (`foreignId` -> `event_location_items.id`, `restrictOnDelete`)
   * `uploaded_by_user_id` (`foreignId` -> `users.id`, `restrictOnDelete`)
   * `status_label` (`string(64)`, nullable)
   * `notes` (`text`, nullable)
   * `latitude` (`decimal(10, 8)`)
   * `longitude` (`decimal(11, 8)`)
   * `accuracy_m` (`double`, nullable)
   * `captured_at` (`timestamp`)
   * `timestamps`
   * **Unique constraint** pada `['activity_id', 'event_location_item_id']` (sesuai PRD).

9. **Tabel `item_documentation_media` (Lampiran Foto & Video per Dokumentasi Item):**
   * `id` (primary key)
   * `activity_item_documentation_id` (`foreignId` -> `activity_item_documentations.id`, `cascadeOnDelete`)
   * `media_type` (`string(20)`) — `image` / `video`
   * `file_path` (`string`)
   * `mime_type` (`string(100)`)
   * `file_size_bytes` (`unsignedBigInteger`)
   * `timestamps`
   * Index pada `['activity_item_documentation_id', 'media_type']`.

---

## Tahap 2: Enum, Model Eloquent & Event Location Scoping (Estimasi: 45 Menit)

1. **Enum (`app/Enums/`):**
   * `AssignmentRole`: `Coordinator = 'coordinator'`, `Supervisor = 'supervisor'` (+ `label()`).
   * `AttendanceSubjectType`: `User = 'user'`, `FieldMember = 'field_member'` (+ `label()`).
   * `AttendanceStatus`: `Present = 'present'`, `Absent = 'absent'`, `Permission = 'permission'` (+ `label()`, `badgeColor()`).
   * `ActivityStatus`: `Draft = 'draft'`, `Submitted = 'submitted'`, `NeedsRevision = 'needs_revision'`, `Approved = 'approved'` (+ `label()`, `badgeColor()`).
   * `DocumentationMediaType`: `Image = 'image'`, `Video = 'video'` (+ `label()`).

2. **Model Eloquent (`app/Models/`):**
   * `Event`: `locations()` (`hasMany` `EventLocation`).
   * `EventLocation`: `event()`, `assignments()`, `coordinators()`, `supervisors()`, `items()` (ordered by `sort_order`, `id`), `fieldMembers()`, `attendances()`, `activities()`.
   * `EventLocationAssignment`: `eventLocation()`, `user()`, cast `assignment_role` -> `AssignmentRole`.
   * `EventLocationItem`: `eventLocation()`, `documentations()`.
   * `FieldMember`: `eventLocation()`, `createdBy()`, `attendances()`, `scopeActive()`.
   * `Attendance`: `eventLocation()`, `user()`, `fieldMember()`, `recordedBy()`, cast `subject_type`, `status`, `attendance_date`, `captured_at`.
   * `Activity`: `eventLocation()`, `createdBy()`, `reviewedBy()`, `documentations()`, cast `status`, `activity_date`, `berita_acara_uploaded_at`, `reviewed_at`.
   * `ActivityItemDocumentation`: `activity()`, `item()`, `uploadedBy()`, `media()`, helper `imageMedia()` dan `videoMedia()`.
   * `ItemDocumentationMedia`: `documentation()`, cast `media_type` -> `DocumentationMediaType`.

3. **Scoping Lokasi Event pada `App\Models\User`:**
   * Relasi: `eventLocationAssignments()`, `assignedEventLocations()`, `fieldMembersCreated()`.
   * Helper:
     * `accessibleEventLocations(?AssignmentRole $asRole = null): Builder` — role `administrator`, `pimpinan-bkn`, `inspektorat`, `ppk` dapat mengakses seluruh titik lokasi event; `koordinator` & `pengawas` dibatasi pada titik lokasi yang ditugaskan di `event_location_assignments` (dengan filter opsional `$asRole`).
     * `accessibleEventLocationIds(?AssignmentRole $asRole = null): Collection`
     * `hasAccessToEventLocation(int|EventLocation $eventLocation, ?AssignmentRole $asRole = null): bool`

---

## Tahap 3: Halaman CRUD Admin (Livewire Volt + Flux UI) & Seeder Contoh (Estimasi: 90 Menit)

Seluruh rute dan method aksi mutasi wajib diproteksi `permission:events.manage` (atau `permission:users.manage` untuk pengguna) baik di middleware rute maupun `abort_unless(Auth::user()?->can(...), 403)` di dalam method komponen:

1. **Rute Admin (`routes/web.php`):**
   * `GET /admin/events` (`admin.events.index`, `permission:events.manage`)
   * `GET /admin/events/{event}/locations` (`admin.events.locations`, `permission:events.manage`)
   * `GET /admin/users` (`admin.users.index`, `permission:users.manage`)
   * Pastikan tautan di [sidebar.blade.php](../../resources/views/components/layouts/app/sidebar.blade.php) otomatis mengarah ke rute-rute ini (sudah disiapkan dengan `Route::has(...)`).

2. **Halaman Manajemen Event (`resources/views/livewire/admin/events/index.blade.php`):**
   * Daftar event dengan pencarian *case-insensitive* (`LOWER(code) LIKE ?` / `LOWER(name) LIKE ?`) dan pagination.
   * Modal tambah/edit Event (`code` uppercase otomatis, `name`, `start_date`, `end_date` >= `start_date`, `description`).
   * Aksi hapus Event dengan pengaman apabila sudah memiliki kegiatan/absensi di dalamnya, serta tombol **Kelola Titik Lokasi** menuju `/admin/events/{event}/locations`.

3. **Halaman Titik Lokasi, Penugasan & Item Event (`resources/views/livewire/admin/events/locations.blade.php`):**
   * Menampilkan ringkasan Event terpilih dan daftar Titik Lokasi (`event_locations`).
   * CRUD Titik Lokasi Event (`location_code`, `location_name`, `address`, `latitude`, `longitude`).
   * **Kelola Penugasan Petugas per Titik Lokasi:** memilih/menugaskan user ber-role `koordinator` dan user ber-role `pengawas` ke titik lokasi terpilih (sync `event_location_assignments` dalam `DB::transaction`, validasi agar hanya user dengan role yang sesuai dan `is_active = true` yang dapat ditugaskan).
   * **Kelola Daftar Item per Titik Lokasi:** tambah, ubah, urutkan (`sort_order`), dan hapus `event_location_items` (`item_code`, `item_name`, `unit`, `sort_order`), dengan pengaman hapus apabila item sudah dipakai pada `activity_item_documentations`.

4. **Halaman Manajemen Pengguna & 6 Role (`resources/views/livewire/admin/users/index.blade.php`):**
   * Daftar pengguna dengan pencarian *case-insensitive*, filter role (6 role Tahap 2), dan pagination.
   * Modal tambah/edit pengguna: `name`, `email`, `password` (wajib saat buat, opsional saat edit), `role` (6 role Tahap 2), dan status `is_active` (dengan proteksi mencegah menonaktifkan akun sendiri).

5. **Seeder Data Event Contoh (`database/seeders/EventDemoSeeder.php`):**
   * Membuat 1 Event contoh (misal `EV-CPNS-2026` — *Pelaksanaan Seleksi CPNS 2026*) dengan **2 titik lokasi berbeda** (misal `PKU-01` & `PKU-02`), menugaskan `koordinator@event.test` & `pengawas@event.test`, serta mengisi daftar item berbeda pada masing-masing titik lokasi untuk memudahkan uji coba Sesi 3–4.
   * Daftarkan pada `DatabaseSeeder` (secara idempoten).

---

## Tahap 4: Pengujian Otomatis & Verifikasi Sesi 2 (Estimasi: 45 Menit)

1. **Feature Test Skema & Scoping (`tests/Feature/EventSchemaTest.php`):**
   * Menguji unique constraint pada `events.code`, `(event_id, location_code)`, `(event_location_id, user_id, assignment_role)`, `(event_location_id, item_code)`, dan `(activity_id, event_location_item_id)`.
   * Menguji relasi lengkap dari `Event` → `EventLocation` → `EventLocationItem` / `EventLocationAssignment` / `FieldMember` / `Attendance` / `Activity` → `ActivityItemDocumentation` → `ItemDocumentationMedia`.
   * Menguji `User::accessibleEventLocations()` & `hasAccessToEventLocation()` untuk `administrator`, `pimpinan-bkn`, `koordinator`, dan `pengawas` (termasuk perbedaan role penugasan `Coordinator` vs `Supervisor`).

2. **Feature Test CRUD Admin (`tests/Feature/AdminEventManagementTest.php`):**
   * Menguji `administrator` dapat membuat/mengubah Event, membuat 2 titik lokasi dalam 1 event, menugaskan Koordinator & Pengawas berbeda, dan menetapkan daftar item berbeda per titik lokasi (memenuhi Kriteria Penerimaan #2 PRD).
   * Menguji `administrator` dapat membuat/mengubah pengguna pada 6 role Tahap 2 serta memblokir penonaktifan akun sendiri.
   * Menguji penolakan `403` pada rute dan aksi mutasi Livewire untuk role non-Admin (`koordinator`, `pengawas`, `pimpinan-bkn`, `inspektorat`, `ppk`).

3. **Verifikasi Akhir Sesi 2:**
   * Jalankan `php artisan migrate --force` dan `php artisan db:seed --force` di PostgreSQL (`inventaris_db`).
   * Jalankan `npm run build`.
   * Jalankan `php artisan test` dan pastikan seluruh suite (Tahap 1 + Tahap 2 Sesi 1 & Sesi 2) lulus.
