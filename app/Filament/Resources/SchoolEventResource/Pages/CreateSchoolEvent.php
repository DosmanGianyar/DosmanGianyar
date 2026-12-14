<?php

namespace App\Filament\Resources\SchoolEventResource\Pages;

use App\Filament\Resources\SchoolEventResource;
use App\Services\NotificationService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateSchoolEvent extends CreateRecord
{
    protected static string $resource = SchoolEventResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = Auth::id();
        return $data;
    }

    protected function afterCreate(): void
    {
        $event = $this->record;
        if (! $event || ! $event->is_published) {
            return;
        }

        $dateText = $event->event_date?->format('d M Y') ?? '';
        if ($event->end_date && $event->end_date->toDateString() !== $event->event_date?->toDateString()) {
            $dateText .= ' – ' . $event->end_date->format('d M Y');
        }
        $locText = $event->location ? ' · ' . $event->location : '';
        $title   = "Agenda Sekolah: {$event->title}";
        $body    = trim("{$dateText}{$locText}");

        app()->terminating(function () use ($title, $body): void {
            try {
                NotificationService::broadcastToRole(
                    ['siswa', 'guru', 'pegawai', 'orangtua', 'pengelola'],
                    $title,
                    $body,
                    'event',
                    '/kalender-kegiatan'
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal broadcast notifikasi agenda Filament', [
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }
}
