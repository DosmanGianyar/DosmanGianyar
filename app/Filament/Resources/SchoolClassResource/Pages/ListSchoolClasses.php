<?php

namespace App\Filament\Resources\SchoolClassResource\Pages;

use App\Filament\Resources\SchoolClassResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListSchoolClasses extends ListRecords
{
    protected static string $resource = SchoolClassResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('print_pdf')
                ->label('Cetak Data Kelas (PDF)')
                ->icon('heroicon-o-printer')
                ->color('success')
                ->url(function (): string {
                    $grade = $this->tableFilters['grade']['value'] ?? null;
                    return route('admin.classes.pdf', array_filter([
                        'grade' => is_string($grade) && $grade !== '' ? $grade : null,
                    ]));
                })
                ->openUrlInNewTab(),
            Actions\CreateAction::make()->label('Tambah Kelas'),
        ];
    }
}
