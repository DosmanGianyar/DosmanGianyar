<?php

namespace App\Filament\Resources\HolidayResource\Pages;

use App\Filament\Resources\HolidayResource;
use App\Models\Holiday;
use App\Services\NotificationService;
use Filament\Resources\Pages\CreateRecord;

class CreateHoliday extends CreateRecord
{
    protected static string $resource = HolidayResource::class;

    protected function afterCreate(): void
    {
        if (! $this->record) {
            return;
        }

        /** @var Holiday $holiday */
        $holiday = $this->record;
        Holiday::purgeAlpaForHoliday($holiday);
        NotificationService::broadcastHoliday($holiday, $holiday->end_date);
    }
}
