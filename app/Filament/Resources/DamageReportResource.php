<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DamageReportResource\Pages;
use App\Models\DamageReport;
use App\Services\NotificationService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use App\Filament\Support\AdminAccess;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class DamageReportResource extends Resource
{
    protected static ?string $model = DamageReport::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-exclamation-triangle';
    protected static string|\UnitEnum|null   $navigationGroup = 'Sarana & Prasarana';
    protected static ?string                 $navigationLabel = 'Laporan Kerusakan';
    protected static ?string                 $modelLabel       = 'Laporan Kerusakan';
    protected static ?string                 $pluralModelLabel = 'Laporan Kerusakan';
    protected static ?int                    $navigationSort   = 6;

    public static function canAccess(): bool { return AdminAccess::can('Sarpras'); }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getModel()::where('status', 'pending')->count();
        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')
                ->label('Judul Laporan / Barang Rusak')
                ->placeholder('Contoh: Kipas Angin Kelas XI B1 Rusak')
                ->maxLength(255)
                ->columnSpanFull(),

            Select::make('room_id')
                ->label('Ruangan / Lokasi')
                ->relationship('room', 'name')
                ->searchable()
                ->preload()
                ->nullable(),

            Select::make('asset_id')
                ->label('Aset Terkait (Opsional)')
                ->relationship('asset', 'name')
                ->searchable()
                ->preload()
                ->nullable(),

            Select::make('status')
                ->label('Status')
                ->options([
                    'pending'     => 'Menunggu',
                    'in_progress' => 'Ditangani',
                    'resolved'    => 'Selesai',
                ])
                ->required(),

            Textarea::make('description')
                ->label('Deskripsi Kerusakan')
                ->rows(3)
                ->columnSpanFull(),

            Textarea::make('resolution_note')
                ->label('Catatan Penanganan')
                ->rows(3)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('photo')
                    ->label('')
                    ->size(40),

                TextColumn::make('title')
                    ->label('Judul / Barang')
                    ->searchable()
                    ->sortable()
                    ->formatStateUsing(fn ($state, DamageReport $record) => $state ?: ($record->asset?->name ?? 'Fasilitas Sekolah'))
                    ->description(fn (DamageReport $record) => $record->room?->name ? 'Lokasi: ' . $record->room->name : ($record->asset?->room?->name ? 'Lokasi: ' . $record->asset->room->name : null)),

                TextColumn::make('asset.name')
                    ->label('Aset Terkait')
                    ->searchable()
                    ->placeholder('— (Fasilitas Umum / Kelas)')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('reporter.name')
                    ->label('Pelapor')
                    ->searchable(),

                TextColumn::make('description')
                    ->label('Deskripsi')
                    ->limit(60)
                    ->tooltip(fn ($record) => $record->description),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'pending'     => 'warning',
                        'in_progress' => 'info',
                        'resolved'    => 'success',
                        default       => 'gray',
                    })
                    ->formatStateUsing(fn (DamageReport $record) => $record->statusLabel()),

                TextColumn::make('created_at')
                    ->label('Dilaporkan')
                    ->dateTime('d M Y')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'pending'     => 'Menunggu',
                        'in_progress' => 'Ditangani',
                        'resolved'    => 'Selesai',
                    ]),
            ])
            ->recordActions([
                Action::make('handle')
                    ->label('Tangani')
                    ->tooltip('Tandai Sedang Ditangani')
                    ->icon('heroicon-o-wrench-screwdriver')
                    ->color('info')
                    ->iconButton()
                    ->visible(fn (DamageReport $record): bool => $record->status === 'pending')
                    ->requiresConfirmation()
                    ->modalHeading('Tandai Sedang Ditangani?')
                    ->modalDescription('Status laporan kerusakan akan diubah menjadi "Ditangani".')
                    ->action(function (DamageReport $record): void {
                        $record->update([
                            'status'     => 'in_progress',
                            'handled_by' => Auth::id(),
                        ]);

                        if ($record->reporter_id) {
                            $itemName = $record->title ?: ($record->asset?->name ?? 'Fasilitas Sekolah');
                            NotificationService::send(
                                $record->reporter_id,
                                'Laporan Kerusakan Sedang Ditangani',
                                "Laporan kerusakan \"{$itemName}\" sedang dalam proses penanganan oleh tim Sarpras.",
                                'info'
                            );
                        }

                        Notification::make()->title('Laporan ditandai sedang ditangani.')->info()->send();
                    }),

                Action::make('resolve')
                    ->label('Selesai')
                    ->tooltip('Konfirmasi Sudah Ditangani / Selesai')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->iconButton()
                    ->visible(fn (DamageReport $record): bool => $record->status !== 'resolved')
                    ->modalHeading('Konfirmasi Penanganan Selesai')
                    ->modalDescription('Laporan kerusakan akan ditandai selesai dan pelapor akan menerima notifikasi.')
                    ->fillForm(fn (DamageReport $record): array => [
                        'resolution_note' => $record->resolution_note,
                    ])
                    ->form([
                        Textarea::make('resolution_note')
                            ->label('Catatan Penanganan (Opsional)')
                            ->placeholder('Contoh: WiFi sudah di-restart & normal kembali / Proyektor sudah diperbaiki.')
                            ->rows(3),
                    ])
                    ->action(function (DamageReport $record, array $data): void {
                        $record->update([
                            'status'          => 'resolved',
                            'handled_by'      => $record->handled_by ?: Auth::id(),
                            'resolution_note' => $data['resolution_note'] ?? $record->resolution_note,
                        ]);

                        if ($record->reporter_id) {
                            $itemName = $record->title ?: ($record->asset?->name ?? 'Fasilitas Sekolah');
                            $noteText = filled($data['resolution_note'] ?? null) ? " Catatan: {$data['resolution_note']}" : '';
                            NotificationService::send(
                                $record->reporter_id,
                                'Laporan Kerusakan Selesai Ditangani',
                                "Laporan kerusakan \"{$itemName}\" telah selesai ditangani.{$noteText}",
                                'success'
                            );
                        }

                        Notification::make()->title('Laporan kerusakan dikonfirmasi selesai.')->success()->send();
                    }),

                EditAction::make()->iconButton()->tooltip('Edit Detail Laporan'),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_resolve')
                        ->label('Tandai Selesai Terpilih')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            $updated = 0;
                            foreach ($records as $record) {
                                if ($record->status !== 'resolved') {
                                    $record->update(['status' => 'resolved']);
                                    $updated++;
                                }
                            }
                            Notification::make()->title("{$updated} laporan kerusakan telah ditandai selesai.")->success()->send();
                        }),

                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDamageReports::route('/'),
            'edit'  => Pages\EditDamageReport::route('/{record}/edit'),
        ];
    }
}
