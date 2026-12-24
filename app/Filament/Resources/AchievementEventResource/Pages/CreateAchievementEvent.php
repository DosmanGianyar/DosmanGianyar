<?php

namespace App\Filament\Resources\AchievementEventResource\Pages;

use App\Filament\Resources\AchievementEventResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAchievementEvent extends CreateRecord
{
    protected static string $resource = AchievementEventResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();
        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
