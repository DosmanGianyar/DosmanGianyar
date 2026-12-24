<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AchievementEventResource\Pages;
use App\Filament\Support\AdminAccess;
use App\Models\AchievementEvent;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class AchievementEventResource extends Resource
{
    protected static ?string $model = AchievementEvent::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-building-library';
    protected static string|\UnitEnum|null   $navigationGroup = 'Prestasi & Ekstrakurikuler';
    protected static ?string                 $navigationLabel = 'Bank Lomba / Master Ajang';
    protected static ?string                 $modelLabel      = 'Ajang Lomba';
    protected static ?string                 $pluralModelLabel = 'Bank Lomba & Master Ajang';
    protected static ?int                    $navigationSort  = 3;

    public static function canAccess(): bool
    {
        return AdminAccess::can('Prestasi & Ekskul');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Master Ajang / Kompetisi')
                ->description('Isi satu kali agar siswa cukup memilih nama lomba di aplikasi SIMAK dan status kurasi langsung terpakai otomatis.')
                ->icon('heroicon-o-trophy')
                ->schema([
                    TextInput::make('name')
                        ->label('Nama Resmi Ajang / Lomba')
                        ->placeholder('Contoh: OSN SMA Tingkat Provinsi Bali 2026')
                        ->required()
                        ->maxLength(200)
                        ->columnSpanFull(),

                    TextInput::make('organizer')
                        ->label('Penyelenggara')
                        ->placeholder('Contoh: BPTI / Puspresnas / Universitas Udayana')
                        ->maxLength(200),

                    Select::make('field_category')
                        ->label('Rumpun Bidang')
                        ->options([
                            'akademik'     => 'Akademik',
                            'sains_riset'  => 'Sains & Riset',
                            'olahraga'     => 'Olahraga',
                            'seni_budaya'  => 'Seni & Budaya',
                            'bahasa_debat' => 'Bahasa & Debat',
                            'keagamaan'    => 'Keagamaan',
                            'lainnya'      => 'Lainnya',
                        ]),

                    Select::make('level')
                        ->label('Tingkat Ajang')
                        ->options([
                            'sekolah'       => 'Sekolah',
                            'kabupaten'     => 'Kabupaten/Kota',
                            'provinsi'      => 'Provinsi',
                            'nasional'      => 'Nasional',
                            'internasional' => 'Internasional',
                        ])
                        ->default('kabupaten')
                        ->required(),

                    Select::make('curation_eligibility')
                        ->label('Status Kurasi Puspresnas / SIMT')
                        ->options([
                            'curated_simt'  => '✅ Sudah Terkurasi Resmi di SIMT',
                            'candidate'     => '🟡 Kandidat / Perlu Dicek di SIMT',
                            'not_curatable' => '⚪ Tidak Bisa Dikurasi (Internal / Non-SIMT)',
                        ])
                        ->default('candidate')
                        ->required(),

                    TextInput::make('event_url')
                        ->label('Tautan Resmi Ajang / Pengumuman / SIMT')
                        ->url()
                        ->placeholder('https://...')
                        ->maxLength(500)
                        ->columnSpanFull(),

                    FileUpload::make('juknis_file')
                        ->label('File Juknis / Pedoman / SK (PDF / Gambar)')
                        ->disk('public')
                        ->directory('achievement-events/juknis')
                        ->openable()
                        ->downloadable()
                        ->maxSize(10240)
                        ->columnSpanFull(),

                    Textarea::make('notes')
                        ->label('Catatan Internal Tim Kurasi / Admin')
                        ->placeholder('Contoh: Ajang resmi masuk daftar SIMT 2026, atau catatan alasan tidak bisa dikurasi...')
                        ->rows(3)
                        ->columnSpanFull(),

                    Toggle::make('is_active')
                        ->label('Tampilkan di Pilihan Aplikasi Siswa')
                        ->default(true),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nama Ajang / Lomba')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->wrap()
                    ->description(fn (AchievementEvent $record): ?string => $record->organizer ?: null),

                TextColumn::make('level')
                    ->label('Tingkat')
                    ->badge()
                    ->color(fn (AchievementEvent $record): string => match ($record->level) {
                        'sekolah'       => 'gray',
                        'kabupaten'     => 'info',
                        'provinsi'      => 'warning',
                        'nasional'      => 'success',
                        'internasional' => 'danger',
                        default         => 'gray',
                    })
                    ->formatStateUsing(fn (AchievementEvent $record): string => $record->levelLabel())
                    ->sortable(),

                TextColumn::make('field_category')
                    ->label('Rumpun')
                    ->badge()
                    ->color('info')
                    ->formatStateUsing(fn (AchievementEvent $record): string => $record->fieldCategoryLabel()),

                TextColumn::make('curation_eligibility')
                    ->label('Status Kurasi Ajang')
                    ->badge()
                    ->color(fn (AchievementEvent $record): string => $record->curationEligibilityColor())
                    ->formatStateUsing(fn (AchievementEvent $record): string => $record->curationEligibilityLabel()),

                TextColumn::make('achievements_count')
                    ->label('Laporan')
                    ->counts('achievements')
                    ->badge()
                    ->color('primary')
                    ->alignCenter()
                    ->sortable(),

                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean()
                    ->alignCenter(),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('curation_eligibility')
                    ->label('Status Kurasi Ajang')
                    ->options([
                        'curated_simt'  => 'Terkurasi Resmi SIMT',
                        'candidate'     => 'Kandidat / Perlu Cek SIMT',
                        'not_curatable' => 'Tidak Bisa Dikurasi',
                    ]),
                SelectFilter::make('level')
                    ->label('Tingkat')
                    ->options([
                        'sekolah'       => 'Sekolah',
                        'kabupaten'     => 'Kabupaten/Kota',
                        'provinsi'      => 'Provinsi',
                        'nasional'      => 'Nasional',
                        'internasional' => 'Internasional',
                    ]),
                TernaryFilter::make('is_active')
                    ->label('Status Aktif'),
            ])
            ->actions([
                EditAction::make()->size('xs')->outlined(),
                DeleteAction::make()->size('xs')->outlined(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListAchievementEvents::route('/'),
            'create' => Pages\CreateAchievementEvent::route('/create'),
            'edit'   => Pages\EditAchievementEvent::route('/{record}/edit'),
        ];
    }
}
