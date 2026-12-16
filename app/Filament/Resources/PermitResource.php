<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PermitResource\Pages;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\Permit;
use App\Services\NotificationService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use App\Filament\Support\AdminAccess;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class PermitResource extends Resource
{
    protected static ?string $model = Permit::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-document-check';
    protected static string|\UnitEnum|null   $navigationGroup = 'Presensi & Perizinan';
    protected static ?string                 $navigationLabel = 'Izin / Sakit / Dispensasi';
    protected static ?string                 $modelLabel      = 'Pengajuan Izin';
    protected static ?string                 $pluralModelLabel = 'Izin / Sakit / Dispensasi';
    protected static ?int                    $navigationSort  = 3;

    public static function canAccess(): bool { return AdminAccess::can('Presensi Siswa'); }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getModel()::where('status', 'pending')->count();
        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function canCreate(): bool { return false; }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student.name')
                    ->label('Siswa')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold')
                    ->description(function (Permit $record) {
                        if (! $record->student) return null;
                        $stats = $record->student->getAttendanceStatsSummary();
                        $limit = $stats['lupa_absen_limit'] ?? 10;
                        return "📊 Lupa Absen Bulan Ini: {$stats['lupa_absen_total']}/{$limit}x (ACC: {$stats['lupa_absen_approved']})";
                    }),

                TextColumn::make('student.schoolClass.name')
                    ->label('Kelas')
                    ->placeholder('—')
                    ->sortable(),

                TextColumn::make('type')
                    ->label('Jenis')
                    ->badge()
                    ->color(fn (string $state) => match($state) {
                        'izin'       => 'info',
                        'sakit'      => 'warning',
                        'dispensasi' => 'gray',
                        default      => 'gray',
                    })
                    ->formatStateUsing(fn (Permit $record) => $record->typeLabel()),

                TextColumn::make('start_date')
                    ->label('Tanggal')
                    ->formatStateUsing(fn (Permit $record) => $record->start_date->format('d/m/Y') .
                        ($record->start_date->eq($record->end_date) ? '' : ' – ' . $record->end_date->format('d/m/Y')))
                    ->sortable(),

                TextColumn::make('reason')
                    ->label('Alasan')
                    ->limit(25)
                    ->tooltip(fn (Permit $record) => $record->reason),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state) => match($state) {
                        'pending'  => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default    => 'gray',
                    })
                    ->formatStateUsing(fn (string $state) => match($state) {
                        'pending'  => 'Menunggu',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        default    => ucfirst($state),
                    }),

                TextColumn::make('approvedBy.name')
                    ->label('Diproses Oleh')
                    ->placeholder('—'),

                TextColumn::make('created_at')
                    ->label('Diajukan')
                    ->since()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'pending'  => 'Menunggu',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                    ])
                    ->default('pending'),

                SelectFilter::make('type')
                    ->label('Jenis')
                    ->options([
                        'izin'       => 'Izin',
                        'sakit'      => 'Sakit',
                        'dispensasi' => 'Dispensasi',
                    ]),
            ])
            ->recordActions([
                Action::make('view_letter')
                    ->label('Lihat Surat')
                    ->tooltip('Lihat Surat Bukti / Lampiran')
                    ->icon('heroicon-o-document-text')
                    ->color('info')
                    ->iconButton()
                    ->visible(fn (Permit $record) => ! empty($record->file))
                    ->url(fn (Permit $record) => asset('storage/' . $record->file))
                    ->openUrlInNewTab(),

                Action::make('approve')
                    ->label('Setujui')
                    ->tooltip('Setujui Pengajuan')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->iconButton()
                    ->visible(fn (Permit $record) => $record->isPending())
                    ->requiresConfirmation()
                    ->modalHeading('Setujui Pengajuan')
                    ->modalDescription(fn (Permit $record) => "Setujui {$record->typeLabel()} siswa {$record->student?->name}?")
                    ->action(function (Permit $record): void {
                        $record->loadMissing('student.schoolClass');
                        $record->update([
                            'status'      => 'approved',
                            'approved_by' => Auth::id(),
                        ]);

                        ActivityLog::record('permit_approve', $record, [
                            'channel'      => 'admin',
                            'student_id'   => $record->student_id,
                            'student_name' => $record->student?->name,
                            'class_name'   => $record->student?->schoolClass?->name,
                            'type'         => $record->type,
                            'start_date'   => $record->start_date?->toDateString(),
                            'end_date'     => $record->end_date?->toDateString(),
                            'summary'      => "Menyetujui {$record->typeLabel()} siswa {$record->student?->name}" . ($record->student?->schoolClass?->name ? " ({$record->student->schoolClass->name})" : '') . " tgl {$record->start_date?->format('d/m/Y')}",
                        ]);

                        // Sync absensi
                        $current = $record->start_date->copy();
                        while ($current->lte($record->end_date)) {
                            if (! $current->isSunday()) {
                                Attendance::updateOrCreate(
                                    ['user_id' => $record->student_id, 'date' => $current->toDateString()],
                                    ['status' => $record->type, 'check_in_time' => null]
                                );
                            }
                            $current->addDay();
                        }

                        NotificationService::send(
                            $record->student_id,
                            "{$record->typeLabel()} Disetujui",
                            "Pengajuan {$record->typeLabel()} kamu untuk tanggal {$record->start_date->isoFormat('D MMM Y')} telah disetujui.",
                            'success',
                            route('siswa.permit.index'),
                        );

                        if ($record->student) {
                            NotificationService::notifyParentsOfStudent(
                                $record->student,
                                "{$record->typeLabel()} Ananda Disetujui",
                                "Pengajuan {$record->typeLabel()} untuk Ananda {$record->student->name} tanggal {$record->start_date->isoFormat('D MMM Y')} telah disetujui.",
                                'success'
                            );
                        }

                        Notification::make()->title('Pengajuan disetujui')->success()->send();
                    }),

                Action::make('reject')
                    ->label('Tolak')
                    ->tooltip('Tolak Pengajuan')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->iconButton()
                    ->visible(fn (Permit $record) => $record->isPending())
                    ->form([
                        Textarea::make('rejection_note')
                            ->label('Alasan Penolakan')
                            ->required()
                            ->rows(3),
                    ])
                    ->action(function (Permit $record, array $data): void {
                        $record->loadMissing('student.schoolClass');
                        $record->update([
                            'status'         => 'rejected',
                            'approved_by'    => Auth::id(),
                            'rejection_note' => $data['rejection_note'],
                        ]);

                        ActivityLog::record('permit_reject', $record, [
                            'channel'        => 'admin',
                            'student_id'     => $record->student_id,
                            'student_name'   => $record->student?->name,
                            'class_name'     => $record->student?->schoolClass?->name,
                            'type'           => $record->type,
                            'rejection_note' => $data['rejection_note'],
                            'summary'        => "Menolak {$record->typeLabel()} siswa {$record->student?->name}" . ($record->student?->schoolClass?->name ? " ({$record->student->schoolClass->name})" : '') . " — {$data['rejection_note']}",
                        ]);

                        NotificationService::send(
                            $record->student_id,
                            "{$record->typeLabel()} Ditolak",
                            "Pengajuan {$record->typeLabel()} kamu ditolak. Alasan: {$data['rejection_note']}",
                            'warning',
                            route('siswa.permit.index'),
                        );

                        Notification::make()->title('Pengajuan ditolak')->danger()->send();
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_approve')
                        ->label('Setujui Terpilih')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Setujui Pengajuan Terpilih?')
                        ->modalDescription('Seluruh pengajuan izin/sakit/dispensasi terpilih akan disetujui dan absensi siswa akan disinkronkan.')
                        ->action(function (Collection $records): void {
                            $approvedCount = 0;
                            foreach ($records as $record) {
                                if ($record->isPending()) {
                                    $record->loadMissing('student.schoolClass');
                                    $record->update([
                                        'status'      => 'approved',
                                        'approved_by' => Auth::id(),
                                    ]);

                                    ActivityLog::record('permit_approve', $record, [
                                        'channel'      => 'admin',
                                        'bulk'         => true,
                                        'student_id'   => $record->student_id,
                                        'student_name' => $record->student?->name,
                                        'class_name'   => $record->student?->schoolClass?->name,
                                        'type'         => $record->type,
                                        'summary'      => "Menyetujui massal {$record->typeLabel()} siswa {$record->student?->name}" . ($record->student?->schoolClass?->name ? " ({$record->student->schoolClass->name})" : '') . " tgl {$record->start_date?->format('d/m/Y')}",
                                    ]);

                                    // Sync absensi
                                    $current = $record->start_date->copy();
                                    while ($current->lte($record->end_date)) {
                                        if (! $current->isSunday()) {
                                            Attendance::updateOrCreate(
                                                ['user_id' => $record->student_id, 'date' => $current->toDateString()],
                                                ['status' => $record->type, 'check_in_time' => null]
                                            );
                                        }
                                        $current->addDay();
                                    }

                                    NotificationService::send(
                                        $record->student_id,
                                        "{$record->typeLabel()} Disetujui",
                                        "Pengajuan {$record->typeLabel()} kamu untuk tanggal {$record->start_date->isoFormat('D MMM Y')} telah disetujui oleh admin.",
                                        'success',
                                        route('siswa.permit.index'),
                                    );

                                    $approvedCount++;
                                }
                            }

                            Notification::make()
                                ->title("{$approvedCount} pengajuan berhasil disetujui.")
                                ->success()
                                ->send();
                        }),

                    BulkAction::make('bulk_reject')
                        ->label('Tolak Terpilih')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->form([
                            Textarea::make('rejection_note')
                                ->label('Alasan Penolakan (untuk semua yang terpilih)')
                                ->default('Ditolak oleh admin via aksi massal.')
                                ->required()
                                ->rows(2),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $rejectedCount = 0;
                            foreach ($records as $record) {
                                if ($record->isPending()) {
                                    $record->loadMissing('student.schoolClass');
                                    $record->update([
                                        'status'         => 'rejected',
                                        'approved_by'    => Auth::id(),
                                        'rejection_note' => $data['rejection_note'],
                                    ]);

                                    ActivityLog::record('permit_reject', $record, [
                                        'channel'        => 'admin',
                                        'bulk'           => true,
                                        'student_id'     => $record->student_id,
                                        'student_name'   => $record->student?->name,
                                        'class_name'     => $record->student?->schoolClass?->name,
                                        'type'           => $record->type,
                                        'rejection_note' => $data['rejection_note'],
                                        'summary'        => "Menolak massal {$record->typeLabel()} siswa {$record->student?->name}" . ($record->student?->schoolClass?->name ? " ({$record->student->schoolClass->name})" : '') . " — {$data['rejection_note']}",
                                    ]);

                                    NotificationService::send(
                                        $record->student_id,
                                        "{$record->typeLabel()} Ditolak",
                                        "Pengajuan {$record->typeLabel()} kamu ditolak. Alasan: {$data['rejection_note']}",
                                        'warning',
                                        route('siswa.permit.index'),
                                    );

                                    $rejectedCount++;
                                }
                            }

                            Notification::make()
                                ->title("{$rejectedCount} pengajuan ditolak.")
                                ->danger()
                                ->send();
                        }),

                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPermits::route('/'),
        ];
    }
}
