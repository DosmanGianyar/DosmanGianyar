<?php

namespace App\Filament\Resources\ExtracurricularResource\Pages;

use App\Filament\Resources\ExtracurricularResource;
use App\Services\WebDosmanSyncNotifier;
use Filament\Resources\Pages\CreateRecord;

class CreateExtracurricular extends CreateRecord
{
    protected static string $resource = ExtracurricularResource::class;

    protected function afterCreate(): void
    {
        $firstTeacherId = $this->record->teachers()->first()?->id;
        if ($firstTeacherId) {
            $this->record->update(['pembina_id' => $firstTeacherId]);
        }
        WebDosmanSyncNotifier::trigger();
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
