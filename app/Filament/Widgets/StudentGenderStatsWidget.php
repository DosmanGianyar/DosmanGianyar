<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

class StudentGenderStatsWidget extends Widget
{
    use InteractsWithPageFilters;

    protected string $view = 'filament.widgets.student-gender-stats-widget';

    protected static bool $isLazy = false;

    protected static ?int $sort = 1;

    protected int | string | array $columnSpan = 'full';

    public static function canView(): bool
    {
        return in_array(
            auth()->user()?->role,
            ['admin', 'admin_kesiswaan', 'admin_kurikulum', 'admin_sarpras', 'admin_humas', 'admin_prestasi'],
            true
        );
    }

    protected function getViewData(): array
    {
        $grade = (string) ($this->pageFilters['grade'] ?? 'all');

        $scopeLabel = match ($grade) {
            'all'   => 'Seluruh Siswa',
            '10'    => 'Kelas 10 (X)',
            '11'    => 'Kelas 11 (XI)',
            '12'    => 'Kelas 12 (XII)',
            default => "Kelas {$grade}",
        };

        $baseQuery = User::query()->whereIn('role', ['siswa', 'pengelola']);

        if ($grade !== 'all') {
            $gradeValues = match ($grade) {
                '10'    => ['10', 'X'],
                '11'    => ['11', 'XI'],
                '12'    => ['12', 'XII'],
                default => [$grade],
            };

            $baseQuery->whereHas('schoolClass', fn ($q) => $q->whereIn('grade', $gradeValues));
        }

        $maleCount = (clone $baseQuery)
            ->whereRaw("UPPER(TRIM(COALESCE(gender, ''))) IN ('L', 'LAKI-LAKI', 'LAKI LAKI')")
            ->count();

        $femaleCount = (clone $baseQuery)
            ->whereRaw("UPPER(TRIM(COALESCE(gender, ''))) IN ('P', 'PEREMPUAN')")
            ->count();

        $unknownStudents = (clone $baseQuery)
            ->with('schoolClass:id,name')
            ->whereRaw("UPPER(TRIM(COALESCE(gender, ''))) NOT IN ('L', 'LAKI-LAKI', 'LAKI LAKI', 'P', 'PEREMPUAN')")
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'nisn', 'class_id', 'gender']);

        $unknownCount  = $unknownStudents->count();
        $totalStudents = $maleCount + $femaleCount + $unknownCount;

        $malePct    = $totalStudents > 0 ? round(($maleCount / $totalStudents) * 100, 1) : 0.0;
        $femalePct  = $totalStudents > 0 ? round(($femaleCount / $totalStudents) * 100, 1) : 0.0;
        $unknownPct = $totalStudents > 0 ? round(($unknownCount / $totalStudents) * 100, 1) : 0.0;

        return [
            'grade'           => $grade,
            'scopeLabel'      => $scopeLabel,
            'totalStudents'   => $totalStudents,
            'maleCount'       => $maleCount,
            'femaleCount'     => $femaleCount,
            'unknownCount'    => $unknownCount,
            'malePct'         => $malePct,
            'femalePct'       => $femalePct,
            'unknownPct'      => $unknownPct,
            'unknownStudents' => $unknownStudents,
            'canEditUsers'    => UserResource::canAccess(),
        ];
    }
}
