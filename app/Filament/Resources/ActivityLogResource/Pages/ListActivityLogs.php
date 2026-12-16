<?php

namespace App\Filament\Resources\ActivityLogResource\Pages;

use App\Filament\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;

class ListActivityLogs extends ListRecords
{
    protected static string $resource = ActivityLogResource::class;

    public function getMaxContentWidth(): Width | string | null
    {
        return Width::Full;
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua Aktivitas')
                ->icon('heroicon-o-square-3-stack-3d'),

            'verifications' => Tab::make('Verifikasi Ajuan')
                ->icon('heroicon-o-check-badge')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('action', ActivityLog::verificationActions())),

            'logins' => Tab::make('Login & Sesi')
                ->icon('heroicon-o-arrow-right-on-rectangle')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('action', ActivityLog::authActions())),

            'today' => Tab::make('Hari Ini')
                ->icon('heroicon-o-calendar-days')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereDate('created_at', today())),
        ];
    }
}
