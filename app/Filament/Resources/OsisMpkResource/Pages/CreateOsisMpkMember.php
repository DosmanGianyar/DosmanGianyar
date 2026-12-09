<?php

namespace App\Filament\Resources\OsisMpkResource\Pages;

use App\Filament\Resources\OsisMpkResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateOsisMpkMember extends CreateRecord
{
    protected static string $resource = OsisMpkResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $now = now();
        $actorId = Auth::id();

        if (($data['role'] ?? 'member') === 'ketua') {
            $data['can_manage_content'] = true;
        }

        if (($data['status'] ?? 'active') === 'active') {
            $data['approved_by'] = $actorId;
            $data['approved_at'] = $now;
        }

        if (! empty($data['can_manage_content'])) {
            $data['content_managed_by'] = $actorId;
            $data['content_managed_at'] = $now;
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        OsisMpkResource::syncStudentPivot($this->record);
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
