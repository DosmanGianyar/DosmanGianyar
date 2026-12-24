<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StudentAchievementResource\Pages;
use App\Filament\Resources\UserResource;
use App\Models\AchievementEvent;
use App\Models\Extracurricular;
use App\Models\StudentAchievement;
use App\Models\User;
use App\Services\AchievementNarrativeService;
use App\Services\AchievementPembinaMatcher;
use App\Services\NotificationService;
use App\Services\WebDosmanSyncNotifier;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use App\Filament\Support\AdminAccess;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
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
                            'not_curatable' => 'Prestasi Internal / Partisipasi',
                            'revision'      => 'Perlu Revisi Berkas',
                            'rejected'      => 'Tidak Layak / Ditolak',
                        ])
                        ->required(),

                    Select::make('report_type')
                        ->label('Jalur Laporan')
                        ->options([
                            'juara'       => '🏆 Juara / Prestasi',
                            'partisipasi' => '🎯 Partisipasi (1 Siswa 1 Kompetisi)',
                        ])
                        ->default('juara')
                        ->required(),

                    Toggle::make('publish_to_web')
                        ->label('Tayangkan ke Website SMAN 1 Gianyar')
                        ->default(true),

                    Toggle::make('certificate_pending')
                        ->label('Piagam Menyusul (Belum Dibagikan Panitia)')
                        ->default(false),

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

                    TextInput::make('student_phone')
                        ->label('No. HP / WhatsApp Aktif Siswa')
                        ->tel()
                        ->placeholder('08xxxxxxxxxx')
                        ->maxLength(30),

                    Select::make('achievement_event_id')
                        ->label('Master Ajang / Bank Lomba (Opsional)')
                        ->options(fn () => AchievementEvent::where('is_active', true)->orderBy('name')->pluck('name', 'id')->toArray())
                        ->searchable()
                        ->preload()
                        ->placeholder('— Pilih dari Bank Lomba —'),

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
                        ->label('Deskripsi / Catatan Tambahan Siswa')
                        ->columnSpanFull()
                        ->rows(3),

                    TextInput::make('story_branch')
                        ->label('Cabang / Kategori Lomba (Untuk Narasi Web)')
                        ->maxLength(200),

                    TextInput::make('story_scale')
                        ->label('Skala / Jumlah Peserta (Untuk Narasi Web)')
                        ->maxLength(200),

                    Textarea::make('story_quote')
                        ->label('Kesan Singkat Siswa')
                        ->columnSpanFull()
                        ->rows(2),

                    Textarea::make('web_description')
                        ->label('Narasi Siap Tayang Website SMAN 1 Gianyar')
                        ->helperText('Jika dikosongkan, sistem akan menyusun narasi otomatis saat disetujui.')
                        ->columnSpanFull()
                        ->rows(4),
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
                    ->label('No. HP / WA')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function (Builder $sub) use ($search) {
                            $sub->where('student_phone', 'like', "%{$search}%")
                                ->orWhereHas('student', fn (Builder $q) => $q->where('phone', 'like', "%{$search}%")->orWhere('parent_phone', 'like', "%{$search}%"));
                        });
                    })
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->color(fn (StudentAchievement $record): string => filled($record->effectivePhone()) ? 'success' : 'gray')
                    ->weight('medium')
                    ->formatStateUsing(function (StudentAchievement $record): string {
                        if (filled($record->student_phone)) return $record->student_phone;
                        if (filled($record->student?->phone)) return $record->student->phone;
                        if (filled($record->student?->parent_phone)) return $record->student->parent_phone . ' (Ortu)';
                        return 'Belum ada';
                    })
                    ->url(function (StudentAchievement $record): ?string {
                        $phone = $record->effectivePhone();
                        $name = $record->student?->name ?? 'Siswa';
                        return AchievementNarrativeService::buildWhatsappUrl(
                            $phone,
                            "Halo {$name}, terkait laporan prestasi \"{$record->title}\" di SIMAK DOSMAN."
                        );
                    })
                    ->openUrlInNewTab()
                    ->tooltip('Klik untuk langsung chat WhatsApp siswa')
                    ->toggleable(isToggledHiddenByDefault: false),

                TextColumn::make('report_type')
                    ->label('Jalur & Web')
                    ->html()
                    ->state(function (StudentAchievement $record): string {
                        $badges = [];
                        if ($record->isParticipation()) {
                            $badges[] = '<span style="display:inline-block;padding:2px 7px;border-radius:6px;font-size:0.68rem;font-weight:700;background:#ede9fe;color:#5b21b6;border:1px solid #c4b5fd;white-space:nowrap;">🎯 Partisipasi</span>';
                        } else {
                            $badges[] = '<span style="display:inline-block;padding:2px 7px;border-radius:6px;font-size:0.68rem;font-weight:700;background:#fef3c7;color:#92400e;border:1px solid #fcd34d;white-space:nowrap;">🏆 Juara</span>';
                        }
                        if ($record->certificate_pending) {
                            $badges[] = '<span style="display:inline-block;padding:2px 7px;border-radius:6px;font-size:0.66rem;font-weight:700;background:#ffedd5;color:#9a3412;border:1px solid #fdba74;white-space:nowrap;">⏳ Piagam Menyusul</span>';
                        }
                        if ($record->publish_to_web && $record->status === 'approved') {
                            $badges[] = '<span style="display:inline-block;padding:2px 7px;border-radius:6px;font-size:0.66rem;font-weight:700;background:#dcfce7;color:#166534;border:1px solid #86efac;white-space:nowrap;">🌐 Tayang Web</span>';
                        }
                        return '<div style="display:inline-flex;flex-direction:column;align-items:flex-start;gap:3px;">' . implode('', $badges) . '</div>';
                    }),

                TextColumn::make('curation_readiness')
                    ->label('Ceklis Kurasi')
                    ->html()
                    ->state(function (StudentAchievement $record): string {
                        $check = $record->curationChecklist();
                        if (! $check['eligible_basic']) {
                            $label = $record->isParticipation() ? '1S1K (Non-Kurasi)' : 'Sekolah (Non-Kurasi)';
                            return '<span style="display:inline-block;padding:2px 8px;border-radius:6px;font-size:0.68rem;font-weight:700;background:#f1f5f9;color:#475569;border:1px solid #cbd5e1;white-space:nowrap;">' . e($label) . '</span>';
                        }
                        $pills = [];
                        foreach ($check['items'] as $it) {
                            $bg = $it['ok'] ? '#dcfce7' : '#fee2e2';
                            $fg = $it['ok'] ? '#166534' : '#991b1b';
                            $bd = $it['ok'] ? '#86efac' : '#fca5a5';
                            $sym = $it['ok'] ? '✓' : '✗';
                            $pills[] = '<span title="' . e($it['detail']) . '" style="display:inline-block;padding:1px 5px;border-radius:4px;font-size:0.64rem;font-weight:700;background:' . $bg . ';color:' . $fg . ';border:1px solid ' . $bd . ';white-space:nowrap;">' . $sym . ' ' . e($it['label']) . '</span>';
                        }
                        return '<div style="display:flex;flex-wrap:wrap;gap:2px;max-width:165px;">' . implode('', $pills) . '</div><div style="font-size:0.65rem;font-weight:700;color:#475569;margin-top:2px;">Skor: ' . e($check['summary']) . '</div>';
                    }),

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

                SelectFilter::make('report_type')
                    ->label('Jalur Laporan')
                    ->options([
                        'juara'       => '🏆 Juara / Prestasi',
                        'partisipasi' => '🎯 Partisipasi (1 Siswa 1 Kompetisi)',
                    ]),

                SelectFilter::make('certificate_pending')
                    ->label('Status Piagam')
                    ->options([
                        '1' => '⏳ Piagam Menyusul',
                        '0' => '📄 Piagam Sudah Ada / Reguler',
                    ]),

                SelectFilter::make('publish_to_web')
                    ->label('Tayang Website')
                    ->options([
                        '1' => '🌐 Tayang di Website',
                        '0' => '🔒 Arsip Internal Saja',
                    ]),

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
                Action::make('quick_verify')
                    ->label('Verif Cepat')
                    ->tooltip('Keputusan cepat 1-klik: Partisipasi, Non-Kurasi, Kurasi Puspresnas, atau Minta Lengkapi')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->size('xs')
                    ->modalHeading(fn (StudentAchievement $record) => 'Verifikasi Cepat: ' . Str::limit($record->title, 60))
                    ->modalDescription(function (StudentAchievement $record): string {
                        $check = $record->curationChecklist();
                        $base = $check['eligible_basic']
                            ? "Kelengkapan Kurasi Puspresnas: {$check['summary']}"
                            : ($check['reason'] ?: 'Non-Kurasi');
                        return "Siswa: {$record->student?->name} ({$record->student?->schoolClass?->name}) • {$base}";
                    })
                    ->modalSubmitActionLabel('Simpan Keputusan')
                    ->modalWidth('2xl')
                    ->fillForm(fn (StudentAchievement $record): array => [
                        'decision' => $record->isParticipation()
                            ? 'partisipasi'
                            : ($record->level === 'sekolah'
                                ? 'juara_sekolah'
                                : ($record->curation_status === 'curated' ? 'juara_kurasi' : 'juara_sekolah')),
                        'publish_to_web' => $record->isParticipation() ? false : (bool) $record->publish_to_web,
                        'web_description' => $record->web_description ?: AchievementNarrativeService::generateForWeb($record),
                        'revision_note' => $record->curation_note,
                    ])
                    ->form([
                        Select::make('decision')
                            ->label('Pilih Keputusan Verifikasi')
                            ->options([
                                'partisipasi'   => '🎯 ACC Partisipasi (Masuk 1 Siswa 1 Kompetisi, Tidak Tayang Web)',
                                'juara_sekolah' => '🏅 ACC Prestasi Sekolah (Non-Kurasi)',
                                'juara_kurasi'  => '⭐ ACC & Tandai Terkurasi Puspresnas / SIMT',
                                'revisi'        => '⏳ Minta Lengkapi / Perbaiki Berkas',
                            ])
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set): void {
                                if ($state === 'partisipasi' || $state === 'revisi') {
                                    $set('publish_to_web', false);
                                } else {
                                    $set('publish_to_web', true);
                                }
                            })
                            ->required(),

                        Toggle::make('publish_to_web')
                            ->label('Tayangkan ke Website SMAN 1 Gianyar')
                            ->visible(fn (Get $get): bool => in_array($get('decision'), ['juara_sekolah', 'juara_kurasi', 'partisipasi'], true)),

                        Textarea::make('web_description')
                            ->label('Narasi Siap Tayang Website Sekolah (Otomatis — boleh diedit)')
                            ->rows(4)
                            ->visible(fn (Get $get): bool => (bool) $get('publish_to_web') && $get('decision') !== 'revisi'),

                        Textarea::make('revision_note')
                            ->label('Catatan / Berkas yang Harus Dilengkapi Siswa')
                            ->placeholder('Contoh: Mohon upload scan Piagam yang jelas & tautan pengumuman resmi.')
                            ->rows(3)
                            ->required(fn (Get $get): bool => $get('decision') === 'revisi')
                            ->visible(fn (Get $get): bool => $get('decision') === 'revisi'),
                    ])
                    ->action(function (StudentAchievement $record, array $data): void {
                        $decision = $data['decision'] ?? 'juara_sekolah';
                        $query = ($record->isBeregu() && filled($record->team_code))
                            ? StudentAchievement::where('team_code', $record->team_code)
                            : StudentAchievement::where('id', $record->id);
                        $studentIds = (clone $query)->pluck('student_id')->filter()->unique()->values()->all();

                        if ($decision === 'revisi') {
                            $note = trim((string) ($data['revision_note'] ?? 'Mohon lengkapi berkas laporan prestasi Anda.'));
                            $affected = $query->update([
                                'status'             => 'pending',
                                'curation_status'    => 'revision',
                                'curation_note'      => $note,
                                'last_reminded_at'   => now(),
                                'last_reminded_note' => $note,
                                'verified_by'        => auth()->id(),
                                'verified_at'        => now(),
                            ]);
                            NotificationService::sendToMany($studentIds, 'Perlu Lengkapi Berkas Prestasi', $note, 'warning', '/siswa/prestasi');
                            Notification::make()->title("Diminta lengkapi berkas ({$affected} siswa)")->warning()->send();
                            return;
                        }

                        $isPart = $decision === 'partisipasi';
                        $isCurated = $decision === 'juara_kurasi';
                        $publishWeb = (bool) ($data['publish_to_web'] ?? (! $isPart));
                        $webDesc = trim((string) ($data['web_description'] ?? ''));
                        if ($publishWeb && $webDesc === '') {
                            $webDesc = AchievementNarrativeService::generateForWeb($record);
                        }

                        $payload = [
                            'report_type'     => $isPart ? 'partisipasi' : 'juara',
                            'status'          => 'approved',
                            'is_curation'     => $isCurated,
                            'curation_status' => $isCurated ? 'curated' : 'not_curatable',
                            'curation_note'   => null,
                            'publish_to_web'  => $publishWeb,
                            'verified_by'     => auth()->id(),
                            'verified_at'     => now(),
                        ];
                        if ($webDesc !== '') {
                            $payload['web_description'] = $webDesc;
                        }

                        $affected = $query->update($payload);

                        $notifTitle = $isPart
                            ? 'Partisipasi Kompetisi Disetujui'
                            : ($isCurated ? 'Prestasi Disetujui (Terkurasi Puspresnas)' : 'Prestasi Disetujui');
                        $notifBody = "Selamat! Laporan \"{$record->title}\" telah diverifikasi dan disetujui admin sekolah.";
                        NotificationService::sendToMany($studentIds, $notifTitle, $notifBody, 'success', '/siswa/prestasi');

                        if ($publishWeb) {
                            WebDosmanSyncNotifier::triggerAfterResponse(['reason' => 'achievement_verified']);
                        }

                        Notification::make()
                            ->title("Verifikasi selesai ({$affected} siswa)")
                            ->body($isPart ? 'Masuk rekap 1 Siswa 1 Kompetisi.' : ($isCurated ? 'Terkurasi Puspresnas' . ($publishWeb ? ' & disinkron ke Website.' : '.') : 'Prestasi Sekolah' . ($publishWeb ? ' & disinkron ke Website.' : '.')))
                            ->success()
                            ->send();
                    }),

                Action::make('quick_message')
                    ->label('Pesan Cepat')
                    ->tooltip('Kirim pengingat notifikasi aplikasi + tautan WhatsApp ke siswa')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->color('warning')
                    ->size('xs')
                    ->outlined()
                    ->modalHeading(fn (StudentAchievement $record) => "Pesan Cepat ke {$record->student?->name}")
                    ->modalDescription(function (StudentAchievement $record): string {
                        $phone = $record->effectivePhone() ?: 'Belum ada nomor HP';
                        return "No. HP/WA Siswa: {$phone} • Prestasi: {$record->title}";
                    })
                    ->modalSubmitActionLabel('Kirim Pesan')
                    ->fillForm(function (StudentAchievement $record): array {
                        $templates = AchievementNarrativeService::quickMessageTemplates($record);
                        $defaultKey = $record->certificate_pending || blank($record->certificate) ? 'lengkapi_piagam' : 'lengkapi_foto';
                        return [
                            'template'      => $defaultKey,
                            'message'       => $templates[$defaultKey]['body'] ?? '',
                            'send_push'     => true,
                            'mark_revision' => false,
                        ];
                    })
                    ->form([
                        Select::make('template')
                            ->label('Pilih Template Pesan Cepat')
                            ->options(fn (StudentAchievement $record) => collect(AchievementNarrativeService::quickMessageTemplates($record))->mapWithKeys(fn ($t, $k) => [$k => $t['label']])->toArray())
                            ->live()
                            ->afterStateUpdated(function (?string $state, Set $set, StudentAchievement $record): void {
                                $templates = AchievementNarrativeService::quickMessageTemplates($record);
                                if ($state && isset($templates[$state])) {
                                    $set('message', $templates[$state]['body']);
                                }
                            }),

                        Textarea::make('message')
                            ->label('Isi Pesan ke Siswa')
                            ->required()
                            ->rows(4),

                        Toggle::make('send_push')
                            ->label('Kirim Notifikasi Push ke Aplikasi SIMAK Siswa')
                            ->default(true),

                        Toggle::make('mark_revision')
                            ->label('Sekaligus tandai status menjadi "Perlu Revisi / Lengkapi Berkas"')
                            ->default(false),
                    ])
                    ->action(function (StudentAchievement $record, array $data): void {
                        $res = AchievementNarrativeService::sendQuickMessage(
                            record: $record,
                            message: (string) $data['message'],
                            sendPush: (bool) ($data['send_push'] ?? true),
                            markRevision: (bool) ($data['mark_revision'] ?? false),
                            actorId: auth()->id()
                        );

                        $notif = Notification::make()
                            ->title("Pesan tercatat untuk {$res['affected']} siswa")
                            ->body(! empty($data['send_push']) ? 'Notifikasi push SIMAK sudah dikirim.' : 'Pesan siap dikirim via WhatsApp.')
                            ->success();

                        if (! empty($res['wa_url'])) {
                            $notif->actions([
                                Action::make('open_wa')
                                    ->label('Kirim via WhatsApp ↗')
                                    ->url($res['wa_url'])
                                    ->openUrlInNewTab(),
                            ]);
                        }

                        $notif->send();
                    }),

                ViewAction::make()
                    ->label('Periksa')
                    ->tooltip('Periksa Berkas & Detail Prestasi')
                    ->icon('heroicon-o-eye')
                    ->color('info')
                    ->size('xs')
                    ->outlined(),

                ActionGroup::make([
                    Action::make('edit_pembina')
                        ->label('Pilih / Ganti Pembina & Ekstra')
                        ->icon('heroicon-o-user-plus')
                        ->color('success')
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
                        ->label('Edit Narasi Website & Deskripsi')
                        ->icon('heroicon-o-document-text')
                        ->color('info')
                        ->modalHeading('Edit Narasi Website & Deskripsi Prestasi')
                        ->modalSubmitActionLabel('Simpan Narasi')
                        ->fillForm(fn (StudentAchievement $record): array => [
                            'publish_to_web'  => (bool) $record->publish_to_web,
                            'web_description' => $record->web_description ?: AchievementNarrativeService::generateForWeb($record),
                            'description'     => $record->description,
                        ])
                        ->form([
                            Toggle::make('publish_to_web')
                                ->label('Tayangkan ke Website SMAN 1 Gianyar'),
                            Textarea::make('web_description')
                                ->label('Narasi Siap Tayang Website')
                                ->rows(5)
                                ->maxLength(3000),
                            Textarea::make('description')
                                ->label('Catatan / Deskripsi Asli Siswa')
                                ->rows(3)
                                ->maxLength(2000),
                        ])
                        ->action(function (StudentAchievement $record, array $data): void {
                            $payload = [
                                'publish_to_web'  => (bool) ($data['publish_to_web'] ?? false),
                                'web_description' => trim((string) ($data['web_description'] ?? '')) ?: null,
                                'description'     => trim((string) ($data['description'] ?? '')) ?: null,
                            ];
                            $record->update($payload);
                            if ($record->isBeregu() && ! empty($record->team_code)) {
                                StudentAchievement::where('team_code', $record->team_code)->update($payload);
                            }
                            if ($payload['publish_to_web'] && $record->status === 'approved') {
                                WebDosmanSyncNotifier::triggerAfterResponse(['reason' => 'achievement_narrative_updated']);
                            }
                            Notification::make()->title('Narasi prestasi berhasil disimpan')->success()->send();
                        }),

                    Action::make('save_to_master_event')
                        ->label('Simpan ke Bank Lomba')
                        ->icon('heroicon-o-building-library')
                        ->color('primary')
                        ->visible(fn (StudentAchievement $record): bool => empty($record->achievement_event_id))
                        ->modalHeading('Jadikan Ajang di Bank Lomba')
                        ->fillForm(fn (StudentAchievement $record): array => [
                            'name'                 => $record->event_name ?: $record->title,
                            'organizer'            => $record->organizer,
                            'level'                => $record->level ?: 'kabupaten',
                            'field_category'       => $record->field_category ?: 'akademik',
                            'curation_eligibility' => $record->curation_status === 'curated' ? 'curated_simt' : ($record->level === 'sekolah' ? 'not_curatable' : 'candidate'),
                            'event_url'            => $record->event_url,
                        ])
                        ->form([
                            TextInput::make('name')->label('Nama Ajang')->required()->maxLength(200),
                            TextInput::make('organizer')->label('Penyelenggara')->maxLength(200),
                            Select::make('level')->label('Tingkat')->options([
                                'sekolah' => 'Sekolah', 'kabupaten' => 'Kabupaten/Kota', 'provinsi' => 'Provinsi', 'nasional' => 'Nasional', 'internasional' => 'Internasional',
                            ])->required(),
                            Select::make('field_category')->label('Rumpun Bidang')->options([
                                'akademik' => 'Akademik', 'sains_riset' => 'Sains & Riset', 'olahraga' => 'Olahraga', 'seni_budaya' => 'Seni & Budaya', 'bahasa_debat' => 'Bahasa & Debat', 'keagamaan' => 'Keagamaan', 'lainnya' => 'Lainnya',
                            ]),
                            Select::make('curation_eligibility')->label('Status Kurasi SIMT')->options([
                                'curated_simt' => '✅ Sudah Terkurasi Resmi di SIMT',
                                'candidate' => '🟡 Kandidat / Perlu Dicek di SIMT',
                                'not_curatable' => '⚪ Tidak Bisa Dikurasi',
                            ])->required(),
                            TextInput::make('event_url')->label('Link Resmi Ajang')->url()->maxLength(500),
                        ])
                        ->action(function (StudentAchievement $record, array $data): void {
                            $event = AchievementEvent::create([
                                ...$data,
                                'is_active'  => true,
                                'created_by' => auth()->id(),
                            ]);
                            $record->update(['achievement_event_id' => $event->id]);
                            Notification::make()->title("Ajang \"{$event->name}\" ditambahkan ke Bank Lomba")->success()->send();
                        }),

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
            ->with(['student.schoolClass', 'category', 'achievementEvent', 'pembina', 'extracurricular.teachers', 'extracurricular.pembina']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStudentAchievements::route('/'),
            'view'  => Pages\ViewStudentAchievement::route('/{record}'),
        ];
    }
}
