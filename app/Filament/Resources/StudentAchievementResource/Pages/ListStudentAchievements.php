<?php

namespace App\Filament\Resources\StudentAchievementResource\Pages;

use App\Filament\Pages\OneStudentOneCompetitionPage;
use App\Filament\Resources\AchievementEventResource;
use App\Filament\Resources\StudentAchievementResource;
use App\Models\StudentAchievement;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;

class ListStudentAchievements extends ListRecords
{
    protected static string $resource = StudentAchievementResource::class;

    public function getMaxContentWidth(): Width | string | null
    {
        return Width::Full;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('one_student_one_competition')
                ->label('1 Siswa 1 Kompetisi')
                ->icon('heroicon-o-flag')
                ->color('success')
                ->url(fn (): string => OneStudentOneCompetitionPage::getUrl()),

            Action::make('manage_events')
                ->label('Bank Lomba')
                ->icon('heroicon-o-building-library')
                ->color('info')
                ->outlined()
                ->url(fn (): string => AchievementEventResource::getUrl('index')),

            Action::make('auto_sync_pembina')
                ->label('Sinkron Pembina')
                ->icon('heroicon-o-sparkles')
                ->color('gray')
                ->outlined()
                ->requiresConfirmation()
                ->modalHeading('Sinkronkan Otomatis Pembina Ekstra & Lomba')
                ->modalDescription('Sistem akan mencocokkan prestasi siswa yang belum memiliki Ekstrakurikuler atau Guru Pembina ke ekstrakurikuler yang paling mendekati beserta guru pembinanya.')
                ->action(function (): void {
                    $count = \App\Services\AchievementPembinaMatcher::syncAllAchievements();
                    \Filament\Notifications\Notification::make()
                        ->title("Sinkronisasi selesai ({$count} data prestasi dikaitkan dengan Pembina Ekstra)")
                        ->success()
                        ->send();
                }),

            Action::make('export_pdf')
                ->label('Cetak Rekap (PDF)')
                ->icon('heroicon-o-printer')
                ->color('danger')
                ->outlined()
                ->url(fn (): string => route('admin.achievement-report.pdf'))
                ->openUrlInNewTab(),

            Action::make('download_guide')
                ->label('Panduan Kurasi')
                ->icon('heroicon-o-document-arrow-down')
                ->color('warning')
                ->outlined()
                ->url(asset('kurasi/Persyaratan Pengisian Kurasi.pdf'))
                ->openUrlInNewTab(),
        ];
    }

    protected function countDistinctAchievements(Builder $query): int
    {
        return (clone $query)
            ->orderBy('id')
            ->get(['id', 'student_id', 'team_code', 'title', 'achievement_date', 'rank', 'level', 'participation_type'])
            ->groupBy(fn (StudentAchievement $item) => $item->competitionGroupKey())
            ->count();
    }

    public function getDefaultActiveTab(): string|int|null
    {
        $hasPending = StudentAchievement::where('status', 'pending')
            ->where('curation_status', '!=', 'revision')
            ->where('certificate_pending', false)
            ->exists();

        return $hasPending ? 'pending' : 'all';
    }

    public function getTabs(): array
    {
        $pendingQuery = StudentAchievement::where('status', 'pending')
            ->where('curation_status', '!=', 'revision')
            ->where('certificate_pending', false);

        $curationQuery = StudentAchievement::where('status', '!=', 'rejected')
            ->where(fn (Builder $q) => $q->where('report_type', 'juara')->orWhereNull('report_type'))
            ->whereIn('level', ['kabupaten', 'provinsi', 'nasional', 'internasional']);

        $waitingDocsQuery = StudentAchievement::where('status', '!=', 'rejected')
            ->where(fn (Builder $q) => $q->where('certificate_pending', true)->orWhere('curation_status', 'revision'));

        $participationQuery = StudentAchievement::where('report_type', 'partisipasi');
        $approvedQuery      = StudentAchievement::where('status', 'approved');
        $rejectedQuery      = StudentAchievement::where('status', 'rejected');
        $totalQuery         = StudentAchievement::query();

        $pendingCount       = $this->countDistinctAchievements($pendingQuery);
        $curationCount      = $this->countDistinctAchievements($curationQuery);
        $waitingDocsCount   = $this->countDistinctAchievements($waitingDocsQuery);
        $participationCount = $this->countDistinctAchievements($participationQuery);
        $approvedCount      = $this->countDistinctAchievements($approvedQuery);
        $rejectedCount      = $this->countDistinctAchievements($rejectedQuery);
        $totalCount         = $this->countDistinctAchievements($totalQuery);

        return [
            'pending' => Tab::make('Baru Masuk')
                ->icon('heroicon-o-inbox-arrow-down')
                ->badge($pendingCount > 0 ? (string) $pendingCount : null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query
                    ->where('status', 'pending')
                    ->where('curation_status', '!=', 'revision')
                    ->where('certificate_pending', false)),

            'curation' => Tab::make('Kandidat Kurasi')
                ->icon('heroicon-o-shield-check')
                ->badge($curationCount > 0 ? (string) $curationCount : null)
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query
                    ->where('status', '!=', 'rejected')
                    ->where(fn (Builder $q) => $q->where('report_type', 'juara')->orWhereNull('report_type'))
                    ->whereIn('level', ['kabupaten', 'provinsi', 'nasional', 'internasional'])),

            'waiting_docs' => Tab::make('Menunggu Berkas')
                ->icon('heroicon-o-clock')
                ->badge($waitingDocsCount > 0 ? (string) $waitingDocsCount : null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query
                    ->where('status', '!=', 'rejected')
                    ->where(fn (Builder $q) => $q->where('certificate_pending', true)->orWhere('curation_status', 'revision'))),

            'participation' => Tab::make('Partisipasi (1S1K)')
                ->icon('heroicon-o-flag')
                ->badge($participationCount > 0 ? (string) $participationCount : null)
                ->badgeColor('primary')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('report_type', 'partisipasi')),

            'approved' => Tab::make('Disetujui')
                ->icon('heroicon-o-check-circle')
                ->badge($approvedCount > 0 ? (string) $approvedCount : null)
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'approved')),

            'rejected' => Tab::make('Ditolak')
                ->icon('heroicon-o-x-circle')
                ->badge($rejectedCount > 0 ? (string) $rejectedCount : null)
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'rejected')),

            'all' => Tab::make('Semua')
                ->icon('heroicon-o-square-3-stack-3d')
                ->badge($totalCount > 0 ? (string) $totalCount : null)
                ->badgeColor('gray'),
        ];
    }
}
