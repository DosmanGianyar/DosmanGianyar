<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StudentAchievementResource\Pages;
use App\Filament\Resources\UserResource;
use App\Models\Extracurricular;
use App\Models\StudentAchievement;
use App\Models\User;
use App\Services\AchievementPembinaMatcher;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use App\Filament\Support\AdminAccess;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class StudentAchievementResource extends Resource
{
    protected static ?string $model = StudentAchievement::class;

    protected static string|\BackedEnum|null $navigationIcon       = 'heroicon-o-clipboard-document-check';
    protected static string|\UnitEnum|null   $navigationGroup      = 'Prestasi & Ekstrakurikuler';
    protected static ?string                 $navigationLabel      = 'Verifikasi Prestasi';
    protected static ?string                 $modelLabel           = 'Prestasi Siswa';
    protected static ?string                 $pluralModelLabel     = 'Verifikasi & Pendataan Prestasi Sekolah';
    protected static ?int                    $navigationSort       = 1;

    public static function canAccess(): bool { return AdminAccess::can('Prestasi & Ekskul'); }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getModel()::query()
            ->where('status', 'pending')
            ->where('curation_status', '!=', 'revision')
            ->orderBy('id')
            ->get(['id', 'student_id', 'team_code', 'title', 'achievement_date', 'rank', 'level', 'participation_type'])
            ->groupBy(fn (StudentAchievement $item) => $item->competitionGroupKey())
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Pengajuan Prestasi Siswa Menunggu Verifikasi';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Status Verifikasi & Pendataan Admin')
                ->icon('heroicon-o-check-badge')
                ->schema([
                    Select::make('status')
                        ->label('Status Verifikasi')
                        ->options([
                            'pending'  => '⏳ Menunggu Verifikasi',
                            'approved' => '✅ Disetujui / Valid (Masuk Rekap Sekolah)',
                            'rejected' => '❌ Ditolak / Tidak Valid',
                        ])
                        ->required(),

                    Select::make('curation_status')
                        ->label('Kategori Pendataan')
                        ->options([
                            'pending'       => 'Menunggu Penilaian',
                            'curated'       => 'Prestasi Kurasi Resmi (SIMT/Puspresnas)',
                            'not_curatable' => 'Prestasi Internal Sekolah',
                            'revision'      => 'Perlu Revisi Berkas',
                            'rejected'      => 'Tidak Layak / Ditolak',
                        ])
                        ->required(),

                    Textarea::make('curation_note')
                        ->label('Catatan Verifikasi / Petunjuk Revisi / Alasan Penolakan')
                        ->placeholder('Isi catatan internal atau petunjuk revisi untuk siswa')
                        ->columnSpanFull()
                        ->rows(2),
                ])
                ->columns(2),

            Section::make('Informasi Utama Prestasi Siswa')
                ->icon('heroicon-o-trophy')
                ->schema([
                    Select::make('student_id')
                        ->label('Siswa Utama')
                        ->relationship('student', 'name')
                        ->searchable()
                        ->preload()
                        ->required(),

                    Select::make('category_id')
                        ->label('Kategori Prestasi')
                        ->options(\App\Models\AchievementCategory::pluck('name', 'id'))
                        ->required(),

                    Select::make('extracurricular_id')
                        ->label('Ekstrakurikuler Terkait')
                        ->options(fn () => Extracurricular::with(['pembina', 'teachers'])->orderBy('name')->get()->mapWithKeys(fn (Extracurricular $e) => [
                            $e->id => $e->name . ($e->pembina_names !== '—' ? " (Pembina: {$e->pembina_names})" : ''),
                        ])->toArray())
                        ->searchable()
                        ->preload()
                        ->live()
                        ->afterStateUpdated(function ($state, Set $set): void {
                            if ($state) {
                                $extra = Extracurricular::with(['pembina', 'teachers'])->find($state);
                                $pembinaId = AchievementPembinaMatcher::resolvePembinaFromExtra($extra);
                                if ($pembinaId) {
                                    $set('pembina_id', $pembinaId);
                                }
                            }
                        })
                        ->placeholder('— Pilih Ekstrakurikuler —'),

                    Select::make('pembina_id')
                        ->label('Guru Pembina / Pendamping')
                        ->options(fn () => User::where('role', 'guru')->with('extracurricularsAsTeacher')->orderBy('name')->get()->mapWithKeys(function (User $g) {
                            $ekstra = $g->extracurricularsAsTeacher?->pluck('name')->implode(', ');
                            return [$g->id => $g->name . ($ekstra ? " — Pembina {$ekstra}" : ($g->subject ? " ({$g->subject})" : ''))];
                        })->toArray())
                        ->searchable()
                        ->preload()
                        ->placeholder('— Pilih Guru Pembina —'),

                    Select::make('field_category')
                        ->label('Bidang Lomba / Capaian')
                        ->options([
                            'akademik'     => 'Akademik',
                            'sains_riset'  => 'Sains & Riset',
                            'olahraga'     => 'Olahraga',
                            'seni_budaya'  => 'Seni & Budaya',
                            'bahasa_debat' => 'Bahasa & Debat',
                            'keagamaan'    => 'Keagamaan',
                            'lainnya'      => 'Lainnya',
                        ])
                        ->required(),

                    Select::make('level')
                        ->label('Tingkat Perlombaan')
                        ->options([
                            'sekolah'       => 'Sekolah',
                            'kabupaten'     => 'Kabupaten/Kota',
                            'provinsi'      => 'Provinsi',
                            'nasional'      => 'Nasional',
                            'internasional' => 'Internasional',
                        ])
                        ->required(),

                    TextInput::make('title')
                        ->label('Judul Capaian / Nama Lomba')
                        ->placeholder('Contoh: Juara 1 Porsenijar Catur Tingkat Kabupaten Gianyar 2026')
                        ->required()
                        ->maxLength(200)
                        ->columnSpanFull(),

                    TextInput::make('event_name')
                        ->label('Nama Ajang / Kejuaraan')
                        ->placeholder('Contoh: Porsenijar Kabupaten Gianyar 2026')
                        ->maxLength(200),

                    TextInput::make('organizer')
                        ->label('Penyelenggara Ajang')
                        ->placeholder('Contoh: Disdikpora Kabupaten Gianyar')
                        ->maxLength(200),

                    TextInput::make('rank')
                        ->label('Juara / Raihan')
                        ->placeholder('Contoh: Juara 1 / Medali Emas / Harapan 1')
                        ->maxLength(50),

                    Select::make('participation_type')
                        ->label('Jenis Keikutsertaan')
                        ->options([
                            'individu' => 'Perorangan (Individu)',
                            'beregu'   => 'Beregu (Kelompok)',
                        ]),

                    DatePicker::make('achievement_date')
                        ->label('Tanggal Pelaksanaan / Capaian')
                        ->required(),

                    TextInput::make('event_url')
                        ->label('Tautan Website Resmi Ajang (URL)')
                        ->url()
                        ->placeholder('https://...')
                        ->maxLength(500),

                    Textarea::make('description')
                        ->label('Deskripsi / Catatan Tambahan Lomba')
                        ->columnSpanFull()
                        ->rows(3),
                ])
                ->columns(2),

            Section::make('Berkas Utama & Lampiran Foto / Sertifikat')
                ->icon('heroicon-o-document-arrow-up')
                ->schema([
                    FileUpload::make('photo')
                        ->label('Foto Kegiatan / Penyerahan Piagam')
                        ->disk('public')
                        ->image()
                        ->openable()
                        ->downloadable()
                        ->previewable()
                        ->directory('achievements/photos')
                        ->maxSize(5120)
                        ->helperText(function (?StudentAchievement $record): ?\Illuminate\Support\HtmlString {
                            if (! $record || blank($record->photo)) return new \Illuminate\Support\HtmlString('<span class="text-xs text-gray-400">Belum ada foto</span>');
                            $url = str_starts_with($record->photo, 'kurasi/') ? asset($record->photo) : asset('storage/' . $record->photo);
                            return new \Illuminate\Support\HtmlString('<a href="' . $url . '" target="_blank" class="inline-flex items-center gap-1 text-xs font-bold text-blue-600 dark:text-blue-400 hover:underline pt-1">📷 Buka Foto Kegiatan Siswa ↗</a>');
                        }),

                    FileUpload::make('certificate')
                        ->label('Scan Piagam / Sertifikat (Khusus PDF)')
                        ->disk('public')
                        ->acceptedFileTypes(['application/pdf'])
                        ->openable()
                        ->downloadable()
                        ->previewable()
                        ->directory('achievements/certificates')
                        ->maxSize(10240)
                        ->helperText(function (?StudentAchievement $record): ?\Illuminate\Support\HtmlString {
                            if (! $record || blank($record->certificate)) return new \Illuminate\Support\HtmlString('<span class="text-xs text-gray-400">Belum ada sertifikat (Format PDF)</span>');
                            $url = str_starts_with($record->certificate, 'kurasi/') ? asset($record->certificate) : asset('storage/' . $record->certificate);
                            return new \Illuminate\Support\HtmlString('<a href="' . $url . '" target="_blank" class="inline-flex items-center gap-1 text-xs font-bold text-blue-600 dark:text-blue-400 hover:underline pt-1">📄 Buka Sertifikat Siswa (PDF) ↗</a>');
                        }),

                    FileUpload::make('assignment_letter')
                        ->label('Surat Tugas / Surat Rekomendasi Sekolah')
                        ->disk('public')
                        ->openable()
                        ->downloadable()
                        ->previewable()
                        ->directory('achievements/letters')
                        ->maxSize(10240)
                        ->helperText(function (?StudentAchievement $record): ?\Illuminate\Support\HtmlString {
                            if (! $record || blank($record->assignment_letter)) return new \Illuminate\Support\HtmlString('<span class="text-xs text-gray-400">Belum ada surat tugas</span>');
                            $url = str_starts_with($record->assignment_letter, 'kurasi/') ? asset($record->assignment_letter) : asset('storage/' . $record->assignment_letter);
                            return new \Illuminate\Support\HtmlString('<a href="' . $url . '" target="_blank" class="inline-flex items-center gap-1 text-xs font-bold text-blue-600 dark:text-blue-400 hover:underline pt-1">📑 Buka Surat Tugas Siswa ↗</a>');
                        }),
                ])
                ->columns(3),

            Section::make('Berkas Pendukung Kurasi (5 Poin Puspresnas)')
                ->icon('heroicon-o-folder-open')
                ->collapsible()
                ->collapsed(fn (?StudentAchievement $record): bool => ! ($record && ($record->doc_standard_file || $record->selection_level_file || $record->frequency_consistency_file || $record->infrastructure_file || $record->reward_certificate_file)))
                ->schema([
                    FileUpload::make('doc_standard_file')
                        ->label('P1: Juknis / Pedoman Lomba')
                        ->disk('public')
                        ->openable()
                        ->downloadable()
                        ->previewable()
                        ->directory('curations/doc_standards')
                        ->maxSize(10240)
                        ->helperText(function (?StudentAchievement $record): ?\Illuminate\Support\HtmlString {
                            if (! $record || blank($record->doc_standard_file)) return new \Illuminate\Support\HtmlString('<span class="text-xs text-gray-400">Belum ada berkas P1</span>');
                            $url = str_starts_with($record->doc_standard_file, 'kurasi/') ? asset($record->doc_standard_file) : asset('storage/' . $record->doc_standard_file);
                            return new \Illuminate\Support\HtmlString('<a href="' . $url . '" target="_blank" class="inline-flex items-center gap-1 text-xs font-bold text-blue-600 dark:text-blue-400 hover:underline pt-1">📄 Buka Berkas P1 (Juknis) ↗</a>');
                        }),

                    FileUpload::make('selection_level_file')
                        ->label('P2: Berkas Jenjang Seleksi')
                        ->disk('public')
                        ->openable()
                        ->downloadable()
                        ->previewable()
                        ->directory('curations/selection_levels')
                        ->maxSize(10240)
                        ->helperText(function (?StudentAchievement $record): ?\Illuminate\Support\HtmlString {
                            if (! $record || blank($record->selection_level_file)) return new \Illuminate\Support\HtmlString('<span class="text-xs text-gray-400">Belum ada berkas P2</span>');
                            $url = str_starts_with($record->selection_level_file, 'kurasi/') ? asset($record->selection_level_file) : asset('storage/' . $record->selection_level_file);
                            return new \Illuminate\Support\HtmlString('<a href="' . $url . '" target="_blank" class="inline-flex items-center gap-1 text-xs font-bold text-blue-600 dark:text-blue-400 hover:underline pt-1">📄 Buka Berkas P2 (Seleksi) ↗</a>');
                        }),

                    FileUpload::make('frequency_consistency_file')
                        ->label('P3: Bukti Konsistensi Penyelenggaraan')
                        ->disk('public')
                        ->openable()
                        ->downloadable()
                        ->previewable()
                        ->directory('curations/frequencies')
                        ->maxSize(20480)
                        ->helperText(function (?StudentAchievement $record): ?\Illuminate\Support\HtmlString {
                            if (! $record || blank($record->frequency_consistency_file)) return new \Illuminate\Support\HtmlString('<span class="text-xs text-gray-400">Belum ada berkas P3</span>');
                            $url = str_starts_with($record->frequency_consistency_file, 'kurasi/') ? asset($record->frequency_consistency_file) : asset('storage/' . $record->frequency_consistency_file);
                            return new \Illuminate\Support\HtmlString('<a href="' . $url . '" target="_blank" class="inline-flex items-center gap-1 text-xs font-bold text-blue-600 dark:text-blue-400 hover:underline pt-1">📄 Buka Berkas P3 (Konsistensi) ↗</a>');
                        }),

                    FileUpload::make('infrastructure_file')
                        ->label('P4: Bukti Sarana & Prasarana')
                        ->disk('public')
                        ->openable()
                        ->downloadable()
                        ->previewable()
                        ->directory('curations/infrastructures')
                        ->maxSize(10240)
                        ->helperText(function (?StudentAchievement $record): ?\Illuminate\Support\HtmlString {
                            if (! $record || blank($record->infrastructure_file)) return new \Illuminate\Support\HtmlString('<span class="text-xs text-gray-400">Belum ada berkas P4</span>');
                            $url = str_starts_with($record->infrastructure_file, 'kurasi/') ? asset($record->infrastructure_file) : asset('storage/' . $record->infrastructure_file);
                            return new \Illuminate\Support\HtmlString('<a href="' . $url . '" target="_blank" class="inline-flex items-center gap-1 text-xs font-bold text-blue-600 dark:text-blue-400 hover:underline pt-1">📷 Buka Berkas P4 (Sarpras) ↗</a>');
                        }),

                    FileUpload::make('reward_certificate_file')
                        ->label('P5: Sertifikat Penghargaan (Khusus PDF)')
                        ->disk('public')
                        ->acceptedFileTypes(['application/pdf'])
                        ->openable()
                        ->downloadable()
                        ->previewable()
                        ->directory('curations/rewards/certificates')
                        ->maxSize(10240)
                        ->helperText(function (?StudentAchievement $record): ?\Illuminate\Support\HtmlString {
                            if (! $record || blank($record->reward_certificate_file)) return new \Illuminate\Support\HtmlString('<span class="text-xs text-gray-400">Belum ada berkas P5 Piagam (PDF)</span>');
                            $url = str_starts_with($record->reward_certificate_file, 'kurasi/') ? asset($record->reward_certificate_file) : asset('storage/' . $record->reward_certificate_file);
                            return new \Illuminate\Support\HtmlString('<a href="' . $url . '" target="_blank" class="inline-flex items-center gap-1 text-xs font-bold text-blue-600 dark:text-blue-400 hover:underline pt-1">📜 Buka Berkas P5 (Piagam PDF) ↗</a>');
                        }),

                    FileUpload::make('reward_photo_file')
                        ->label('P5: Foto Penyerahan Penghargaan')
                        ->disk('public')
                        ->openable()
                        ->downloadable()
                        ->previewable()
                        ->directory('curations/rewards/photos')
                        ->maxSize(10240)
                        ->helperText(function (?StudentAchievement $record): ?\Illuminate\Support\HtmlString {
                            if (! $record || blank($record->reward_photo_file)) return new \Illuminate\Support\HtmlString('<span class="text-xs text-gray-400">Belum ada berkas P5 Foto</span>');
                            $url = str_starts_with($record->reward_photo_file, 'kurasi/') ? asset($record->reward_photo_file) : asset('storage/' . $record->reward_photo_file);
                            return new \Illuminate\Support\HtmlString('<a href="' . $url . '" target="_blank" class="inline-flex items-center gap-1 text-xs font-bold text-blue-600 dark:text-blue-400 hover:underline pt-1">📷 Buka Berkas P5 (Foto Penyerahan) ↗</a>');
                        }),

                    FileUpload::make('reward_recap_file')
                        ->label('P5: Rekapitulasi Hasil Lomba')
                        ->disk('public')
                        ->openable()
                        ->downloadable()
                        ->previewable()
                        ->directory('curations/rewards/recaps')
                        ->maxSize(10240)
                        ->helperText(function (?StudentAchievement $record): ?\Illuminate\Support\HtmlString {
                            if (! $record || blank($record->reward_recap_file)) return new \Illuminate\Support\HtmlString('<span class="text-xs text-gray-400">Belum ada berkas P5 Rekap</span>');
                            $url = str_starts_with($record->reward_recap_file, 'kurasi/') ? asset($record->reward_recap_file) : asset('storage/' . $record->reward_recap_file);
                            return new \Illuminate\Support\HtmlString('<a href="' . $url . '" target="_blank" class="inline-flex items-center gap-1 text-xs font-bold text-blue-600 dark:text-blue-400 hover:underline pt-1">📑 Buka Berkas P5 (Rekap Hasil) ↗</a>');
                        }),
                ])
                ->columns(2),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                // Section 1: Data Siswa & Anggota Tim
                Section::make('Siswa Berprestasi & Anggota Tim')
                    ->icon('heroicon-o-user-group')
                    ->schema([
                        ViewEntry::make('team_members_view')
                            ->hiddenLabel()
                            ->view('filament.components.team-members-list'),
                    ]),

                // Section 2: Rincian Tagihan & Data Ajuan Prestasi Siswa
                Section::make('Rincian Tagihan & Data Ajuan Prestasi')
                    ->icon('heroicon-o-table-cells')
                    ->schema([
                        ViewEntry::make('achievement_table')
                            ->hiddenLabel()
                            ->view('filament.components.achievement-details-table'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultPaginationPageOption(50)
            ->paginationPageOptions([25, 50, 100, 'all'])
            ->columns([
                TextColumn::make('index')
                    ->label('No.')
                    ->rowIndex()
                    ->alignCenter()
                    ->width('40px'),

                TextColumn::make('achievement_code')
                    ->label('Kode')
                    ->badge()
                    ->color('gray')
                    ->searchable()
                    ->copyable()
                    ->copyMessage('Kode prestasi berhasil disalin')
                    ->tooltip('Klik untuk salin kode unik prestasi')
                    ->sortable(),

                TextColumn::make('student.name')
                    ->label('Siswa / Tim')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function ($q) use ($search) {
                            $q->whereHas('student', fn (Builder $s) => $s->where('name', 'like', "%{$search}%")->orWhere('nisn', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"))
                              ->orWhere('achievement_code', 'like', "%{$search}%")
                              ->orWhereIn('team_code', function ($sub) use ($search) {
                                  $sub->select('team_code')
                                      ->from('student_achievements')
                                      ->join('users', 'users.id', '=', 'student_achievements.student_id')
                                      ->where('users.name', 'like', "%{$search}%")
                                      ->orWhere('users.nisn', 'like', "%{$search}%")
                                      ->orWhere('users.nis', 'like', "%{$search}%");
                              });
                        });
                    })
                    ->icon(fn (StudentAchievement $record): string => $record->isBeregu() ? 'heroicon-o-user-group' : 'heroicon-o-user')
                    ->color(fn (StudentAchievement $record): string => $record->isBeregu() ? 'warning' : 'primary')
                    ->weight('bold')
                    ->wrap()
                    ->formatStateUsing(function (StudentAchievement $record): string {
                        if ($record->isBeregu()) {
                            $count = $record->team_members->count();
                            $name = $record->student?->name ?? 'Siswa';
                            return "Tim: {$name} dkk. ({$count} Siswa)";
                        }
                        return $record->student?->name ?? '—';
                    })
                    ->description(function (StudentAchievement $record): ?string {
                        $parts = [];
                        if ($record->student?->schoolClass?->name) {
                            $parts[] = 'Kelas ' . $record->student->schoolClass->name;
                        }
                        if ($record->isBeregu()) {
                            $parts[] = '👥 Lomba Beregu (' . $record->team_members->count() . ' Siswa)';
                        }
                        return count($parts) ? implode(' • ', $parts) : null;
                    })
                    ->url(fn (StudentAchievement $record): ?string => static::getUrl('view', ['record' => $record]))
                    ->tooltip('Klik untuk lihat detail prestasi & seluruh anggota tim'),

                TextColumn::make('student.schoolClass.name')
                    ->label('Kelas')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('student.phone')
                    ->label('No. HP Siswa')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('student', fn (Builder $q) => $q->where('phone', 'like', "%{$search}%")->orWhere('parent_phone', 'like', "%{$search}%"));
                    })
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->color('success')
                    ->weight('medium')
                    ->formatStateUsing(function (StudentAchievement $record): string {
                        $phone = $record->student?->phone;
                        if (filled($phone)) return $phone;
                        $parentPhone = $record->student?->parent_phone;
                        if (filled($parentPhone)) return $parentPhone . ' (Ortu)';
                        return '—';
                    })
                    ->url(function (StudentAchievement $record): ?string {
                        $phone = $record->student?->phone ?: $record->student?->parent_phone;
                        if (blank($phone)) return null;
                        $clean = preg_replace('/[^0-9]/', '', $phone);
                        if (str_starts_with($clean, '0')) $clean = '62' . substr($clean, 1);
                        return 'https://wa.me/' . $clean;
                    })
                    ->openUrlInNewTab()
                    ->tooltip('Klik untuk chat WhatsApp')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('title')
                    ->label('Prestasi / Kejuaraan')
                    ->searchable()
                    ->wrap()
                    ->weight('bold')
                    ->description(function (StudentAchievement $record): ?string {
                        $desc = [];
                        if ($record->event_name && mb_strtolower(trim($record->event_name)) !== mb_strtolower(trim((string) $record->title))) {
                            $desc[] = 'Ajang: ' . $record->event_name;
                        }
                        if ($record->organizer) {
                            $desc[] = 'Penyelenggara: ' . $record->organizer;
                        }
                        if ($record->isBeregu() && $record->team_code) {
                            $desc[] = 'Kode Tim: ' . $record->team_code;
                        }
                        return count($desc) ? implode(' • ', $desc) : null;
                    }),

                TextColumn::make('achievement_date')
                    ->label('Tanggal')
                    ->formatStateUsing(fn ($state) => $state ? \Carbon\Carbon::parse($state)->translatedFormat('d M Y') : '—')
                    ->description(fn ($state) => $state ? \Carbon\Carbon::parse($state)->translatedFormat('F Y') : null)
                    ->sortable(),

                TextColumn::make('organizer')
                    ->label('Penyelenggara')
                    ->searchable()
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('field_category')
                    ->label('Rumpun')
                    ->badge()
                    ->color('info')
                    ->formatStateUsing(fn (StudentAchievement $record): string => $record->fieldCategoryLabel()),

                TextColumn::make('pembina_id')
                    ->label('Pembina')
                    ->html()
                    ->wrap()
                    ->formatStateUsing(function (StudentAchievement $record): string {
                        $list = $record->pembinaList();
                        $extraName = $record->extracurricularName();
                        $extraBadge = $extraName !== '—'
                            ? "<div style=\"font-size:0.75rem; color:#4338ca; margin-top:2px; font-weight:700;\">🏅 Ekstra: " . e($extraName) . "</div>"
                            : '';

                        if (count($list) > 1) {
                            $items = collect($list)->values()->map(fn (string $name, int $idx) => "<div style=\"line-height:1.4; color:#047857; font-weight:700;\">" . ($idx + 1) . ". " . e($name) . "</div>")->implode('');
                            return "<div>{$items}{$extraBadge}</div>";
                        }

                        if (count($list) === 1) {
                            return "<div><span style=\"color:#047857; font-weight:700;\">👨‍🏫 " . e($list[0]) . "</span>{$extraBadge}</div>";
                        }

                        return "<span style=\"color:#64748b;\">—</span>";
                    }),

                TextColumn::make('level')
                    ->label('Tingkat')
                    ->html()
                    ->formatStateUsing(function (StudentAchievement $record): string {
                        $levelLabel = e($record->levelLabel());
                        $levelColors = match ($record->level) {
                            'sekolah'       => 'background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1;',
                            'kabupaten'     => 'background: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc;',
                            'provinsi'      => 'background: #fef3c7; color: #92400e; border: 1px solid #fde68a;',
                            'nasional'      => 'background: #dcfce7; color: #166534; border: 1px solid #86efac;',
                            'internasional' => 'background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5;',
                            default         => 'background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1;',
                        };

                        if ($record->isBeregu()) {
                            $teamCount = $record->team_members->count();
                            $names = e($record->team_members->pluck('student.name')->filter()->implode(', '));
                            $tooltipAttr = $names ? "title=\"Anggota Tim: {$names}\"" : '';
                            $partBadge = "<span {$tooltipAttr} style=\"display: inline-block; padding: 2px 7px; border-radius: 6px; font-size: 0.68rem; font-weight: 700; background: #f3e8ff; color: #6b21a8; border: 1px solid #d8b4fe; white-space: nowrap;\">👥 Beregu ({$teamCount})</span>";
                        } else {
                            $partBadge = "<span style=\"display: inline-block; padding: 2px 7px; border-radius: 6px; font-size: 0.68rem; font-weight: 700; background: #f8fafc; color: #475569; border: 1px solid #cbd5e1; white-space: nowrap;\">👤 Perorangan</span>";
                        }

                        return "<div style=\"display: inline-flex; flex-direction: column; align-items: flex-start; gap: 4px;\">
                            <span style=\"display: inline-block; padding: 2px 8px; border-radius: 6px; font-size: 0.72rem; font-weight: 700; {$levelColors}\">{$levelLabel}</span>
                            {$partBadge}
                        </div>";
                    })
                    ->sortable(),

                TextColumn::make('rank')
                    ->label('Peringkat')
                    ->badge()
                    ->color('warning')
                    ->icon('heroicon-o-trophy')
                    ->formatStateUsing(fn (?string $state) => filled($state) ? $state : '—'),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (StudentAchievement $record): string => match ($record->status) {
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default    => $record->curation_status === 'revision' ? 'warning' : 'amber',
                    })
                    ->formatStateUsing(fn (StudentAchievement $record): string => match ($record->status) {
                        'approved' => 'Disetujui',
                        'rejected' => 'Ditolak',
                        default    => $record->curation_status === 'revision' ? 'Perlu Revisi' : 'Menunggu',
                    }),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Filter::make('date_range')
                    ->label('📅 Rentang Tanggal Perolehan Prestasi')
                    ->form([
                        DatePicker::make('from')
                            ->label('Dari Tanggal Perolehan')
                            ->placeholder('dd/mm/yyyy')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        DatePicker::make('until')
                            ->label('Sampai Tanggal Perolehan')
                            ->placeholder('dd/mm/yyyy')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('achievement_date', '>=', $date),
                            )
                            ->when(
                                $data['until'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('achievement_date', '<=', $date),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];
                        if ($data['from'] ?? null) {
                            $indicators[] = 'Perolehan Dari: ' . \Carbon\Carbon::parse($data['from'])->translatedFormat('d F Y');
                        }
                        if ($data['until'] ?? null) {
                            $indicators[] = 'Perolehan Sampai: ' . \Carbon\Carbon::parse($data['until'])->translatedFormat('d F Y');
                        }
                        return $indicators;
                    }),

                SelectFilter::make('month')
                    ->label('Bulan Perolehan')
                    ->options([
                        '1'  => 'Januari',
                        '2'  => 'Februari',
                        '3'  => 'Maret',
                        '4'  => 'April',
                        '5'  => 'Mei',
                        '6'  => 'Juni',
                        '7'  => 'Juli',
                        '8'  => 'Agustus',
                        '9'  => 'September',
                        '10' => 'Oktober',
                        '11' => 'November',
                        '12' => 'Desember',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if (blank($data['value'])) return $query;
                        return $query->whereMonth('achievement_date', $data['value']);
                    }),

                SelectFilter::make('is_curation')
                    ->label('Tipe Pengajuan')
                    ->options([
                        '1' => '🎖️ Pengajuan Kurasi Kemendikdasmen',
                        '0' => '🏆 Prestasi Internal Sekolah',
                    ]),
                SelectFilter::make('curation_status')
                    ->label('Status Kurasi')
                    ->options([
                        'pending'       => 'Pengajuan Kurasi (Menunggu)',
                        'curated'       => 'Lolos Kurasi Resmi',
                        'not_curatable' => 'Prestasi Internal (Tidak Dikurasi)',
                        'revision'      => 'Perlu Revisi Berkas',
                        'rejected'      => 'Tidak Layak',
                    ]),
                SelectFilter::make('field_category')
                    ->label('Rumpun Bidang')
                    ->options([
                        'sains_riset'  => 'Sains & Riset',
                        'olahraga'     => 'Olahraga',
                        'seni_budaya'  => 'Seni & Budaya',
                        'bahasa_debat' => 'Bahasa & Debat',
                        'keagamaan'    => 'Keagamaan',
                        'akademik'     => 'Akademik',
                        'lainnya'      => 'Lainnya',
                    ]),
                SelectFilter::make('level')
                    ->options([
                        'sekolah'       => 'Sekolah',
                        'kabupaten'     => 'Kabupaten/Kota',
                        'provinsi'      => 'Provinsi',
                        'nasional'      => 'Nasional',
                        'internasional' => 'Internasional',
                    ]),

                SelectFilter::make('participation_type')
                    ->label('Tipe Partisipasi')
                    ->options([
                        'individu' => '👤 Perorangan (Individu)',
                        'beregu'   => '👥 Beregu (Kelompok)',
                    ]),

                SelectFilter::make('extracurricular_id')
                    ->label('Ekstrakurikuler')
                    ->options(fn () => Extracurricular::orderBy('name')->pluck('name', 'id')->toArray()),

                SelectFilter::make('pembina_id')
                    ->label('Guru Pembina')
                    ->options(fn () => User::where('role', 'guru')->orderBy('name')->pluck('name', 'id')->toArray()),
            ])
            ->actions([
                Action::make('edit_pembina')
                    ->label('Pembina')
                    ->tooltip('Pilih / Ganti Pembina Ekstra & Ekstrakurikuler')
                    ->icon('heroicon-o-user-plus')
                    ->color('success')
                    ->size('xs')
                    ->outlined()
                    ->modalHeading('Pilih / Ganti Pembina Ekstra')
                    ->modalDescription('Kaitkan prestasi ini dengan Ekstrakurikuler dan Guru Pembina yang sesuai.')
                    ->fillForm(fn (StudentAchievement $record): array => [
                        'extracurricular_id' => $record->extracurricular_id,
                        'pembina_id'         => $record->pembina_id,
                    ])
                    ->form([
                        Select::make('extracurricular_id')
                            ->label('Ekstrakurikuler Terkait')
                            ->options(fn () => Extracurricular::with(['pembina', 'teachers'])->orderBy('name')->get()->mapWithKeys(fn (Extracurricular $e) => [
                                $e->id => $e->name . ($e->pembina_names !== '—' ? " (Pembina: {$e->pembina_names})" : ''),
                            ])->toArray())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set): void {
                                if ($state) {
                                    $extra = Extracurricular::with(['pembina', 'teachers'])->find($state);
                                    $pembinaId = AchievementPembinaMatcher::resolvePembinaFromExtra($extra);
                                    if ($pembinaId) {
                                        $set('pembina_id', $pembinaId);
                                    }
                                }
                            })
                            ->placeholder('— Pilih Ekstrakurikuler —'),

                        Select::make('pembina_id')
                            ->label('Guru Pembina / Pendamping')
                            ->options(fn () => User::where('role', 'guru')->with('extracurricularsAsTeacher')->orderBy('name')->get()->mapWithKeys(function (User $g) {
                                $ekstra = $g->extracurricularsAsTeacher?->pluck('name')->implode(', ');
                                return [$g->id => $g->name . ($ekstra ? " — Pembina {$ekstra}" : ($g->subject ? " ({$g->subject})" : ''))];
                            })->toArray())
                            ->searchable()
                            ->preload()
                            ->required()
                            ->placeholder('— Pilih Nama Guru Pembina —'),
                    ])
                    ->action(function (StudentAchievement $record, array $data): void {
                        $updatePayload = [
                            'extracurricular_id' => $data['extracurricular_id'] ?? null,
                            'pembina_id'         => $data['pembina_id'] ?? null,
                        ];
                        $record->update($updatePayload);

                        if ($record->isBeregu() && $record->team_code) {
                            StudentAchievement::where('team_code', $record->team_code)->update($updatePayload);
                        }

                        Notification::make()
                            ->title('Pembina Ekstra berhasil diperbarui')
                            ->success()
                            ->send();
                    }),

                Action::make('edit_description')
                    ->label(fn (StudentAchievement $record): string => filled($record->description) ? 'Edit Deskripsi' : '+ Deskripsi')
                    ->tooltip('Tambah / Ubah Deskripsi Prestasi (tampil di Website Sekolah)')
                    ->icon('heroicon-o-document-text')
                    ->color(fn (StudentAchievement $record): string => filled($record->description) ? 'gray' : 'warning')
                    ->size('xs')
                    ->outlined()
                    ->modalHeading('Deskripsi / Cerita Prestasi Siswa')
                    ->modalDescription('Deskripsi ini akan ikut tampil sebagai ulasan kegiatan saat prestasi disinkronkan ke Website SMAN 1 Gianyar.')
                    ->modalSubmitActionLabel('Simpan Deskripsi')
                    ->fillForm(fn (StudentAchievement $record): array => [
                        'description' => $record->description,
                    ])
                    ->form([
                        Textarea::make('description')
                            ->label('Deskripsi / Cerita Singkat Prestasi')
                            ->placeholder('Tuliskan uraian singkat jalannya lomba, karya/inovasi, atau apresiasi...')
                            ->rows(5)
                            ->maxLength(2000),
                    ])
                    ->action(function (StudentAchievement $record, array $data): void {
                        $desc = isset($data['description']) ? trim((string) $data['description']) : null;
                        $desc = ($desc !== '' && $desc !== null) ? $desc : null;

                        $record->update(['description' => $desc]);

                        if ($record->isBeregu() && ! empty($record->team_code)) {
                            StudentAchievement::where('team_code', $record->team_code)->update(['description' => $desc]);
                        }

                        Notification::make()
                            ->title('Deskripsi prestasi berhasil disimpan')
                            ->success()
                            ->send();
                    }),

                ViewAction::make()
                    ->label('Periksa')
                    ->tooltip('Periksa Berkas & Detail Prestasi')
                    ->icon('heroicon-o-eye')
                    ->color('info')
                    ->size('xs')
                    ->outlined(),

                ActionGroup::make([
                    Action::make('link_to_team')
                        ->label('Gabungkan ke Tim / Prestasi Lain')
                        ->icon('heroicon-o-link')
                        ->color('warning')
                        ->modalHeading(fn (StudentAchievement $record) => "Gabungkan Prestasi: {$record->student?->name}")
                        ->modalDescription('Pilih prestasi rekan satu tim yang sudah terdaftar untuk disatukan dalam 1 kejuaraan beregu yang sama.')
                        ->modalSubmitActionLabel('Hubungkan ke Tim')
                        ->form([
                            Select::make('target_achievement_id')
                                ->label('Pilih Prestasi Rekan Tim / Event Utama')
                                ->options(function (StudentAchievement $record) {
                                    return StudentAchievement::where('id', '!=', $record->id)
                                        ->latest('id')
                                        ->limit(60)
                                        ->get()
                                        ->mapWithKeys(fn (StudentAchievement $a) => [
                                            $a->id => "{$a->student?->name} ({$a->student?->schoolClass?->name}) - {$a->title} [" . ($a->achievement_code ?: "#{$a->id}") . "]"
                                        ]);
                                })
                                ->searchable()
                                ->preload()
                                ->required()
                                ->helperText('Cari berdasarkan nama siswa atau judul lomba rekan satu tim.'),
                        ])
                        ->action(function (StudentAchievement $record, array $data) {
                            $target = StudentAchievement::find($data['target_achievement_id']);
                            if (! $target) return;

                            $teamCode = $target->team_code ?: ('TEAM-' . ($target->achievement_code ?: Str::upper(Str::random(6))));

                            $target->update([
                                'participation_type' => 'beregu',
                                'team_code'          => $teamCode,
                            ]);

                            $record->update([
                                'participation_type' => 'beregu',
                                'team_code'          => $teamCode,
                                'title'              => $target->title,
                                'event_name'         => $target->event_name,
                                'organizer'          => $target->organizer,
                                'level'              => $target->level,
                                'rank'               => $target->rank,
                                'achievement_date'   => $target->achievement_date,
                                'field_category'     => $target->field_category,
                            ]);

                            Notification::make()
                                ->title('Prestasi Berhasil Dihubungkan ke Tim!')
                                ->body("Prestasi {$record->student?->name} kini terhubung dengan {$target->student?->name} (Kode Tim: {$teamCode}).")
                                ->success()
                                ->send();
                        })
                        ->visible(fn (StudentAchievement $record) => auth()->user()?->role === 'admin' || \App\Filament\Support\AdminAccess::can('Prestasi & Ekskul')),

                    Action::make('unlink_from_team')
                        ->label('Pisahkan dari Tim (Jadikan Individu)')
                        ->icon('heroicon-o-link-slash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Pisahkan Prestasi dari Tim?')
                        ->modalDescription('Prestasi ini akan dipisahkan dari grup tim dan diubah menjadi prestasi perorangan mandiri.')
                        ->action(function (StudentAchievement $record) {
                            $record->update([
                                'participation_type' => 'individu',
                                'team_code'          => null,
                            ]);

                            Notification::make()
                                ->title('Prestasi Dipisahkan')
                                ->body("Prestasi {$record->student?->name} kini menjadi prestasi perorangan mandiri.")
                                ->info()
                                ->send();
                        })
                        ->visible(fn (StudentAchievement $record) => $record->isBeregu()),

                    Action::make('student_profile')
                        ->label('Buka Profil Siswa')
                        ->tooltip('Buka Profil Lengkap Siswa')
                        ->icon('heroicon-o-user-circle')
                        ->color('info')
                        ->url(fn (StudentAchievement $record): ?string => $record->student_id ? UserResource::getUrl('view', ['record' => $record->student_id]) : null)
                        ->openUrlInNewTab(),

                    DeleteAction::make()
                        ->label('Hapus Ajuan')
                        ->icon('heroicon-o-trash')
                        ->requiresConfirmation()
                        ->modalHeading('Hapus Data Ajuan Prestasi?')
                        ->modalDescription('Apakah Anda yakin ingin menghapus data ajuan prestasi ini secara permanen? Data yang dihapus tidak dapat dikembalikan.'),
                ])
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->size('xs')
                    ->color('gray')
                    ->tooltip('Opsi Lainnya'),
            ])
            ->actionsColumnLabel('Aksi')
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_set_pembina')
                        ->label('Atur Pembina & Ekstrakurikuler')
                        ->icon('heroicon-o-user-plus')
                        ->color('success')
                        ->modalHeading('Atur Pembina Ekstra untuk Prestasi Terpilih')
                        ->form([
                            Select::make('extracurricular_id')
                                ->label('Ekstrakurikuler Terkait')
                                ->options(fn () => Extracurricular::with(['pembina', 'teachers'])->orderBy('name')->get()->mapWithKeys(fn (Extracurricular $e) => [
                                    $e->id => $e->name . ($e->pembina_names !== '—' ? " (Pembina: {$e->pembina_names})" : ''),
                                ])->toArray())
                                ->searchable()
                                ->preload()
                                ->live()
                                ->afterStateUpdated(function ($state, Set $set): void {
                                    if ($state) {
                                        $extra = Extracurricular::with(['pembina', 'teachers'])->find($state);
                                        $pembinaId = AchievementPembinaMatcher::resolvePembinaFromExtra($extra);
                                        if ($pembinaId) {
                                            $set('pembina_id', $pembinaId);
                                        }
                                    }
                                })
                                ->placeholder('— Pilih Ekstrakurikuler —'),

                            Select::make('pembina_id')
                                ->label('Guru Pembina / Pendamping')
                                ->options(fn () => User::where('role', 'guru')->with('extracurricularsAsTeacher')->orderBy('name')->get()->mapWithKeys(function (User $g) {
                                    $ekstra = $g->extracurricularsAsTeacher?->pluck('name')->implode(', ');
                                    return [$g->id => $g->name . ($ekstra ? " — Pembina {$ekstra}" : ($g->subject ? " ({$g->subject})" : ''))];
                                })->toArray())
                                ->searchable()
                                ->preload()
                                ->required()
                                ->placeholder('— Pilih Nama Guru Pembina —'),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            $updatePayload = [
                                'extracurricular_id' => $data['extracurricular_id'] ?? null,
                                'pembina_id'         => $data['pembina_id'] ?? null,
                            ];

                            foreach ($records as $record) {
                                $record->update($updatePayload);
                                if ($record->isBeregu() && $record->team_code) {
                                    StudentAchievement::where('team_code', $record->team_code)->update($updatePayload);
                                }
                            }

                            Notification::make()
                                ->title('Pembina Ekstra berhasil diperbarui untuk ' . $records->count() . ' prestasi')
                                ->success()
                                ->send();
                        }),

                    BulkAction::make('merge_as_team')
                        ->label('Gabungkan Sebagai Tim / Beregu')
                        ->icon('heroicon-o-user-group')
                        ->color('warning')
                        ->modalHeading('Gabungkan Prestasi Terpilih Menjadi 1 Tim Beregu')
                        ->modalDescription('Prestasi yang dipilih akan disatukan dalam satu grup tim (berbagi judul lomba, ajang, dan kode tim yang sama). Di rekapitulasi sekolah akan dihitung sebagai 1 perolehan kejuaraan/piala dengan banyak siswa anggota tim.')
                        ->modalSubmitActionLabel('Konfirmasi & Satukan Tim')
                        ->form(function (Collection $records) {
                            return [
                                Select::make('primary_id')
                                    ->label('Pilih Prestasi / Siswa Rujukan Data')
                                    ->options($records->mapWithKeys(fn (StudentAchievement $r) => [
                                        $r->id => "{$r->student?->name} ({$r->student?->schoolClass?->name}) - {$r->title} [" . ($r->achievement_code ?: "#{$r->id}") . "]"
                                    ]))
                                    ->default($records->first()?->id)
                                    ->required()
                                    ->helperText('Data judul lomba, ajang, penyelenggara, tanggal, bidang, dan tingkat dari prestasi rujukan ini akan disinkronkan ke seluruh anggota tim.'),
                            ];
                        })
                        ->action(function (Collection $records, array $data) {
                            if ($records->count() < 2) {
                                Notification::make()->title('Pilih minimal 2 prestasi untuk digabungkan.')->warning()->send();
                                return;
                            }

                            /** @var StudentAchievement $primary */
                            $primary = $records->firstWhere('id', $data['primary_id']) ?: $records->first();
                            $teamCode = $primary->team_code ?: ('TEAM-' . ($primary->achievement_code ?: Str::upper(Str::random(6))));

                            foreach ($records as $record) {
                                $record->update([
                                    'participation_type' => 'beregu',
                                    'team_code'          => $teamCode,
                                    'title'              => $primary->title,
                                    'event_name'         => $primary->event_name,
                                    'organizer'          => $primary->organizer,
                                    'level'              => $primary->level,
                                    'rank'               => $primary->rank,
                                    'achievement_date'   => $primary->achievement_date,
                                    'field_category'     => $primary->field_category,
                                ]);
                            }

                            Notification::make()
                                ->title('Berhasil Menggabungkan Tim!')
                                ->body("{$records->count()} prestasi telah disatukan ke dalam 1 tim beregu (Kode Tim: {$teamCode}).")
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

        $representativeIds = static::getModel()::query()
            ->orderBy('id')
            ->get(['id', 'student_id', 'team_code', 'title', 'achievement_date', 'rank', 'level', 'participation_type', 'status', 'curation_status'])
            ->groupBy(fn (StudentAchievement $item) => $item->competitionGroupKey() . '|' . ($item->curation_status === 'revision' ? 'revision' : $item->status))
            ->map(fn ($group) => $group->first()->id)
            ->values()
            ->all();

        return $query
            ->whereIn('id', $representativeIds ?: [0])
            ->with(['student.schoolClass', 'category', 'pembina', 'extracurricular.teachers', 'extracurricular.pembina']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStudentAchievements::route('/'),
            'view'  => Pages\ViewStudentAchievement::route('/{record}'),
        ];
    }
}
