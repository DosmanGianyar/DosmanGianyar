<?php

namespace App\Filament\Resources\OsisMpkResource\Pages;

use App\Filament\Resources\OsisMpkResource;
use App\Models\Extracurricular;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ListOsisMpkMembers extends ListRecords
{
    protected static string $resource = OsisMpkResource::class;

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function getHeaderActions(): array
    {
        $pembinaCount = DB::table('extracurricular_teachers')
            ->join('extracurriculars', 'extracurriculars.id', '=', 'extracurricular_teachers.extracurricular_id')
            ->where(function ($q) {
                $q->where('extracurriculars.unit_type', 'organisasi')
                    ->orWhereRaw("LOWER(TRIM(extracurriculars.name)) IN ('osis', 'mpk')");
            })
            ->count();

        return [
            Action::make('lihat_pembina')
                ->label("Susunan Pembina OSIS ({$pembinaCount})")
                ->icon('heroicon-o-shield-check')
                ->color('warning')
                ->modalHeading('Susunan Pembina OSIS/Sekbid Masa Bakti 2026/2027')
                ->modalDescription('SK Kepala SMA Negeri 1 Gianyar No: B.10.000/5456-5458/SMAN 1 GIANYAR/DIKPORA')
                ->modalWidth('5xl')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Tutup')
                ->modalContent(function () {
                    $pembinas = DB::table('extracurricular_teachers as et')
                        ->join('extracurriculars as e', 'e.id', '=', 'et.extracurricular_id')
                        ->join('users as u', 'u.id', '=', 'et.teacher_id')
                        ->where(function ($q) {
                            $q->where('e.unit_type', 'organisasi')
                                ->orWhereRaw("LOWER(TRIM(e.name)) IN ('osis', 'mpk')");
                        })
                        ->orderBy('et.id')
                        ->get([
                            'e.name as org_name',
                            'u.name as teacher_name',
                            'u.nip',
                            'et.position',
                            'et.division',
                            'et.period',
                        ]);

                    return view('filament.modals.osis-pembina-list', [
                        'pembinas' => $pembinas,
                    ]);
                }),

            CreateAction::make()
                ->label('Tambah Pengurus OSIS / MPK')
                ->icon('heroicon-o-plus'),
        ];
    }

    public function getTabs(): array
    {
        $baseQuery = OsisMpkResource::getEloquentQuery()->where('status', 'active');

        $allCount = (clone $baseQuery)->count();
        $osisCount = (clone $baseQuery)
            ->whereHas('extracurricular', fn (Builder $q) => $q->whereRaw("LOWER(TRIM(name)) = 'osis'"))
            ->count();
        $mpkCount = (clone $baseQuery)
            ->whereHas('extracurricular', fn (Builder $q) => $q->whereRaw("LOWER(TRIM(name)) = 'mpk'"))
            ->count();

        return [
            'all' => Tab::make('Semua (OSIS & MPK)')
                ->icon('heroicon-o-users')
                ->badge($allCount > 0 ? (string) $allCount : null),

            'osis' => Tab::make('OSIS')
                ->icon('heroicon-o-academic-cap')
                ->badge($osisCount > 0 ? (string) $osisCount : null)
                ->badgeColor('primary')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereHas(
                    'extracurricular',
                    fn (Builder $q) => $q->whereRaw("LOWER(TRIM(name)) = 'osis'")
                )),

            'mpk' => Tab::make('MPK')
                ->icon('heroicon-o-scale')
                ->badge($mpkCount > 0 ? (string) $mpkCount : null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereHas(
                    'extracurricular',
                    fn (Builder $q) => $q->whereRaw("LOWER(TRIM(name)) = 'mpk'")
                )),
        ];
    }
}
