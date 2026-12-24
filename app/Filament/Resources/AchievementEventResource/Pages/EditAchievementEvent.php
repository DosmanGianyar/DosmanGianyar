<?php

namespace App\Filament\Resources\AchievementEventResource\Pages;

use App\Filament\Resources\AchievementEventResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAchievementEvent extends EditRecord
{
    protected static string $resource = AchievementEventResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
