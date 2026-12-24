<?php

namespace App\Filament\Resources\AchievementEventResource\Pages;

use App\Filament\Resources\AchievementEventResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAchievementEvents extends ListRecords
{
    protected static string $resource = AchievementEventResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah Ajang / Lomba'),
        ];
    }
}
