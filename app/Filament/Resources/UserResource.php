<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\SchoolClass;
use App\Models\User;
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
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Support\Enums\IconPosition;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\HtmlString;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-academic-cap';
    protected static string|\UnitEnum|null   $navigationGroup = 'Pengguna & Master Data';
    protected static ?string $navigationLabel = 'Data Siswa';
    protected static ?string $modelLabel       = 'Siswa';
    protected static ?string $pluralModelLabel = 'Data Siswa';
    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'admin'
            || \App\Filament\Support\AdminAccess::can('Kesiswaan & Layanan')
            || \App\Filament\Support\AdminAccess::can('Prestasi & Ekskul');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identitas')->schema([
                FileUpload::make('photo')
                    ->label('Foto Profil Siswa / Pengguna')
                    ->disk('public')
                    ->image()
                    ->avatar()
                    ->openable()
                    ->downloadable()
                    ->previewable()
                    ->directory('users/photos')
                    ->maxSize(5120)
                    ->helperText('Anda dapat mengunggah foto baru atau menghapus foto yang melanggar aturan sekolah.')
                    ->columnSpanFull(),

                TextInput::make('name')
                    ->label('Nama Lengkap')
                    ->required()
                    ->maxLength(100),

                TextInput::make('email')
                    ->label('Email')
                    ->email()
                    ->required()
                    ->unique(ignoreRecord: true),

                Select::make('role')
                    ->label('Role')
                    ->options([
                        'siswa'           => 'Siswa',
                        'pengelola' => 'Siswa Pengelola',
                    ])
                    ->default('siswa')
                    ->required()
                    ->live(),

                TextInput::make('phone')
                    ->label('No. HP')
                    ->tel()
                    ->maxLength(20),

                Placeholder::make('password_info')
                    ->label('Info Password')
                    ->content('🔑 Password pertama otomatis diset sama dengan NISN (Siswa), NIP (Guru), atau No. HP (Orang Tua)')
                    ->helperText('Pengguna dapat memperbarui password setelah login pertama kali.'),
            ])->columns(2),

            Section::make('Akun & Pemantauan Orang Tua (Parent Portal)')
                ->description('Nomor HP yang diinput di sini otomatis menjadi Username dan Password bagi Orang Tua saat login ke SIMAK DOSMAN (Web & Mobile).')
                ->schema([
                    TextInput::make('parent_name')
                        ->label('Nama Orang Tua / Wali')
                        ->maxLength(100)
                        ->placeholder('Contoh: I Made Sudarma')
                        ->helperText('Nama ayah/ibu/wali yang akan ditampilkan pada akun orang tua.'),

                    TextInput::make('parent_phone')
                        ->label('Nomor HP Orang Tua (Username & Password Akun Ortu)')
                        ->tel()
                        ->maxLength(20)
                        ->placeholder('Contoh: 081234567890')
                        ->helperText('📱 Nomor HP ini otomatis menjadi USERNAME dan PASSWORD default untuk login Orang Tua di Web & Mobile. Mendukung format 08xxx atau 62xxx.'),
                ])->columns(2),

            Section::make('A. Keterangan Tentang Diri Siswa')
                ->schema([
                    TextInput::make('nisn')
                        ->label('NISN')
                        ->maxLength(10)
                        ->minLength(10)
                        ->regex('/^\d{10}$/')
                        ->unique(ignoreRecord: true)
                        ->placeholder('0001234567')
                        ->helperText('10 digit angka'),

                    TextInput::make('nis')
                        ->label('NIS')
                        ->maxLength(20)
                        ->unique(ignoreRecord: true),

                    Select::make('class_id')
                        ->label('Kelas')
                        ->options(SchoolClass::orderBy('grade')->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->preload(),

                    TextInput::make('name')
                        ->label('Nama Lengkap')
                        ->required()
                        ->maxLength(100),

                    TextInput::make('nickname')
                        ->label('Nama Panggilan')
                        ->maxLength(50),

                    Select::make('gender')
                        ->label('Jenis Kelamin')
                        ->options(['L' => 'Laki-laki', 'P' => 'Perempuan'])
                        ->nullable(),

                    TextInput::make('birth_place')
                        ->label('Tempat Lahir')
                        ->maxLength(100),

                    DatePicker::make('birth_date')
                        ->label('Tanggal Lahir')
                        ->displayFormat('d/m/Y'),

                    TextInput::make('religion')
                        ->label('Agama')
                        ->placeholder('Islam / Hindu / Budha / Kristen / Katolik'),

                    TextInput::make('citizenship')
                        ->label('Kewarganegaraan')
                        ->default('WNI'),

                    TextInput::make('child_order')
                        ->label('Anak Keberapa')
                        ->numeric(),

                    TextInput::make('siblings_count')
                        ->label('Jml Saudara Kandung')
                        ->numeric(),

                    TextInput::make('step_siblings_count')
                        ->label('Jml Saudara Tiri')
                        ->numeric(),

                    TextInput::make('foster_siblings_count')
                        ->label('Jml Saudara Angkat')
                        ->numeric(),

                    TextInput::make('orphan_status')
                        ->label('Anak Yatim / Piatu')
                        ->placeholder('Lengkap / Yatim / Piatu / Yatim Piatu'),

                    TextInput::make('daily_language')
                        ->label('Bahasa Sehari-hari')
                        ->placeholder('Bahasa Indonesia / Bali / dll'),
                ])
                ->columns(2),

            Section::make('B. Keterangan Tempat Tinggal')
                ->schema([
                    TextInput::make('address')
                        ->label('Alamat Lengkap')
                        ->maxLength(255)
                        ->columnSpanFull(),

                    TextInput::make('phone')
                        ->label('Nomor Telepon / HP')
                        ->tel()
                        ->maxLength(20),

                    TextInput::make('living_with')
                        ->label('Tinggal Dengan')
                        ->placeholder('Orang tua / Saudara / Kost / Asrama'),

                    TextInput::make('distance_km')
                        ->label('Jarak Tempat Tinggal ke Sekolah (km)')
                        ->numeric(),
                ])
                ->columns(2),

            Section::make('C. Keterangan Kesehatan')
                ->schema([
                    TextInput::make('blood_type')
                        ->label('Golongan Darah')
                        ->placeholder('A / B / AB / O'),

                    TextInput::make('medical_history')
                        ->label('Penyakit Pernah Diderita')
                        ->placeholder('TBC / Cacar / Malaria / dll'),

                    TextInput::make('physical_disability')
                        ->label('Kelainan Jasmani')
                        ->placeholder('-'),

                    TextInput::make('height_cm')
                        ->label('Tinggi Badan (cm)')
                        ->numeric(),

                    TextInput::make('weight_kg')
                        ->label('Berat Badan (kg)')
                        ->numeric(),
                ])
                ->columns(2),

            Section::make('D. Keterangan Pendidikan')
                ->schema([
                    TextInput::make('prev_school_name')
                        ->label('Pendidikan Sebelumnya (Lulusan Dari)')
                        ->placeholder('SMP N 1 Gianyar / dll'),

                    TextInput::make('prev_sttb_no')
                        ->label('Nomor STTB / Ijazah'),

                    DatePicker::make('prev_sttb_date')
                        ->label('Tanggal STTB / Ijazah')
                        ->displayFormat('d/m/Y'),

                    TextInput::make('prev_study_duration')
                        ->label('Lama Belajar')
                        ->placeholder('3 Tahun'),

                    TextInput::make('transfer_from_school')
                        ->label('Pindahan Dari Sekolah'),

                    TextInput::make('transfer_reason')
                        ->label('Alasan Pindah'),

                    TextInput::make('admission_grade')
                        ->label('Diterima di Tingkat')
                        ->placeholder('X / XI / XII'),

                    TextInput::make('admission_class_group')
                        ->label('Kelompok / Rombel Diterima'),

                    TextInput::make('admission_major')
                        ->label('Jurusan Diterima')
                        ->placeholder('MIPA / IPS / Umum'),

                    DatePicker::make('admission_date')
                        ->label('Tanggal Diterima')
                        ->displayFormat('d/m/Y'),
                ])
                ->columns(2),

            Section::make('E. Keterangan Tentang Ayah Kandung')
                ->schema([
                    TextInput::make('father_name')
                        ->label('Nama Ayah'),

                    TextInput::make('father_birth_place')
                        ->label('Tempat Lahir Ayah'),

                    DatePicker::make('father_birth_date')
                        ->label('Tanggal Lahir Ayah')
                        ->displayFormat('d/m/Y'),

                    TextInput::make('father_religion')
                        ->label('Agama Ayah'),

                    TextInput::make('father_citizenship')
                        ->label('Kewarganegaraan Ayah')
                        ->default('WNI'),

                    TextInput::make('father_education')
                        ->label('Pendidikan Ayah'),

                    TextInput::make('father_job')
                        ->label('Pekerjaan Ayah'),

                    TextInput::make('father_income')
                        ->label('Penghasilan Per Bulan'),

                    TextInput::make('father_address')
                        ->label('Alamat Ayah')
                        ->columnSpanFull(),

                    TextInput::make('father_phone')
                        ->label('Nomor Telepon Ayah')
                        ->tel(),

                    TextInput::make('father_status')
                        ->label('Status Ayah (Masih Hidup / Meninggal Tahun ...)'),
                ])
                ->columns(2),

            Section::make('F. Keterangan Tentang Ibu Kandung')
                ->schema([
                    TextInput::make('mother_name')
                        ->label('Nama Ibu'),

                    TextInput::make('mother_birth_place')
                        ->label('Tempat Lahir Ibu'),

                    DatePicker::make('mother_birth_date')
                        ->label('Tanggal Lahir Ibu')
                        ->displayFormat('d/m/Y'),

                    TextInput::make('mother_religion')
                        ->label('Agama Ibu'),

                    TextInput::make('mother_citizenship')
                        ->label('Kewarganegaraan Ibu')
                        ->default('WNI'),

                    TextInput::make('mother_education')
                        ->label('Pendidikan Ibu'),

                    TextInput::make('mother_job')
                        ->label('Pekerjaan Ibu'),

                    TextInput::make('mother_income')
                        ->label('Penghasilan Per Bulan'),

                    TextInput::make('mother_address')
                        ->label('Alamat Ibu')
                        ->columnSpanFull(),

                    TextInput::make('mother_phone')
                        ->label('Nomor Telepon Ibu')
                        ->tel(),

                    TextInput::make('mother_status')
                        ->label('Status Ibu (Masih Hidup / Meninggal Tahun ...)'),
                ])
                ->columns(2),

            Section::make('G. Keterangan Tentang Wali')
                ->schema([
                    TextInput::make('guardian_name')
                        ->label('Nama Wali'),

                    TextInput::make('guardian_birth_place')
                        ->label('Tempat Lahir Wali'),

                    DatePicker::make('guardian_birth_date')
                        ->label('Tanggal Lahir Wali')
                        ->displayFormat('d/m/Y'),

                    TextInput::make('guardian_religion')
                        ->label('Agama Wali'),

                    TextInput::make('guardian_citizenship')
                        ->label('Kewarganegaraan Wali'),

                    TextInput::make('guardian_education')
                        ->label('Pendidikan Wali'),

                    TextInput::make('guardian_job')
                        ->label('Pekerjaan Wali'),

                    TextInput::make('guardian_income')
                        ->label('Penghasilan Per Bulan'),

                    TextInput::make('guardian_address')
                        ->label('Alamat Wali')
                        ->columnSpanFull(),

                    TextInput::make('guardian_phone')
                        ->label('Nomor Telepon Wali')
                        ->tel(),

                    TextInput::make('guardian_relation')
                        ->label('Hubungan Dengan Siswa'),
                ])
                ->columns(2),

            Section::make('H. Administrasi Dapodik & Program Bantuan (KIP / PIP / KPS)')
                ->collapsible()
                ->collapsed()
                ->schema([
                    TextInput::make('no_kk')
                        ->label('No. Kartu Keluarga (KK)')
                        ->maxLength(32),

                    TextInput::make('birth_certificate_no')
                        ->label('No. Registrasi Akta Lahir')
                        ->maxLength(64),

                    TextInput::make('postal_code')
                        ->label('Kode Pos')
                        ->maxLength(12),

                    TextInput::make('registration_type')
                        ->label('Jenis Pendaftaran (Dapodik)')
                        ->maxLength(80),

                    TextInput::make('curriculum')
                        ->label('Kurikulum')
                        ->maxLength(150),

                    TextInput::make('special_needs')
                        ->label('Kebutuhan Khusus')
                        ->maxLength(150),

                    TextInput::make('prev_exam_no')
                        ->label('No. Peserta Ujian Sebelumnya')
                        ->maxLength(64),

                    TextInput::make('father_nik')
                        ->label('NIK Ayah')
                        ->maxLength(32),

                    TextInput::make('mother_nik')
                        ->label('NIK Ibu')
                        ->maxLength(32),

                    TextInput::make('guardian_nik')
                        ->label('NIK Wali')
                        ->maxLength(32),

                    Toggle::make('is_kip_recipient')
                        ->label('Penerima KIP'),

                    TextInput::make('kip_number')
                        ->label('Nomor KIP')
                        ->maxLength(64),

                    TextInput::make('kip_name')
                        ->label('Nama Tertera di KIP')
                        ->maxLength(120),

                    Toggle::make('is_kps_recipient')
                        ->label('Penerima KPS / PKH'),

                    TextInput::make('kps_number')
                        ->label('Nomor KPS / PKH')
                        ->maxLength(64),

                    Toggle::make('is_pip_eligible')
                        ->label('Layak PIP'),

                    TextInput::make('pip_eligible_reason')
                        ->label('Alasan Layak PIP')
                        ->maxLength(150)
                        ->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identitas Siswa')->schema([
                ImageEntry::make('photo')
                    ->label('Foto Profil')
                    ->disk('public')
                    ->imageWidth(120)
                    ->imageHeight(120)
                    ->square()
                    ->defaultImageUrl(fn (User $record): string => 'https://ui-avatars.com/api/?name=' . urlencode($record->name) . '&size=120&background=4f46e5&color=fff&bold=true')
                    ->extraImgAttributes(['style' => 'border-radius:0.5rem; object-fit:cover;'])
                    ->columnSpan(1),

                Grid::make(2)->schema([
                    TextEntry::make('name')
                        ->label('Nama Lengkap')
                        ->weight('bold'),

                    TextEntry::make('email')
                        ->label('Email'),

                    TextEntry::make('role')
                        ->label('Role')
                        ->badge()
                        ->color(fn (string $state) => match ($state) {
                            'siswa'           => 'success',
                            'pengelola' => 'primary',
                            default           => 'gray',
                        })
                        ->formatStateUsing(fn ($state) => match ($state) {
                            'siswa'           => 'Siswa',
                            'pengelola' => 'Siswa Pengelola',
                            default           => $state,
                        }),

                    TextEntry::make('phone')
                        ->label('No. HP')
                        ->placeholder('—'),
                ])->columnSpan(3),
            ])->columns(4),

            Section::make('Data Kesiswaan')->schema([
                TextEntry::make('nisn')
                    ->label('NISN')
                    ->placeholder('—')
                    ->fontFamily('mono')
                    ->color(fn (?string $state) => (filled($state) && strlen(trim($state)) < 10) ? 'danger' : null)
                    ->helperText(fn (?string $state) => (filled($state) && strlen(trim($state)) < 10) ? '⚠️ NISN kurang dari 10 digit (' . strlen(trim($state)) . ' digit)' : null)
                    ->copyable(),

                TextEntry::make('nis')
                    ->label('NIS')
                    ->placeholder('—')
                    ->fontFamily('mono')
                    ->copyable(),

                TextEntry::make('schoolClass.name')
                    ->label('Kelas')
                    ->placeholder('—'),

                TextEntry::make('gender')
                    ->label('Jenis Kelamin')
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'L' => 'Laki-laki',
                        'P' => 'Perempuan',
                        default => '—',
                    })
                    ->placeholder('—'),

                TextEntry::make('birth_date')
                    ->label('Tanggal Lahir')
                    ->date('d/m/Y')
                    ->placeholder('—'),

                TextEntry::make('address')
                    ->label('Alamat')
                    ->placeholder('—')
                    ->columnSpanFull(),
            ])->columns(2),

            Section::make('Data Orang Tua / Wali')->schema([
                TextEntry::make('parent_name')
                    ->label('Nama Orang Tua / Wali')
                    ->placeholder('—'),

                TextEntry::make('parent_phone')
                    ->label('No. HP Orang Tua')
                    ->placeholder('—'),
            ])->columns(2),

            Section::make('Administrasi Dapodik & Bantuan Sosial')->schema([
                TextEntry::make('no_kk')
                    ->label('No. KK')
                    ->placeholder('—'),

                TextEntry::make('registration_type')
                    ->label('Jenis Pendaftaran')
                    ->placeholder('—'),

                TextEntry::make('special_needs')
                    ->label('Kebutuhan Khusus')
                    ->placeholder('Tidak Ada'),

                TextEntry::make('social_aid_status')
                    ->label('Status Bantuan (KIP / KPS / PIP)')
                    ->getStateUsing(function (User $record): string {
                        $tags = [];
                        if ($record->is_kip_recipient) {
                            $tags[] = 'KIP' . ($record->kip_number ? " ({$record->kip_number})" : '');
                        }
                        if ($record->is_kps_recipient) {
                            $tags[] = 'KPS' . ($record->kps_number ? " ({$record->kps_number})" : '');
                        }
                        if ($record->is_pip_eligible) {
                            $tags[] = 'Layak PIP' . ($record->pip_eligible_reason ? " ({$record->pip_eligible_reason})" : '');
                        }

                        return ! empty($tags) ? implode(' · ', $tags) : 'Tidak Terdaftar';
                    }),
            ])->columns(2),

            Section::make('Perangkat Mobile (Anti-Titip Absen)')
                ->icon('heroicon-o-device-phone-mobile')
                ->description('Maks. ' . \App\Models\User::MAX_DEVICES . ' perangkat per akun')
                ->schema([
                    IconEntry::make('device_bound')
                        ->label('Status Perangkat')
                        ->getStateUsing(fn (User $record): bool => $record->hasDeviceLocked())
                        ->boolean()
                        ->trueIcon('heroicon-o-lock-closed')
                        ->falseIcon('heroicon-o-lock-open')
                        ->trueColor('success')
                        ->falseColor('warning'),

                    TextEntry::make('device_count')
                        ->label('Jumlah Perangkat')
                        ->getStateUsing(fn (User $record): string =>
                            $record->deviceCount() . ' / ' . \App\Models\User::MAX_DEVICES
                        )
                        ->badge()
                        ->color(fn (User $record): string =>
                            $record->deviceCount() >= \App\Models\User::MAX_DEVICES ? 'danger' : 'success'
                        ),

                    TextEntry::make('devices_list')
                        ->label('Device ID Terdaftar')
                        ->getStateUsing(fn (User $record): string =>
                            $record->devices()->orderByDesc('last_login_at')->get()
                                ->map(fn ($d) => '••••' . substr($d->device_id, -8)
                                    . '  (' . ($d->last_login_at?->diffForHumans() ?? '—') . ')')
                                ->join("\n") ?: '—'
                        )
                        ->fontFamily('mono')
                        ->placeholder('Belum ada perangkat terdaftar'),
                ])
                ->columns(3),
        ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereIn('role', ['siswa', 'pengelola']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordActionsColumnLabel('Aksi')
            ->recordActionsAlignment('center')
            ->columns([
                TextColumn::make('no_urut')
                    ->label('No.')
                    ->rowIndex()
                    ->alignCenter()
                    ->width('48px'),

                ViewColumn::make('photo')
                    ->label('Foto')
                    ->view('filament.tables.columns.photo-lightbox')
                    ->alignCenter()
                    ->width('64px')
                    ->disabledClick(),

                TextColumn::make('name')
                    ->label('Nama')
                    ->searchable(['name', 'email'])
                    ->sortable()
                    ->wrap()
                    ->lineClamp(2)
                    ->width('260px')
                    ->description(fn (User $record): ?HtmlString => $record->email
                        ? new HtmlString(Blade::render(
                            '<x-filament::badge color="info" size="xs">{{ $email }}</x-filament::badge>',
                            ['email' => $record->email],
                        ))
                        : null
                    ),

                TextColumn::make('phone')
                    ->label('No. HP Siswa')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable()
                    ->wrap()
                    ->width('130px'),

                TextColumn::make('parent_phone')
                    ->label('No. HP Ortu (Login)')
                    ->placeholder('—')
                    ->searchable()
                    ->copyable()
                    ->description(fn (User $record): ?string => $record->parent_name ?: null)
                    ->toggleable()
                    ->wrap()
                    ->width('140px'),

                TextColumn::make('role')
                    ->label('Role')
                    ->badge()
                    ->width('110px')
                    ->color(fn (string $state) => match ($state) {
                        'admin'           => 'danger',
                        'guru'            => 'warning',
                        'siswa'           => 'success',
                        'pengelola' => 'primary',
                        default           => 'gray',
                    })
                    ->formatStateUsing(fn ($state) => match ($state) {
                        'admin'           => 'Admin',
                        'guru'            => 'Guru',
                        'siswa'           => 'Siswa',
                        'pengelola' => 'Siswa Pengelola',
                        default           => $state,
                    }),

                TextColumn::make('schoolClass.name')
                    ->label('Kelas')
                    ->placeholder('—')
                    ->wrap()
                    ->width('90px'),

                TextColumn::make('nisn_nip')
                    ->label('NISN / NIP')
                    ->getStateUsing(fn (User $record): ?string => match ($record->role) {
                        'guru'                       => $record->nip,
                        'siswa', 'pengelola'   => $record->nisn ?? $record->nis,
                        default                      => null,
                    })
                    ->placeholder('—')
                    ->searchable(query: fn ($query, string $search) => $query
                        ->where('nisn', 'like', "%{$search}%")
                        ->orWhere('nis',  'like', "%{$search}%")
                        ->orWhere('nip',  'like', "%{$search}%"))
                    ->copyable()
                    ->fontFamily('mono')
                    ->color(function (User $record): ?string {
                        if (in_array($record->role, ['siswa', 'pengelola'], true)) {
                            $val = trim((string) ($record->nisn ?? $record->nis));
                            if (strlen($val) > 0 && strlen($val) < 10) {
                                return 'danger';
                            }
                        }
                        return null;
                    })
                    ->extraAttributes(function (User $record): array {
                        if (in_array($record->role, ['siswa', 'pengelola'], true)) {
                            $val = trim((string) ($record->nisn ?? $record->nis));
                            if (strlen($val) > 0 && strlen($val) < 10) {
                                return [
                                    'class' => 'font-bold text-danger-600 dark:text-danger-400',
                                    'title' => '⚠️ NISN kurang dari 10 digit (' . strlen($val) . ' digit)',
                                ];
                            }
                        }
                        return [];
                    })
                    ->width('130px')
                    ->description(function (User $record): ?string {
                        if ($record->role === 'guru') return 'NIP';
                        $val = trim((string) ($record->nisn ?? $record->nis));
                        $type = $record->nisn ? 'NISN' : 'NIS';
                        if (in_array($record->role, ['siswa', 'pengelola'], true) && strlen($val) > 0 && strlen($val) < 10) {
                            return "{$type} (⚠️ " . strlen($val) . " digit)";
                        }
                        return $type;
                    }),

                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d M Y')
                    ->sortable()
                    ->width('100px')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('nisn_length')
                    ->label('Validasi Digit NISN')
                    ->options([
                        'invalid_9' => '⚠️ NISN 9 Digit (Kurang 0 di Depan)',
                        'less_10'   => '⚠️ Semua NISN < 10 Digit',
                        'valid_10'  => '✅ NISN Valid (10 Digit)',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'invalid_9' => $query->whereIn('role', ['siswa', 'pengelola'])
                                                 ->whereRaw('LENGTH(TRIM(nisn)) = 9'),
                            'less_10'   => $query->whereIn('role', ['siswa', 'pengelola'])
                                                 ->whereRaw('LENGTH(TRIM(nisn)) > 0 AND LENGTH(TRIM(nisn)) < 10'),
                            'valid_10'  => $query->whereIn('role', ['siswa', 'pengelola'])
                                                 ->whereRaw('LENGTH(TRIM(nisn)) >= 10'),
                            default     => $query,
                        };
                    }),

                SelectFilter::make('role')
                    ->label('Tipe Siswa')
                    ->options([
                        'siswa'           => 'Siswa',
                        'pengelola' => 'Siswa Pengelola',
                    ]),

                SelectFilter::make('grade')
                    ->label('Filter Per Angkatan')
                    ->options([
                        'X'   => 'Angkatan / Kelas X',
                        'XI'  => 'Angkatan / Kelas XI',
                        'XII' => 'Angkatan / Kelas XII',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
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

                        return $query->whereHas('schoolClass', function (Builder $q) use ($grades, $prefix) {
                            $q->where(function (Builder $sub) use ($grades, $prefix) {
                                $sub->whereIn('grade', $grades)
                                    ->orWhere('name', 'like', $prefix . '%');
                            });
                        });
                    }),

                SelectFilter::make('class_id')
                    ->label('Filter Kelas')
                    ->relationship('schoolClass', 'name'),

                TernaryFilter::make('device_bound')
                    ->label('Status Perangkat')
                    ->nullable()
                    ->trueLabel('Terdaftar')
                    ->falseLabel('Belum Terdaftar')
                    ->queries(
                        true:  fn (Builder $q) => $q->whereHas('devices'),
                        false: fn (Builder $q) => $q->whereDoesntHave('devices'),
                        blank: fn (Builder $q) => $q,
                    ),

                SelectFilter::make('bantuan_sosial')
                    ->label('Program Bantuan / Khusus')
                    ->options([
                        'kip'           => 'Penerima KIP',
                        'kps'           => 'Penerima KPS / PKH',
                        'pip'           => 'Layak PIP',
                        'special_needs' => 'Berkebutuhan Khusus',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'kip'           => $query->where('is_kip_recipient', true),
                            'kps'           => $query->where('is_kps_recipient', true),
                            'pip'           => $query->where('is_pip_eligible', true),
                            'special_needs' => $query->whereNotNull('special_needs')->where('special_needs', '!=', ''),
                            default         => $query,
                        };
                    }),
            ])
            ->recordActions([
                ViewAction::make()
                    ->iconButton()
                    ->tooltip('Lihat Detail Siswa')
                    ->visible(fn (User $record): bool => in_array($record->role, ['siswa', 'pengelola'])),

                Action::make('downloadStudentCard')
                    ->label('Kartu Pelajar')
                    ->icon('heroicon-o-identification')
                    ->color('info')
                    ->iconButton()
                    ->tooltip('Cetak / Unduh Kartu Pelajar Digital (Barcode/QR)')
                    ->visible(fn (User $record): bool => in_array($record->role, ['siswa', 'pengelola']))
                    ->url(fn (User $record): string => route('admin.student-card.download', $record->id))
                    ->openUrlInNewTab(),

                Action::make('printBukuInduk')
                    ->label('Buku Induk')
                    ->icon('heroicon-o-printer')
                    ->color('success')
                    ->iconButton()
                    ->tooltip('Cetak Buku Induk Siswa (A4)')
                    ->visible(fn (User $record): bool => in_array($record->role, ['siswa', 'pengelola']))
                    ->url(fn (User $record): string => route('admin.buku-induk.print', $record->id))
                    ->openUrlInNewTab(),

                EditAction::make()
                    ->iconButton()
                    ->tooltip('Edit Data Siswa'),

                Action::make('manageParentAccount')
                    ->label('Akun Ortu')
                    ->icon('heroicon-o-user-group')
                    ->color('info')
                    ->iconButton()
                    ->tooltip('Kelola No HP Ortu (Username) & Password Akun Ortu')
                    ->visible(fn (User $record): bool => in_array($record->role, ['siswa', 'pengelola']))
                    ->modalHeading(fn (User $record): string => "Kelola Akun Orang Tua: {$record->name}")
                    ->modalDescription(fn (User $record): string => "Atur nomor HP orang tua yang digunakan sebagai Username & Password login di aplikasi SIMAK DOSMAN (Web & Mobile).")
                    ->modalSubmitActionLabel('Simpan Akun Ortu')
                    ->form([
                        TextInput::make('parent_name')
                            ->label('Nama Orang Tua / Wali')
                            ->default(fn (User $record): ?string => $record->parent_name)
                            ->placeholder('Contoh: I Made Sudarma'),

                        TextInput::make('parent_phone')
                            ->label('Nomor HP Orang Tua (Username Login)')
                            ->default(fn (User $record): ?string => $record->parent_phone)
                            ->tel()
                            ->required()
                            ->placeholder('Contoh: 081234567890')
                            ->helperText('Nomor HP ini digunakan orang tua saat login. Password default sama dengan nomor HP ini.'),

                        Toggle::make('custom_password_toggle')
                            ->label('Ubah Password Manual (Opsional)')
                            ->default(false)
                            ->live()
                            ->helperText('Secara default password akun orang tua otomatis sama dengan No HP. Aktifkan saklar ini hanya jika ingin membuat password kustom.'),

                        TextInput::make('new_password')
                            ->label('Password Kustom Akun Ortu')
                            ->password()
                            ->revealable()
                            ->autocomplete('new-password')
                            ->extraInputAttributes(['autocomplete' => 'new-password'])
                            ->visible(fn (Get $get): bool => (bool) $get('custom_password_toggle'))
                            ->required(fn (Get $get): bool => (bool) $get('custom_password_toggle'))
                            ->minLength(6)
                            ->helperText('Minimal 6 karakter.'),
                    ])
                    ->action(function (User $record, array $data): void {
                        $parentName           = trim($data['parent_name'] ?? '');
                        $parentPhone          = trim($data['parent_phone'] ?? '');
                        $customPasswordToggle = (bool) ($data['custom_password_toggle'] ?? false);
                        $newPassword          = trim($data['new_password'] ?? '');

                        $record->update([
                            'parent_name'  => $parentName ?: null,
                            'parent_phone' => $parentPhone ?: null,
                        ]);

                        // Sinkronkan akun orang tua
                        $normalized = \App\Services\OrangtuaSyncService::normalizePhone($parentPhone);
                        if ($normalized) {
                            $parent = \App\Models\User::where('role', 'orangtua')->where('phone', $normalized)->first();
                            if ($parent) {
                                if ($parentName && ($parent->name === 'Orangtua ' . $record->name || empty($parent->name))) {
                                    $parent->update(['name' => $parentName]);
                                }
                                if ($customPasswordToggle && filled($newPassword)) {
                                    $parent->update([
                                        'password'             => Hash::make($newPassword),
                                        'must_change_password' => false,
                                    ]);
                                }
                            }
                        }

                        Notification::make()
                            ->title("Akun Orang Tua {$record->name} berhasil diperbarui.")
                            ->body("Username Login: {$parentPhone}" . (filled($newPassword) ? " | Password kustom telah disimpan." : " | Password default: sama dengan Nomor HP."))
                            ->success()
                            ->send();
                    }),

                Action::make('padSingleNisn')
                    ->label('Fix NISN (+0)')
                    ->icon('heroicon-o-plus-circle')
                    ->color('warning')
                    ->iconButton()
                    ->visible(fn (User $record): bool => in_array($record->role, ['siswa', 'pengelola']) && strlen(trim((string) $record->nisn)) === 9)
                    ->tooltip('Tambah 0 di depan NISN (menjadi 10 digit)')
                    ->requiresConfirmation()
                    ->modalHeading('Tambahkan angka 0 di depan NISN?')
                    ->modalDescription(fn (User $record): string => "Ubah NISN '{$record->nisn}' milik {$record->name} menjadi '0{$record->nisn}' (10 digit)?")
                    ->action(function (User $record): void {
                        $oldNisn = trim((string) $record->nisn);
                        $newNisn = '0' . $oldNisn;
                        $record->update(['nisn' => $newNisn]);
                        Notification::make()
                            ->title("NISN {$record->name} berhasil diubah ke 10 digit: {$newNisn}.")
                            ->success()
                            ->send();
                    }),

                Action::make('resetDevice')
                    ->label('Reset Perangkat')
                    ->icon(fn (User $record): string => $record->hasDeviceLocked()
                        ? 'heroicon-o-lock-closed'
                        : 'heroicon-o-lock-open'
                    )
                    ->color(fn (User $record): string => $record->hasDeviceLocked() ? 'warning' : 'gray')
                    ->iconButton()
                    ->disabled(fn (User $record): bool => ! $record->hasDeviceLocked())
                    ->tooltip(fn (User $record): string => $record->hasDeviceLocked()
                        ? 'Reset perangkat (' . $record->deviceCount() . '/' . \App\Models\User::MAX_DEVICES . ')'
                        : 'Belum ada perangkat terdaftar'
                    )
                    ->requiresConfirmation()
                    ->modalHeading('Reset Semua Perangkat?')
                    ->modalDescription(fn (User $record): string => sprintf(
                        '%s terdaftar di %d perangkat. Semua akan dihapus dan token dicabut.',
                        $record->name, $record->deviceCount(),
                    ))
                    ->modalSubmitActionLabel('Ya, Reset Semua')
                    ->action(function (User $record): void {
                        $count = $record->deviceCount();
                        $record->resetDevices();
                        Notification::make()
                            ->title("{$record->name}: {$count} perangkat direset.")
                            ->success()
                            ->send();
                    }),

                Action::make('deletePhoto')
                    ->label('Hapus Foto Profil')
                    ->icon('heroicon-o-photo')
                    ->color('danger')
                    ->iconButton()
                    ->visible(fn (User $record): bool => ! empty($record->photo))
                    ->tooltip('Hapus Foto Profil Siswa (Reset ke default)')
                    ->requiresConfirmation()
                    ->modalHeading('Hapus Foto Profil Siswa?')
                    ->modalDescription(fn (User $record): string => "Apakah Anda yakin ingin menghapus foto profil milik '{$record->name}'? Foto yang melanggar aturan akan dihapus dan dikembalikan ke avatar standar UI-Avatars.")
                    ->action(function (User $record): void {
                        if ($record->photo && \Illuminate\Support\Facades\Storage::disk('public')->exists($record->photo)) {
                            \Illuminate\Support\Facades\Storage::disk('public')->delete($record->photo);
                        }
                        $record->update(['photo' => null]);
                        Notification::make()
                            ->title("Foto profil {$record->name} berhasil dihapus.")
                            ->success()
                            ->send();
                    }),

                DeleteAction::make()
                    ->iconButton()
                    ->tooltip('Hapus Siswa')
                    ->modalHeading('Hapus Data Siswa Ini?'),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('bulk_reset_password')
                        ->label('Reset Password Terpilih (Sesuai NISN/NIP/HP)')
                        ->icon('heroicon-o-key')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Reset Password Akun Terpilih?')
                        ->modalDescription('Password seluruh akun terpilih akan diubah ke default (NISN untuk Siswa, NIP untuk Guru, No. HP untuk Orangtua) dan pengguna WAJIB mengganti password saat login.')
                        ->action(function (Collection $records): void {
                            $resetCount = 0;
                            foreach ($records as $user) {
                                if ($user->role === 'admin' || $user->email === 'playstore.demo@sims.sch.id') {
                                    continue;
                                }

                                $newPasswordRaw = null;
                                if (in_array($user->role, ['siswa', 'pengelola'], true)) {
                                    $newPasswordRaw = trim((string) ($user->nisn ?? $user->nis ?? $user->username));
                                } elseif ($user->role === 'guru') {
                                    $newPasswordRaw = trim((string) ($user->nip ?? $user->username));
                                } elseif ($user->role === 'orangtua') {
                                    $newPasswordRaw = trim((string) $user->phone);
                                }

                                if (filled($newPasswordRaw)) {
                                    $user->update([
                                        'password'             => Hash::make($newPasswordRaw),
                                        'must_change_password' => true,
                                    ]);
                                    $user->resetDevices();
                                    $resetCount++;
                                }
                            }

                            Notification::make()
                                ->title("Password {$resetCount} akun terpilih berhasil direset & ditandai wajib ganti password.")
                                ->success()
                                ->send();
                        }),
                    BulkAction::make('pad_nisn_zeros')
                        ->label('Fix NISN 9 Digit (Tambahkan 0 di Depan)')
                        ->icon('heroicon-o-sparkles')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Perbaiki NISN 9 Digit Terpilih?')
                        ->modalDescription('Semua siswa terpilih yang memiliki NISN 9 digit akan ditambahkan angka 0 di depan secara otomatis menjadi 10 digit.')
                        ->action(function (Collection $records): void {
                            $fixedCount = 0;
                            foreach ($records as $record) {
                                if (in_array($record->role, ['siswa', 'pengelola'], true) && $record->nisn) {
                                    $val = trim((string) $record->nisn);
                                    if (strlen($val) === 9) {
                                        $record->update(['nisn' => '0' . $val]);
                                        $fixedCount++;
                                    }
                                }
                            }
                            Notification::make()
                                ->title("{$fixedCount} NISN siswa berhasil diperbaiki (ditambahkan 0 di depan).")
                                ->success()
                                ->send();
                        }),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('name')
            ->defaultPaginationPageOption(100)
            ->paginationPageOptions([10, 25, 50, 100, 200]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit'   => Pages\EditUser::route('/{record}/edit'),
            'view'   => Pages\ViewUser::route('/{record}'),
        ];
    }
}
