<?php

namespace App\Services;

use App\Enums\ActivityStatus;
use App\Enums\ArchiveExportStatus;
use App\Enums\AssignmentRole;
use App\Enums\AttendanceSubjectType;
use App\Models\Activity;
use App\Models\ArchiveExportJob;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\EventLocation;
use App\Models\FieldMember;
use App\Models\MonitoringDownloadLog;
use App\Models\User;
use Illuminate\Support\Collection;

class DashboardService
{
    public function __construct(
        protected MonitoringService $monitoringService,
        protected ActivityDocumentationService $documentationService,
    ) {}

    /**
     * Build role-specific general dashboard overview data for the authenticated user.
     *
     * @return array<string, mixed>
     */
    public function buildForUser(User $user, ?int $eventId = null): array
    {
        $roleName = $user->roles->first()?->name ?? 'unassigned';

        return match ($roleName) {
            'administrator' => $this->buildAdministratorDashboard($user, $eventId),
            'pimpinan-bkn' => $this->buildExecutiveDashboard($user, 'pimpinan-bkn', $eventId),
            'inspektorat' => $this->buildExecutiveDashboard($user, 'inspektorat', $eventId),
            'ppk' => $this->buildExecutiveDashboard($user, 'ppk', $eventId),
            'pengawas' => $this->buildSupervisorDashboard($user),
            'koordinator' => $this->buildCoordinatorDashboard($user),
            default => [
                'roleName' => $roleName,
                'roleLabel' => 'Pengguna',
                'summaryText' => 'Akun Anda belum memiliki peran aktif pada sistem. Hubungi Administrator untuk aktivasi peran.',
                'events' => collect(),
                'kpis' => [],
                'mapMarkers' => collect(),
                'locationSummaries' => collect(),
            ],
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildAdministratorDashboard(User $user, ?int $eventId): array
    {
        $overview = $this->monitoringService->buildMonitoringOverview($user, $eventId);
        $locationsData = $overview['locationsData'];
        $kpis = $overview['kpis'];

        $totalUsers = User::count();
        $activeUsers = User::active()->count();
        $eventsCount = Event::count();

        $unconfiguredLocations = $locationsData
            ->filter(function (array $entry): bool {
                $loc = $entry['location'];

                return $loc->coordinators->isEmpty()
                    || $loc->supervisors->isEmpty()
                    || $loc->items->isEmpty();
            })
            ->map(function (array $entry): array {
                $loc = $entry['location'];
                $missing = [];
                if ($loc->coordinators->isEmpty()) {
                    $missing[] = 'Koordinator';
                }
                if ($loc->supervisors->isEmpty()) {
                    $missing[] = 'Pengawas';
                }
                if ($loc->items->isEmpty()) {
                    $missing[] = 'Item Wajib';
                }

                return [
                    'location' => $loc,
                    'missing' => $missing,
                ];
            })
            ->values();

        $configuredCount = $locationsData->count() - $unconfiguredLocations->count();
        $recentDownloadsCount = MonitoringDownloadLog::count();

        return [
            'roleName' => 'administrator',
            'roleLabel' => 'Administrator',
            'summaryText' => 'Ringkasan master event, kesiapan konfigurasi titik lokasi, pengguna aktif, dan progres umum pelaksanaan.',
            'events' => $overview['events'],
            'mapMarkers' => $overview['mapMarkers'],
            'locationSummaries' => $this->mapLocationSummaries($locationsData),
            'kpis' => [
                [
                    'label' => 'Event & Titik Lokasi',
                    'value' => $locationsData->count(),
                    'hint' => "{$eventsCount} event terdaftar",
                    'tone' => 'neutral',
                ],
                [
                    'label' => 'Konfigurasi Lokasi Lengkap',
                    'value' => "{$configuredCount}/{$locationsData->count()}",
                    'hint' => $unconfiguredLocations->isEmpty()
                        ? 'Semua lokasi siap operasional'
                        : "{$unconfiguredLocations->count()} lokasi perlu dilengkapi",
                    'tone' => $unconfiguredLocations->isEmpty() ? 'emerald' : 'amber',
                ],
                [
                    'label' => 'Akun Pengguna Aktif',
                    'value' => $activeUsers,
                    'hint' => "dari {$totalUsers} total akun terdaftar",
                    'tone' => 'blue',
                ],
                [
                    'label' => 'Kegiatan Disetujui (ACC)',
                    'value' => "{$kpis['approved_activities']}/{$kpis['total_activities']}",
                    'hint' => "Menunggu: {$kpis['submitted_activities']} • Revisi: {$kpis['revision_activities']}",
                    'tone' => 'emerald',
                ],
            ],
            'unconfiguredLocations' => $unconfiguredLocations->take(6),
            'recentDownloadLogs' => $overview['recentDownloadLogs']->take(5),
            'recentArchiveJobs' => $overview['recentArchiveJobs']->take(5),
            'recentDownloadsCount' => $recentDownloadsCount,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildExecutiveDashboard(User $user, string $roleName, ?int $eventId): array
    {
        $overview = $this->monitoringService->buildMonitoringOverview($user, $eventId);
        $locationsData = $overview['locationsData'];
        $kpis = $overview['kpis'];

        $readyCount = $locationsData->where('readinessStatus', 'ready')->count();
        $inProgressCount = $locationsData->where('readinessStatus', 'in_progress')->count();
        $emptyCount = $locationsData->where('readinessStatus', 'empty')->count();
        $totalLocations = $locationsData->count();

        $totalActivities = $kpis['total_activities'];
        $approvedActivities = $kpis['approved_activities'];
        $pdfCount = (int) $locationsData->sum(fn (array $entry): int => $entry['activityStats']['pdf_count']);
        $accRate = $totalActivities > 0 ? (int) round(($approvedActivities / $totalActivities) * 100) : 0;

        $locationSummaries = $this->mapLocationSummaries($locationsData);

        if ($roleName === 'pimpinan-bkn') {
            return [
                'roleName' => 'pimpinan-bkn',
                'roleLabel' => 'Pimpinan BKN',
                'summaryText' => 'Ringkasan eksekutif kesiapan titik lokasi, progres ACC kegiatan, dan sebaran wilayah event.',
                'events' => $overview['events'],
                'mapMarkers' => $overview['mapMarkers'],
                'locationSummaries' => $locationSummaries,
                'kpis' => [
                    [
                        'label' => 'Titik Lokasi Terpantau',
                        'value' => $totalLocations,
                        'hint' => "{$overview['events']->count()} event aktif",
                        'tone' => 'neutral',
                    ],
                    [
                        'label' => 'Lokasi Siap / ACC',
                        'value' => "{$readyCount}/{$totalLocations}",
                        'hint' => "Progres: {$inProgressCount} • Kosong: {$emptyCount}",
                        'tone' => 'emerald',
                    ],
                    [
                        'label' => 'Tingkat Persetujuan (ACC)',
                        'value' => "{$accRate}%",
                        'hint' => "{$approvedActivities} dari {$totalActivities} kegiatan ACC",
                        'tone' => 'blue',
                    ],
                    [
                        'label' => 'Total Entri Absensi',
                        'value' => $kpis['total_attendances'],
                        'hint' => "Menunggu review: {$kpis['submitted_activities']} kegiatan",
                        'tone' => 'neutral',
                    ],
                ],
            ];
        }

        if ($roleName === 'inspektorat') {
            $attentionActivities = $this->buildAttentionActivities($locationsData);
            $emptyLocations = $locationSummaries->where('readiness_status', 'empty')->values();

            return [
                'roleName' => 'inspektorat',
                'roleLabel' => 'Inspektorat',
                'summaryText' => 'Ringkasan kepatuhan dokumentasi, temuan revisi, kelengkapan Berita Acara PDF, dan sebaran titik lokasi.',
                'events' => $overview['events'],
                'mapMarkers' => $overview['mapMarkers'],
                'locationSummaries' => $locationSummaries,
                'attentionActivities' => $attentionActivities,
                'emptyLocations' => $emptyLocations,
                'kpis' => [
                    [
                        'label' => 'Kepatuhan ACC',
                        'value' => "{$accRate}%",
                        'hint' => "{$approvedActivities} dari {$totalActivities} kegiatan ACC",
                        'tone' => 'emerald',
                    ],
                    [
                        'label' => 'Kegiatan Perlu Revisi',
                        'value' => $kpis['revision_activities'],
                        'hint' => "Menunggu pemeriksaan: {$kpis['submitted_activities']}",
                        'tone' => $kpis['revision_activities'] > 0 ? 'amber' : 'neutral',
                    ],
                    [
                        'label' => 'Kelengkapan Berita Acara PDF',
                        'value' => "{$pdfCount}/{$totalActivities}",
                        'hint' => 'Kegiatan dengan berkas PDF terunggah',
                        'tone' => 'blue',
                    ],
                    [
                        'label' => 'Lokasi Belum Ada Data',
                        'value' => $emptyCount,
                        'hint' => "dari {$totalLocations} titik lokasi",
                        'tone' => $emptyCount > 0 ? 'rose' : 'emerald',
                    ],
                ],
            ];
        }

        // PPK
        $completedArchives = $overview['recentArchiveJobs']
            ->where('status', ArchiveExportStatus::Completed)
            ->filter(fn (ArchiveExportJob $job): bool => is_string($job->file_path) && $job->file_path !== '')
            ->values();
        $attentionActivities = $this->buildAttentionActivities($locationsData);
        $emptyLocations = $locationSummaries->where('readiness_status', 'empty')->values();

        return [
            'roleName' => 'ppk',
            'roleLabel' => 'PPK',
            'summaryText' => 'Ringkasan kesiapan dokumen pertanggungjawaban, kelengkapan Berita Acara PDF, status ACC, dan arsip unduhan.',
            'events' => $overview['events'],
            'mapMarkers' => $overview['mapMarkers'],
            'locationSummaries' => $locationSummaries,
            'attentionActivities' => $attentionActivities,
            'emptyLocations' => $emptyLocations,
            'completedArchives' => $completedArchives->take(5),
            'kpis' => [
                [
                    'label' => 'Kegiatan Siap (ACC)',
                    'value' => "{$approvedActivities}/{$totalActivities}",
                    'hint' => "Tingkat penyelesaian {$accRate}%",
                    'tone' => 'emerald',
                ],
                [
                    'label' => 'Berita Acara PDF Tersedia',
                    'value' => "{$pdfCount}/{$totalActivities}",
                    'hint' => 'Dokumen pertanggungjawaban terunggah',
                    'tone' => 'blue',
                ],
                [
                    'label' => 'Lokasi Siap Unduh',
                    'value' => "{$readyCount}/{$totalLocations}",
                    'hint' => "Dalam progres: {$inProgressCount} lokasi",
                    'tone' => 'neutral',
                ],
                [
                    'label' => 'Paket Arsip ZIP Siap',
                    'value' => $completedArchives->count(),
                    'hint' => 'Arsip agregat siap diunduh',
                    'tone' => 'emerald',
                ],
            ],
        ];
    }

    protected function buildAttentionActivities(Collection $locationsData): Collection
    {
        return $locationsData
            ->flatMap(function (array $entry): Collection {
                $supervisors = $entry['location']->supervisors->pluck('name')->join(', ') ?: '-';
                $coordinators = $entry['location']->coordinators->pluck('name')->join(', ') ?: '-';

                return $entry['activities']->map(fn (array $row): array => [
                    ...$row,
                    'supervisors' => $supervisors,
                    'coordinators' => $coordinators,
                ]);
            })
            ->filter(function (array $row): bool {
                $status = $row['activity']->status;

                return in_array($status, [ActivityStatus::NeedsRevision, ActivityStatus::Submitted], true)
                    || ! $row['summary']['has_pdf'];
            })
            ->sortBy(function (array $row): int {
                return match ($row['activity']->status) {
                    ActivityStatus::NeedsRevision => 0,
                    ActivityStatus::Submitted => 1,
                    default => 2,
                };
            })
            ->take(8)
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildSupervisorDashboard(User $user): array
    {
        $today = now('Asia/Jakarta')->toDateString();
        $locations = $user->accessibleEventLocations(AssignmentRole::Supervisor)
            ->with(['event', 'items'])
            ->orderBy('location_code')
            ->get();

        $locationIds = $locations->pluck('id');

        $statusCounts = Activity::query()
            ->whereIn('event_location_id', $locationIds)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $submittedCount = (int) ($statusCounts[ActivityStatus::Submitted->value] ?? 0);
        $revisionCount = (int) ($statusCounts[ActivityStatus::NeedsRevision->value] ?? 0);
        $approvedCount = (int) ($statusCounts[ActivityStatus::Approved->value] ?? 0);

        $pendingReviews = Activity::query()
            ->with(['eventLocation.event', 'eventLocation.items', 'createdBy', 'documentations.media'])
            ->whereIn('event_location_id', $locationIds)
            ->where('status', ActivityStatus::Submitted)
            ->orderBy('activity_date')
            ->orderBy('id')
            ->limit(8)
            ->get()
            ->map(fn (Activity $activity): array => [
                'activity' => $activity,
                'summary' => $this->documentationService->completenessSummary($activity),
            ]);

        $todayAttendances = Attendance::query()
            ->whereIn('event_location_id', $locationIds)
            ->whereDate('attendance_date', $today)
            ->get();

        $todayAttendanceLocations = $locations->map(function (EventLocation $location) use ($todayAttendances, $user): array {
            $locAttendances = $todayAttendances->where('event_location_id', $location->id);
            $selfCheckedIn = $locAttendances
                ->where('subject_type', AttendanceSubjectType::User)
                ->contains('user_id', $user->id);

            return [
                'location' => $location,
                'self_checked_in' => $selfCheckedIn,
                'total_today' => $locAttendances->count(),
            ];
        });

        return [
            'roleName' => 'pengawas',
            'roleLabel' => 'Pengawas',
            'summaryText' => 'Ringkasan antrean pemeriksaan Berita Acara & dokumentasi item serta status absensi harian pada lokasi tugas Anda.',
            'events' => collect(),
            'todayDate' => now('Asia/Jakarta')->translatedFormat('d M Y'),
            'pendingReviews' => $pendingReviews,
            'todayAttendanceLocations' => $todayAttendanceLocations,
            'kpis' => [
                [
                    'label' => 'Lokasi Penugasan',
                    'value' => $locations->count(),
                    'hint' => 'Titik lokasi tanggung jawab Anda',
                    'tone' => 'neutral',
                ],
                [
                    'label' => 'Menunggu Pemeriksaan',
                    'value' => $submittedCount,
                    'hint' => 'Kegiatan siap diperiksa',
                    'tone' => $submittedCount > 0 ? 'blue' : 'neutral',
                ],
                [
                    'label' => 'Dikembalikan (Revisi)',
                    'value' => $revisionCount,
                    'hint' => 'Menunggu perbaikan Koordinator',
                    'tone' => $revisionCount > 0 ? 'amber' : 'neutral',
                ],
                [
                    'label' => 'Sudah Disetujui (ACC)',
                    'value' => $approvedCount,
                    'hint' => "Absensi hari ini: {$todayAttendances->count()} entri",
                    'tone' => 'emerald',
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildCoordinatorDashboard(User $user): array
    {
        $today = now('Asia/Jakarta')->toDateString();
        $locations = $user->accessibleEventLocations(AssignmentRole::Coordinator)
            ->with(['event', 'items', 'fieldMembers'])
            ->orderBy('location_code')
            ->get();

        $locationIds = $locations->pluck('id');
        $activeFieldMembers = FieldMember::query()
            ->whereIn('event_location_id', $locationIds)
            ->where('is_active', true)
            ->count();

        $statusCounts = Activity::query()
            ->whereIn('event_location_id', $locationIds)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $draftCount = (int) ($statusCounts[ActivityStatus::Draft->value] ?? 0);
        $revisionCount = (int) ($statusCounts[ActivityStatus::NeedsRevision->value] ?? 0);
        $submittedCount = (int) ($statusCounts[ActivityStatus::Submitted->value] ?? 0);
        $approvedCount = (int) ($statusCounts[ActivityStatus::Approved->value] ?? 0);

        $actionActivities = Activity::query()
            ->with(['eventLocation.event', 'eventLocation.items', 'reviewedBy', 'documentations.media'])
            ->whereIn('event_location_id', $locationIds)
            ->whereIn('status', [ActivityStatus::NeedsRevision, ActivityStatus::Draft])
            ->orderByRaw("CASE WHEN status = 'needs_revision' THEN 0 ELSE 1 END")
            ->orderByDesc('activity_date')
            ->limit(8)
            ->get()
            ->map(function (Activity $activity): array {
                $summary = $this->documentationService->completenessSummary($activity);
                $pct = $summary['total_items'] > 0
                    ? (int) round(($summary['completed_items'] / $summary['total_items']) * 100)
                    : 0;

                return [
                    'activity' => $activity,
                    'summary' => $summary,
                    'percentage' => $pct,
                ];
            });

        $todayAttendances = Attendance::query()
            ->whereIn('event_location_id', $locationIds)
            ->whereDate('attendance_date', $today)
            ->get();

        $todayAttendanceLocations = $locations->map(function (EventLocation $location) use ($todayAttendances, $user): array {
            $locAttendances = $todayAttendances->where('event_location_id', $location->id);
            $selfCheckedIn = $locAttendances
                ->where('subject_type', AttendanceSubjectType::User)
                ->contains('user_id', $user->id);
            $memberCheckedInCount = $locAttendances
                ->where('subject_type', AttendanceSubjectType::FieldMember)
                ->pluck('field_member_id')
                ->unique()
                ->count();
            $activeMembersCount = $location->fieldMembers->where('is_active', true)->count();

            return [
                'location' => $location,
                'self_checked_in' => $selfCheckedIn,
                'member_checked_in' => $memberCheckedInCount,
                'active_members' => $activeMembersCount,
            ];
        });

        return [
            'roleName' => 'koordinator',
            'roleLabel' => 'Koordinator',
            'summaryText' => 'Ringkasan tugas harian lapangan: absensi mandiri & anggota, progres dokumentasi item, dan tindak lanjut revisi.',
            'events' => collect(),
            'todayDate' => now('Asia/Jakarta')->translatedFormat('d M Y'),
            'actionActivities' => $actionActivities,
            'todayAttendanceLocations' => $todayAttendanceLocations,
            'kpis' => [
                [
                    'label' => 'Lokasi & Anggota Aktif',
                    'value' => $locations->count(),
                    'hint' => "{$activeFieldMembers} anggota lapangan aktif",
                    'tone' => 'neutral',
                ],
                [
                    'label' => 'Absensi Hari Ini',
                    'value' => $todayAttendances->count(),
                    'hint' => 'Entri absensi tercatat hari ini',
                    'tone' => 'blue',
                ],
                [
                    'label' => 'Perlu Tindak Lanjut',
                    'value' => $revisionCount + $draftCount,
                    'hint' => "Revisi: {$revisionCount} • Draft: {$draftCount}",
                    'tone' => $revisionCount > 0 ? 'amber' : 'neutral',
                ],
                [
                    'label' => 'Kegiatan Disetujui (ACC)',
                    'value' => $approvedCount,
                    'hint' => "Menunggu ACC: {$submittedCount}",
                    'tone' => 'emerald',
                ],
            ],
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $locationsData
     * @return Collection<int, array<string, mixed>>
     */
    protected function mapLocationSummaries(Collection $locationsData): Collection
    {
        return $locationsData->map(function (array $entry): array {
            /** @var EventLocation $location */
            $location = $entry['location'];
            $attStats = $entry['attendanceStats'];
            $actStats = $entry['activityStats'];
            $progress = $entry['progress'];

            return [
                'id' => $location->id,
                'event_id' => $location->event_id,
                'event_code' => $location->event?->code ?? '-',
                'event_name' => $location->event?->name ?? '-',
                'location_code' => $location->location_code,
                'location_name' => $location->location_name,
                'readiness_status' => $entry['readinessStatus'],
                'readiness_label' => $entry['readinessLabel'],
                'attendances_total' => $attStats['total'],
                'activities_total' => $actStats['total'],
                'approved_activities' => $actStats['approved'],
                'submitted_activities' => $actStats['submitted'],
                'revision_activities' => $actStats['needs_revision'],
                'pdf_count' => $actStats['pdf_count'],
                'item_pct' => $progress['item_pct'],
                'pdf_pct' => $progress['pdf_pct'],
                'acc_pct' => $progress['acc_pct'],
                'progress_pct' => $progress['progress_pct'],
                'progress' => $progress,
                'items_count' => $location->items->count(),
                'coordinators' => $location->coordinators->pluck('name')->join(', ') ?: '-',
                'supervisors' => $location->supervisors->pluck('name')->join(', ') ?: '-',
            ];
        })->values();
    }
}
