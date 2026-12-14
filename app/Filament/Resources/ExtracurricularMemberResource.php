<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ExtracurricularMemberResource\Pages;
use App\Models\Extracurricular;
use App\Models\ExtracurricularMember;
use App\Services\NotificationService;
use Filament\Actions\Action as TableAction;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use App\Filament\Support\AdminAccess;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class ExtracurricularMemberResource extends Resource
{
    protected static ?string $model = ExtracurricularMember::class;

    protected static string|\BackedEnum|null $navigationIcon       = 'heroicon-o-user-plus';
    protected static string|\UnitEnum|null   $navigationGroup      = 'Prestasi & Ekstrakurikuler';
    protected static ?string                 $navigationLabel      = 'Persetujuan Anggota Ekskul';
    protected static ?string                 $modelLabel           = 'Pendaftaran Ekstrakurikuler';
    protected static ?string                 $pluralModelLabel     = 'Persetujuan Anggota Ekstra';
    protected static ?int                    $navigationSort       = 5;

    public static function canAccess(): bool
    {
        if (AdminAccess::can('Prestasi & Ekskul')) {
            return true;
        }
        $user = Auth::user();
        return (bool) ($user?->isGuru() && $user->isPembinaEkstra());
    }

    public static function getNavigationBadge(): ?string
    {
        $query = static::getModel()::whereIn('status', ['pending_join', 'pending_leave'])
            ->whereHas('extracurricular', function (Builder $q) {
                $q->where(function (Builder $sub) {
                    $sub->whereNull('unit_type')
                        ->orWhere('unit_type', '!=', 'organisasi');
                })->whereRaw("LOWER(TRIM(name)) NOT IN ('osis', 'mpk')");
            });
        $user  = Auth::user();

        if ($user?->isGuru() && ! AdminAccess::can('Prestasi & Ekskul')) {
            $myExtraIds = Extracurricular::where('pembina_id', $user->id)
                ->orWhereHas('teachers', fn ($q) => $q->where('users.id', $user->id))
                ->pluck('id');
            $query->whereIn('extracurricular_id', $myExtraIds);
        }

        $count = $query->count();
        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Pengajuan Anggota Ekstra Menunggu Persetujuan';
    }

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
            ->columns([
                TextColumn::make('index')
                    ->label('No.')
                    ->rowIndex(),

                TextColumn::make('user.name')
                    ->label('Nama Siswa')
                    ->searchable()
                    ->weight('semibold'),

                TextColumn::make('user.nis')
                    ->label('NIS')
                    ->placeholder('—'),

                TextColumn::make('user.schoolClass.name')
                    ->label('Kelas')
                    ->placeholder('—'),

                TextColumn::make('extracurricular.name')
                    ->label('Ekstrakurikuler')
                    ->searchable()
                    ->weight('bold')
                    ->color('primary'),

                TextColumn::make('status')
                    ->label('Status Pengajuan')
                    ->badge()
                    ->formatStateUsing(fn (ExtracurricularMember $r) => match($r->status) {
                        'pending_join'  => 'Pengajuan Masuk',
                        'pending_leave' => 'Pengajuan Keluar',
                        'active'        => 'Aktif',
                        'rejected'      => 'Ditolak',
                        'inactive'      => 'Tidak Aktif',
                        default         => $r->status,
                    })
                    ->color(fn (string $state) => match($state) {
                        'active'        => 'success',
                        'pending_join'  => 'warning',
                        'pending_leave' => 'danger',
                        'rejected'      => 'gray',
                        default         => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Filter Status')
                    ->options([
                        'pending_join'  => 'Pengajuan Masuk',
                        'pending_leave' => 'Pengajuan Keluar',
                        'active'        => 'Aktif',
                        'rejected'      => 'Ditolak',
                    ]),

                SelectFilter::make('extracurricular_id')
                    ->label('Ekstrakurikuler')
                    ->relationship('extracurricular', 'name'),
            ])
            ->actions([
                // Setujui
                TableAction::make('approve')
                    ->label('Setujui')
                    ->tooltip('Setujui Pengajuan')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->iconButton()
                    ->visible(fn (ExtracurricularMember $r) => in_array($r->status, ['pending_join', 'pending_leave']))
                    ->action(function (ExtracurricularMember $r) {
                        if ($r->status === 'pending_join') {
                            $r->update([
                                'status'      => 'active',
                                'approved_by' => Auth::id(),
                                'approved_at' => now(),
                            ]);
                            \Illuminate\Support\Facades\DB::table('extracurricular_students')->updateOrInsert(
                                ['extracurricular_id' => $r->extracurricular_id, 'student_id' => $r->user_id],
                                ['updated_at' => now(), 'created_at' => now()]
                            );
                            if ($r->user_id) {
                                NotificationService::send(
                                    $r->user_id,
                                    'Pendaftaran Ekstra Disetujui! 🎉',
                                    "Selamat! Pendaftaran Anda di ekstrakurikuler {$r->extracurricular?->name} telah disetujui oleh Sekolah.",
                                    'success'
                                );
                            }
                            Notification::make()->title('Pendaftaran anggota disetujui.')->success()->send();
                        } else {
                            $r->update([
                                'status'      => 'inactive',
                                'approved_by' => Auth::id(),
                                'approved_at' => now(),
                            ]);
                            \Illuminate\Support\Facades\DB::table('extracurricular_students')
                                ->where('extracurricular_id', $r->extracurricular_id)
                                ->where('student_id', $r->user_id)
                                ->delete();

                            if ($r->user_id) {
                                NotificationService::send(
                                    $r->user_id,
                                    'Pengajuan Keluar Ekstra Disetujui',
                                    "Pengajuan keluar dari ekstrakurikuler {$r->extracurricular?->name} telah disetujui.",
                                    'info'
                                );
                            }
                            Notification::make()->title('Pengajuan keluar disetujui.')->success()->send();
                        }
                    }),

                // Tolak
                TableAction::make('reject')
                    ->label('Tolak')
                    ->tooltip('Tolak Pengajuan')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->iconButton()
                    ->visible(fn (ExtracurricularMember $r) => in_array($r->status, ['pending_join', 'pending_leave']))
                    ->requiresConfirmation()
                    ->action(function (ExtracurricularMember $r) {
                        if ($r->status === 'pending_join') {
                            $r->update([
                                'status'      => 'rejected',
                                'approved_by' => Auth::id(),
                                'approved_at' => now(),
                            ]);
                            if ($r->user_id) {
                                NotificationService::send(
                                    $r->user_id,
                                    'Pendaftaran Ekstra Ditolak',
                                    "Mohon maaf, pendaftaran Anda di ekstrakurikuler {$r->extracurricular?->name} belum dapat disetujui.",
                                    'danger'
                                );
                            }
                            Notification::make()->title('Pendaftaran anggota ditolak.')->warning()->send();
                        } else {
                            $r->update(['status' => 'active']);
                            if ($r->user_id) {
                                NotificationService::send(
                                    $r->user_id,
                                    'Pengajuan Keluar Ekstra Ditolak',
                                    "Pengajuan keluar dari ekstrakurikuler {$r->extracurricular?->name} tidak disetujui.",
                                    'warning'
                                );
                            }
                            Notification::make()->title('Pengajuan keluar ditolak.')->warning()->send();
                        }
                    }),

                // Batalkan / Hapus Kepesertaan (Untuk salah mendaftar)
                TableAction::make('cancel_membership')
                    ->label('Batalkan / Hapus')
                    ->tooltip('Batalkan / Hapus Kepesertaan')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->iconButton()
                    ->requiresConfirmation()
                    ->modalHeading('Batalkan / Hapus Kepesertaan Siswa?')
                    ->modalDescription('Kepesertaan siswa pada ekstrakurikuler ini akan dibatalkan/dihapus sehingga siswa dapat mendaftar ke ekstrakurikuler lain.')
                    ->action(function (ExtracurricularMember $r) {
                        $extraName = $r->extracurricular?->name ?? 'ekstrakurikuler';
                        $userId    = $r->user_id;

                        $r->delete();

                        if ($userId) {
                            NotificationService::send(
                                $userId,
                                'Kepesertaan Ekstra Dibatalkan',
                                "Kepesertaan Anda pada ekstrakurikuler {$extraName} telah dibatalkan oleh Sekolah.",
                                'warning'
                            );
                        }

                        Notification::make()->title('Kepesertaan siswa berhasil dibatalkan.')->success()->send();
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_approve')
                        ->label('Setujui Terpilih')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function (Collection $records) {
                            $count = 0;
                            foreach ($records as $r) {
                                if ($r->status === 'pending_join') {
                                    $r->update([
                                        'status'      => 'active',
                                        'approved_by' => Auth::id(),
                                        'approved_at' => now(),
                                    ]);
                                    \Illuminate\Support\Facades\DB::table('extracurricular_students')->updateOrInsert(
                                        ['extracurricular_id' => $r->extracurricular_id, 'student_id' => $r->user_id],
                                        ['updated_at' => now(), 'created_at' => now()]
                                    );
                                    if ($r->user_id) {
                                        NotificationService::send(
                                            $r->user_id,
                                            'Pendaftaran Ekstra Disetujui! 🎉',
                                            "Selamat! Pendaftaran Anda di ekstrakurikuler {$r->extracurricular?->name} telah disetujui oleh Sekolah.",
                                            'success'
                                        );
                                    }
                                    $count++;
                                } elseif ($r->status === 'pending_leave') {
                                    $r->update([
                                        'status'      => 'inactive',
                                        'approved_by' => Auth::id(),
                                        'approved_at' => now(),
                                    ]);
                                    \Illuminate\Support\Facades\DB::table('extracurricular_students')
                                        ->where('extracurricular_id', $r->extracurricular_id)
                                        ->where('student_id', $r->user_id)
                                        ->delete();

                                    if ($r->user_id) {
                                        NotificationService::send(
                                            $r->user_id,
                                            'Pengajuan Keluar Ekstra Disetujui',
                                            "Pengajuan keluar dari ekstrakurikuler {$r->extracurricular?->name} telah disetujui.",
                                            'info'
                                        );
                                    }
                                    $count++;
                                }
                            }
                            Notification::make()->title("{$count} pengajuan berhasil disetujui.")->success()->send();
                        }),

                    BulkAction::make('bulk_reject')
                        ->label('Tolak Terpilih')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(function (Collection $records) {
                            $count = 0;
                            foreach ($records as $r) {
                                if ($r->status === 'pending_join') {
                                    $r->update([
                                        'status'      => 'rejected',
                                        'approved_by' => Auth::id(),
                                        'approved_at' => now(),
                                    ]);
                                    if ($r->user_id) {
                                        NotificationService::send(
                                            $r->user_id,
                                            'Pendaftaran Ekstra Ditolak',
                                            "Mohon maaf, pendaftaran Anda di ekstrakurikuler {$r->extracurricular?->name} belum dapat disetujui.",
                                            'danger'
                                        );
                                    }
                                    $count++;
                                } elseif ($r->status === 'pending_leave') {
                                    $r->update(['status' => 'active']);
                                    if ($r->user_id) {
                                        NotificationService::send(
                                            $r->user_id,
                                            'Pengajuan Keluar Ekstra Ditolak',
                                            "Pengajuan keluar dari ekstrakurikuler {$r->extracurricular?->name} tidak disetujui.",
                                            'warning'
                                        );
                                    }
                                    $count++;
                                }
                            }
                            Notification::make()->title("{$count} pengajuan berhasil ditolak.")->warning()->send();
                        }),
                ]),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->orderByRaw("CASE WHEN status IN ('pending_join', 'pending_leave', 'pending') THEN 0 ELSE 1 END ASC")
                ->orderByDesc('created_at')
                ->orderByDesc('id')
            )
            ->paginationPageOptions([10, 25, 50, 100])
            ->defaultPaginationPageOption(25);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->whereHas('extracurricular', function (Builder $q) {
                $q->where(function (Builder $sub) {
                    $sub->whereNull('unit_type')
                        ->orWhere('unit_type', '!=', 'organisasi');
                })->whereRaw("LOWER(TRIM(name)) NOT IN ('osis', 'mpk')");
            });
        $user  = Auth::user();

        if ($user?->isGuru() && ! AdminAccess::can('Prestasi & Ekskul')) {
            $myExtraIds = Extracurricular::where('pembina_id', $user->id)
                ->orWhereHas('teachers', fn ($q) => $q->where('users.id', $user->id))
                ->pluck('id');
            $query->whereIn('extracurricular_id', $myExtraIds);
        }

        return $query;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListExtracurricularMembers::route('/'),
        ];
    }
}
