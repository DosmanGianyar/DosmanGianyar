<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OsisMpkResource\Pages;
use App\Filament\Support\AdminAccess;
use App\Models\Extracurricular;
use App\Models\ExtracurricularMember;
use App\Models\User;
use App\Services\WebDosmanSyncNotifier;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;
use Illuminate\Validation\Rules\Unique;

class OsisMpkResource extends Resource
{
    protected static ?string $model = ExtracurricularMember::class;

    protected static string|\BackedEnum|null $navigationIcon   = 'heroicon-o-user-group';
    protected static string|\UnitEnum|null   $navigationGroup  = 'Prestasi & Ekstrakurikuler';
    protected static ?string                 $navigationLabel  = 'OSIS & MPK';
    protected static ?string                 $modelLabel       = 'Pengurus OSIS & MPK';
    protected static ?string                 $pluralModelLabel = 'OSIS & MPK';
    protected static ?string                 $slug             = 'osis-mpk';
    protected static ?int                    $navigationSort   = 5;

    public static function organizationQuery(): Builder
    {
        return Extracurricular::query()->where(function (Builder $query) {
            $query->where('unit_type', 'organisasi')
                ->orWhereRaw("LOWER(TRIM(name)) IN ('osis', 'mpk')");
        });
    }

    public static function canAccess(): bool
    {
        if (AdminAccess::can('Prestasi & Ekskul')) {
            return true;
        }

        $user = Auth::user();
        if (! $user?->isGuru()) {
            return false;
        }

        return static::organizationQuery()
            ->where(function (Builder $query) use ($user) {
                $query->where('pembina_id', $user->id)
                    ->orWhereHas('teachers', fn (Builder $q) => $q->where('users.id', $user->id));
            })
            ->exists();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Data Pengurus OSIS & MPK')
                ->description('Pilih organisasi (OSIS atau MPK), nama siswa, serta jabatan resminya.')
                ->schema([
                    Select::make('extracurricular_id')
                        ->label('Organisasi')
                        ->options(fn () => static::organizationOptions())
                        ->required()
                        ->native(false)
                        ->live(),

                    Select::make('user_id')
                        ->label('Siswa')
                        ->searchable()
                        ->preload()
                        ->required()
                        ->getSearchResultsUsing(function (string $search): array {
                            return User::query()
                                ->whereIn('role', ['siswa', 'pengelola'])
                                ->with('schoolClass:id,name')
                                ->where(function (Builder $q) use ($search) {
                                    $q->where('name', 'like', "%{$search}%")
                                        ->orWhere('nis', 'like', "%{$search}%")
                                        ->orWhere('nisn', 'like', "%{$search}%");
                                })
                                ->orderBy('name')
                                ->limit(50)
                                ->get()
                                ->mapWithKeys(fn (User $u) => [
                                    $u->id => static::formatStudentOption($u),
                                ])
                                ->all();
                        })
                        ->getOptionLabelUsing(function ($value): ?string {
                            if (! $value) {
                                return null;
                            }
                            $user = User::with('schoolClass:id,name')->find($value);
                            return $user ? static::formatStudentOption($user) : null;
                        })
                        ->options(function () {
                            return User::query()
                                ->whereIn('role', ['siswa', 'pengelola'])
                                ->with('schoolClass:id,name')
                                ->orderBy('name')
                                ->limit(100)
                                ->get()
                                ->mapWithKeys(fn (User $u) => [
                                    $u->id => static::formatStudentOption($u),
                                ])
                                ->all();
                        })
                        ->unique(
                            table: ExtracurricularMember::class,
                            column: 'user_id',
                            ignoreRecord: true,
                            modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('extracurricular_id', $get('extracurricular_id'))
                        )
                        ->validationMessages([
                            'unique' => 'Siswa ini sudah terdaftar pada organisasi yang dipilih.',
                        ]),

                    TextInput::make('position')
                        ->label('Jabatan di Organisasi')
                        ->required()
                        ->maxLength(120)
                        ->placeholder('Contoh: Ketua Umum OSIS, Sekretaris, Ketua Komisi A MPK')
                        ->datalist([
                            'Ketua Umum OSIS',
                            'Wakil Ketua I OSIS',
                            'Wakil Ketua II OSIS',
                            'Sekretaris Umum OSIS',
                            'Wakil Sekretaris OSIS',
                            'Bendahara Umum OSIS',
                            'Wakil Bendahara OSIS',
                            'Ketua Sekbid 1',
                            'Ketua Sekbid 2',
                            'Ketua Sekbid 3',
                            'Ketua Sekbid 4',
                            'Ketua Sekbid 5',
                            'Ketua Sekbid 6',
                            'Ketua Sekbid 7',
                            'Ketua Sekbid 8',
                            'Ketua Sekbid 9',
                            'Ketua Sekbid 10',
                            'Anggota OSIS',
                            'Ketua Umum MPK',
                            'Wakil Ketua MPK',
                            'Sekretaris MPK',
                            'Bendahara MPK',
                            'Ketua Komisi A MPK',
                            'Ketua Komisi B MPK',
                            'Ketua Komisi C MPK',
                            'Ketua Komisi D MPK',
                            'Anggota MPK',
                        ])
                        ->helperText('Pilih dari saran atau ketik manual nama jabatan di OSIS/MPK.'),

                    TextInput::make('division')
                        ->label('Bidang / Sekbid / Komisi')
                        ->maxLength(180)
                        ->placeholder('Contoh: Pengurus Inti OSIS, Sekbid 1 — Keimanan..., Komisi I')
                        ->datalist([
                            'Pengurus Inti OSIS',
                            'Sekbid 1 — Keimanan dan Ketaqwaan Terhadap Tuhan Yang Maha Esa',
                            'Sekbid 2 — Budi Pekerti Luhur dan Akhlak Mulia',
                            'Sekbid 3 — Kepribadian Unggul, Wawasan Kebangsaan, dan Bela Negara',
                            'Sekbid 4 (Sub Akademik) — Prestasi Akademik Sesuai Minat dan Bakat',
                            'Sekbid 4 (Sub Seni) — Prestasi Seni Sesuai Minat dan Bakat',
                            'Sekbid 4 (Sub Olahraga) — Prestasi Olahraga Sesuai Minat dan Bakat',
                            'Sekbid 5 — Demokrasi, HAM, Pendidikan Politik, Lingkungan Hidup, Kepekaan, dan Toleransi Sosial',
                            'Sekbid 6 — Kreativitas, Keterampilan, dan Kewirausahaan',
                            'Sekbid 7 — Kualitas Jasmani, Kesehatan Gizi Berbasis Sumber Gizi yang Terdiversifikasi',
                            'Sekbid 8 — Sastra dan Budaya',
                            'Sekbid 9 — Teknologi Informasi dan Komunikasi',
                            'Sekbid 10 — Komunikasi dalam Bahasa Inggris',
                            'Pengurus Inti MPK',
                            'Komisi I',
                            'Komisi II',
                            'Komisi III',
                            'Komisi IV',
                            'Komisi V',
                        ]),

                    TextInput::make('period')
                        ->label('Masa Bakti')
                        ->maxLength(30)
                        ->default('2026/2027')
                        ->placeholder('2026/2027'),

                    TextInput::make('sk_number')
                        ->label('Nomor SK')
                        ->maxLength(100)
                        ->default('B.10.000/5456-5458/SMAN 1 GIANYAR/DIKPORA'),

                    Select::make('role')
                        ->label('Level Peran Sistem')
                        ->options([
                            'member' => 'Pengurus / Anggota',
                            'ketua'  => 'Ketua Organisasi (Otomatis Kelola Konten)',
                        ])
                        ->default('member')
                        ->required()
                        ->native(false)
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set) {
                            if ($state === 'ketua') {
                                $set('can_manage_content', true);
                            }
                        }),

                    Select::make('status')
                        ->label('Status')
                        ->options([
                            'active'   => 'Aktif',
                            'inactive' => 'Tidak Aktif',
                        ])
                        ->default('active')
                        ->required()
                        ->native(false),

                    Toggle::make('can_manage_content')
                        ->label('Akses Pengelola Konten Web DOSMAN')
                        ->helperText('Jika aktif, siswa dapat mengelola berita/galeri/kegiatan organisasi di Web DOSMAN.')
                        ->default(false),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('index')
                    ->label('No.')
                    ->rowIndex(),

                TextColumn::make('extracurricular.name')
                    ->label('Organisasi')
                    ->badge()
                    ->color(fn (?string $state): string => strtoupper(trim((string) $state)) === 'MPK' ? 'warning' : 'primary')
                    ->sortable(),

                TextColumn::make('user.name')
                    ->label('Nama Siswa')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold'),

                TextColumn::make('user.nis')
                    ->label('NIS')
                    ->searchable()
                    ->placeholder('—'),

                TextColumn::make('user.schoolClass.name')
                    ->label('Kelas')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color('gray')
                    ->placeholder('—'),

                TextColumn::make('position_display')
                    ->label('Jabatan')
                    ->state(fn (ExtracurricularMember $record): string => $record->positionLabel())
                    ->badge()
                    ->color(function (ExtracurricularMember $record): string {
                        $pos = strtolower((string) $record->position);
                        if ($record->role === 'ketua' || str_contains($pos, 'ketua') || str_contains($pos, 'sekretaris') || str_contains($pos, 'bendahara')) {
                            return 'warning';
                        }

                        return 'success';
                    })
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('position', 'like', "%{$search}%"))
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderByRaw('COALESCE(position, role) ' . $direction)),

                TextColumn::make('division')
                    ->label('Bidang / Sekbid / Komisi')
                    ->wrap()
                    ->searchable()
                    ->sortable()
                    ->placeholder('—'),

                TextColumn::make('period')
                    ->label('Masa Bakti')
                    ->badge()
                    ->color('info')
                    ->placeholder('2026/2027')
                    ->toggleable(),

                IconColumn::make('can_manage_content')
                    ->label('Kelola Konten')
                    ->boolean()
                    ->alignCenter()
                    ->toggleable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active'        => 'Aktif',
                        'pending_join'  => 'Menunggu',
                        'pending_leave' => 'Ajukan Keluar',
                        'inactive'      => 'Tidak Aktif',
                        'rejected'      => 'Ditolak',
                        default         => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'active'        => 'success',
                        'pending_join'  => 'warning',
                        'pending_leave' => 'danger',
                        default         => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('extracurricular_id')
                    ->label('Organisasi')
                    ->options(fn () => static::organizationOptions()),

                SelectFilter::make('division')
                    ->label('Bidang / Sekbid / Komisi')
                    ->options(fn () => ExtracurricularMember::query()
                        ->whereHas('extracurricular', fn (Builder $q) => $q->where('unit_type', 'organisasi')->orWhereRaw("LOWER(TRIM(name)) IN ('osis', 'mpk')"))
                        ->whereNotNull('division')
                        ->distinct()
                        ->orderBy('division')
                        ->pluck('division', 'division')
                        ->all()),

                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'active'   => 'Aktif',
                        'inactive' => 'Tidak Aktif',
                    ]),
            ])
            ->actions([
                Action::make('cetak_piagam_osis')
                    ->label('Cetak Piagam')
                    ->tooltip('Cetak Piagam OSIS (PDF)')
                    ->icon('heroicon-o-printer')
                    ->color('danger')
                    ->iconButton()
                    ->visible(fn (ExtracurricularMember $record): bool => strtoupper(trim((string) $record->extracurricular?->name)) === 'OSIS' && $record->status === 'active')
                    ->url(fn (ExtracurricularMember $record): string => route('admin.osis-mpk.piagam-osis.single-pdf', $record))
                    ->openUrlInNewTab(),

                EditAction::make()
                    ->label('Edit')
                    ->tooltip('Edit Data Pengurus')
                    ->iconButton(),

                DeleteAction::make()
                    ->label('Hapus')
                    ->tooltip('Hapus dari Organisasi')
                    ->iconButton()
                    ->after(function (ExtracurricularMember $record): void {
                        static::removeStudentPivot($record);
                        WebDosmanSyncNotifier::trigger();
                    }),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('cetak_piagam_terpilih')
                        ->label('Cetak Piagam OSIS Terpilih (PDF)')
                        ->icon('heroicon-o-printer')
                        ->color('danger')
                        ->action(function (Collection $records) {
                            $osisIds = $records
                                ->filter(fn (ExtracurricularMember $r) => strtoupper(trim((string) $r->extracurricular?->name)) === 'OSIS' && $r->status === 'active')
                                ->pluck('id')
                                ->values()
                                ->all();

                            if (empty($osisIds)) {
                                \Filament\Notifications\Notification::make()
                                    ->title('Pilih minimal satu pengurus OSIS aktif.')
                                    ->warning()
                                    ->send();
                                return null;
                            }

                            return redirect()->away(route('admin.osis-mpk.piagam-osis.all-pdf', ['ids' => implode(',', $osisIds)]));
                        }),

                    DeleteBulkAction::make()
                        ->after(function (Collection $records): void {
                            foreach ($records as $record) {
                                static::removeStudentPivot($record);
                            }
                            WebDosmanSyncNotifier::trigger();
                        }),
                ]),
            ])
            ->defaultSort('extracurricular_id')
            ->striped();
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->whereHas('extracurricular', function (Builder $q) {
                $q->where('unit_type', 'organisasi')
                    ->orWhereRaw("LOWER(TRIM(name)) IN ('osis', 'mpk')");
            })
            ->with(['extracurricular:id,name,unit_type', 'user.schoolClass:id,name']);

        $user = Auth::user();
        if ($user?->isGuru() && ! AdminAccess::can('Prestasi & Ekskul')) {
            $query->whereHas('extracurricular', function (Builder $q) use ($user) {
                $q->where('pembina_id', $user->id)
                    ->orWhereHas('teachers', fn (Builder $tq) => $tq->where('users.id', $user->id));
            });
        }

        return $query;
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListOsisMpkMembers::route('/'),
            'create' => Pages\CreateOsisMpkMember::route('/create'),
            'edit'   => Pages\EditOsisMpkMember::route('/{record}/edit'),
        ];
    }

    public static function organizationOptions(): array
    {
        $query = static::organizationQuery()->orderBy('name');

        $user = Auth::user();
        if ($user?->isGuru() && ! AdminAccess::can('Prestasi & Ekskul')) {
            $query->where(function (Builder $q) use ($user) {
                $q->where('pembina_id', $user->id)
                    ->orWhereHas('teachers', fn (Builder $tq) => $tq->where('users.id', $user->id));
            });
        }

        return $query->pluck('name', 'id')->all();
    }

    public static function formatStudentOption(User $user): string
    {
        $nis = $user->nis ?: '-';
        $className = $user->schoolClass?->name ?: '-';
        return "{$user->name} ({$nis} · {$className})";
    }

    public static function syncStudentPivot(ExtracurricularMember $member): void
    {
        if (! DbSchema::hasTable('extracurricular_students')) {
            return;
        }

        if ($member->status !== 'active') {
            static::removeStudentPivot($member);
            WebDosmanSyncNotifier::trigger();
            return;
        }

        $now = now();
        $payload = [
            'role'       => $member->role === 'ketua' ? 'ketua' : 'anggota',
            'updated_at' => $now,
            'created_at' => $now,
        ];

        if (DbSchema::hasColumn('extracurricular_students', 'position')) {
            $payload['position'] = $member->position;
        }
        if (DbSchema::hasColumn('extracurricular_students', 'division')) {
            $payload['division'] = $member->division;
        }
        if (DbSchema::hasColumn('extracurricular_students', 'period')) {
            $payload['period'] = $member->period;
        }
        if (DbSchema::hasColumn('extracurricular_students', 'sk_number')) {
            $payload['sk_number'] = $member->sk_number;
        }
        if (DbSchema::hasColumn('extracurricular_students', 'can_manage_content')) {
            $payload['can_manage_content'] = (bool) $member->can_manage_content;
            $payload['content_managed_at'] = $member->content_managed_at ?? $now;
            $payload['content_managed_by'] = $member->content_managed_by ?? Auth::id();
        }

        DB::table('extracurricular_students')->updateOrInsert(
            [
                'extracurricular_id' => $member->extracurricular_id,
                'student_id'         => $member->user_id,
            ],
            $payload
        );

        WebDosmanSyncNotifier::trigger();
    }

    public static function removeStudentPivot(ExtracurricularMember $member): void
    {
        if (! DbSchema::hasTable('extracurricular_students')) {
            return;
        }

        DB::table('extracurricular_students')
            ->where('extracurricular_id', $member->extracurricular_id)
            ->where('student_id', $member->user_id)
            ->delete();
    }
}
