<?php

namespace App\Filament\Resources\ExtracurricularResource\Pages;

use App\Filament\Resources\ExtracurricularResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

use Illuminate\Support\Facades\Auth;

class EditExtracurricular extends EditRecord
{
    protected static string $resource = ExtracurricularResource::class;

    protected function afterSave(): void
    {
        $firstTeacherId = $this->record->teachers()->first()?->id;
        if ($this->record->pembina_id !== $firstTeacherId) {
            $this->record->update(['pembina_id' => $firstTeacherId]);
        }

        $state = $this->form->getRawState();
        $ketuaUserId = filled($state['ketua_user_id'] ?? null) ? (int) $state['ketua_user_id'] : null;
        $contentManagerIds = is_array($state['content_manager_ids'] ?? null) ? $state['content_manager_ids'] : [];

        $this->record->syncLeadershipAndContentManagers($ketuaUserId, $contentManagerIds, Auth::id());
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
