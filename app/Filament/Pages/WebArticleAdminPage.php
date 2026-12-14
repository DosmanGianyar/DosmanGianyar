<?php

namespace App\Filament\Pages;

use App\Filament\Support\AdminAccess;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\WebDosmanSyncNotifier;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class WebArticleAdminPage extends Page
{
    public const SETTING_KEY = 'web_dosman_article_admin_ids';

    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-newspaper';
    protected static string|\UnitEnum|null   $navigationGroup = 'Pengaturan & Sistem';
    protected static ?string                 $navigationLabel = 'Admin Artikel Web';
    protected static ?string                 $title           = 'Admin Artikel Web (Guru)';
    protected static ?int                    $navigationSort  = 2;

    public static function canAccess(): bool
    {
        return AdminAccess::can('Manajemen User');
    }

    protected string $view = 'filament.pages.web-article-admin';

    public ?array $data = [];

    public static function getSelectedTeacherIds(): array
    {
        $raw = AppSetting::get(self::SETTING_KEY, []);
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $raw), fn (int $id) => $id > 0)));
    }

    public function mount(): void
    {
        $this->data = [
            'teacher_ids' => self::getSelectedTeacherIds(),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Pemilihan Guru Admin Artikel Website DOSMAN')
                    ->description(
                        'Guru yang dipilih di sini dapat login ke Website DOSMAN menggunakan akun guru SIMAK untuk membantu memverifikasi & mengelola semua artikel, prestasi, galeri, halaman navigasi, dan semua struktur organisasi (Sekolah, OSIS, MPK, serta seluruh Ekstrakurikuler) — tanpa akses sinkronisasi data SIMAK maupun pengaturan sistem.'
                    )
                    ->schema([
                        Select::make('teacher_ids')
                            ->label('Daftar Guru Admin Artikel Web')
                            ->multiple()
                            ->searchable()
                            ->preload()
                            ->placeholder('— Cari dan pilih satu atau beberapa guru —')
                            ->helperText('Setelah disimpan, lakukan sinkronisasi "Akun Pengelola, Pembina & Ketua" di Website DOSMAN agar hak akses langsung aktif.')
                            ->options(fn (): array => User::query()
                                ->where('role', 'guru')
                                ->orderBy('name')
                                ->get(['id', 'name', 'nip', 'email'])
                                ->mapWithKeys(function (User $u): array {
                                    $meta = trim((string) ($u->nip ?: $u->email ?: ''));
                                    return [$u->id => $meta ? "{$u->name} ({$meta})" : $u->name];
                                })
                                ->all()),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $this->data['teacher_ids'] ?? []),
            fn (int $id) => $id > 0
        )));

        AppSetting::set(self::SETTING_KEY, $ids);
        $synced = WebDosmanSyncNotifier::trigger(['reason' => 'article_admins_updated']);

        Notification::make()
            ->title('Daftar Guru Admin Artikel Web berhasil disimpan (' . count($ids) . ' guru).')
            ->body(
                $synced
                    ? 'Perubahan hak akses telah otomatis disinkronkan ke Website DOSMAN.'
                    : 'Tersimpan di SIMAK. Jika belum aktif di Web DOSMAN, jalankan Sinkronisasi SIMAK secara manual.'
            )
            ->success()
            ->send();
    }

    public function getSelectedTeachers()
    {
        $ids = self::getSelectedTeacherIds();
        if (empty($ids)) {
            return collect();
        }

        return User::query()
            ->where('role', 'guru')
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->get(['id', 'name', 'nip', 'email']);
    }
}
