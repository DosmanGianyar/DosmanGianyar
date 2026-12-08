<?php

namespace App\Filament\Resources\HolidayResource\Pages;

use App\Filament\Resources\HolidayResource;
use App\Models\Holiday;
use App\Services\NotificationService;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateHoliday extends CreateRecord
{
    protected static string $resource = HolidayResource::class;

    protected function afterCreate(): void
    {
        if (! $this->record) {
            return;
        }

        /** @var Holiday $firstRecord */
        $firstRecord = $this->record;
        $start = Carbon::parse($firstRecord->date)->startOfDay();
        $endRaw = $this->data['end_date'] ?? null;
        $end = filled($endRaw) ? Carbon::parse($endRaw)->startOfDay() : null;

        $classIds = $firstRecord->applies_to === 'kelas_tertentu'
            ? $firstRecord->schoolClasses()->pluck('classes.id')->all()
            : [];

        // Pastikan alpa pada hari pertama juga terhapus setelah relasi kelas tersimpan
        Holiday::purgeAlpaForHoliday($firstRecord);

        $createdCount = 1;

        if ($end && $end->gt($start)) {
            if ($start->diffInDays($end) > 366) {
                $end = $start->copy()->addDays(366);
            }

            for ($cursor = $start->copy()->addDay(); $cursor->lte($end); $cursor->addDay()) {
                $exists = Holiday::whereDate('date', $cursor->toDateString())
                    ->where('type', $firstRecord->type)
                    ->where('applies_to', $firstRecord->applies_to)
                    ->where('description', $firstRecord->description)
                    ->exists();

                if ($exists) {
                    continue;
                }

                $extra = Holiday::create([
                    'date'        => $cursor->toDateString(),
                    'description' => $firstRecord->description,
                    'type'        => $firstRecord->type,
                    'applies_to'  => $firstRecord->applies_to,
                ]);

                if (! empty($classIds)) {
                    $extra->schoolClasses()->sync($classIds);
                    Holiday::purgeAlpaForHoliday($extra);
                }

                $createdCount++;
            }

            NotificationService::broadcastHoliday($firstRecord, $end);

            Notification::make()
                ->title("Berhasil menambahkan {$createdCount} hari ({$start->locale('id')->translatedFormat('d M Y')} s.d. {$end->locale('id')->translatedFormat('d M Y')})")
                ->success()
                ->send();

            return;
        }

        NotificationService::broadcastHoliday($firstRecord);
    }
}
