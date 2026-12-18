<?php

namespace App\Filament\Pages;

use App\Filament\Support\AdminAccess;
use App\Models\HomeroomLeger;
use App\Services\EraporLegerSyncService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Auth;

class EraporLegerPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-chart-bar-square';
    protected static string|\UnitEnum|null   $navigationGroup = 'Kurikulum & Akademik';
    protected static ?string                 $navigationLabel = 'Leger & Ranking e-Rapor';
    protected static ?string                 $title           = 'Leger Nilai e-Rapor & Perangkingan Siswa';
    protected static ?string                 $slug            = 'erapor-leger';
    protected static ?int                    $navigationSort  = 2;

    protected string $view = 'filament.pages.erapor-leger';

    public string $selectedSemesterId = '';
    public string $selectedGrade = '';
    public ?int $selectedLegerId = null;
    public string $search = '';
    public bool $showSubjectColumns = false;
    public string $rankMode = 'all';
    public string $printDate = '';

    public static function canAccess(): bool
    {
        return AdminAccess::can('Kurikulum & Akademik')
            || in_array(auth()->user()?->role, ['admin', 'admin_kurikulum', 'admin_kesiswaan'], true);
    }

    public function getMaxContentWidth(): Width | string | null
    {
        return Width::Full;
    }

    public function mount(): void
    {
        if ($this->printDate === '') {
            $this->printDate = now()->format('Y-m-d');
        }

        $latestSemester = HomeroomLeger::where('source_type', 'erapor')
            ->whereNotNull('semester_id')
            ->orderByDesc('semester_id')
            ->value('semester_id');

        if ($latestSemester) {
            $this->selectedSemesterId = (string) $latestSemester;
        }

        $this->ensureValidLegerSelection();
    }

    public function updatedSelectedSemesterId(): void
    {
        $this->selectedLegerId = null;
        $this->ensureValidLegerSelection();
    }

    public function updatedSelectedGrade(): void
    {
        $this->selectedLegerId = null;
        $this->ensureValidLegerSelection();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync_erapor')
                ->label('Tarik Data dari e-Rapor')
                ->icon('heroicon-o-arrow-down-circle')
                ->color('primary')
                ->modalHeading('Tarik Data Leger Nilai dari e-Rapor')
                ->modalDescription('Sistem akan menarik seluruh data kelas, siswa (Nama & L/P), nilai akhir rapor, ketidakhadiran (S/I/A), dan ekstrakurikuler langsung dari database e-Rapor lalu merangking otomatis berdasarkan jumlah nilai tertinggi.')
                ->form([
                    Select::make('semester_id')
                        ->label('Pilih Semester e-Rapor')
                        ->options(function (): array {
                            try {
                                $semesters = app(EraporLegerSyncService::class)->fetchSemesters();
                                $opts = [];
                                foreach ($semesters as $s) {
                                    $id = (string) ($s['semester_id'] ?? '');
                                    $label = (string) ($s['nama_semester'] ?? $id);
                                    $cls = (int) ($s['total_kelas'] ?? 0);
                                    $st = (int) ($s['total_siswa_bernilai'] ?? 0);
                                    $opts[$id] = "{$label} ({$cls} kelas • {$st} siswa bernilai)";
                                }
                                return $opts;
                            } catch (\Throwable $e) {
                                return ['20261' => '2026/2027 Ganjil (20261)', '20252' => '2025/2026 Genap (20252)'];
                            }
                        })
                        ->default('20261')
                        ->required(),
                ])
                ->action(function (array $data): void {
                    try {
                        $user = Auth::user();
                        $result = app(EraporLegerSyncService::class)->syncSemester(
                            (string) $data['semester_id'],
                            $user
                        );

                        $this->selectedSemesterId = $result['semester_id'];
                        $this->selectedGrade = '';
                        $this->selectedLegerId = null;
                        $this->ensureValidLegerSelection();

                        Notification::make()
                            ->title('Tarik Leger e-Rapor Berhasil')
                            ->body("{$result['semester_name']}: {$result['classes_synced']} kelas, {$result['students_synced']} siswa dirangking otomatis ({$result['tied_groups_total']} kelompok nilai sama).")
                            ->success()
                            ->send();
                    } catch (\Throwable $e) {
                        Notification::make()
                            ->title('Gagal Menarik Data e-Rapor')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }

    public function getSemesterOptionsProperty(): array
    {
        return HomeroomLeger::where('source_type', 'erapor')
            ->whereNotNull('semester_id')
            ->select('semester_id', 'academic_year', 'semester')
            ->distinct()
            ->orderByDesc('semester_id')
            ->get()
            ->mapWithKeys(function (HomeroomLeger $item): array {
                $label = trim(($item->academic_year ?? '') . ' ' . ($item->semester ?? ''));
                return [(string) $item->semester_id => $label !== '' ? "{$label} ({$item->semester_id})" : (string) $item->semester_id];
            })
            ->all();
    }

    public function getLegersProperty()
    {
        $query = HomeroomLeger::with(['schoolClass', 'teacher'])
            ->where('source_type', 'erapor');

        if ($this->selectedSemesterId !== '') {
            $query->where('semester_id', $this->selectedSemesterId);
        }

        $items = $query->orderBy('class_name')->get();

        if ($this->selectedGrade !== '') {
            $items = $items->filter(function (HomeroomLeger $item): bool {
                $grade = (string) ($item->schoolClass?->grade ?? '');
                if ($grade !== '') {
                    return $grade === $this->selectedGrade;
                }
                $upper = strtoupper(trim($item->class_name));
                return match ($this->selectedGrade) {
                    '10' => preg_match('/^X(?:\b|[\s-])/', $upper) === 1 && ! str_starts_with($upper, 'XI'),
                    '11' => preg_match('/^XI(?:\b|[\s-])/', $upper) === 1 && ! str_starts_with($upper, 'XII'),
                    '12' => preg_match('/^XII(?:\b|[\s-])/', $upper) === 1,
                    default => true,
                };
            })->values();
        }

        return $items;
    }

    public function getActiveLegerProperty(): ?HomeroomLeger
    {
        $legers = $this->legers;
        if ($legers->isEmpty()) {
            return null;
        }

        if ($this->selectedLegerId) {
            $found = $legers->firstWhere('id', $this->selectedLegerId);
            if ($found) {
                return $found;
            }
        }

        return $legers->first();
    }

    private function ensureValidLegerSelection(): void
    {
        $legers = $this->legers;
        if ($legers->isEmpty()) {
            $this->selectedLegerId = null;
            return;
        }

        if (! $this->selectedLegerId || ! $legers->contains('id', $this->selectedLegerId)) {
            $this->selectedLegerId = $legers->first()->id;
        }
    }
}
