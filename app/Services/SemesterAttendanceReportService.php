<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Support\Carbon;

class SemesterAttendanceReportService
{
    public const MONTH_SHORT = [
        1  => 'Jan', 2  => 'Feb', 3  => 'Mar', 4  => 'Apr',
        5  => 'Mei', 6  => 'Jun', 7  => 'Jul', 8  => 'Agt',
        9  => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    public static function getSemesterMonths(string $semester): array
    {
        $nums = $semester === 'genap' ? [1, 2, 3, 4, 5, 6] : [7, 8, 9, 10, 11, 12];
        $result = [];
        foreach ($nums as $m) {
            $result[$m] = self::MONTH_SHORT[$m];
        }
        return $result;
    }

    public static function getSemesterReport(?int $classId, string $semester, int $year): array
    {
        $semester = $semester === 'genap' ? 'genap' : 'ganjil';
        $months   = self::getSemesterMonths($semester);

        $firstMonth = array_key_first($months);
        $lastMonth  = array_key_last($months);

        $start = Carbon::createFromDate($year, $firstMonth, 1)->startOfDay();
        $end   = Carbon::createFromDate($year, $lastMonth, 1)->endOfMonth()->endOfDay();

        $targetClass = $classId
            ? SchoolClass::with('homeroomTeacher')->find($classId)
            : SchoolClass::with('homeroomTeacher')
                ->orderByRaw("CASE grade WHEN 'X' THEN 1 WHEN 'XI' THEN 2 WHEN 'XII' THEN 3 ELSE 4 END")
                ->orderBy('name')
                ->first();

        $effectiveClassId = $targetClass?->id;
        $className        = $targetClass?->name ?? '—';
        $homeroomName     = $targetClass?->homeroomTeacher?->name ?? '—';
        $homeroomNip      = $targetClass?->homeroomTeacher?->nip ?? null;

        $holidays    = Holiday::getHolidayDates($start, $end, $effectiveClassId);
        $specialDays = Holiday::getSpecialSchoolDates($start, $end, $effectiveClassId);

        $workingDays = 0;
        $workingDaysPerMonth = array_fill_keys(array_keys($months), 0);
        $effectiveEnd = $end->gt(now()) ? now()->endOfDay() : $end;

        if ($start->lte($effectiveEnd)) {
            for ($d = $start->copy(); $d->lte($effectiveEnd); $d->addDay()) {
                if (Holiday::isSchoolDay($d, $holidays, $specialDays)) {
                    $workingDays++;
                    $mNum = (int) $d->month;
                    if (isset($workingDaysPerMonth[$mNum])) {
                        $workingDaysPerMonth[$mNum]++;
                    }
                }
            }
        }

        $students = $effectiveClassId
            ? User::where('role', 'siswa')
                ->where('class_id', $effectiveClassId)
                ->orderBy('name')
                ->get(['id', 'name', 'nis', 'nisn', 'class_id'])
            : collect();

        $studentIds = $students->pluck('id');

        $attendances = $studentIds->isNotEmpty()
            ? Attendance::whereIn('user_id', $studentIds)
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->get(['user_id', 'status', 'date', 'via_lupa_absen'])
                ->reject(function (Attendance $att) use ($holidays, $specialDays) {
                    $isSchool = Holiday::isSchoolDay($att->date, $holidays, $specialDays);
                    return ! $isSchool && $att->status === 'alpa';
                })
                ->groupBy('user_id')
            : collect();

        $monthlyGrids = [];
        foreach ($months as $mNum => $mLabel) {
            $mStart       = Carbon::createFromDate($year, $mNum, 1);
            $mEnd         = $mStart->copy()->endOfMonth();
            $daysInMonth  = $mStart->daysInMonth;
            $mHolidays    = Holiday::getHolidayDates($mStart, $mEnd, $effectiveClassId);
            $mSpecialDays = Holiday::getSpecialSchoolDates($mStart, $mEnd, $effectiveClassId);

            $mGrid = [];
            foreach ($students as $student) {
                $dayMap = $attendances->get($student->id, collect())
                    ->filter(fn (Attendance $a) => (int) Carbon::parse($a->date)->month === $mNum)
                    ->keyBy(fn (Attendance $a) => (int) Carbon::parse($a->date)->format('j'));

                for ($d = 1; $d <= $daysInMonth; $d++) {
                    $att = $dayMap->get($d);
                    $mGrid[$student->id][$d] = [
                        'status'         => $att?->status,
                        'via_lupa_absen' => (bool) ($att?->via_lupa_absen ?? false),
                    ];
                }
            }

            $monthlyGrids[] = [
                'month_num'     => $mNum,
                'month_name'    => $mStart->isoFormat('MMMM'),
                'start'         => $mStart,
                'days_in_month' => $daysInMonth,
                'holidays'      => $mHolidays,
                'special_days'  => $mSpecialDays,
                'grid'          => $mGrid,
            ];
        }

        $rows = [];
        foreach ($students as $student) {
            $studentAtts = $attendances->get($student->id, collect());

            $monthBreakdown = [];
            foreach ($months as $mNum => $mLabel) {
                $mAtts = $studentAtts->filter(fn (Attendance $a) => (int) Carbon::parse($a->date)->month === $mNum);
                $monthBreakdown[$mNum] = [
                    'hadir'      => $mAtts->where('status', 'hadir')->count(),
                    'terlambat'  => $mAtts->where('status', 'terlambat')->count(),
                    'izin'       => $mAtts->where('status', 'izin')->count(),
                    'sakit'      => $mAtts->where('status', 'sakit')->count(),
                    'alpa'       => $mAtts->where('status', 'alpa')->count(),
                    'dispensasi' => $mAtts->where('status', 'dispensasi')->count(),
                ];
            }

            $hadir      = $studentAtts->where('status', 'hadir')->count();
            $terlambat  = $studentAtts->where('status', 'terlambat')->count();
            $izin       = $studentAtts->where('status', 'izin')->count();
            $sakit      = $studentAtts->where('status', 'sakit')->count();
            $alpa       = $studentAtts->where('status', 'alpa')->count();
            $dispensasi = $studentAtts->where('status', 'dispensasi')->count();

            $present = $hadir + $terlambat + $dispensasi;
            $pct     = $workingDays > 0 ? round($present / $workingDays * 100, 1) : 0;

            $rows[] = [
                'id'         => $student->id,
                'name'       => $student->name,
                'nis'        => $student->nis ?? '—',
                'months'     => $monthBreakdown,
                'hadir'      => $hadir,
                'terlambat'  => $terlambat,
                'izin'       => $izin,
                'sakit'      => $sakit,
                'alpa'       => $alpa,
                'dispensasi' => $dispensasi,
                'present'    => $present,
                'pct'        => $pct,
            ];
        }

        $semesterLabel = $semester === 'genap'
            ? "Semester Genap (Januari – Juni {$year})"
            : "Semester Ganjil (Juli – Desember {$year})";

        return [
            'class_id'               => $effectiveClassId,
            'class_name'             => $className,
            'homeroom_name'          => $homeroomName,
            'homeroom_nip'           => $homeroomNip,
            'semester'               => $semester,
            'semester_label'         => $semesterLabel,
            'year'                   => $year,
            'months'                 => $months,
            'working_days'           => $workingDays,
            'working_days_per_month' => $workingDaysPerMonth,
            'students'               => $students,
            'monthly_grids'          => $monthlyGrids,
            'rows'                   => $rows,
            'total_students'         => count($rows),
            'avg_pct'                => count($rows) > 0 ? round(collect($rows)->avg('pct'), 1) : 0,
        ];
    }
}
