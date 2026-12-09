<?php

namespace App\Filament\Resources\OsisMpkResource\Pages;

use App\Filament\Resources\OsisMpkResource;
use App\Services\WebDosmanSyncNotifier;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

class EditOsisMpkMember extends EditRecord
{
    protected static string $resource = OsisMpkResource::class;

    protected ?int $originalExtracurricularId = null;

    protected ?int $originalUserId = null;

    protected function beforeSave(): void
    {
        $this->originalExtracurricularId = (int) $this->record->extracurricular_id;
        $this->originalUserId = (int) $this->record->user_id;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $now = now();
        $actorId = Auth::id();

        if (($data['role'] ?? 'member') === 'ketua') {
            $data['can_manage_content'] = true;
        }

        if (($data['status'] ?? 'active') === 'active' && empty($this->record->approved_at)) {
            $data['approved_by'] = $actorId;
            $data['approved_at'] = $now;
        }

        $data['content_managed_by'] = $actorId;
        $data['content_managed_at'] = $now;

        return $data;
    }

    protected function afterSave(): void
    {
        if (
            $this->originalExtracurricularId
            && $this->originalUserId
            && ($this->originalExtracurricularId !== (int) $this->record->extracurricular_id
                || $this->originalUserId !== (int) $this->record->user_id)
        ) {
            \Illuminate\Support\Facades\DB::table('extracurricular_students')
                ->where('extracurricular_id', $this->originalExtracurricularId)
                ->where('student_id', $this->originalUserId)
                ->delete();
        }

        OsisMpkResource::syncStudentPivot($this->record);
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->after(function (): void {
                    OsisMpkResource::removeStudentPivot($this->record);
                    WebDosmanSyncNotifier::trigger();
                }),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
