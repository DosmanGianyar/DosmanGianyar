<?php

namespace App\Filament\Resources\ExtracurricularResource\Pages;

use App\Filament\Resources\ExtracurricularResource;
use Filament\Resources\Pages\CreateRecord;

use Illuminate\Support\Facades\Auth;

class CreateExtracurricular extends CreateRecord
{
    protected static string $resource = ExtracurricularResource::class;

    protected function afterCreate(): void
    {
        $firstTeacherId = $this->record->teachers()->first()?->id;
        if ($firstTeacherId) {
            $this->record->update(['pembina_id' => $firstTeacherId]);
        }

        $state = $this->form->getRawState();
        $ketuaUserId = filled($state['ketua_user_id'] ?? null) ? (int) $state['ketua_user_id'] : null;
        $contentManagerIds = is_array($state['content_manager_ids'] ?? null) ? $state['content_manager_ids'] : [];

        $this->record->syncLeadershipAndContentManagers($ketuaUserId, $contentManagerIds, Auth::id());
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
