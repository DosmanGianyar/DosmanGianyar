<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ExtracurricularResource\Pages;
use App\Filament\Resources\ExtracurricularResource\RelationManagers;
use App\Models\Extracurricular;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use App\Filament\Support\AdminAccess;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Filament\Tables\Table;

class ExtracurricularResource extends Resource
{
    protected static ?string $model = Extracurricular::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-academic-cap';
    protected static string|\UnitEnum|null   $navigationGroup = 'Prestasi & Ekstrakurikuler';
    protected static ?string                 $navigationLabel = 'Data Ekstrakurikuler';
    protected static ?string                 $modelLabel      = 'Ekstrakurikuler';
    protected static ?string                 $pluralModelLabel = 'Ekstrakurikuler';
    protected static ?int                    $navigationSort  = 4;

    public static function canAccess(): bool
    {
        if (AdminAccess::can('Prestasi & Ekskul')) {
            return true;
        }
        $user = Auth::user();
        return (bool) ($user?->isGuru() && $user->isPembinaEkstra());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Nama Ekstrakurikuler / Organisasi')
                ->required()
                ->maxLength(100),

            Select::make('unit_type')
                ->label('Jenis Unit')
                ->options([
                    'ekstrakurikuler' => 'Ekstrakurikuler',
                    'organisasi'      => 'Organisasi (OSIS)',
                ])
                ->default('ekstrakurikuler')
                ->required(),

            Textarea::make('description')
                ->label('Deskripsi')
                ->rows(3)
                ->nullable()
                ->columnSpanFull(),

            Select::make('teachers')
                ->label('Guru Pembina (Bisa lebih dari 1)')
                ->relationship('teachers', 'name', fn ($query) => $query->where('role', 'guru')->orderBy('name'))
                ->multiple()
                ->preload()
                ->searchable()
                ->placeholder('— Pilih satu atau beberapa guru pembina —')
                ->columnSpanFull(),

            Select::make('ketua_user_id')
                ->label('Ketua Ekstrakurikuler / Unit')
                ->searchable()
                ->nullable()
                ->dehydrated(false)
                ->placeholder('— Cari nama / NIS / NISN siswa untuk dijadikan Ketua —')
                ->helperText('Ketua yang dipilih otomatis aktif sebagai anggota dan mendapat akses Pengelola Konten.')
                ->options(function (?Extracurricular $record): array {
                    if (! $record) {
                        return [];
                    }
                    return $record->activeMembers()
                        ->with('user.schoolClass')
                        ->get()
                        ->filter(fn ($m) => $m->user)
                        ->mapWithKeys(fn ($m) => [
                            $m->user->id => $m->user->name . ' (' . ($m->user->schoolClass?->name ?? $m->user->nis ?? $m->user->id) . ')',
                        ])
                        ->all();
                })
                ->getSearchResultsUsing(fn (string $search): array => User::query()
                    ->with('schoolClass:id,name')
                    ->whereIn('role', ['siswa', 'pengelola'])
                    ->where(function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                          ->orWhere('nis', 'like', "%{$search}%")
                          ->orWhere('nisn', 'like', "%{$search}%");
                    })
                    ->orderBy('name')
                    ->limit(30)
                    ->get()
                    ->mapWithKeys(fn (User $u) => [
                        $u->id => $u->name . ' (' . ($u->schoolClass?->name ?? $u->nisn ?? $u->nis ?? $u->id) . ')',
                    ])
                    ->all())
                ->getOptionLabelUsing(function ($value): ?string {
                    $u = $value ? User::with('schoolClass:id,name')->find($value) : null;
                    return $u ? $u->name . ' (' . ($u->schoolClass?->name ?? $u->nisn ?? $u->nis ?? $u->id) . ')' : null;
                })
                ->afterStateHydrated(function (Select $component, ?Extracurricular $record): void {
                    if ($record) {
                        $component->state($record->ketua_user_id);
                    }
                })
                ->columnSpanFull(),

