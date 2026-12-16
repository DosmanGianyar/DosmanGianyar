<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ActivityLogResource\Pages;
use App\Models\ActivityLog;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ActivityLogResource extends Resource
{
    protected static ?string $model = ActivityLog::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-clipboard-document-list';
    protected static string|\UnitEnum|null   $navigationGroup = 'Pengaturan & Sistem';
    protected static ?string                 $navigationLabel  = 'Log Perilaku Kegiatan';
    protected static ?string                 $modelLabel       = 'Log Aktivitas';
    protected static ?string                 $pluralModelLabel = 'Log Perilaku Kegiatan';
    protected static ?int                    $navigationSort   = 4;

    public static function canAccess(): bool { return auth()->user()?->role === 'admin'; }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i:s')
                    ->description(fn (ActivityLog $record): ?string => $record->created_at?->diffForHumans())
                    ->sortable(),

                TextColumn::make('actor')
                    ->label('Pelaku')
                    ->state(fn (ActivityLog $record): string => $record->actorDisplayName())
                    ->description(fn (ActivityLog $record): ?string => $record->user?->email ?? ($record->user?->nip ?: $record->user?->nisn))
                    ->weight('semibold')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function (Builder $q) use ($search): void {
                            $q->whereHas('user', function (Builder $u) use ($search): void {
                                $u->where('name', 'like', "%{$search}%")
                                    ->orWhere('email', 'like', "%{$search}%")
                                    ->orWhere('nip', 'like', "%{$search}%")
                                    ->orWhere('nisn', 'like', "%{$search}%");
                            })->orWhere('changes', 'like', "%{$search}%");
                        });
                    }),

                TextColumn::make('user.role')
                    ->label('Role')
                    ->badge()
                    ->placeholder('—')
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'admin'                => 'Admin',
                        'admin_kesiswaan'      => 'Admin Kesiswaan',
                        'admin_kurikulum'      => 'Admin Kurikulum',
                        'admin_sarpras'        => 'Admin Sarpras',
                        'admin_humas'          => 'Admin Humas',
                        'admin_perpustakaan'   => 'Admin Perpustakaan',
                        'admin_prestasi'       => 'Admin Prestasi',
                        'admin_reset_password' => 'Admin Reset Password',
                        'guru'                 => 'Guru',
                        'piket'                => 'Akun Piket',
                        'siswa'                => 'Siswa',
                        'orangtua'             => 'Orangtua',
                        default                => $state ? ucfirst($state) : '—',
                    })
                    ->color(fn (?string $state): string => match (true) {
                        $state === 'admin'                              => 'danger',
                        str_starts_with((string) $state, 'admin_')      => 'warning',
                        $state === 'guru'                               => 'info',
                        $state === 'piket'                              => 'purple',
                        $state === 'siswa'                              => 'success',
                        default                                         => 'gray',
                    }),

                TextColumn::make('action')
                    ->label('Aktivitas')
                    ->badge()
                    ->formatStateUsing(fn (ActivityLog $record): string => $record->actionLabel())
                    ->color(fn (?string $state): string => match (true) {
                        $state === 'login'
                            || str_ends_with((string) $state, '_approve')
                            || str_ends_with((string) $state, '_verify')   => 'success',
                        $state === 'deleted'
                            || str_ends_with((string) $state, '_reject')   => 'danger',
                        str_ends_with((string) $state, '_revision')
                            || str_starts_with((string) $state, 'piket_')
                            || in_array($state, ['import', 'dapodik_sync'], true) => 'warning',
                        $state === 'logout'                                => 'gray',
                        default                                            => 'info',
                    }),

                TextColumn::make('summary')
                    ->label('Detail Kegiatan')
                    ->state(fn (ActivityLog $record): string => $record->summaryText())
                    ->wrap()
                    ->limit(90)
                    ->tooltip(fn (ActivityLog $record): string => $record->summaryText())
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('changes', 'like', "%{$search}%")),

                TextColumn::make('channel')
                    ->label('Media')
                    ->badge()
                    ->state(fn (ActivityLog $record): string => $record->channelLabel())
                    ->color(fn (ActivityLog $record): string => match ($record->channelKey()) {
                        'admin'    => 'danger',
                        'web_guru' => 'info',
                        'web'      => 'primary',
                        'mobile'   => 'success',
                        'piket'    => 'warning',
                        default    => 'gray',
                    }),

                TextColumn::make('ip_address')
                    ->label('IP')
                    ->copyable()
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('action')
                    ->label('Jenis Aktivitas')
                    ->options(ActivityLog::actionLabels())
                    ->multiple()
                    ->searchable(),

                SelectFilter::make('role')
                    ->label('Role Pengguna')
                    ->options([
                        'admin'                => 'Admin Utama',
                        'admin_kesiswaan'      => 'Admin Kesiswaan',
                        'admin_kurikulum'      => 'Admin Kurikulum',
                        'admin_sarpras'        => 'Admin Sarpras',
                        'admin_humas'          => 'Admin Humas',
                        'admin_perpustakaan'   => 'Admin Perpustakaan',
                        'admin_prestasi'       => 'Admin Prestasi',
                        'admin_reset_password' => 'Admin Reset Password',
                        'guru'                 => 'Guru',
                        'piket'                => 'Akun Piket',
                        'siswa'                => 'Siswa',
                        'orangtua'             => 'Orangtua',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('user', fn (Builder $q) => $q->where('role', $data['value']))
                        : $query),

                SelectFilter::make('channel')
                    ->label('Media / Jalur')
                    ->options([
                        'admin'    => 'Panel Admin',
                        'web_guru' => 'Portal Guru',
                        'web'      => 'Portal Web',
                        'mobile'   => 'Aplikasi Mobile',
                        'piket'    => 'Meja Piket',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $val = $data['value'] ?? null;
                        if (! filled($val)) {
                            return $query;
                        }
                        if ($val === 'piket') {
                            return $query->where(fn (Builder $q) => $q
                                ->where('changes->channel', 'piket')
                                ->orWhere('action', 'like', 'piket_%'));
                        }

                        return $query->where('changes->channel', $val);
                    }),

                Filter::make('created_at')
                    ->label('Rentang Tanggal')
                    ->form([
                        DatePicker::make('from')->label('Dari Tanggal'),
                        DatePicker::make('until')->label('Sampai Tanggal'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(filled($data['from'] ?? null), fn (Builder $q) => $q->whereDate('created_at', '>=', $data['from']))
                            ->when(filled($data['until'] ?? null), fn (Builder $q) => $q->whereDate('created_at', '<=', $data['until']));
                    }),
            ])
            ->recordActions([
                Action::make('detail')
                    ->label('Detail')
                    ->tooltip('Lihat Detail Log Aktivitas')
                    ->icon('heroicon-o-eye')
                    ->color('info')
                    ->iconButton()
                    ->modalHeading(fn (ActivityLog $record): string => 'Detail Aktivitas: ' . $record->actionLabel())
                    ->modalWidth('2xl')
                    ->modalContent(fn (ActivityLog $record) => view('filament.modals.activity-log-detail', ['log' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup'),
            ])
            ->paginated([25, 50, 100]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListActivityLogs::route('/'),
        ];
    }
}
