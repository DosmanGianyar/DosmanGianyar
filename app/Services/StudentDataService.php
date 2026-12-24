<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\ConductLog;
use App\Models\EarlyCheckoutRequest;
use App\Models\ForgotAttendanceRequest;
use App\Models\Holiday;
use App\Models\StudentAchievement;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Query bersama untuk data absensi/catatan/prestasi milik seorang siswa,
 * dipakai oleh siswa untuk data miliknya sendiri maupun orangtua untuk data anaknya.
 */
class StudentDataService
{
    public static function attendanceHistory(User $student, int $month, int $year): array
    {
        $month = max(1, min(12, $month));
        $year  = max(2020, min(now()->year + 1, $year));

        $start = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $end   = $start->copy()->endOfMonth();

        $rows = Attendance::where('user_id', $student->id)
            ->whereBetween('date', [$start, $end])
            ->orderBy('date', 'desc')
            ->get(['date', 'check_in_time', 'check_out_time', 'status', 'is_fake_gps', 'photo', 'check_out_photo', 'updated_at', 'via_lupa_absen', 'lupa_absen_type']);

        $approvedDates = EarlyCheckoutRequest::where('student_id', $student->id)
            ->whereBetween('date', [$start, $end])
            ->where('status', 'approved')
            ->pluck('date')
            ->mapWithKeys(fn ($d) => [$d->format('Y-m-d') => true])
            ->all();

        $approvedPermits = \App\Models\Permit::where('student_id', $student->id)
            ->where('status', 'approved')
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('start_date', [$start, $end])
                  ->orWhereBetween('end_date', [$start, $end])
                  ->orWhere(function ($q2) use ($start, $end) {
                      $q2->where('start_date', '<=', $start)
                         ->where('end_date', '>=', $end);
                  });
            })
            ->get();

        $permitMap = [];
        foreach ($approvedPermits as $permit) {
            $pStart = max($start->copy(), $permit->start_date);
            $pEnd   = min($end->copy(), $permit->end_date);
            for ($dt = $pStart->copy(); $dt->lte($pEnd); $dt->addDay()) {
                $permitMap[$dt->format('Y-m-d')] = $permit->type;
            }
        }

        $holidays      = Holiday::getHolidayDates($start, $end, $student->class_id);
        $specialDays   = Holiday::getSpecialSchoolDates($start, $end, $student->class_id);
        $today         = today();

        $holidayList = Holiday::overlappingRange($start, $end)
            ->where('type', 'libur')
            ->where(fn ($q) => $q
                ->where('applies_to', 'semua')
                ->orWhere(fn ($q2) => $q2
                    ->where('applies_to', 'kelas_tertentu')
                    ->whereHas('schoolClasses', fn ($q3) => $q3->where('classes.id', $student->class_id))
                )
            )
            ->with('schoolClasses')
            ->orderBy('date')
            ->get();

        $records = $rows->reject(function ($r) use ($holidays, $specialDays, $approvedDates) {
            $isSchool = Holiday::isSchoolDay($r->date, $holidays, $specialDays);
            if (! $isSchool) {
                $effStatus = $r->effectiveStatus(isset($approvedDates[$r->date->format('Y-m-d')]));
                return $r->status === 'alpa' || $effStatus === 'alpa';
            }
            return false;
        })->map(fn ($r) => [
            'date'                => $r->date->format('Y-m-d'),
            'check_in_time'       => $r->check_in_time,
            'check_out_time'      => $r->check_out_time,
            'status'              => $r->effectiveStatus(isset($approvedDates[$r->date->format('Y-m-d')])),
            'holiday_description' => null,
            'is_special'          => false,
            'is_fake_gps'         => (bool) $r->is_fake_gps,
            'via_lupa_absen'      => (bool) $r->via_lupa_absen,
            'lupa_absen_type'     => $r->lupa_absen_type,
            'check_in_photo_url'  => $r->photo_url,
            'check_out_photo_url' => $r->check_out_photo_url,
        ]);

        $recordedDates = $rows->pluck('date')->mapWithKeys(fn ($d) => [$d->format('Y-m-d') => true])->all();

        $synthetic = collect();
        for ($day = $start->copy(); $day->lt($today) && $day->lte($end); $day->addDay()) {
            $ds = $day->format('Y-m-d');
            if (! Holiday::isSchoolDay($day, $holidays, $specialDays)) continue;
            if (isset($recordedDates[$ds])) continue;
            
            $status = $permitMap[$ds] ?? 'alpa';

            $synthetic->push([
                'date'                => $ds,
                'check_in_time'       => null,
                'check_out_time'      => null,
                'status'              => $status,
                'holiday_description' => null,
                'is_special'          => false,
                'is_fake_gps'         => false,
                'via_lupa_absen'      => false,
                'lupa_absen_type'     => null,
                'check_in_photo_url'  => null,
                'check_out_photo_url' => null,
            ]);
        }

        // Tambahkan record tanggal libur (libur khusus maupun libur sekolah) agar orangtua mengetahui alasan siswa tidak sekolah
        foreach ($holidayList as $h) {
            $hDateStr = $h->date->format('Y-m-d');
            if (isset($recordedDates[$hDateStr])) {
                $existing = $records->firstWhere('date', $hDateStr);
                if ($existing && in_array($existing['status'], ['hadir', 'terlambat'])) {
                    continue;
                }
            }

            $synthetic->push([
                'date'                => $hDateStr,
                'check_in_time'       => null,
                'check_out_time'      => null,
                'status'              => 'libur',
                'holiday_description' => $h->description,
                'is_special'          => $h->applies_to === 'kelas_tertentu',
                'is_fake_gps'         => false,
                'via_lupa_absen'      => false,
                'lupa_absen_type'     => null,
                'check_in_photo_url'  => null,
                'check_out_photo_url' => null,
            ]);
        }

        $all = $synthetic->concat($records)->sortByDesc('date')->values();

        $forgotRequests = ForgotAttendanceRequest::where('student_id', $student->id)
            ->whereBetween('date', [$start, $end])
            ->orderByDesc('date')
            ->get();

        $summary = [
            'hadir'                => $all->where('status', 'hadir')->count(),
            'terlambat'            => $all->where('status', 'terlambat')->count(),
            'izin'                 => $all->where('status', 'izin')->count(),
            'sakit'                => $all->where('status', 'sakit')->count(),
            'alpa'                 => $all->where('status', 'alpa')->count(),
            'dispensasi'           => $all->where('status', 'dispensasi')->count(),
            'libur'                => $all->where('status', 'libur')->count(),
            'lupa_absen'           => $forgotRequests->whereIn('status', ['pending', 'approved'])->unique(fn ($f) => $f->date->toDateString())->count(),
            'lupa_absen_limit'     => ForgotAttendanceRequest::MONTHLY_LIMIT,
            'lupa_absen_approved'  => $forgotRequests->where('status', 'approved')->unique(fn ($f) => $f->date->toDateString())->count(),
            'lupa_absen_pending'   => $forgotRequests->where('status', 'pending')->unique(fn ($f) => $f->date->toDateString())->count(),
            'lupa_absen_rejected'  => $forgotRequests->where('status', 'rejected')->unique(fn ($f) => $f->date->toDateString())->count(),
        ];

        // Hari efektif sekolah (tidak termasuk hari libur)
        $effectiveDays = $all->where('status', '!=', 'libur');
        $totalDays = $effectiveDays->count();
        $totalHadir = $summary['hadir'] + $summary['terlambat'];
        $attendancePercentage = $totalDays > 0 ? round(($totalHadir / $totalDays) * 100, 1) : 100;

        return [
            'month'                 => $month,
            'year'                  => $year,
            'summary'               => $summary,
            'total_days'            => $totalDays,
            'attendance_percentage' => $attendancePercentage,
            'records'               => $all,
            'holidays'              => $holidayList->map(fn ($h) => [
                'date'        => $h->date->format('Y-m-d'),
                'description' => $h->description,
                'applies_to'  => $h->applies_to,
                'is_special'  => $h->applies_to === 'kelas_tertentu',
            ])->values()->all(),
            'forgot_requests'       => $forgotRequests->map(fn ($f) => [
                'id'           => $f->id,
                'date'         => $f->date->format('Y-m-d'),
                'type'         => $f->type,
                'type_label'   => $f->typeLabel(),
                'reason'       => $f->reason,
                'status'       => $f->status,
                'status_label' => $f->statusLabel(),
                'teacher_note' => $f->teacher_note,
                'reviewed_at'  => $f->reviewed_at?->isoFormat('D MMM Y, HH:mm'),
            ])->values(),
            'server_time'           => now()->toIso8601String(),
        ];
    }

    public static function conductLogs(User $student): array
    {
        $logs = ConductLog::with('category', 'teacher')
            ->where('student_id', $student->id)
            ->orderByDesc('created_at')
            ->get();

        $prestasiCount    = $logs->filter(fn ($l) => in_array($l->category?->type ?? $l->type, ['prestasi', 'positif']))->count();
        $pelanggaranCount = $logs->filter(fn ($l) => ($l->category?->type ?? $l->type) === 'pelanggaran')->count();
        $pendingReport    = $logs->first(fn ($l) => (bool)$l->is_self_reported && $l->status === 'pending');
        $rejectedReport   = $logs->first(fn ($l) => (bool)$l->is_self_reported && $l->status === 'rejected');

        return [
            'summary' => [
                'prestasi_count'      => $prestasiCount,
                'pelanggaran_count'   => $pelanggaranCount,
                'has_pending_report'  => (bool)$pendingReport,
                'has_rejected_report' => (bool)$rejectedReport,
                'pending_report'      => $pendingReport ? [
                    'id'            => $pendingReport->id,
                    'category_name' => $pendingReport->displayCategoryName(),
                    'created_at'    => $pendingReport->created_at?->toIso8601String(),
                ] : null,
                'rejected_report'     => $rejectedReport ? [
                    'id'             => $rejectedReport->id,
                    'category_name'  => $rejectedReport->displayCategoryName(),
                    'rejection_note' => $rejectedReport->rejection_note,
                    'note'           => $rejectedReport->note,
                    'description'    => $rejectedReport->description,
                    'created_at'     => $rejectedReport->created_at?->toIso8601String(),
                ] : null,
            ],
            'logs' => $logs->map(function ($log) {
                $type = $log->category?->type ?? $log->type ?? 'pelanggaran';
                $categoryName = $log->displayCategoryName();
                $note = $log->parsed_description ?: ($log->note ?: ($log->description ?: null));

                return [
                    'id'             => $log->id,
                    'category_name'  => $categoryName,
                    'type'           => $type,
                    'context'        => $log->category?->context ?? ($log->severity ? 'Tingkat ' . ucfirst($log->severity) : 'Kedisiplinan'),
                    'status'         => $log->status,
                    'rejection_note' => $log->rejection_note,
                    'note'           => $note,
                    'photo_url'      => $log->photo ? Storage::disk('public')->url($log->photo) : null,
                    'teacher_name'   => $log->teacher?->name,
                    'date'           => $log->created_at?->toDateString() ?? now()->toDateString(),
                    'created_at'     => $log->created_at?->toIso8601String() ?? now()->toIso8601String(),
                ];
            })->values(),
        ];
    }

    public static function achievements(User $student): array
    {
        $achievements = StudentAchievement::with(['category', 'achievementEvent', 'pembina', 'extracurricular.teachers', 'extracurricular.pembina'])
            ->where('student_id', $student->id)
            ->latest()
            ->get();

        $activeCompetitions = $achievements->where('status', '!=', 'rejected');
        $juaraCount = $activeCompetitions->filter(fn ($a) => ! $a->isParticipation())->count();
        $partisipasiCount = $activeCompetitions->filter(fn ($a) => $a->isParticipation())->count();

        $stats = [
            'pending'      => $achievements->where('status', 'pending')->count(),
            'approved'     => $achievements->where('status', 'approved')->count(),
            'rejected'     => $achievements->where('status', 'rejected')->count(),
            'revision'     => $achievements->where('curation_status', 'revision')->count(),
            'waiting_docs' => $activeCompetitions->filter(fn ($a) => (bool) $a->certificate_pending || $a->curation_status === 'revision')->count(),
        ];

        return [
            'stats'                       => $stats,
            'student_phone'               => $student->phone,
            'one_student_one_competition' => [
                'achieved'          => $activeCompetitions->count() > 0,
                'total_competitions'=> $activeCompetitions->count(),
                'juara_count'       => $juaraCount,
                'partisipasi_count' => $partisipasiCount,
            ],
            'achievements'                => $achievements->map(fn ($a) => self::formatAchievement($a))->values(),
        ];
    }

    public static function formatAchievement(StudentAchievement $a): array
    {
        return [
            'id'                       => $a->id,
            'achievement_code'         => $a->achievement_code,
            'achievement_event_id'     => $a->achievement_event_id,
            'report_type'              => $a->report_type ?: 'juara',
            'report_type_label'        => $a->reportTypeLabel(),
            'student_phone'            => $a->student_phone ?: $a->student?->phone,
            'title'                    => $a->title,
            'event_name'               => $a->event_name ?? $a->title,
            'organizer'                => $a->organizer,
            'field_category'           => $a->field_category,
            'field_category_label'     => $a->fieldCategoryLabel(),
            'participation_type'       => $a->participation_type,
            'participation_type_label' => $a->participationTypeLabel(),
            'category_name'            => $a->category?->name,
            'pembina_id'               => $a->pembina_id,
            'pembina_name'             => $a->pembinaName() !== '—' ? $a->pembinaName() : null,
            'extracurricular_id'       => $a->extracurricular_id,
            'extracurricular_name'     => $a->extracurricularName() !== '—' ? $a->extracurricularName() : null,
            'level'                    => $a->level,
            'level_label'              => $a->levelLabel(),
            'rank'                     => $a->rank,
            'achievement_date'         => $a->achievement_date?->toDateString() ?? $a->created_at?->toDateString() ?? now()->toDateString(),
            'description'              => $a->description,
            'web_description'          => $a->web_description,
            'story_branch'             => $a->story_branch,
            'story_scale'              => $a->story_scale,
            'story_quote'              => $a->story_quote,
            'event_url'                => $a->event_url,
            'status'                   => $a->status,
            'publish_to_web'           => (bool) $a->publish_to_web,
            'certificate_pending'      => (bool) $a->certificate_pending,
            'is_curation'              => (bool) $a->is_curation,
            'curation_status'          => $a->curation_status,
            'curation_status_label'    => $a->curationStatusLabel(),
            'curation_note'            => $a->curation_note,
            'last_reminded_at'         => $a->last_reminded_at?->toIso8601String(),
            'last_reminded_note'       => $a->last_reminded_note,
            'can_supplement'           => $a->canStudentSupplement(),
            'curation_checklist'       => $a->curationChecklist(),
            'status_label'             => $a->statusLabel(),
            'rejection_reason'         => $a->rejection_reason,
            'photo_url'                => $a->photoUrl(),
            'photo_urls'               => $a->activityPhotoUrls(),
            'certificate_url'          => $a->certificateUrl(),
            'assignment_letter_url'    => $a->assignmentLetterUrl(),
            'created_at'               => $a->created_at?->toIso8601String() ?? now()->toIso8601String(),
        ];
    }
}