            Select::make('content_manager_ids')
                ->label('Pengelola Konten Web Ekstra (Maks. 3 Siswa termasuk Ketua)')
                ->multiple()
                ->maxItems(Extracurricular::MAX_CONTENT_MANAGERS)
                ->searchable()
                ->dehydrated(false)
                ->placeholder('— Cari nama / NIS / NISN siswa pengelola konten —')
                ->helperText('Maksimal 3 siswa per ekstrakurikuler (termasuk Ketua yang otomatis mendapat akses pengelola konten artikel web).')
                ->options(function (?Extracurricular $record): array {
                    if (! $record) {
                        return [];
                    }
                    return $record->activeMembers()
                        ->with('user.schoolClass')
                        ->get()
                        ->filter(fn ($m) => $m->user)
                        ->mapWithKeys(fn ($m) => [
                            $m->user->id => $m->user->name . ' (' . ($m->user->schoolClass?->name ?? $m->user->nis ?? $m->user->id) . ')',
                        ])
                        ->all();
                })
                ->getSearchResultsUsing(fn (string $search): array => User::query()
                    ->with('schoolClass:id,name')
                    ->whereIn('role', ['siswa', 'pengelola'])
                    ->where(function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                          ->orWhere('nis', 'like', "%{$search}%")
                          ->orWhere('nisn', 'like', "%{$search}%");
                    })
                    ->orderBy('name')
                    ->limit(30)
                    ->get()
                    ->mapWithKeys(fn (User $u) => [
                        $u->id => $u->name . ' (' . ($u->schoolClass?->name ?? $u->nisn ?? $u->nis ?? $u->id) . ')',
                    ])
                    ->all())
                ->getOptionLabelsUsing(function (array $values): array {
                    if (empty($values)) {
                        return [];
                    }
                    return User::with('schoolClass:id,name')
                        ->whereIn('id', $values)
                        ->get()
                        ->mapWithKeys(fn (User $u) => [
                            $u->id => $u->name . ' (' . ($u->schoolClass?->name ?? $u->nisn ?? $u->nis ?? $u->id) . ')',
                        ])
                        ->all();
                })
                ->afterStateHydrated(function (Select $component, ?Extracurricular $record): void {
                    if ($record) {
                        $component->state($record->content_manager_ids);
                    }
                })
                ->columnSpanFull(),

            TextInput::make('max_members')
                ->label('Kuota Anggota')
                ->numeric()
                ->minValue(1)
                ->nullable()
                ->placeholder('Kosongkan = tidak terbatas')
                ->helperText('Maks. anggota aktif yang dapat diterima'),

            Toggle::make('is_active')
                ->label('Aktif')
                ->default(true)
                ->helperText('Nonaktifkan agar tidak muncul di aplikasi siswa'),

            FileUpload::make('logo')
                ->label('Logo / Foto')
                ->image()
                ->directory('extracurriculars')
                ->nullable()
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('no_urut')
                    ->label('No.')
                    ->rowIndex()
                    ->alignCenter()
                    ->width('48px'),

                ImageColumn::make('logo')
                    ->label('')
                    ->disk('public')
                    ->width(44)
                    ->height(44)
                    ->rounded()
                    ->defaultImageUrl(asset('img/logo_sekolah.png')),

                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable()
                    ->weight('semibold')
                    ->sortable(),

                TextColumn::make('pembina_names')
                    ->label('Guru Pembina')
                    ->placeholder('—')
                    ->wrap()
                    ->searchable(query: function ($query, string $search) {
                        $query->whereHas('teachers', fn ($q) => $q->where('name', 'like', "%{$search}%"))
                              ->orWhereHas('pembina', fn ($q) => $q->where('name', 'like', "%{$search}%"));
                    }),

                TextColumn::make('ketua_name')
                    ->label('Ketua Ekstra')
                    ->placeholder('—')
                    ->wrap()
                    ->weight('semibold')
                    ->color('warning')
                    ->searchable(query: function ($query, string $search) {
                        $query->whereHas('activeMembers', fn ($q) => $q
                            ->where('role', 'ketua')
                            ->whereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%"))
                        );
                    }),

                TextColumn::make('content_manager_names')
                    ->label('Pengelola Konten')
                    ->placeholder('—')
                    ->wrap()
                    ->color('info')
                    ->searchable(query: function ($query, string $search) {
                        $query->whereHas('activeMembers', fn ($q) => $q
                            ->where(fn ($mq) => $mq->where('can_manage_content', true)->orWhere('role', 'ketua'))
                            ->whereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%"))
                        );
                    }),

                TextColumn::make('active_members_count')
                    ->label('Anggota')
                    ->counts('activeMembers')
                    ->weight('bold')
                    ->color('success')
                    ->alignCenter(),

                TextColumn::make('pending_members_count')
                    ->label('Permintaan')
                    ->counts('pendingMembers')
                    ->weight('bold')
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray')
                    ->alignCenter(),

                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Status'),
            ])
            ->headerActions([
                Action::make('cetak_per_ekstra')
                    ->label('Cetak Per Ekstra')
                    ->icon('heroicon-o-document-text')
                    ->color('success')
                    ->form([
                        Select::make('extracurricular_id')
                            ->label('Pilih Ekstrakurikuler')
                            ->options(Extracurricular::orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (array $data) {
                        $url = route('admin.extracurricular.members.pdf', $data['extracurricular_id']);
                        return redirect()->away($url);
                    }),

                Action::make('cetak_tanpa_ekstra')
                    ->label('Siswa Tanpa Ekstra')
                    ->icon('heroicon-o-user-minus')
                    ->color('danger')
                    ->url(fn () => route('admin.extracurricular.no-ekstra.pdf'))
                    ->openUrlInNewTab(),
            ])
            ->actions([
                Action::make('cetak_anggota')
                    ->label('Cetak Anggota')
                    ->tooltip('Cetak Anggota Ekstra')
                    ->icon('heroicon-o-printer')
                    ->color('success')
                    ->iconButton()
                    ->url(fn (Extracurricular $record) => route('admin.extracurricular.members.pdf', $record))
                    ->openUrlInNewTab(),
                EditAction::make()
                    ->label('Edit')
                    ->tooltip('Edit Ekstrakurikuler')
                    ->iconButton(),
                DeleteAction::make()
                    ->label('Hapus')
                    ->tooltip('Hapus Ekstrakurikuler')
                    ->iconButton(),
            ])
            ->defaultSort('name');
    }

    public static function getRelationManagers(): array
    {
        return [
            RelationManagers\MembersRelationManager::class,
            RelationManagers\SessionsRelationManager::class,
            RelationManagers\GradesRelationManager::class,
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->where(function (Builder $q) {
                $q->whereNull('unit_type')
                    ->orWhere('unit_type', '!=', 'organisasi');
            })
            ->whereRaw("LOWER(TRIM(name)) NOT IN ('osis', 'mpk')")
            ->with(['pembina:id,name', 'teachers:id,name', 'activeMembers.user:id,name', 'students:id,name']);
        $user  = Auth::user();

        if ($user?->isGuru() && ! AdminAccess::can('Prestasi & Ekskul')) {
            $query->where(function ($q) use ($user) {
                $q->where('pembina_id', $user->id)
                  ->orWhereHas('teachers', fn ($t) => $t->where('users.id', $user->id));
            });
        }

        return $query;
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListExtracurriculars::route('/'),
            'create' => Pages\CreateExtracurricular::route('/create'),
            'edit'   => Pages\EditExtracurricular::route('/{record}/edit'),
        ];
    }
}
