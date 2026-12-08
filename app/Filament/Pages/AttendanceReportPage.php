<?php

namespace App\Filament\Pages;

use App\Filament\Support\AdminAccess;
use App\Models\Attendance;
use App\Models\SchoolClass;
use App\Models\User;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;

class AttendanceReportPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon       = 'heroicon-o-clipboard-document-list';
    protected static string|\UnitEnum|null   $navigationGroup      = 'Presensi & Perizinan';
    protected static ?string                 $navigationLabel      = 'Rekap & Laporan Presensi';
    protected static ?string                 $title                = 'Rekapitulasi & Cetak Laporan Presensi Siswa Bulanan';
    protected static ?int                    $navigationSort       = 2;

    public static function canAccess(): bool { return AdminAccess::can('Presensi Siswa'); }

    protected string $view = 'filament.pages.attendance-report';

    public ?int $classId = null;
    public int $month;
    public int $year;
    public string $semester = 'ganjil';

    public bool $showDetailModal = false;
    public ?int $selectedStudentId = null;
    public ?array $studentDetailData = null;

    public function mount(): void
    {
        $this->month    = (int) now()->month;
        $this->year     = (int) now()->year;
        $this->semester = $this->month >= 7 ? 'ganjil' : 'genap';
    }

    public function openStudentDetail(int $studentId): void
    {
        $this->selectedStudentId = $studentId;
        $this->studentDetailData = \App\Services\StudentAttendanceDetailService::getDetail($studentId, $this->month, $this->year);
        $this->showDetailModal   = true;
    }

    public function closeStudentDetail(): void
    {
        $this->showDetailModal   = false;
        $this->selectedStudentId = null;
        $this->studentDetailData = null;
    }

    public function getClasses(): \Illuminate\Support\Collection
    {
        return SchoolClass::orderByRaw("CASE grade WHEN 'X' THEN 1 WHEN 'XI' THEN 2 WHEN 'XII' THEN 3 ELSE 4 END")
            ->orderBy('name')
            ->get(['id', 'name', 'grade']);
    }

    public function getMonthName(): string
    {
        $names = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret',    4 => 'April',
            5 => 'Mei',     6 => 'Juni',     7 => 'Juli',      8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        return ($names[$this->month] ?? '') . ' ' . $this->year;
    }

    public function getWorkingDays(): int
    {
        $start       = Carbon::createFromDate($this->year, $this->month, 1);
        $end         = $start->copy()->endOfMonth();
        $holidays    = \App\Models\Holiday::getHolidayDates($start, $end, $this->classId);
        $specialDays = \App\Models\Holiday::getSpecialSchoolDates($start, $end, $this->classId);

        $count = 0;
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            if (\App\Models\Holiday::isSchoolDay($d, $holidays, $specialDays)) {
                $count++;
            }
        }
        return $count;
    }

    public function getReportData(): array
    {
        $students = User::with('schoolClass')
            ->where('role', 'siswa')
            ->when($this->classId, fn($q) => $q->where('class_id', $this->classId))
            ->orderBy('class_id')
            ->orderBy('name')
            ->get();

        $start       = Carbon::createFromDate($this->year, $this->month, 1);
        $end         = $start->copy()->endOfMonth();
        $holidays    = \App\Models\Holiday::getHolidayDates($start, $end, $this->classId);
        $specialDays = \App\Models\Holiday::getSpecialSchoolDates($start, $end, $this->classId);

        $workingDays = $this->getWorkingDays();
        $studentIds  = $students->pluck('id');

        $allCounts = Attendance::whereIn('user_id', $studentIds)
            ->whereYear('date', $this->year)
            ->whereMonth('date', $this->month)
            ->get(['user_id', 'status', 'date'])
            ->reject(function ($att) use ($holidays, $specialDays) {
                $isSchool = \App\Models\Holiday::isSchoolDay($att->date, $holidays, $specialDays);
                return ! $isSchool && $att->status === 'alpa';
            })
            ->groupBy('user_id');

        $rows = [];
        foreach ($students as $student) {
            $studentAtts = $allCounts->get($student->id, collect());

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
                'class'      => $student->schoolClass?->name ?? '—',
                'hadir'      => $hadir,
                'terlambat'  => $terlambat,
                'izin'       => $izin,
                'sakit'      => $sakit,
                'alpa'       => $alpa,
                'dispensasi' => $dispensasi,
                'pct'        => $pct,
            ];
        }

        return [
            'rows'         => $rows,
            'working_days' => $workingDays,
            'total'        => count($rows),
        ];
    }

    public string $activeTab = 'grid'; // 'grid' (Grid 1-31) or 'summary'

    public function getGridReportData(): array
    {
        $classId = $this->classId ?: (SchoolClass::orderBy('name')->first()?->id);
        if (! $classId) return [];

        $schoolClass = SchoolClass::with('homeroomTeacher')->find($classId);
        $className   = $schoolClass?->name ?? '—';
        $homeroom    = $schoolClass?->homeroomTeacher;

        $start       = Carbon::createFromDate($this->year, $this->month, 1);
        $daysInMonth = $start->daysInMonth;
        $holidays    = \App\Models\Holiday::getHolidayDates($start, $start->copy()->endOfMonth(), $classId);
        $specialDays = \App\Models\Holiday::getSpecialSchoolDates($start, $start->copy()->endOfMonth(), $classId);

        $students = User::where('role', 'siswa')
            ->where('class_id', $classId)
            ->with('schoolClass')
            ->orderBy('name')
            ->get();

        $records = Attendance::whereHas('student', fn($q) => $q->where('class_id', $classId))
            ->whereYear('date', $this->year)
            ->whereMonth('date', $this->month)
            ->get()
            ->groupBy('user_id')
            ->map(fn($g) => $g->keyBy(fn($r) => (int) $r->date->format('j')));

        $grid = [];
        foreach ($students as $student) {
            $dayMap = $records->get($student->id, collect());
            for ($d = 1; $d <= $daysInMonth; $d++) {
                $att = $dayMap->get($d);
                $grid[$student->id][$d] = [
                    'status'         => $att?->status,
                    'via_lupa_absen' => (bool) ($att?->via_lupa_absen ?? false),
                ];
            }
        }

        return [
            'students'     => $students,
            'grid'         => $grid,
            'daysInMonth'  => $daysInMonth,
            'className'    => $className,
            'homeroomName' => $homeroom?->name ?? '—',
            'holidays'     => $holidays,
            'specialDays'  => $specialDays,
        ];
    }

    public function getSemesterReportData(): array
    {
        if ($this->activeTab !== 'semester') {
            return [];
        }

        return \App\Services\SemesterAttendanceReportService::getSemesterReport(
            $this->classId,
            $this->semester,
            $this->year
        );
    }

    public function getYears(): array
    {
        $y = now()->year;
        return range($y - 2, $y + 1);
    }
}
