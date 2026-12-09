<?php

namespace App\Filament\Resources\OsisMpkResource\Pages;

use App\Filament\Resources\OsisMpkResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;

class ListOsisMpkMembers extends ListRecords
{
    protected static string $resource = OsisMpkResource::class;

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function getHeaderActions(): array
    {
        return [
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
