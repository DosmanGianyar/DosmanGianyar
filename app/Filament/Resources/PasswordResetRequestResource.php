<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PasswordResetRequestResource\Pages;
use App\Models\ActivityLog;
use App\Models\PasswordResetRequest;
use App\Services\NotificationService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class PasswordResetRequestResource extends Resource
{
    protected static ?string $model = PasswordResetRequest::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-key';
    protected static string|\UnitEnum|null   $navigationGroup = 'Pengguna & Master Data';
    protected static ?string $navigationLabel = 'Permintaan Reset Password';
    protected static ?string $modelLabel       = 'Permintaan Reset Password';
    protected static ?string $pluralModelLabel = 'Permintaan Reset Password';
    protected static ?int    $navigationSort   = 8;

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        if (auth()->user()?->role === 'admin_reset_password') {
            return null;
        }

        return 'Pengguna & Master Data';
    }

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['admin', 'admin_reset_password'], true);
    }

    public static function getNavigationBadge(): ?string
    {
        $query = static::getModel()::where('status', 'pending');
        if (auth()->user()?->role === 'admin_reset_password') {
            $query->whereHas('user', fn ($q) => $q->whereIn('role', ['siswa', 'pengelola']));
        }
        $count = $query->count();
        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')
                    ->label('Nama')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('user.role')
                    ->label('Role')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'guru'  => 'warning',
                        default => 'info',
                    })
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'guru'      => 'Guru',
                        'siswa'     => 'Siswa',
                        'pengelola' => 'Pengelola',
                        default     => $state,
                    }),

                TextColumn::make('user.schoolClass.name')
                    ->label('Kelas')
                    ->placeholder('—')
                    ->badge()
                    ->color('info')
                    ->sortable()
                    ->searchable(),

                TextColumn::make('identifier')
                    ->label('NISN / NIP')
                    ->fontFamily('mono')
                    ->color(function (PasswordResetRequest $record): ?string {
                        if ($record->user?->isSiswa()) {
                            $val = trim((string) $record->identifier);
                            if (strlen($val) > 0 && strlen($val) < 10) {
                                return 'danger';
                            }
                        }
                        return null;
                    })
                    ->copyable()
                    ->searchable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'pending'  => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default    => 'gray',
                    })
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'pending'  => 'Menunggu',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        default    => $state,
                    }),

                TextColumn::make('requested_at')
                    ->label('Diajukan')
                    ->since()
                    ->sortable(),

                TextColumn::make('processor.name')
                    ->label('Diproses Oleh')
                    ->placeholder('—'),
            ])
            ->defaultSort('requested_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'pending'  => 'Menunggu',
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                    ])
                    ->default('pending'),

                SelectFilter::make('grade')
                    ->label('Filter Per Angkatan')
                    ->options([
                        'X'   => 'Angkatan X',
                        'XI'  => 'Angkatan XI',
                        'XII' => 'Angkatan XII',
                    ])
                    ->query(function ($query, array $data) {
                        $val = $data['value'] ?? null;
                        if (blank($val)) {
                            return $query;
                        }

                        $grades = match ($val) {
                            'X'   => [10, '10', 'X'],
                            'XI'  => [11, '11', 'XI'],
                            'XII' => [12, '12', 'XII'],
                            default => [$val],
                        };

                        $prefix = $val . '-';

                        return $query->whereHas('user.schoolClass', function ($q) use ($grades, $prefix) {
                            $q->where(function ($sub) use ($grades, $prefix) {
                                $sub->whereIn('grade', $grades)
                                    ->orWhere('name', 'like', $prefix . '%');
                            });
                        });
                    }),

                SelectFilter::make('class_id')
                    ->label('Filter Kelas')
                    ->options(\App\Models\SchoolClass::orderBy('name')->pluck('name', 'id'))
                    ->query(fn ($query, array $data) => filled($data['value'] ?? null)
                        ? $query->whereHas('user', fn ($q) => $q->where('class_id', $data['value']))
                        : $query
                    ),
            ])
            ->actions([
                Action::make('approve')
                    ->label('Reset Password')
                    ->tooltip('Reset Password (Setujui)')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->iconButton()
                    ->visible(fn (PasswordResetRequest $record) => $record->status === 'pending')
                    ->requiresConfirmation()
                    ->modalHeading('Reset Password')
                    ->modalDescription(fn (PasswordResetRequest $record) => "Reset password {$record->user->name} kembali ke default (NISN/NIP)?")
                    ->action(function (PasswordResetRequest $record): void {
                        $record->loadMissing('user.schoolClass');
                        $record->approve(Auth::user());

                        ActivityLog::record('password_reset_approve', $record, [
                            'channel'      => 'admin',
                            'student_id'   => $record->user_id,
                            'student_name' => $record->user?->name,
                            'class_name'   => $record->user?->schoolClass?->name,
                            'summary'      => "Menyetujui reset password {$record->user?->name}",
                        ]);

                        $default = $record->user->isSiswa() ? $record->user->nisn : $record->user->nip;
                        NotificationService::send(
                            $record->user_id,
                            'Password Direset',
                            "Password Anda telah direset oleh admin. Silakan login menggunakan {$default} sebagai password, lalu segera ganti password Anda di halaman Profil.",
                            'success',
                        );

                        Notification::make()->title('Password berhasil direset')->success()->send();
                    }),

                Action::make('reject')
                    ->label('Tolak')
                    ->tooltip('Tolak Permintaan')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->iconButton()
                    ->visible(fn (PasswordResetRequest $record) => $record->status === 'pending')
                    ->requiresConfirmation()
                    ->modalHeading('Tolak Permintaan')
                    ->modalDescription(fn (PasswordResetRequest $record) => "Tolak permintaan reset password dari {$record->user->name}?")
                    ->action(function (PasswordResetRequest $record): void {
                        $record->loadMissing('user.schoolClass');
                        $record->reject(Auth::user());

                        ActivityLog::record('password_reset_reject', $record, [
                            'channel'      => 'admin',
                            'student_id'   => $record->user_id,
                            'student_name' => $record->user?->name,
                            'class_name'   => $record->user?->schoolClass?->name,
                            'summary'      => "Menolak reset password {$record->user?->name}",
                        ]);

                        Notification::make()->title('Permintaan ditolak')->success()->send();
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_approve')
                        ->label('Disetujui & Reset Password Terpilih')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Setujui Permintaan Reset Password Terpilih?')
                        ->modalDescription('Seluruh pengajuan terpilih akan di-reset password-nya ke default (NISN/NIP) dan pengguna ditandai wajib ganti password.')
                        ->action(function (Collection $records): void {
                            $approvedCount = 0;
                            foreach ($records as $record) {
                                if ($record->status === 'pending') {
                                    $record->loadMissing('user.schoolClass');
                                    $record->approve(Auth::user());

                                    ActivityLog::record('password_reset_approve', $record, [
                                        'channel'      => 'admin',
                                        'bulk'         => true,
                                        'student_id'   => $record->user_id,
                                        'student_name' => $record->user?->name,
                                        'class_name'   => $record->user?->schoolClass?->name,
                                        'summary'      => "Menyetujui massal reset password {$record->user?->name}",
                                    ]);

                                    $approvedCount++;
                                }
                            }
                            Notification::make()
                                ->title("{$approvedCount} permintaan reset password berhasil disetujui.")
                                ->success()
                                ->send();
                        }),
                    BulkAction::make('bulk_reject')
                        ->label('Tolak Permintaan Terpilih')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Tolak Permintaan Reset Password Terpilih?')
                        ->action(function (Collection $records): void {
                            $rejectedCount = 0;
                            foreach ($records as $record) {
                                if ($record->status === 'pending') {
                                    $record->loadMissing('user.schoolClass');
                                    $record->reject(Auth::user());

                                    ActivityLog::record('password_reset_reject', $record, [
                                        'channel'      => 'admin',
                                        'bulk'         => true,
                                        'student_id'   => $record->user_id,
                                        'student_name' => $record->user?->name,
                                        'class_name'   => $record->user?->schoolClass?->name,
                                        'summary'      => "Menolak massal reset password {$record->user?->name}",
                                    ]);

                                    $rejectedCount++;
                                }
                            }
                            Notification::make()
                                ->title("{$rejectedCount} permintaan reset password ditolak.")
                                ->success()
                                ->send();
                        }),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        if (auth()->user()?->role === 'admin_reset_password') {
            $query->whereHas('user', fn ($q) => $q->whereIn('role', ['siswa', 'pengelola']));
        }

        return $query;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPasswordResetRequests::route('/'),
        ];
    }
}
