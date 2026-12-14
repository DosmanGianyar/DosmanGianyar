<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ExtracurricularActivityResource\Pages;
use App\Filament\Support\AdminAccess;
use App\Models\Extracurricular;
use App\Models\ExtracurricularActivity;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ExtracurricularActivityResource extends Resource
{
    protected static ?string $model = ExtracurricularActivity::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-calendar-days';
    protected static string|\UnitEnum|null   $navigationGroup = 'Ekstrakurikuler';
    protected static ?string                 $navigationLabel = 'Perijinan & Jadwal Kegiatan';
    protected static ?string                 $modelLabel       = 'Izin Kegiatan Ekstra';
    protected static ?string                 $pluralModelLabel = 'Perijinan & Jadwal Kegiatan Ekstra';
    protected static ?int                    $navigationSort   = 3;

    public static function canAccess(): bool
    {
        return AdminAccess::can('Ekstrakurikuler');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getModel()::where('status', 'pending')->count();
        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Detail Kegiatan & Jadwal')->schema([
                Select::make('extracurricular_id')
                    ->label('Ekstrakurikuler / Organisasi')
                    ->options(Extracurricular::orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->required(),

                Select::make('activity_type')
                    ->label('Jenis Kegiatan')
                    ->options(ExtracurricularActivity::ACTIVITY_TYPES)
                    ->default('kegiatan')
                    ->required(),

                TextInput::make('title')
                    ->label('Nama Kegiatan')
                    ->placeholder('Contoh: Kemah Bhakti Pramuka 2026')
                    ->required()
                    ->maxLength(180)
                    ->columnSpanFull(),

                DatePicker::make('start_date')
                    ->label('Tanggal Mulai')
                    ->required(),

                DatePicker::make('end_date')
                    ->label('Tanggal Selesai')
                    ->required()
                    ->rule('after_or_equal:start_date'),

                TextInput::make('start_time')
                    ->label('Jam Mulai')
                    ->placeholder('07:30')
                    ->maxLength(10),

                TextInput::make('end_time')
                    ->label('Jam Selesai')
                    ->placeholder('16:00')
                    ->maxLength(10),

                TextInput::make('location')
                    ->label('Lokasi Kegiatan')
                    ->required()
                    ->maxLength(255),

                TextInput::make('estimated_participants')
                    ->label('Perkiraan Jumlah Peserta')
                    ->numeric()
                    ->minValue(1),

                Textarea::make('description')
                    ->label('Catatan & Rangkaian Jadwal Kegiatan')
                    ->rows(4)
                    ->required()
                    ->columnSpanFull(),

                FileUpload::make('proposal_file')
                    ->label('Lampiran Surat Izin / Proposal (PDF atau Foto)')
                    ->disk('public')
                    ->directory('extracurricular-activities')
                    ->openable()
                    ->downloadable()
                    ->columnSpanFull(),
            ])->columns(2),

            Section::make('Status Perijinan')->schema([
                Select::make('status')
                    ->label('Status')
                    ->options([
                        'pending'  => 'Menunggu Izin',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                    ])
                    ->default('pending')
                    ->required(),

                Textarea::make('review_note')
                    ->label('Catatan Pembina / Waka Kesiswaan')
                    ->rows(3),
            ])->columns(1),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('extracurricular.name')
                    ->label('Ekstrakurikuler')
                    ->badge()
                    ->color('info')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('title')
                    ->label('Nama Kegiatan')
                    ->searchable()
                    ->description(fn (ExtracurricularActivity $r): string => $r->typeLabel() . ' · ' . $r->location),

                TextColumn::make('start_date')
                    ->label('Jadwal')
                    ->formatStateUsing(function (ExtracurricularActivity $r): string {
                        $start = $r->start_date?->format('d M Y') ?? '-';
                        $end   = $r->end_date?->format('d M Y') ?? $start;
                        $date  = $start === $end ? $start : "{$start} – {$end}";
                        $time  = trim(($r->start_time ?? '') . ($r->end_time ? '–' . $r->end_time : ''));
                        return $time !== '' ? "{$date} ({$time})" : $date;
                    })
                    ->sortable(),

                TextColumn::make('submitter.name')
                    ->label('Pengaju (Ketua)')
                    ->searchable(),

                TextColumn::make('estimated_participants')
                    ->label('Peserta')
                    ->suffix(' org')
                    ->placeholder('—'),

                TextColumn::make('status')
                    ->label('Status Izin')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default    => 'warning',
                    })
                    ->formatStateUsing(fn (ExtracurricularActivity $r): string => $r->statusLabel()),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'pending'  => 'Menunggu Izin',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                    ]),
                SelectFilter::make('activity_type')
                    ->label('Jenis Kegiatan')
                    ->options(ExtracurricularActivity::ACTIVITY_TYPES),
            ])
            ->actions([
                Action::make('approve')
                    ->label('Setujui')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (ExtracurricularActivity $r): bool => $r->status !== 'approved')
                    ->form([
                        Textarea::make('review_note')
                            ->label('Catatan Persetujuan (Opsional)')
                            ->rows(2),
                    ])
                    ->action(function (ExtracurricularActivity $record, array $data): void {
                        $record->update([
                            'status'      => 'approved',
                            'reviewed_by' => auth()->id(),
                            'reviewed_at' => now(),
                            'review_note' => filled($data['review_note'] ?? null) ? trim($data['review_note']) : $record->review_note,
                        ]);
                        Notification::make()->title('Izin kegiatan disetujui.')->success()->send();
                    }),

                Action::make('reject')
                    ->label('Tolak')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (ExtracurricularActivity $r): bool => $r->status !== 'rejected')
                    ->form([
                        Textarea::make('review_note')
                            ->label('Alasan Penolakan / Catatan Revisi')
                            ->required()
                            ->rows(3),
                    ])
                    ->action(function (ExtracurricularActivity $record, array $data): void {
                        $record->update([
                            'status'      => 'rejected',
                            'reviewed_by' => auth()->id(),
                            'reviewed_at' => now(),
                            'review_note' => trim((string) $data['review_note']),
                        ]);
                        Notification::make()->title('Pengajuan kegiatan ditolak dengan catatan.')->warning()->send();
                    }),

                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListExtracurricularActivities::route('/'),
            'edit'  => Pages\EditExtracurricularActivity::route('/{record}/edit'),
        ];
    }
}
