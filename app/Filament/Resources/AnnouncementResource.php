<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AnnouncementResource\Pages;
use App\Filament\Support\AdminAccess;
use App\Models\Announcement;
use App\Models\SchoolClass;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class AnnouncementResource extends Resource
{
    protected static ?string $model = Announcement::class;

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-megaphone';
    protected static string|\UnitEnum|null   $navigationGroup = 'Humas & Dokumen';
    protected static ?string                 $navigationLabel = 'Pengumuman';
    protected static ?string                 $modelLabel       = 'Pengumuman';
    protected static ?string                 $pluralModelLabel = 'Pengumuman Sekolah';
    protected static ?int                    $navigationSort   = 1;

    public static function canAccess(): bool { return AdminAccess::can('Humas'); }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')
                ->label('Judul Pengumuman')
                ->required()
                ->maxLength(255)
                ->placeholder('Contoh: Pengumuman Hari Libur Nasional')
                ->columnSpanFull(),

            RichEditor::make('body')
                ->label('Isi / Deskripsi Pengumuman (Teks Kaya)')
                ->required()
                ->hintActions([
                    Action::make('pasteHtml')
                        ->label('</> Paste / Edit HTML')
                        ->icon('heroicon-m-code-bracket')
                        ->color('primary')
                        ->tooltip('Klik untuk menempelkan atau mengedit kode HTML secara langsung')
                        ->modalHeading('Edit / Paste Kode HTML Pengumuman')
                        ->modalDescription('Anda dapat menempelkan kode HTML di sini agar isi pengumuman langsung terformat rapi dengan heading, list, dan link.')
                        ->modalSubmitActionLabel('Terapkan ke Editor')
                        ->form([
                            Textarea::make('html_content')
                                ->label('Kode HTML')
                                ->rows(15)
                                ->placeholder('<p>Tulis atau paste kode HTML di sini...</p>')
                                ->default(fn (Get $get) => $get('body'))
                                ->required(),
                        ])
                        ->action(function (array $data, Set $set) {
                            $set('body', $data['html_content']);
                        }),
                    Action::make('insertSasTemplate')
                        ->label('📋 Sisipkan Format SAS')
                        ->icon('heroicon-m-clipboard-document-check')
                        ->color('success')
                        ->tooltip('Klik untuk otomatis memasukkan format rapi pengumuman persiapan SAS dan panduan ganti email')
                        ->requiresConfirmation()
                        ->modalHeading('Gunakan Draf Format Pengumuman SAS?')
                        ->modalDescription('Isi teks editor akan diganti dengan format rapi resmi persiapan SAS beserta panduan penggantian email Web & HP.')
                        ->modalSubmitActionLabel('Ya, Sisipkan')
                        ->action(function (Set $set) {
                            $sasHtml = '<p>Kepada Seluruh Siswa/i SMA Negeri 1 Gianyar,</p>' .
                                '<p>Dalam rangka persiapan pelaksanaan <strong>Sumatif Akhir Semester (SAS)</strong> serta sinkronisasi akun ujian online (Dosman Exam / Moodle), seluruh siswa <strong>DIWAJIBKAN</strong> untuk memperbarui alamat email pribadi masing-masing dengan ketentuan berikut:</p>' .
                                '<p><strong>CARA PENGGANTIAN EMAIL (PILIH SALAH SATU):</strong></p>' .
                                '<p>🌐 <strong>CARA 1: MELALUI WEB (BISA LANGSUNG / SEGERA)</strong></p>' .
                                '<ul>' .
                                '<li>Jika ingin segera mengubah email tanpa menunggu update aplikasi, langsung buka portal Web: <a href="https://sims.sman1-gianyar.sch.id/siswa/profile" target="_blank"><strong>https://sims.sman1-gianyar.sch.id/siswa/profile</strong></a></li>' .
                                '<li>Login menggunakan akun pribadi masing-masing (NISN &amp; Password Anda).</li>' .
                                '<li>Pada kartu profil tepat di bawah nama Anda, klik tombol <strong>"Ubah Email"</strong>.</li>' .
                                '<li>Masukkan alamat email aktif (disarankan Gmail) lalu klik <strong>"Simpan Email"</strong>.</li>' .
                                '</ul>' .
                                '<p>📱 <strong>CARA 2: MELALUI APLIKASI DI HP (HARUS UPDATE DULU)</strong></p>' .
                                '<ul>' .
                                '<li>Jika ingin mengubah melalui aplikasi HP, <strong>WAJIB update aplikasi SIMAK DOSMAN</strong> terlebih dahulu di Google Play Store (khusus Android) ke versi terbaru.</li>' .
                                '<li>Setelah di-update, buka aplikasi SIMAK DOSMAN &rarr; menu <strong>"Profil"</strong> &rarr; klik <strong>"Ubah Email"</strong> di bawah nama Anda.</li>' .
                                '<li><em>Bagi pengguna iOS (iPhone), silakan gunakan <strong>CARA 1 (Web)</strong> terlebih dahulu karena aplikasi iOS masih dalam proses peninjauan App Store.</em></li>' .
                                '</ul>' .
                                '<p>⏰ <strong>BATAS AKHIR PENGISIAN &amp; PENGGANTIAN EMAIL:</strong></p>' .
                                '<p><strong>Hari Jumat, 13 November 2026 — Pukul 12.00 Siang (WITA)</strong></p>' .
                                '<p>Mohon dipastikan email pribadi aktif sudah tersimpan sebelum batas waktu di atas agar tidak mengalami kendala akun saat pelaksanaan SAS berlangsung.</p>' .
                                '<p>Terima kasih atas kerja sama dan kedisiplinannya.</p>' .
                                '<p>Salam,<br><strong>Tim IT &amp; Kurikulum SMAN 1 Gianyar</strong></p>';

                            $set('body', $sasHtml);
                        }),
                ])
                ->toolbarButtons([
                    'bold',
                    'italic',
                    'underline',
                    'strike',
                    'link',
                    'h1',
                    'h2',
                    'h3',
                    'alignStart',
                    'alignCenter',
                    'alignEnd',
                    'blockquote',
                    'codeBlock',
                    'bulletList',
                    'orderedList',
                    'table',
                    'undo',
                    'redo',
                ])
                ->placeholder('Tulis pengumuman dengan format teks kaya (tebal, miring, daftar, tabel, link)...')
                ->columnSpanFull(),

            FileUpload::make('image')
                ->label('Gambar / Poster Pengumuman (Opsional)')
                ->disk('public')
                ->visibility('public')
                ->image()
                ->directory('announcements')
                ->nullable()
                ->helperText('Format JPG/PNG/WebP, maksimal 5MB. Gambar ini akan tampil di modal pop-up.')
                ->columnSpanFull(),

            Select::make('target')
                ->label('Target Sasaran')
                ->options([
                    'all'   => 'Semua Pengguna (Siswa & Guru)',
                    'siswa' => 'Khusus Siswa',
                    'guru'  => 'Khusus Guru',
                ])
                ->default('all')
                ->required(),

            Select::make('target_class_ids')
                ->label('Target Kelas Spesifik (Opsional)')
                ->multiple()
                ->options(SchoolClass::pluck('name', 'id'))
                ->placeholder('— Pilih Kelas (Biarkan kosong jika semua kelas) —')
                ->searchable(),

            Toggle::make('is_active')
                ->label('Status Aktif')
                ->default(true)
                ->helperText('Jika nonaktif, pengumuman tidak akan tampil di web/app.'),

            Toggle::make('show_as_modal')
                ->label('Tampilkan Pop-Up Modal (15 Detik)')
                ->default(true)
                ->helperText('Jika aktif, pengumuman akan meletup otomatis saat siswa membuka aplikasi/dashboard.'),

            Toggle::make('is_pinned')
                ->label('Sematkan di Atas (Pin)')
                ->default(false),

            DateTimePicker::make('published_at')
                ->label('Tanggal & Waktu Rilis')
                ->default(now())
                ->native(false)
                ->required(),

            DateTimePicker::make('expires_at')
                ->label('Tanggal Berakhir (Opsional)')
                ->native(false)
                ->nullable()
                ->after('published_at')
                ->helperText('Pengumuman otomatis berhenti tampil setelah tanggal ini.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('image')
                    ->label('Foto')
                    ->disk('public')
                    ->width(48)
                    ->height(48)
                    ->defaultImageUrl(asset('img/logo_sekolah.png'))
                    ->square()
                    ->extraImgAttributes(['class' => 'cursor-pointer hover:scale-110 transition-all rounded-lg shadow-xs'])
                    ->tooltip('Klik untuk perbesar foto pengumuman')
                    ->action(
                        Action::make('preview_image')
                            ->modalHeading(fn (Announcement $record): string => 'Foto Pengumuman: ' . $record->title)
                            ->modalContent(fn (Announcement $record) => view('filament.components.image-preview-modal', [
                                'imageUrl' => $record->image_url ?: asset('img/logo_sekolah.png'),
                                'title'    => $record->title,
                                'body'     => $record->body,
                            ]))
                            ->modalSubmitAction(false)
                            ->modalCancelActionLabel('Tutup')
                    ),

                TextColumn::make('title')
                    ->label('Judul Pengumuman')
                    ->searchable()
                    ->weight('semibold')
                    ->limit(45),

                TextColumn::make('target')
                    ->label('Target')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match($state) {
                        'siswa' => 'Khusus Siswa',
                        'guru'  => 'Khusus Guru',
                        default => 'Semua',
                    })
                    ->color(fn (string $state): string => match($state) {
                        'siswa' => 'info',
                        'guru'  => 'warning',
                        default => 'success',
                    }),

                IconColumn::make('is_active')
                    ->label('Aktif')
                    ->boolean(),

                IconColumn::make('show_as_modal')
                    ->label('Modal Pop-Up')
                    ->boolean(),

                IconColumn::make('is_pinned')
                    ->label('Pin')
                    ->boolean(),

                TextColumn::make('published_at')
                    ->label('Tanggal Dipublikasikan')
                    ->dateTime('d M Y, H:i')
                    ->sortable(),
            ])
            ->defaultSort('published_at', 'desc')
            ->filters([
                SelectFilter::make('target')
                    ->label('Target')
                    ->options(['all' => 'Semua', 'siswa' => 'Siswa', 'guru' => 'Guru']),
            ])
            ->actions([
                Action::make('preview')
                    ->label('Review Tampilan')
                    ->icon('heroicon-o-eye')
                    ->color('info')
                    ->tooltip('Lihat simulasi tampilan pengumuman (Pop-Up & Detail)')
                    ->modalHeading(fn (Announcement $record): string => 'Review Tampilan: ' . $record->title)
                    ->modalWidth('3xl')
                    ->modalContent(fn (Announcement $record) => view('filament.components.announcement-preview-modal', [
                        'announcement' => $record,
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup'),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->bulkActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListAnnouncements::route('/'),
            'create' => Pages\CreateAnnouncement::route('/create'),
            'edit'   => Pages\EditAnnouncement::route('/{record}/edit'),
        ];
    }
}
