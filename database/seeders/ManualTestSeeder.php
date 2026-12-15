<?php

namespace Database\Seeders;

use App\Enums\ArchiveExportStatus;
use App\Enums\AssignmentRole;
use App\Enums\AttendanceStatus;
use App\Enums\AttendanceSubjectType;
use App\Models\Activity;
use App\Models\ActivityReviewLog;
use App\Models\ArchiveExportJob;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\EventLocation;
use App\Models\EventLocationAssignment;
use App\Models\EventLocationItem;
use App\Models\FieldMember;
use App\Models\ItemDocumentationMedia;
use App\Models\MonitoringDownloadLog;
use App\Models\User;
use App\Services\ActivityDocumentationService;
use App\Services\ActivityReviewService;
use App\Services\ArchiveExportService;
use App\Services\AttendanceService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class ManualTestSeeder extends Seeder
{
    /**
     * Seed comprehensive data and real external sample media files for end-to-end manual testing.
     */
    public function run(): void
    {
        $this->cleanPreviousTestFiles();
        $this->cleanPreviousDatabaseRecords();

        $this->call([
            RolePermissionSeeder::class,
            UserSeeder::class,
        ]);

        $samples = $this->resolveSampleFiles();

        // 1. Additional users for testing location-scoped isolation across multiple locations
        $koordinator1 = User::where('email', 'koordinator@event.test')->firstOrFail();
        $pengawas1 = User::where('email', 'pengawas@event.test')->firstOrFail();
        $ppk = User::where('email', 'ppk@event.test')->firstOrFail();
        $inspektorat = User::where('email', 'inspektorat@event.test')->firstOrFail();

        $koordinator2 = User::updateOrCreate(
            ['email' => 'koordinator2@event.test'],
            [
                'name' => 'Koordinator Lapangan 2',
                'password' => Hash::make('password'),
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );
        $koordinator2->syncRoles(['koordinator']);

        $pengawas2 = User::updateOrCreate(
            ['email' => 'pengawas2@event.test'],
            [
                'name' => 'Pengawas Lapangan 2',
                'password' => Hash::make('password'),
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );
        $pengawas2->syncRoles(['pengawas']);

        $koordinator3 = User::updateOrCreate(
            ['email' => 'koordinator3@event.test'],
            [
                'name' => 'Koordinator Lapangan 3',
                'password' => Hash::make('password'),
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );
        $koordinator3->syncRoles(['koordinator']);

        $pengawas3 = User::updateOrCreate(
            ['email' => 'pengawas3@event.test'],
            [
                'name' => 'Pengawas Lapangan 3',
                'password' => Hash::make('password'),
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );
        $pengawas3->syncRoles(['pengawas']);

        $koordinator4 = User::updateOrCreate(
            ['email' => 'koordinator4@event.test'],
            [
                'name' => 'Koordinator Lapangan 4',
                'password' => Hash::make('password'),
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );
        $koordinator4->syncRoles(['koordinator']);

        $pengawas4 = User::updateOrCreate(
            ['email' => 'pengawas4@event.test'],
            [
                'name' => 'Pengawas Lapangan 4',
                'password' => Hash::make('password'),
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );
        $pengawas4->syncRoles(['pengawas']);

        // 2. Event 1 (EV-CPNS-2026: PKU-01 & PKU-02) + Event 2 (EV-PPPK-2026: JKT-01 & SBY-01)
        $event1 = Event::create([
            'code' => 'EV-CPNS-2026',
            'name' => 'Pelaksanaan Seleksi CPNS 2026',
            'start_date' => '2026-12-13',
            'end_date' => '2026-12-20',
            'description' => 'Event utama multi-lokasi untuk pemantauan absensi, dokumentasi item, dan berita acara kegiatan.',
        ]);

        $pku1 = EventLocation::create([
            'event_id' => $event1->id,
            'location_code' => 'PKU-01',
            'location_name' => 'Titik Lokasi Pekanbaru 1 (Gedung Utama)',
            'address' => 'Jl. Jenderal Sudirman No. 101, Pekanbaru',
            'latitude' => '0.50706770',
            'longitude' => '101.44777930',
        ]);

        $pku2 = EventLocation::create([
            'event_id' => $event1->id,
            'location_code' => 'PKU-02',
            'location_name' => 'Titik Lokasi Pekanbaru 2 (Kampus B)',
            'address' => 'Jl. HR Soebrantas Km 12, Pekanbaru',
            'latitude' => '0.46489120',
            'longitude' => '101.38495010',
        ]);

        EventLocationAssignment::create([
            'event_location_id' => $pku1->id,
            'user_id' => $koordinator1->id,
            'assignment_role' => AssignmentRole::Coordinator->value,
        ]);
        EventLocationAssignment::create([
            'event_location_id' => $pku1->id,
            'user_id' => $pengawas1->id,
            'assignment_role' => AssignmentRole::Supervisor->value,
        ]);

        EventLocationAssignment::create([
            'event_location_id' => $pku2->id,
            'user_id' => $koordinator2->id,
            'assignment_role' => AssignmentRole::Coordinator->value,
        ]);
        EventLocationAssignment::create([
            'event_location_id' => $pku2->id,
            'user_id' => $pengawas2->id,
            'assignment_role' => AssignmentRole::Supervisor->value,
        ]);

        foreach ([
            ['event_location_id' => $pku1->id, 'item_code' => 'ITM-PKU-01-001', 'item_name' => 'Meja Registrasi & Scanner KTP', 'quantity' => 4, 'unit' => 'unit', 'description' => 'Meja registrasi peserta lengkap dengan scanner KTP dan laptop verifikasi.', 'sort_order' => 1],
            ['event_location_id' => $pku1->id, 'item_code' => 'ITM-PKU-01-002', 'item_name' => 'Server & UPS Ruang CAT Utama', 'quantity' => 2, 'unit' => 'set', 'description' => 'Server lokal ujian CAT beserta UPS cadangan daya utama.', 'sort_order' => 2],
            ['event_location_id' => $pku1->id, 'item_code' => 'ITM-PKU-01-003', 'item_name' => 'Papan Informasi & Alur Peserta', 'quantity' => 3, 'unit' => 'unit', 'description' => 'Papan petunjuk ruang ujian dan jadwal sesi peserta.', 'sort_order' => 3],
            ['event_location_id' => $pku2->id, 'item_code' => 'ITM-PKU-02-001', 'item_name' => 'Tenda Tunggu Peserta', 'quantity' => 2, 'unit' => 'unit', 'description' => 'Tenda tunggu peserta di area halaman Kampus B.', 'sort_order' => 1],
            ['event_location_id' => $pku2->id, 'item_code' => 'ITM-PKU-02-002', 'item_name' => 'Generator Cadangan Lokasi 2', 'quantity' => 1, 'unit' => 'unit', 'description' => 'Genset cadangan berkapasitas minimal 20 kVA.', 'sort_order' => 2],
        ] as $itemData) {
            EventLocationItem::create($itemData);
        }

        $event2 = Event::updateOrCreate(
            ['code' => 'EV-PPPK-2026'],
            [
                'name' => 'Uji Kompetensi PPPK Tahap II 2026',
                'start_date' => '2026-12-15',
                'end_date' => '2026-12-22',
                'description' => 'Event kedua untuk pengujian filter lintas event, peta nasional, dan ekspor ZIP agregat multi-lokasi.',
            ],
        );

        $jkt1 = EventLocation::updateOrCreate(
            ['event_id' => $event2->id, 'location_code' => 'JKT-01'],
            [
                'location_name' => 'Kantor Regional V Jakarta (Ciracas)',
                'address' => 'Jl. Raya Ciracas No. 36, Jakarta Timur',
                'latitude' => '-6.31894210',
                'longitude' => '106.87421580',
            ],
        );

        $sby1 = EventLocation::updateOrCreate(
            ['event_id' => $event2->id, 'location_code' => 'SBY-01'],
            [
                'location_name' => 'Kanreg II BKN Surabaya (Waru)',
                'address' => 'Jl. Letjend S. Parman No. 6, Sidoarjo',
                'latitude' => '-7.35479100',
                'longitude' => '112.72891020',
            ],
        );

        EventLocationAssignment::firstOrCreate([
            'event_location_id' => $jkt1->id,
            'user_id' => $koordinator3->id,
            'assignment_role' => AssignmentRole::Coordinator->value,
        ]);
        EventLocationAssignment::firstOrCreate([
            'event_location_id' => $jkt1->id,
            'user_id' => $pengawas3->id,
            'assignment_role' => AssignmentRole::Supervisor->value,
        ]);

        EventLocationAssignment::firstOrCreate([
            'event_location_id' => $sby1->id,
            'user_id' => $koordinator4->id,
            'assignment_role' => AssignmentRole::Coordinator->value,
        ]);
        EventLocationAssignment::firstOrCreate([
            'event_location_id' => $sby1->id,
            'user_id' => $pengawas4->id,
            'assignment_role' => AssignmentRole::Supervisor->value,
        ]);

        foreach ([
            ['event_location_id' => $jkt1->id, 'item_code' => 'ITM-JKT-01-001', 'item_name' => 'Perangkat Biometrik & Face Recognition', 'quantity' => 6, 'unit' => 'unit', 'description' => 'Perangkat verifikasi biometrik peserta di ruang registrasi.', 'sort_order' => 1],
            ['event_location_id' => $jkt1->id, 'item_code' => 'ITM-JKT-01-002', 'item_name' => 'Router Redundansi & Switch Core', 'quantity' => 2, 'unit' => 'set', 'description' => 'Perangkat jaringan inti dengan jalur cadangan.', 'sort_order' => 2],
            ['event_location_id' => $sby1->id, 'item_code' => 'ITM-SBY-01-001', 'item_name' => 'Loket Verifikasi Berkas Peserta', 'quantity' => 5, 'unit' => 'unit', 'description' => 'Loket pemeriksaan dokumen fisik peserta.', 'sort_order' => 1],
            ['event_location_id' => $sby1->id, 'item_code' => 'ITM-SBY-01-002', 'item_name' => 'Server Lokal Ruang CAT', 'quantity' => 2, 'unit' => 'set', 'description' => 'Server ujian lokal Ruang CAT Kanreg II.', 'sort_order' => 2],
        ] as $itemData) {
            EventLocationItem::updateOrCreate(
                ['event_location_id' => $itemData['event_location_id'], 'item_code' => $itemData['item_code']],
                [
                    'item_name' => $itemData['item_name'],
                    'quantity' => $itemData['quantity'],
                    'unit' => $itemData['unit'],
                    'description' => $itemData['description'],
                    'sort_order' => $itemData['sort_order'],
                ],
            );
        }

        // 3. Field Members
        $memberPku1A = FieldMember::create([
            'event_location_id' => $pku1->id,
            'created_by_user_id' => $koordinator1->id,
            'name' => 'Budi Santoso',
            'phone' => '081234560001',
            'position_label' => 'Teknisi Jaringan CAT',
            'is_active' => true,
        ]);
        $memberPku1B = FieldMember::create([
            'event_location_id' => $pku1->id,
            'created_by_user_id' => $koordinator1->id,
            'name' => 'Siti Rahma',
            'phone' => '081234560002',
            'position_label' => 'Petugas Registrasi PIN',
            'is_active' => true,
        ]);
        FieldMember::create([
            'event_location_id' => $pku1->id,
            'created_by_user_id' => $koordinator1->id,
            'name' => 'Dedi Kurniawan (Nonaktif)',
            'phone' => '081234560003',
            'position_label' => 'Cadangan Logistik',
            'is_active' => false,
        ]);

        $memberPku2A = FieldMember::create([
            'event_location_id' => $pku2->id,
            'created_by_user_id' => $koordinator2->id,
            'name' => 'Rina Wijaya',
            'phone' => '081234560004',
            'position_label' => 'Pengatur Alur Peserta',
            'is_active' => true,
        ]);
        FieldMember::create([
            'event_location_id' => $pku2->id,
            'created_by_user_id' => $koordinator2->id,
            'name' => 'Agus Pratama',
            'phone' => '081234560005',
            'position_label' => 'Operator Genset',
            'is_active' => true,
        ]);

        $memberJkt1 = FieldMember::create([
            'event_location_id' => $jkt1->id,
            'created_by_user_id' => $koordinator3->id,
            'name' => 'Hendrik Saputra',
            'phone' => '081234560006',
            'position_label' => 'Teknisi Biometrik',
            'is_active' => true,
        ]);

        // 4. Daily Attendances (with real sample JPG photos, without GPS)
        $attendanceService = app(AttendanceService::class);
        $today = '2026-12-13';

        $attendanceService->record($koordinator1, [
            'event_location_id' => $pku1->id,
            'attendance_date' => $today,
            'subject_type' => AttendanceSubjectType::User->value,
            'status' => AttendanceStatus::Present->value,
            'notes' => 'Hadir tepat waktu membuka ruang CAT utama.',
            'photo' => $this->uploadedFile($samples['photo_absensi'], 'absensi-koordinator-pku1.jpg', 'image/jpeg'),
        ]);
        $attendanceService->record($pengawas1, [
            'event_location_id' => $pku1->id,
            'attendance_date' => $today,
            'subject_type' => AttendanceSubjectType::User->value,
            'status' => AttendanceStatus::Present->value,
            'notes' => 'Pengawasan penyegelan server CAT.',
            'photo' => $this->uploadedFile($samples['photo_lokasi'], 'absensi-pengawas-pku1.jpg', 'image/jpeg'),
        ]);
        $attendanceService->record($koordinator1, [
            'event_location_id' => $pku1->id,
            'attendance_date' => $today,
            'subject_type' => AttendanceSubjectType::FieldMember->value,
            'field_member_id' => $memberPku1A->id,
            'status' => AttendanceStatus::Present->value,
            'notes' => 'Siap bertugas di ruang server.',
            'photo' => $this->uploadedFile($samples['photo_perangkat'], 'absensi-budi-pku1.jpg', 'image/jpeg'),
        ]);
        $attendanceService->record($koordinator1, [
            'event_location_id' => $pku1->id,
            'attendance_date' => $today,
            'subject_type' => AttendanceSubjectType::FieldMember->value,
            'field_member_id' => $memberPku1B->id,
            'status' => AttendanceStatus::Permission->value,
            'notes' => 'Izin terlambat 30 menit karena urusan keluarga.',
            'photo' => $this->uploadedFile($samples['photo_absensi'], 'absensi-siti-pku1.jpg', 'image/jpeg'),
        ]);

        $attendanceService->record($koordinator2, [
            'event_location_id' => $pku2->id,
            'attendance_date' => $today,
            'subject_type' => AttendanceSubjectType::User->value,
            'status' => AttendanceStatus::Present->value,
            'notes' => 'Pengecekan tenda tunggu Kampus B.',
            'photo' => $this->uploadedFile($samples['photo_absensi'], 'absensi-koordinator2-pku2.jpg', 'image/jpeg'),
        ]);
        $attendanceService->record($pengawas2, [
            'event_location_id' => $pku2->id,
            'attendance_date' => $today,
            'subject_type' => AttendanceSubjectType::User->value,
            'status' => AttendanceStatus::Present->value,
            'notes' => 'Pengawasan kesiapan Kampus B.',
            'photo' => $this->uploadedFile($samples['photo_lokasi'], 'absensi-pengawas2-pku2.jpg', 'image/jpeg'),
        ]);
        $attendanceService->record($koordinator2, [
            'event_location_id' => $pku2->id,
            'attendance_date' => $today,
            'subject_type' => AttendanceSubjectType::FieldMember->value,
            'field_member_id' => $memberPku2A->id,
            'status' => AttendanceStatus::Present->value,
            'photo' => $this->uploadedFile($samples['photo_lokasi'], 'absensi-rina-pku2.jpg', 'image/jpeg'),
        ]);

        $attendanceService->record($koordinator3, [
            'event_location_id' => $jkt1->id,
            'attendance_date' => '2026-12-15',
            'subject_type' => AttendanceSubjectType::User->value,
            'status' => AttendanceStatus::Present->value,
            'photo' => $this->uploadedFile($samples['photo_absensi'], 'absensi-koordinator3-jkt1.jpg', 'image/jpeg'),
        ]);
        $attendanceService->record($pengawas3, [
            'event_location_id' => $jkt1->id,
            'attendance_date' => '2026-12-15',
            'subject_type' => AttendanceSubjectType::User->value,
            'status' => AttendanceStatus::Present->value,
            'photo' => $this->uploadedFile($samples['photo_lokasi'], 'absensi-pengawas3-jkt1.jpg', 'image/jpeg'),
        ]);
        $attendanceService->record($koordinator3, [
            'event_location_id' => $jkt1->id,
            'attendance_date' => '2026-12-15',
            'subject_type' => AttendanceSubjectType::FieldMember->value,
            'field_member_id' => $memberJkt1->id,
            'status' => AttendanceStatus::Present->value,
            'photo' => $this->uploadedFile($samples['photo_perangkat'], 'absensi-hendrik-jkt1.jpg', 'image/jpeg'),
        ]);

        // 5. Activities across all lifecycle states + multi-round revision audit trail
        $docService = app(ActivityDocumentationService::class);
        $reviewService = app(ActivityReviewService::class);

        // 5A. PKU-01: Approved activity with 2 revision cycles (Map Status = READY / HIJAU)
        $pku1Activity = $docService->createActivity($koordinator1, [
            'event_location_id' => $pku1->id,
            'title' => 'Persiapan Ruang CAT & Registrasi Hari 1',
            'description' => 'Pemeriksaan perangkat registrasi, server utama, UPS, dan papan alur peserta.',
            'activity_date' => $today,
        ]);
        $docService->uploadBeritaAcaraPdf(
            $koordinator1,
            $pku1Activity->fresh(),
            $this->uploadedFile($samples['pdf'], 'berita-acara-pku1-awal.pdf', 'application/pdf'),
        );
        $this->documentAllItems($docService, $koordinator1, $pku1Activity->fresh(), $pku1, $samples);

        $pku1Activity = $docService->submitActivity($koordinator1, $pku1Activity->fresh());
        $pku1Activity = $reviewService->requestRevision(
            $pengawas1,
            $pku1Activity,
            'Revisi Putaran 1: Foto label aset pada Meja Registrasi kurang terlihat, dan mohon unggah ulang Berita Acara dengan stempel basah.',
        );

        $docService->uploadBeritaAcaraPdf(
            $koordinator1,
            $pku1Activity->fresh(),
            $this->uploadedFile($samples['pdf'], 'berita-acara-pku1-revisi-1.pdf', 'application/pdf'),
        );
        $pku1Activity = $docService->submitActivity($koordinator1, $pku1Activity->fresh());
        $pku1Activity = $reviewService->requestRevision(
            $pengawas1,
            $pku1Activity,
            'Revisi Putaran 2: Berita Acara sudah jelas, namun foto Papan Informasi perlu ditambah sudut pandang dari pintu masuk utama.',
        );

        $lastItem = $pku1->items()->orderByDesc('sort_order')->firstOrFail();
        $docService->saveItemDocumentation($koordinator1, $pku1Activity->fresh(), $lastItem, [
            'status_label' => 'Baik & Terpasang (Lengkap)',
            'notes' => 'Foto sudut pintu masuk utama ditambahkan untuk papan informasi gedung utama.',
            'photos' => [$this->uploadedFile($samples['photo_lokasi'], 'papan-info-revisi.jpg', 'image/jpeg')],
            'videos' => [$this->uploadedFile($samples['video'], 'papan-info-revisi.mp4', 'video/mp4')],
        ]);
        $pku1Activity = $docService->submitActivity($koordinator1, $pku1Activity->fresh());
        $reviewService->approveActivity(
            $pengawas1,
            $pku1Activity,
            'ACC Final: Seluruh foto, video bukti, dan Berita Acara PDF telah sesuai standar Inspektorat.',
        );

        // 5B. PKU-02: Mixed statuses (Submitted, NeedsRevision, Draft -> Map Status = IN_PROGRESS / BIRU)
        $pku2Submitted = $docService->createActivity($koordinator2, [
            'event_location_id' => $pku2->id,
            'title' => 'Instalasi Tenda Tunggu & Genset Sesi Pagi',
            'description' => 'Kegiatan siap diperiksa oleh Pengawas (ACC atau Revisi) di menu Pemeriksaan.',
            'activity_date' => $today,
        ]);
        $docService->uploadBeritaAcaraPdf(
            $koordinator2,
            $pku2Submitted->fresh(),
            $this->uploadedFile($samples['pdf'], 'berita-acara-pku2-siap-review.pdf', 'application/pdf'),
        );
        $this->documentAllItems($docService, $koordinator2, $pku2Submitted->fresh(), $pku2, $samples);
        $docService->submitActivity($koordinator2, $pku2Submitted->fresh());

        $pku2NeedsRevision = $docService->createActivity($koordinator2, [
            'event_location_id' => $pku2->id,
            'title' => 'Pengecekan Ulang Kelistrikan Cadangan',
            'description' => 'Kegiatan berstatus Perlu Revisi agar Koordinator 2 bisa menguji perbaikan dan pengajuan ulang.',
            'activity_date' => $today,
        ]);
        $docService->uploadBeritaAcaraPdf(
            $koordinator2,
            $pku2NeedsRevision->fresh(),
            $this->uploadedFile($samples['pdf'], 'berita-acara-pku2-genset.pdf', 'application/pdf'),
        );
        $this->documentAllItems($docService, $koordinator2, $pku2NeedsRevision->fresh(), $pku2, $samples);
        $pku2NeedsRevision = $docService->submitActivity($koordinator2, $pku2NeedsRevision->fresh());
        $reviewService->requestRevision(
            $pengawas2,
            $pku2NeedsRevision,
            'Foto genset masih kurang terang dan suara uji beban di video belum terdengar jelas. Mohon perbaiki lalu ajukan ulang.',
        );

        $pku2Draft = $docService->createActivity($koordinator2, [
            'event_location_id' => $pku2->id,
            'title' => 'Draft Persiapan Hari Ke-2 Kampus B',
            'description' => 'Masih berstatus Draft (1 dari 2 item terdokumentasi, PDF belum diunggah) untuk tes pelengkapan manual.',
            'activity_date' => '2026-12-14',
        ]);
        $pku2FirstItem = $pku2->items()->orderBy('sort_order')->firstOrFail();
        $docService->saveItemDocumentation($koordinator2, $pku2Draft->fresh(), $pku2FirstItem, [
            'status_label' => 'Dalam Penataan',
            'notes' => 'Tenda sudah terpasang, menunggu dokumentasi item kedua dan unggah Berita Acara.',
            'photos' => [
                $this->uploadedFile($samples['photo_lokasi'], 'draft-tenda-1.jpg', 'image/jpeg'),
                $this->uploadedFile($samples['photo_perangkat'], 'draft-tenda-2.jpg', 'image/jpeg'),
                $this->uploadedFile($samples['photo_absensi'], 'draft-tenda-3.jpg', 'image/jpeg'),
            ],
            'videos' => [$this->uploadedFile($samples['video'], 'draft-tenda.mp4', 'video/mp4')],
        ]);

        // 5C. JKT-01 (Event 2): 1 Approved + 1 Submitted (Map Status = IN_PROGRESS / BIRU)
        $jktApproved = $docService->createActivity($koordinator3, [
            'event_location_id' => $jkt1->id,
            'title' => 'Kalibrasi Perangkat Biometrik & Jaringan',
            'description' => 'Uji koneksi server pusat dan pembacaan wajah peserta.',
            'activity_date' => '2026-12-15',
        ]);
        $docService->uploadBeritaAcaraPdf(
            $koordinator3,
            $jktApproved->fresh(),
            $this->uploadedFile($samples['pdf'], 'berita-acara-jkt1-kalibrasi.pdf', 'application/pdf'),
        );
        $this->documentAllItems($docService, $koordinator3, $jktApproved->fresh(), $jkt1, $samples);
        $jktApproved = $docService->submitActivity($koordinator3, $jktApproved->fresh());
        $reviewService->approveActivity($pengawas3, $jktApproved, 'ACC: Perangkat biometrik dan redundansi jaringan berfungsi optimal.');

        $jktSubmitted = $docService->createActivity($koordinator3, [
            'event_location_id' => $jkt1->id,
            'title' => 'Monitoring Pelaksanaan Sesi I Jakarta',
            'description' => 'Siap diuji ACC/Revisi oleh Pengawas 3 (pengawas3@event.test).',
            'activity_date' => '2026-12-15',
        ]);
        $docService->uploadBeritaAcaraPdf(
            $koordinator3,
            $jktSubmitted->fresh(),
            $this->uploadedFile($samples['pdf'], 'berita-acara-jkt1-sesi1.pdf', 'application/pdf'),
        );
        $this->documentAllItems($docService, $koordinator3, $jktSubmitted->fresh(), $jkt1, $samples);
        $docService->submitActivity($koordinator3, $jktSubmitted->fresh());

        // Note: SBY-01 intentionally has NO attendances & NO activities -> Map Status = EMPTY (MERAH)

        // 6. Aggregate Archive Jobs (1 completed ready to download, 1 pending ready to test "Proses Sekarang")
        $archiveService = app(ArchiveExportService::class);
        $archiveService->requestLocationArchive($ppk, $pku1, queued: false);

        ArchiveExportJob::create([
            'requested_by_user_id' => $inspektorat->id,
            'scope_type' => 'event',
            'event_id' => $event1->id,
            'event_location_id' => null,
            'status' => ArchiveExportStatus::Pending,
        ]);

        // 7. Sample Monitoring Download Logs (audit trail visible in /monitoring)
        MonitoringDownloadLog::create([
            'user_id' => $inspektorat->id,
            'event_id' => $event1->id,
            'event_location_id' => $pku1->id,
            'activity_id' => $pku1Activity->id,
            'download_type' => 'berita_acara_pdf',
            'file_name' => "berita-acara-pku-01-{$pku1Activity->id}.pdf",
            'ip_address' => '127.0.0.1',
            'created_at' => now()->subMinutes(20),
        ]);
        MonitoringDownloadLog::create([
            'user_id' => $ppk->id,
            'event_id' => $event1->id,
            'event_location_id' => $pku1->id,
            'activity_id' => null,
            'download_type' => 'location_zip',
            'file_name' => 'lokasi-pku-01-1.zip',
            'ip_address' => '127.0.0.1',
            'created_at' => now()->subMinutes(10),
        ]);
        MonitoringDownloadLog::create([
            'user_id' => $inspektorat->id,
            'event_id' => $event2->id,
            'event_location_id' => $jkt1->id,
            'activity_id' => $jktApproved->id,
            'download_type' => 'activity_zip',
            'file_name' => "kegiatan-jkt-01-{$jktApproved->id}.zip",
            'ip_address' => '127.0.0.1',
            'created_at' => now()->subMinutes(5),
        ]);

        // Normalize audit log timestamps slightly so chronological ordering feels realistic
        ActivityReviewLog::where('activity_id', $pku1Activity->id)
            ->orderBy('id')
            ->get()
            ->each(function (ActivityReviewLog $log, int $index): void {
                $log->forceFill([
                    'created_at' => now()->subMinutes(60 - ($index * 3)),
                ])->save();
            });

        $tmpDir = storage_path('app/private/manual-seed-tmp');
        if (File::isDirectory($tmpDir)) {
            File::deleteDirectory($tmpDir);
        }
    }

    /**
     * @param  array{photo_lokasi: string, photo_perangkat: string, photo_absensi: string, video: string, pdf: string}  $samples
     */
    protected function documentAllItems(
        ActivityDocumentationService $docService,
        User $coordinator,
        Activity $activity,
        EventLocation $location,
        array $samples,
    ): void {
        $photos = [$samples['photo_perangkat'], $samples['photo_lokasi']];

        foreach ($location->items()->orderBy('sort_order')->get() as $index => $item) {
            $samplePhoto = $photos[$index % count($photos)];

            $docService->saveItemDocumentation($coordinator, $activity->fresh(), $item, [
                'status_label' => 'Baik & Siap Operasional',
                'notes' => "Dokumentasi lengkap untuk {$item->item_name}.",
                'photos' => [
                    $this->uploadedFile($samplePhoto, "item-{$item->item_code}-1.jpg", 'image/jpeg'),
                    $this->uploadedFile($samples['photo_perangkat'], "item-{$item->item_code}-2.jpg", 'image/jpeg'),
                    $this->uploadedFile($samples['photo_absensi'], "item-{$item->item_code}-3.jpg", 'image/jpeg'),
                ],
                'videos' => [
                    $this->uploadedFile($samples['video'], "item-{$item->item_code}.mp4", 'video/mp4'),
                ],
            ]);
        }
    }

    /**
     * @return array{photo_lokasi: string, photo_perangkat: string, photo_absensi: string, video: string, pdf: string}
     */
    protected function resolveSampleFiles(): array
    {
        $baseDir = storage_path('app/manual-test-samples');
        $files = [
            'photo_lokasi' => $baseDir.DIRECTORY_SEPARATOR.'foto-lokasi-1.jpg',
            'photo_perangkat' => $baseDir.DIRECTORY_SEPARATOR.'foto-perangkat-2.jpg',
            'photo_absensi' => $baseDir.DIRECTORY_SEPARATOR.'foto-absensi-3.jpg',
            'video' => $baseDir.DIRECTORY_SEPARATOR.'video-sampel.mp4',
            'pdf' => $baseDir.DIRECTORY_SEPARATOR.'berita-acara-sampel.pdf',
        ];

        foreach ($files as $label => $path) {
            if (! is_file($path)) {
                throw new RuntimeException("Berkas sampel uji manual ({$label}) tidak ditemukan di: {$path}");
            }
        }

        return $files;
    }

    protected function uploadedFile(string $sourcePath, string $originalName, string $mimeType): UploadedFile
    {
        $tempDir = storage_path('app/private/manual-seed-tmp');
        File::ensureDirectoryExists($tempDir);

        $copyPath = $tempDir.DIRECTORY_SEPARATOR.uniqid('seed_', true).'-'.$originalName;
        File::copy($sourcePath, $copyPath);

        return new UploadedFile($copyPath, $originalName, $mimeType, null, true);
    }

    protected function cleanPreviousTestFiles(): void
    {
        foreach ([
            storage_path('app/public/event-attendances'),
            storage_path('app/public/event-activities'),
            storage_path('app/private/aggregate-archives'),
            storage_path('app/private/temp-zips'),
            storage_path('app/private/manual-seed-tmp'),
        ] as $dir) {
            if (File::isDirectory($dir)) {
                File::deleteDirectory($dir);
            }
        }
    }

    protected function cleanPreviousDatabaseRecords(): void
    {
        MonitoringDownloadLog::query()->delete();
        ArchiveExportJob::query()->delete();
        ActivityReviewLog::query()->delete();
        ItemDocumentationMedia::query()->delete();
        Activity::query()->delete();
        Attendance::query()->delete();
        FieldMember::query()->delete();
        EventLocationItem::query()->delete();
        EventLocationAssignment::query()->delete();
        EventLocation::query()->delete();
        Event::query()->delete();
    }
}
