<?php

namespace App\Filament\Widgets;

use App\Models\StudentAchievement;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AchievementStatsOverview extends BaseWidget
{
    use InteractsWithPageFilters;

    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $grade = $this->filters['grade'] ?? 'all';
        $from  = $this->tableFilters['date_range']['from'] ?? ($this->filters['from'] ?? null);
        $until = $this->tableFilters['date_range']['until'] ?? ($this->filters['until'] ?? null);
        $month = $this->tableFilters['month']['value'] ?? ($this->filters['month'] ?? null);
        $year  = $this->tableFilters['year']['value'] ?? ($this->filters['year'] ?? null);

        $approvedQuery = StudentAchievement::query()
            ->where(function ($q) {
                $q->where('status', 'approved')
                  ->orWhereIn('curation_status', ['curated', 'not_curatable']);
            })
            ->when($from, fn ($q) => $q->whereDate('achievement_date', '>=', $from))
            ->when($until, fn ($q) => $q->whereDate('achievement_date', '<=', $until))
            ->when($month, fn ($q) => $q->whereMonth('achievement_date', $month))
            ->when($year, fn ($q) => $q->whereYear('achievement_date', $year));

        if ($grade !== 'all') {
            $approvedQuery->whereHas('student.schoolClass', fn ($q) => $q->where('grade', (string) $grade));
        }

        $allMatching = (clone $approvedQuery)->orderBy('id')->get();
        $groupedCompetitions = $allMatching->groupBy(fn (StudentAchievement $a) => $a->competitionGroupKey());

        $totalSchoolAchievements = $groupedCompetitions->count();
        $nasionalInternasional   = $groupedCompetitions->filter(fn ($group) => in_array($group->first()?->level, ['nasional', 'internasional'], true))->count();
        $totalWinningStudents    = $groupedCompetitions->sum(
            fn ($group) => $group->pluck('student_id')->filter()->unique()->count()
        );
        $uniqueStudents          = $allMatching->pluck('student_id')->filter()->unique()->count();
        $totalActiveStudents     = \App\Models\User::whereIn('role', ['siswa', 'pengelola'])->count();
        $participatingStudents   = StudentAchievement::query()
            ->where('status', '!=', 'rejected')
            ->distinct()
            ->pluck('student_id')
            ->filter()
            ->count();
        $participationPct        = $totalActiveStudents > 0
            ? round(($participatingStudents / $totalActiveStudents) * 100, 1)
            : 0;

        $gradeLabel = $grade === 'all' ? '' : " (Kelas {$grade})";

        return [
            Stat::make('Total Prestasi Sekolah' . $gradeLabel, number_format($totalSchoolAchievements) . ' Capaian')
                ->description('Raihan Kejuaraan Sekolah (Lomba Beregu dihitung 1)')
                ->descriptionIcon('heroicon-m-academic-cap')
                ->color('success'),

            Stat::make('Siswa Berprestasi' . $gradeLabel, number_format($totalWinningStudents) . ' Siswa')
                ->description("Dihitung per prestasi ({$uniqueStudents} siswa unik)")
                ->descriptionIcon('heroicon-m-user-group')
                ->color('primary'),

            Stat::make('Tingkat Nasional & Internasional' . $gradeLabel, number_format($nasionalInternasional))
                ->description('Capaian kejuaraan skala tinggi')
                ->descriptionIcon('heroicon-m-trophy')
                ->color('warning'),

            Stat::make('1 Siswa 1 Kompetisi', "{$participatingStudents}/{$totalActiveStudents} ({$participationPct}%)")
                ->description('Siswa dengan laporan juara maupun partisipasi')
                ->descriptionIcon('heroicon-m-flag')
                ->color('info'),
        ];
    }
}

