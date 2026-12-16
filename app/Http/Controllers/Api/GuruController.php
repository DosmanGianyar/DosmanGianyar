<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\EarlyCheckoutRequest;
use App\Models\Extracurricular;
use App\Models\ExtracurricularMember;
use App\Models\ForgotAttendanceRequest;
use App\Models\Holiday;
use App\Models\Permit;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class GuruController extends Controller
{
    public function layanan(): JsonResponse
    {
        $waliKelas = SchoolClass::with('homeroomTeacher')
            ->orderBy('name')
            ->get()
            ->map(fn($c) => [
                'id' => $c->id,
                'class_name' => $c->name,
                'grade' => $c->grade,
                'homeroom_teacher' => $c->homeroomTeacher?->name ?? 'Belum Ditentukan',
                'nip' => $c->homeroomTeacher?->nip ?? '—',
                'phone' => $c->homeroomTeacher?->phone,
                'photo_url' => $c->homeroomTeacher?->photo_url,
            ]);

        $extracurriculars = \App\Models\Extracurricular::with(['teachers', 'pembina'])
            ->orderBy('name')
            ->get()
            ->map(fn($e) => [
                'id' => $e->id,
                'name' => $e->name,
                'pembina_names' => $e->pembina_names,
                'contact_person' => $e->contact_person,
            ]);

        $gurus = User::where('role', 'guru')
            ->orderBy('name')
            ->get()
            ->map(fn($g) => [
                'id' => $g->id,
                'name' => $g->name,
                'nip' => $g->nip ?? '—',
                'subject' => $g->subject ?? 'Guru Pengajar',
                'phone' => $g->phone,
                'photo_url' => $g->photo_url,
            ]);

        $dayNames = ['', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $piketSchedule = \App\Models\Schedule::with(['teacher', 'subject', 'schoolClass'])
            ->whereIn('day', [1, 2, 3, 4, 5, 6])
            ->orderBy('day')
            ->orderBy('period')
            ->get()
            ->groupBy('day')
            ->map(fn($items, $day) => [
                'day' => (int) $day,
                'day_name' => $dayNames[$day] ?? '—',
                'sessions' => $items->map(fn($s) => [
                    'teacher_name' => $s->teacher?->name ?? '—',
                    'subject' => $s->subject?->name ?? 'Mapel',
                    'class_name' => $s->schoolClass?->name ?? 'Kelas',
                    'period' => $s->period,
                ])->values()
            ])->values();

        $selectedPeriod = request()->integer('period', 0) ?: null;
        $selectedDay    = request()->integer('day', 0) ?: null;
        $liveMonitoring = \App\Services\SchoolPeriodService::getLiveMonitoringData($selectedDay, $selectedPeriod);

        return response()->json([
            'status' => 'success',
            'data' => [
                'wali_kelas' => $waliKelas,
                'extracurriculars' => $extracurriculars,
                'gurus' => $gurus,
                'piket_schedule' => $piketSchedule,
                'live_monitoring' => $liveMonitoring,
            ]
        ]);
    }

    public function binaanAchievements(Request $request): JsonResponse
    {
        /** @var \App\Models\User $guru */
        $guru = Auth::user();

        $myExtracurriculars = \App\Models\Extracurricular::with(['pembina', 'teachers'])
            ->where(function ($q) use ($guru) {
                $q->where('pembina_id', $guru->id)
                  ->orWhereHas('teachers', fn ($t) => $t->where('users.id', $guru->id));
            })
            ->orderBy('name')
            ->get();

        $myExtraIds = $myExtracurriculars->pluck('id')->all();

        $query = \App\Models\StudentAchievement::with([
            'student.schoolClass',
            'category',
            'pembina',
            'extracurricular.teachers',
            'extracurricular.pembina',
        ])->where(function ($q) use ($guru, $myExtraIds) {
            $q->where('pembina_id', $guru->id);
            if (! empty($myExtraIds)) {
                $q->orWhereIn('extracurricular_id', $myExtraIds);
            }
        });

        if ($request->filled('extracurricular_id')) {
            $query->where('extracurricular_id', $request->extracurricular_id);
        }

        if ($request->filled('level')) {
            $query->where('level', $request->level);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $raw = $query->orderByDesc('achievement_date')->orderByDesc('id')->get();

        $seenTeams = [];
        $grouped = collect();
        foreach ($raw as $item) {
            if ($item->participation_type === 'beregu' && ! empty($item->team_code)) {
                if (isset($seenTeams[$item->team_code])) {
                    continue;
                }
                $seenTeams[$item->team_code] = true;
            }
            $grouped->push($item);
        }

        $stats = [
            'total'              => $grouped->count(),
            'approved'           => $grouped->where('status', 'approved')->count(),
            'pending'            => $grouped->where('status', 'pending')->count(),
            'nasional_inter'     => $grouped->whereIn('level', ['nasional', 'internasional'])->count(),
            'provinsi_kabupaten' => $grouped->whereIn('level', ['provinsi', 'kabupaten'])->count(),
            'total_students'     => $raw->groupBy(fn (\App\Models\StudentAchievement $a) => $a->competitionGroupKey())
                ->sum(fn ($group) => $group->pluck('student_id')->filter()->unique()->count()),
        ];

        $data = $grouped->map(function (\App\Models\StudentAchievement $a) {
            $teamMembers = $a->isBeregu()
                ? $a->team_members->map(fn ($tm) => [
                    'id'         => $tm->student_id,
                    'name'       => $tm->student?->name ?? 'Siswa',
                    'class_name' => $tm->student?->schoolClass?->name ?? '—',
                ])->values()->toArray()
                : [];

            return [
                'id'                   => $a->id,
                'achievement_code'     => $a->achievement_code,
                'title'                => $a->title,
                'event_name'           => $a->event_name,
                'organizer'            => $a->organizer,
                'rank'                 => $a->rank,
                'level'                => $a->level,
                'level_label'          => $a->levelLabel(),
                'status'               => $a->status,
                'status_label'         => $a->statusLabel(),
                'curation_status'      => $a->curation_status,
                'curation_status_label'=> $a->curationStatusLabel(),
                'participation_type'   => $a->participation_type ?? 'individu',
                'is_beregu'            => $a->isBeregu(),
                'student_name'         => $a->student?->name ?? '—',
                'student_class'        => $a->student?->schoolClass?->name ?? '—',
                'student_nisn'         => $a->student?->nisn ?? '—',
                'team_members'         => $teamMembers,
                'extracurricular_id'   => $a->extracurricular_id,
                'extracurricular_name' => $a->extracurricularName() !== '—' ? $a->extracurricularName() : null,
                'pembina_name'         => $a->pembinaName() !== '—' ? $a->pembinaName() : null,
                'achievement_date'     => $a->achievement_date?->translatedFormat('d M Y') ?? '—',
                'photo_url'            => $a->photoUrl(),
                'certificate_url'      => $a->certificateUrl(),
            ];
        })->values();

        return response()->json([
            'stats' => $stats,
            'my_extracurriculars' => $myExtracurriculars->map(fn ($e) => [
                'id'   => $e->id,
                'name' => $e->name,
            ])->values(),
            'achievements' => $data,
        ]);
    }

    // ─── Dashboard ────────────────────────────────────────────────────────────

    public function dashboard(): JsonResponse
    {
        /** @var \App\Models\User $guru */
        $guru = Auth::user();
        $guru->load('homeroomClass');
        $classId = $guru->homeroomClass?->id;

        $totalStudents = $classId
            ? User::where('role', 'siswa')->where('class_id', $classId)->count()
            : 0;

        $pendingPermits = Permit::where('status', 'pending')->count();

        $pendingEarlyCheckouts = EarlyCheckoutRequest::where('status', 'pending')->count();

        $pendingForgotAttendances = ForgotAttendanceRequest::where('status', 'pending')->count();

        $alerts = User::where('role', 'siswa')
            ->when($classId, fn($q) => $q->where('class_id', $classId))
            ->whereHas('conductLogs', fn($q) => $q->where('type', 'pelanggaran')->orWhereHas('category', fn($c) => $c->where('type', 'pelanggaran')))
            ->withCount(['conductLogs as pelanggaran_count' => fn($q) => $q->where('type', 'pelanggaran')->orWhereHas('category', fn($c) => $c->where('type', 'pelanggaran'))])
            ->orderByDesc('pelanggaran_count')
            ->limit(5)
            ->get()
            ->map(fn($s) => [
                'name'              => $s->name,
                'class'             => $s->schoolClass?->name ?? '—',
                'pelanggaran_count' => $s->pelanggaran_count,
            ]);

        $weeklyJournals = \App\Models\TeacherJournal::where('teacher_id', $guru->id)
            ->with(['schoolClass', 'subject', 'tp', 'absences.student'])
            ->orderByDesc('date')
            ->orderByDesc('period')
            ->limit(50)
            ->get()
            ->groupBy(function ($j) {
                $date = Carbon::parse($j->date);
                $startOfWeek = $date->copy()->startOfWeek(Carbon::MONDAY)->translatedFormat('d M Y');
                $endOfWeek   = $date->copy()->endOfWeek(Carbon::SUNDAY)->translatedFormat('d M Y');
                return "$startOfWeek - $endOfWeek";
            })
            ->map(function ($journals, $weekRange) {
                return [
                    'week_range' => $weekRange,
                    'count'      => $journals->count(),
                    'journals'   => $journals->map(fn($j) => [
                        'id'              => $j->id,
                        'date_formatted'  => Carbon::parse($j->date)->translatedFormat('l, d M Y'),
                        'class_name'      => $j->schoolClass?->name ?? '—',
                        'subject_name'    => $j->subject?->name ?? '—',
                        'period'          => $j->period_display,
                        'material'        => $j->material,
                        'activity'        => $j->activity,
                        'notes'           => $j->notes,
                        'tp_code'         => $j->tp?->code,
                        'tp_description'  => $j->learning_objectives ?? $j->tp?->description,
                        'absent_students' => $j->absences->map(fn($a) => [
                            'student_name' => $a->student?->name ?? '—',
                            'status'       => $a->status,
                        ])->values(),
                    ])->values(),
                ];
            })
            ->values();

        $myExtracurriculars = \App\Models\Extracurricular::where('pembina_id', $guru->id)
            ->orWhereHas('teachers', fn ($q) => $q->where('users.id', $guru->id))
            ->withCount(['activeMembers as members_count'])
            ->get()
            ->map(fn ($e) => [
                'id'             => $e->id,
                'name'           => $e->name,
                'unit_type'      => $e->unit_type ?: (in_array(strtoupper(trim((string) $e->name)), ['OSIS', 'MPK'], true) ? 'organisasi' : 'ekstrakurikuler'),
                'members_count'  => $e->members_count,
                'contact_person' => $e->contact_person,
                'logo_url'       => $e->logo ? asset('storage/' . $e->logo) : null,
            ]);

        $subjects = $guru->subjects()->pluck('name')->toArray();
        if (empty($subjects) && $guru->subject) {
            $subjects = array_filter(array_map('trim', explode(',', $guru->subject)));
        }

        // Jadwal Mengajar Hari Ini & Perminggu
        $todayIso = (int) now()->dayOfWeekIso; // 1=Senin .. 7=Minggu
        $dayNames = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

        $mergeApiSchedules = function ($schedules) use ($dayNames) {
            $merged = [];
            foreach ($schedules as $sch) {
                $classId   = $sch->class_id;
                $subjectId = $sch->subject_id;
                $period    = (int) $sch->period;
                $startTime = Carbon::parse($sch->start_time)->format('H:i');
                $endTime   = Carbon::parse($sch->end_time)->format('H:i');

                $lastIdx = count($merged) - 1;
                if ($lastIdx >= 0) {
                    $prev = &$merged[$lastIdx];
                    if ($prev['class_id'] == $classId 
                        && $prev['subject_id'] == $subjectId 
                        && $period == $prev['period_end'] + 1
                    ) {
                        $prev['period_end']     = $period;
                        $prev['end_time']       = $endTime;
                        $prev['periods'][]      = $period;
                        $prev['period_display'] = "Jam ke-{$prev['period_start']} - {$period}";
                        continue;
                    }
                }

                $merged[] = [
                    'id'             => $sch->id,
                    'day'            => $sch->day,
                    'day_name'       => $dayNames[$sch->day] ?? '—',
                    'period'         => $period,
                    'period_start'   => $period,
                    'period_end'     => $period,
                    'period_display' => "Jam ke-{$period}",
                    'periods'        => [$period],
                    'start_time'     => $startTime,
                    'end_time'       => $endTime,
                    'room'           => $sch->room,
                    'class_id'       => $classId,
                    'class_name'     => $sch->schoolClass?->name ?? '—',
                    'subject_id'     => $subjectId,
                    'subject_name'   => $sch->subject?->name ?? '—',
                ];
            }
            return array_values($merged);
        };

        $rawTodaySchedules = \App\Models\Schedule::where('teacher_id', $guru->id)
            ->where('day', $todayIso)
            ->with(['schoolClass', 'subject'])
            ->orderBy('period')
            ->orderBy('start_time')
            ->get();

        $todaySchedules = $mergeApiSchedules($rawTodaySchedules);

        $allWeekly = \App\Models\Schedule::where('teacher_id', $guru->id)
            ->with(['schoolClass', 'subject'])
            ->orderBy('day')
            ->orderBy('period')
            ->orderBy('start_time')
            ->get()
            ->groupBy('day');

        $weeklySchedules = collect([1, 2, 3, 4, 5, 6])->map(function ($dNum) use ($allWeekly, $dayNames, $mergeApiSchedules) {
            $items = $allWeekly->get($dNum, collect());
            $mergedItems = $mergeApiSchedules($items);
            return [
                'day'       => $dNum,
                'day_name'  => $dayNames[$dNum] ?? '—',
                'count'     => count($mergedItems),
                'schedules' => $mergedItems,
            ];
        })->values();

        return response()->json([
            'is_homeroom'                 => (bool) $classId,
            'homeroom_class_id'           => $classId,
            'homeroom_class_name'         => $guru->homeroomClass?->name,
            'my_subjects'                 => array_values($subjects),
            'total_students'              => $totalStudents,
            'pending_permits'             => $pendingPermits,
            'pending_early_checkouts'     => $pendingEarlyCheckouts,
            'pending_forgot_attendances'  => $pendingForgotAttendances,
            'recent_alerts'               => $alerts,
            'weekly_journals'             => $weeklyJournals,
            'my_extracurriculars'         => $myExtracurriculars,
            'today_day_name'              => $dayNames[$todayIso] ?? 'Hari Ini',
            'today_schedules'             => $todaySchedules,
            'weekly_schedules'            => $weeklySchedules,
        ]);
    }

    // ─── Kelas ────────────────────────────────────────────────────────────────

    public function classes(): JsonResponse
    {
        $classes = SchoolClass::orderBy('name')
            ->withCount(['students' => fn($q) => $q->where('role', 'siswa')])
            ->get()
            ->map(fn($c) => [
                'id'            => $c->id,
                'name'          => $c->name,
                'grade'         => $c->grade,
                'student_count' => $c->students_count,
            ]);

        return response()->json(['classes' => $classes]);
    }

    // ─── Absensi Harian ───────────────────────────────────────────────────────

    public function attendanceDaily(Request $request): JsonResponse
    {
        $request->validate([
            'class_id' => 'required|exists:classes,id',
            'date'     => 'required|date',
        ]);

        $classId = (int) $request->input('class_id');
        $date    = $request->input('date');

        $students = User::where('role', 'siswa')
            ->where('class_id', $classId)
            ->with(['attendances' => fn($q) => $q->whereDate('date', $date)])
            ->orderBy('name')
            ->get();

        $studentIds = $students->pluck('id')->all();
        $approvedEarlyCheckouts = EarlyCheckoutRequest::whereIn('student_id', $studentIds)
            ->whereDate('date', $date)
            ->where('status', 'approved')
            ->pluck('student_id')
            ->mapWithKeys(fn($id) => [$id => true])
            ->all();

        $summary = ['hadir' => 0, 'terlambat' => 0, 'izin' => 0, 'sakit' => 0, 'alpa' => 0, 'dispensasi' => 0];
        $rows = [];

        foreach ($students as $student) {
            $att              = $student->attendances->first();
            $hasEarlyApproval = isset($approvedEarlyCheckouts[$student->id]);
            $status           = $att ? $att->effectiveStatus($hasEarlyApproval) : 'alpa';
            if (isset($summary[$status])) $summary[$status]++;
            $rows[] = [
                'id'            => $student->id,
                'name'          => $student->name,
                'nis'           => $student->nis,
                'status'        => $status,
                'check_in_time' => $att?->check_in_time,
                'has_early_checkout' => $hasEarlyApproval,
            ];
        }

        return response()->json([
            'date'    => $date,
            'class_id' => $classId,
            'summary' => $summary,
            'students' => $rows,
        ]);
    }

    // ─── Rekap Absensi ────────────────────────────────────────────────────────

    public function attendanceRekap(Request $request): JsonResponse
    {
        $request->validate([
            'class_id' => 'required|exists:classes,id',
            'month'    => 'required|integer|min:1|max:12',
            'year'     => 'required|integer|min:2020',
        ]);

        $classId = (int) $request->input('class_id');
        $month   = (int) $request->input('month');
        $year    = (int) $request->input('year');
        $today   = today();

        $start = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $end   = $start->copy()->endOfMonth();

        $holidays    = Holiday::getHolidayDates($start, $end, $classId);
        $specialDays = Holiday::getSpecialSchoolDates($start, $end, $classId);

        $allDays    = [];
        $schoolDays = [];
        $offDays    = [];
        $cursor     = $start->copy();
        while ($cursor->lte($end)) {
            $dateStr = $cursor->format('Y-m-d');
            $allDays[] = $dateStr;
            if (Holiday::isSchoolDay($cursor, $holidays, $specialDays)) {
                $schoolDays[] = $dateStr;
            } else {
                $offDays[$dateStr] = true;
            }
            $cursor->addDay();
        }

        $students = User::where('role', 'siswa')
            ->where('class_id', $classId)
            ->orderBy('name')
            ->get();

        $attendances = Attendance::whereHas('student', fn($q) => $q->where('class_id', $classId))
            ->whereBetween('date', [$start, $end])
            ->get()
            ->groupBy('user_id');

        $approvedEarlyCheckouts = EarlyCheckoutRequest::whereIn('student_id', $students->pluck('id'))
            ->whereBetween('date', [$start, $end])
            ->where('status', 'approved')
            ->get(['student_id', 'date'])
            ->groupBy('student_id')
            ->map(fn($g) => $g->mapWithKeys(fn($r) => [$r->date->format('Y-m-d') => true])->all());

        $studentData = $students->map(function ($student) use ($attendances, $schoolDays, $approvedEarlyCheckouts, $offDays, $today) {
            $recs             = $attendances->get($student->id, collect())->keyBy(fn($a) => $a->date->format('Y-m-d'));
            $studentApprovals = $approvedEarlyCheckouts->get($student->id, []);
            $counts           = ['hadir' => 0, 'terlambat' => 0, 'izin' => 0, 'sakit' => 0, 'alpa' => 0, 'dispensasi' => 0];
            $statuses         = [];

            foreach ($schoolDays as $dateStr) {
                $day = Carbon::parse($dateStr);
                if ($day->gt($today)) {
                    $statuses[$dateStr] = 'future';
                    continue;
                }
                $att              = $recs->get($dateStr);
                $hasEarlyApproval = isset($studentApprovals[$dateStr]);
                $status           = $att ? $att->effectiveStatus($hasEarlyApproval) : 'alpa';
                $statuses[$dateStr] = $status;
                if (isset($counts[$status])) $counts[$status]++;
            }

            return [
                'id'       => $student->id,
                'name'     => $student->name,
                'nis'      => $student->nis,
                'statuses' => $statuses,
                'counts'   => $counts,
            ];
        });

        return response()->json([
            'class_id'    => $classId,
            'month'       => $month,
            'year'        => $year,
            'all_days'    => $allDays,
            'school_days' => $schoolDays,
            'off_days'    => array_keys($offDays),
            'students'    => $studentData->values(),
        ]);
    }

    // ─── Izin / Sakit / Dispensasi ────────────────────────────────────────────

    public function permits(Request $request): JsonResponse
    {
        /** @var \App\Models\User $guru */
        $guru    = Auth::user();
        $guru->load('homeroomClass');
        $status  = $request->input('status', 'pending');
        $classId = $request->input('class_id');
        $page    = (int) $request->input('page', 1);

        $query = Permit::with(['student.schoolClass', 'approvedBy'])
            ->when($status !== 'all', fn($q) => $q->where('status', $status))
            ->when(
                $classId !== null && $classId !== 'all' && is_numeric($classId),
                fn($q) => $q->whereHas('student', fn($s) => $s->where('class_id', (int) $classId))
            )
            ->latest();

        $paginated = $query->paginate(20, ['*'], 'page', $page);

        return response()->json([
            'data' => $paginated->map(fn($p) => $this->permitPayload($p)),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'total'        => $paginated->total(),
            ],
        ]);
    }

    public function approvePermit(Permit $permit): JsonResponse
    {
        $this->authorizePermitAction($permit);
        $permit->loadMissing('student.schoolClass');

        $permit->update(['status' => 'approved', 'approved_by' => Auth::id()]);
        $this->syncPermitAttendance($permit);

        ActivityLog::record('permit_approve', $permit, [
            'channel'      => 'mobile',
            'student_id'   => $permit->student_id,
            'student_name' => $permit->student?->name,
            'class_name'   => $permit->student?->schoolClass?->name,
            'type'         => $permit->type,
            'summary'      => "Menyetujui {$permit->typeLabel()} siswa {$permit->student?->name}" . ($permit->student?->schoolClass?->name ? " ({$permit->student->schoolClass->name})" : '') . " tgl {$permit->start_date?->format('d/m/Y')}",
        ]);

        NotificationService::send(
            $permit->student_id,
            "{$permit->typeLabel()} Disetujui",
            "Pengajuan {$permit->typeLabel()} kamu untuk tanggal {$permit->start_date->isoFormat('D MMM Y')} telah disetujui.",
            'success',
        );

        return response()->json(['message' => "{$permit->typeLabel()} disetujui."]);
    }

    public function rejectPermit(Request $request, Permit $permit): JsonResponse
    {
        $this->authorizePermitAction($permit);
        $request->validate(['rejection_note' => 'required|string|max:255']);
        $permit->loadMissing('student.schoolClass');

        $permit->update([
            'status'         => 'rejected',
            'approved_by'    => Auth::id(),
            'rejection_note' => $request->rejection_note,
        ]);

        ActivityLog::record('permit_reject', $permit, [
            'channel'        => 'mobile',
            'student_id'     => $permit->student_id,
            'student_name'   => $permit->student?->name,
            'class_name'     => $permit->student?->schoolClass?->name,
            'type'           => $permit->type,
            'rejection_note' => $request->rejection_note,
            'summary'        => "Menolak {$permit->typeLabel()} siswa {$permit->student?->name}" . ($permit->student?->schoolClass?->name ? " ({$permit->student->schoolClass->name})" : '') . " — {$request->rejection_note}",
        ]);

        NotificationService::send(
            $permit->student_id,
            "{$permit->typeLabel()} Ditolak",
            "Pengajuan {$permit->typeLabel()} kamu ditolak. Alasan: {$request->rejection_note}",
            'warning',
        );

        return response()->json(['message' => "{$permit->typeLabel()} ditolak."]);
    }

    // ─── Lupa Absen ───────────────────────────────────────────────────────────

    public function forgotAttendance(Request $request): JsonResponse
    {
        /** @var \App\Models\User $guru */
        $guru    = Auth::user();
        $guru->load('homeroomClass');
        $status  = $request->input('status', 'pending');
        $classId = $request->input('class_id');
        $page    = (int) $request->input('page', 1);

        $query = ForgotAttendanceRequest::with('student.schoolClass')
            ->when($status !== 'all', fn($q) => $q->where('status', $status))
            ->when(
                $classId !== null && $classId !== 'all' && is_numeric($classId),
                fn($q) => $q->whereHas('student', fn($s) => $s->where('class_id', (int) $classId))
            )
            ->latest();

        $paginated = $query->paginate(20, ['*'], 'page', $page);

        return response()->json([
            'data' => $paginated->map(fn($r) => [
                'id'           => $r->id,
                'student_name' => $r->student?->name ?? '—',
                'class_name'   => $r->student?->schoolClass?->name ?? '—',
                'date'         => $r->date?->toDateString(),
                'reason'       => $r->reason,
                'status'       => $r->status,
                'teacher_note' => $r->teacher_note,
                'reviewed_at'  => $r->reviewed_at?->toDateTimeString(),
                'student_stats'=> $r->student?->getAttendanceStatsSummary(),
            ]),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'total'        => $paginated->total(),
            ],
        ]);
    }

    public function approveForgotAttendance(ForgotAttendanceRequest $forgotAttendance): JsonResponse
    {
        $this->authorizeForgotAttendance($forgotAttendance);
        $forgotAttendance->loadMissing('student.schoolClass');

        $type = $forgotAttendance->type ?: 'masuk';
        $att = Attendance::where('user_id', $forgotAttendance->student_id)
            ->whereDate('date', $forgotAttendance->date)
            ->first() ?? new Attendance([
                'user_id' => $forgotAttendance->student_id,
                'date'    => $forgotAttendance->date->toDateString(),
            ]);

        $att->status          = 'hadir';
        $att->via_lupa_absen  = true;
        $att->lupa_absen_type = $type;

        if ($type === 'masuk') {
            if (! $att->check_in_time) $att->check_in_time = '07:00:00';
        } elseif ($type === 'pulang') {
            if (! $att->check_out_time) $att->check_out_time = '15:30:00';
        } else {
            if (! $att->check_in_time) $att->check_in_time = '07:00:00';
            if (! $att->check_out_time) $att->check_out_time = '15:30:00';
        }
        $att->save();

        $forgotAttendance->update([
            'status'      => 'approved',
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        ActivityLog::record('forgot_attendance_approve', $forgotAttendance, [
            'channel'      => 'mobile',
            'student_id'   => $forgotAttendance->student_id,
            'student_name' => $forgotAttendance->student?->name,
            'class_name'   => $forgotAttendance->student?->schoolClass?->name,
            'type'         => $type,
            'date'         => $forgotAttendance->date?->toDateString(),
            'summary'      => "Menyetujui {$forgotAttendance->typeLabel()} siswa {$forgotAttendance->student?->name}" . ($forgotAttendance->student?->schoolClass?->name ? " ({$forgotAttendance->student->schoolClass->name})" : '') . " tgl {$forgotAttendance->date?->format('d/m/Y')}",
        ]);

        NotificationService::send(
            $forgotAttendance->student_id,
            'Lupa Absen Disetujui',
            'Pengajuan ' . $forgotAttendance->typeLabel() . ' tanggal ' . $forgotAttendance->date->isoFormat('D MMMM Y') . ' telah disetujui.',
            'success',
        );

        return response()->json(['message' => 'Disetujui. Presensi dicatat sebagai Hadir (' . $forgotAttendance->typeLabel() . ').']);
    }

    public function rejectForgotAttendance(Request $request, ForgotAttendanceRequest $forgotAttendance): JsonResponse
    {
        $this->authorizeForgotAttendance($forgotAttendance);
        $request->validate(['teacher_note' => 'required|string|max:255']);
        $forgotAttendance->loadMissing('student.schoolClass');

        $forgotAttendance->update([
            'status'       => 'rejected',
            'reviewed_by'  => Auth::id(),
            'reviewed_at'  => now(),
            'teacher_note' => $request->teacher_note,
        ]);

        ActivityLog::record('forgot_attendance_reject', $forgotAttendance, [
            'channel'      => 'mobile',
            'student_id'   => $forgotAttendance->student_id,
            'student_name' => $forgotAttendance->student?->name,
            'class_name'   => $forgotAttendance->student?->schoolClass?->name,
            'type'         => $forgotAttendance->type ?: 'masuk',
            'teacher_note' => $request->teacher_note,
            'summary'      => "Menolak {$forgotAttendance->typeLabel()} siswa {$forgotAttendance->student?->name}" . ($forgotAttendance->student?->schoolClass?->name ? " ({$forgotAttendance->student->schoolClass->name})" : '') . " — {$request->teacher_note}",
        ]);

        NotificationService::send(
            $forgotAttendance->student_id,
            'Lupa Absen Ditolak',
            'Pengajuan lupa absen tanggal ' . $forgotAttendance->date->isoFormat('D MMMM Y') . ' ditolak. Alasan: ' . $request->teacher_note,
            'warning',
        );

        return response()->json(['message' => 'Pengajuan ditolak.']);
    }

    // ─── Pulang Lebih Awal ────────────────────────────────────────────────────

    public function earlyCheckouts(Request $request): JsonResponse
    {
        /** @var \App\Models\User $guru */
        $guru    = Auth::user();
        $guru->load('homeroomClass');
        $status  = $request->input('status', 'pending');
        $classId = $request->input('class_id');
        $page    = (int) $request->input('page', 1);

        $query = EarlyCheckoutRequest::with('student.schoolClass')
            ->when($status !== 'all', fn($q) => $q->where('status', $status))
            ->when(
                $classId !== null && $classId !== 'all' && is_numeric($classId),
                fn($q) => $q->whereHas('student', fn($s) => $s->where('class_id', (int) $classId)),
                fn($q) => $q->when(
                    $classId === null && $guru->homeroomClass,
                    fn($q2) => $q2->whereHas('student', fn($s) => $s->where('class_id', $guru->homeroomClass->id))
                )
            )
            ->orderByDesc('date')
            ->orderBy('requested_time');

        $paginated = $query->paginate(20, ['*'], 'page', $page);

        return response()->json([
            'data' => $paginated->map(fn($r) => [
                'id'               => $r->id,
                'student_name'     => $r->student?->name ?? '—',
                'class_name'       => $r->student?->schoolClass?->name ?? '—',
                'date'             => $r->date?->toDateString(),
                'requested_time'   => $r->requested_time,
                'type'             => $r->type ?? 'dengan_absen',
                'absence_category' => $r->absence_category,
                'type_label'       => $r->typeLabel(),
                'reason'           => $r->reason,
                'status'           => $r->status,
                'reviewer_note'    => $r->reviewer_note,
                'reviewed_at'      => $r->reviewed_at?->toDateTimeString(),
            ]),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'total'        => $paginated->total(),
            ],
        ]);
    }

    public function approveEarlyCheckout(Request $request, EarlyCheckoutRequest $earlyCheckout): JsonResponse
    {
        if (! $earlyCheckout->isPending()) {
            return response()->json(['message' => 'Pengajuan ini sudah diproses.'], 403);
        }

        $data = $request->validate(['reviewer_note' => 'nullable|string|max:255']);
        $earlyCheckout->loadMissing('student.schoolClass');

        $earlyCheckout->update([
            'status'        => 'approved',
            'reviewed_by'   => Auth::id(),
            'reviewed_at'   => now(),
            'reviewer_note' => $data['reviewer_note'] ?? null,
        ]);

        ActivityLog::record('early_checkout_approve', $earlyCheckout, [
            'channel'       => 'mobile',
            'student_id'    => $earlyCheckout->student_id,
            'student_name'  => $earlyCheckout->student?->name,
            'class_name'    => $earlyCheckout->student?->schoolClass?->name,
            'date'          => $earlyCheckout->date?->toDateString(),
            'reviewer_note' => $data['reviewer_note'] ?? null,
            'summary'       => "Menyetujui Izin Pulang Awal siswa {$earlyCheckout->student?->name}" . ($earlyCheckout->student?->schoolClass?->name ? " ({$earlyCheckout->student->schoolClass->name})" : '') . " tgl {$earlyCheckout->date?->format('d/m/Y')}",
        ]);

        if ($earlyCheckout->isTanpaAbsen()) {
            // Tanpa absen: langsung catat di rekap absensi sebagai Izin/Sakit
            $category = $earlyCheckout->absence_category ?? 'izin';
            \App\Models\Attendance::updateOrCreate(
                ['user_id' => $earlyCheckout->student_id, 'date' => $earlyCheckout->date],
                [
                    'status' => $category,
                ]
            );

            NotificationService::send(
                $earlyCheckout->student_id,
                'Pengajuan Pulang Awal (' . ucfirst($category) . ') Disetujui',
                'Pengajuan pulang lebih awal tanggal ' . $earlyCheckout->date->isoFormat('D MMMM Y') . ' telah disetujui. Status absensi Anda telah dicatat sebagai ' . ucfirst($category) . '.',
                'success',
            );
        } else {
            NotificationService::send(
                $earlyCheckout->student_id,
                'Izin Pulang Awal Disetujui',
                'Pengajuan pulang lebih awal tanggal ' . $earlyCheckout->date->isoFormat('D MMMM Y') . ' telah disetujui. Silakan lakukan absen pulang sebelum meninggalkan sekolah.',
                'success',
            );
        }

        return response()->json(['message' => 'Pengajuan disetujui.']);
    }

    public function rejectEarlyCheckout(Request $request, EarlyCheckoutRequest $earlyCheckout): JsonResponse
    {
        if (! $earlyCheckout->isPending()) {
            return response()->json(['message' => 'Pengajuan ini sudah diproses.'], 403);
        }

        $data = $request->validate(['reviewer_note' => 'required|string|max:255']);
        $earlyCheckout->loadMissing('student.schoolClass');

        $earlyCheckout->update([
            'status'        => 'rejected',
            'reviewed_by'   => Auth::id(),
            'reviewed_at'   => now(),
            'reviewer_note' => $data['reviewer_note'],
        ]);

        ActivityLog::record('early_checkout_reject', $earlyCheckout, [
            'channel'       => 'mobile',
            'student_id'    => $earlyCheckout->student_id,
            'student_name'  => $earlyCheckout->student?->name,
            'class_name'    => $earlyCheckout->student?->schoolClass?->name,
            'date'          => $earlyCheckout->date?->toDateString(),
            'reviewer_note' => $data['reviewer_note'],
            'summary'       => "Menolak Izin Pulang Awal siswa {$earlyCheckout->student?->name}" . ($earlyCheckout->student?->schoolClass?->name ? " ({$earlyCheckout->student->schoolClass->name})" : '') . " — {$data['reviewer_note']}",
        ]);

        NotificationService::send(
            $earlyCheckout->student_id,
            'Izin Pulang Awal Ditolak',
            'Pengajuan pulang lebih awal tanggal ' . $earlyCheckout->date->isoFormat('D MMMM Y') . ' ditolak. Alasan: ' . $data['reviewer_note'],
            'warning',
        );

        return response()->json(['message' => 'Pengajuan ditolak.']);
    }

    // ─── Conduct / Pelanggaran ────────────────────────────────────────────────

    public function conduct(Request $request): JsonResponse
    {
        $request->validate(['class_id' => 'required|exists:classes,id']);

        $classId = (int) $request->input('class_id');

        $students = User::where('role', 'siswa')
            ->where('class_id', $classId)
            ->withCount([
                'conductLogs as prestasi_count'    => fn($q) => $q->whereIn('type', ['prestasi', 'positif'])->orWhereHas('category', fn($c) => $c->whereIn('type', ['prestasi', 'positif'])),
                'conductLogs as pelanggaran_count' => fn($q) => $q->where('type', 'pelanggaran')->orWhereHas('category', fn($c) => $c->where('type', 'pelanggaran')),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn($s) => [
                'id'               => $s->id,
                'name'             => $s->name,
                'nis'              => $s->nis,
                'prestasi_count'   => $s->prestasi_count,
                'pelanggaran_count' => $s->pelanggaran_count,
            ]);

        return response()->json(['students' => $students]);
    }

    // ─── Extracurricular Member Approvals (Pembina) ───────────────────────────

    public function pendingExtracurricularMembers(): JsonResponse
    {
        try {
            /** @var User $guru */
            $guru = Auth::user();

            if (in_array($guru->role, ['admin', 'admin_kesiswaan'])) {
                $extraIds = Extracurricular::pluck('id');
            } else {
                $extraIds = Extracurricular::where('pembina_id', $guru->id)
                    ->orWhereHas('teachers', fn($q) => $q->where('users.id', $guru->id))
                    ->pluck('id');
            }

            if ($extraIds->isEmpty()) {
                return response()->json(['pending_members' => []]);
            }

            $pendingMembers = ExtracurricularMember::whereIn('extracurricular_id', $extraIds)
                ->whereIn('status', ['pending_join', 'pending_leave', 'pending'])
                ->with(['student.schoolClass', 'extracurricular'])
                ->latest()
                ->get()
                ->map(fn($m) => [
                    'id'                   => $m->id,
                    'extracurricular_id'   => $m->extracurricular_id,
                    'extracurricular_name' => $m->extracurricular?->name ?? '—',
                    'student_id'           => $m->user_id,
                    'student_name'         => $m->student?->name ?? '—',
                    'student_nis'          => $m->student?->nis ?? '—',
                    'class_name'           => $m->student?->schoolClass?->name ?? '—',
                    'status'               => $m->status,
                    'status_label'         => in_array($m->status, ['pending_join', 'pending']) ? 'Pengajuan Masuk' : 'Pengajuan Keluar',
                    'requested_at'         => $m->created_at?->toIso8601String() ?? now()->toIso8601String(),
                ]);

            return response()->json(['pending_members' => $pendingMembers]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error in pendingExtracurricularMembers: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'pending_members' => [],
                'message'         => 'Gagal memuat daftar pengajuan anggota ekstrakurikuler.',
            ], 500);
        }
    }

    public function approveExtracurricularMember(int $id): JsonResponse
    {
        $guru   = Auth::user();
        $member = ExtracurricularMember::with(['extracurricular', 'student'])->findOrFail($id);

        if (!in_array($member->status, ['pending_join', 'pending_leave', 'pending'])) {
            return response()->json(['message' => 'Pengajuan ini sudah diproses.'], 422);
        }

        $isPembina = $member->extracurricular?->isTeacherPembina($guru->id) ?? false;
        $isAdmin   = in_array($guru->role, ['admin', 'admin_kesiswaan']);
        if (!$isPembina && !$isAdmin) {
            return response()->json(['message' => 'Anda tidak memiliki hak akses sebagai pembina dari ekstrakurikuler ini.'], 403);
        }

        if (in_array($member->status, ['pending_join', 'pending'])) {
            $member->update([
                'status'      => 'active',
                'approved_by' => $guru->id,
                'approved_at' => now(),
            ]);

            \Illuminate\Support\Facades\DB::table('extracurricular_students')->updateOrInsert(
                ['extracurricular_id' => $member->extracurricular_id, 'student_id' => $member->user_id],
                ['updated_at' => now(), 'created_at' => now()]
            );

            $msg = 'Pendaftaran ekstrakurikuler ' . $member->extracurricular?->name . ' disetujui.';
            if ($member->student) {
                NotificationService::send(
                    $member->user_id,
                    'Pendaftaran Ekstra Disetujui! 🎉',
                    "Selamat! Pendaftaran Anda di ekstrakurikuler {$member->extracurricular?->name} telah disetujui oleh Pembina.",
                    'success'
                );
            }
        } else {
            $member->update([
                'status'      => 'inactive',
                'approved_by' => $guru->id,
                'approved_at' => now(),
            ]);

            \Illuminate\Support\Facades\DB::table('extracurricular_students')
                ->where('extracurricular_id', $member->extracurricular_id)
                ->where('student_id', $member->user_id)
                ->delete();

            $msg = 'Pengajuan keluar dari ekstrakurikuler ' . $member->extracurricular?->name . ' disetujui.';
            if ($member->student) {
                NotificationService::send(
                    $member->user_id,
                    'Pengajuan Keluar Ekstra Disetujui',
                    "Pengajuan keluar dari ekstrakurikuler {$member->extracurricular?->name} telah disetujui.",
                    'info'
                );
            }
        }

        ActivityLog::record('extra_member_approve', $member, [
            'channel'      => 'mobile',
            'student_id'   => $member->user_id,
            'student_name' => $member->student?->name,
            'extra_name'   => $member->extracurricular?->name,
            'summary'      => $msg,
        ]);

        return response()->json(['message' => $msg]);
    }

    public function rejectExtracurricularMember(int $id): JsonResponse
    {
        $guru   = Auth::user();
        $member = ExtracurricularMember::with(['extracurricular', 'student'])->findOrFail($id);

        if (!in_array($member->status, ['pending_join', 'pending_leave', 'pending'])) {
            return response()->json(['message' => 'Pengajuan ini sudah diproses.'], 422);
        }

        $isPembina = $member->extracurricular?->isTeacherPembina($guru->id) ?? false;
        $isAdmin   = in_array($guru->role, ['admin', 'admin_kesiswaan']);
        if (!$isPembina && !$isAdmin) {
            return response()->json(['message' => 'Anda tidak memiliki hak akses sebagai pembina dari ekstrakurikuler ini.'], 403);
        }

        if (in_array($member->status, ['pending_join', 'pending'])) {
            $member->update([
                'status'      => 'rejected',
                'approved_by' => $guru->id,
                'approved_at' => now(),
            ]);
            $msg = 'Pendaftaran ekstrakurikuler ditolak.';
            if ($member->student) {
                NotificationService::send(
                    $member->user_id,
                    'Pendaftaran Ekstra Ditolak',
                    "Mohon maaf, pendaftaran Anda di ekstrakurikuler {$member->extracurricular?->name} belum dapat disetujui.",
                    'danger'
                );
            }
        } else {
            $member->update([
                'status'      => 'active',
                'approved_by' => $guru->id,
                'approved_at' => now(),
            ]);

            \Illuminate\Support\Facades\DB::table('extracurricular_students')->updateOrInsert(
                ['extracurricular_id' => $member->extracurricular_id, 'student_id' => $member->user_id],
                ['updated_at' => now(), 'created_at' => now()]
            );

            $msg = 'Pengajuan keluar dari ekstrakurikuler ditolak.';
            if ($member->student) {
                NotificationService::send(
                    $member->user_id,
                    'Pengajuan Keluar Ekstra Ditolak',
                    "Pengajuan keluar Anda dari ekstrakurikuler {$member->extracurricular?->name} tidak disetujui.",
                    'warning'
                );
            }
        }

        ActivityLog::record('extra_member_reject', $member, [
            'channel'      => 'mobile',
            'student_id'   => $member->user_id,
            'student_name' => $member->student?->name,
            'extra_name'   => $member->extracurricular?->name,
            'summary'      => $msg . " ({$member->student?->name} - {$member->extracurricular?->name})",
        ]);

        return response()->json(['message' => $msg]);
    }

    // ─── Private helpers ──────────────────────────────────────────────────────

    private function permitPayload(Permit $p): array
    {
        return [
            'id'             => $p->id,
            'student_name'   => $p->student?->name ?? '—',
            'class_name'     => $p->student?->schoolClass?->name ?? '—',
            'type'           => $p->type,
            'type_label'     => $p->typeLabel(),
            'start_date'     => $p->start_date?->toDateString(),
            'end_date'       => $p->end_date?->toDateString(),
            'reason'         => $p->reason,
            'status'           => $p->status,
            'approved_by_name' => $p->approvedBy?->name,
            'rejection_note'   => $p->rejection_note,
            'file_url'       => $p->file ? Storage::disk('public')->url($p->file) : null,
            'student_stats'  => $p->student?->getAttendanceStatsSummary(),
        ];
    }

    private function authorizePermitAction(Permit $permit): void
    {
        if (! $permit->isPending()) abort(403, 'Pengajuan ini sudah diproses.');
    }

    private function authorizeForgotAttendance(ForgotAttendanceRequest $req): void
    {
        if (! $req->isPending()) abort(403, 'Pengajuan ini sudah diproses.');
    }

    private function syncPermitAttendance(Permit $permit): void
    {
        $current = $permit->start_date->copy();
        while ($current->lte($permit->end_date)) {
            if (! $current->isSunday()) {
                Attendance::updateOrCreate(
                    ['user_id' => $permit->student_id, 'date' => $current->toDateString()],
                    ['status' => $permit->type, 'check_in_time' => null]
                );
            }
            $current->addDay();
        }
    }
}
