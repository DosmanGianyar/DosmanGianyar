<?php

namespace App\Filament\Pages;

use App\Filament\Support\AdminAccess;
use App\Models\AppSetting;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class MobileVersionSettingPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-device-phone-mobile';
    protected static string|\UnitEnum|null   $navigationGroup = 'Pengaturan & Sistem';
    protected static ?string                 $navigationLabel = 'Versi Aplikasi (Android & iOS)';
    protected static ?string                 $title           = 'Pengaturan Versi & Force Update Aplikasi';
    protected static ?int                    $navigationSort  = 1;

    public static function canAccess(): bool
    {
        return AdminAccess::can('Manajemen User');
    }

    protected string $view = 'filament.pages.mobile-version-setting';

    public ?array $data = [];

    public function mount(): void
    {
        // Sinkronkan otomatis versi terbaru dari mobile/pubspec.yaml ke riwayat dropdown
        self::syncPubspecVersionToHistory();

        $legacyForce  = (bool) AppSetting::get('force_mobile_update', config('sims.force_android_update', true));
        $legacyMin    = (string) AppSetting::get('min_mobile_version', config('sims.min_android_version', '1.6.3'));
        $legacyLatest = (string) AppSetting::get('latest_mobile_version', config('sims.latest_android_version', '1.6.4'));

        $this->data = [
            // Android
            'force_android_update'   => (bool) AppSetting::get('force_android_update', $legacyForce),
            'min_android_version'    => (string) AppSetting::get('min_android_version', $legacyMin),
            'latest_android_version' => (string) AppSetting::get('latest_android_version', $legacyLatest),
            'play_store_url'         => (string) AppSetting::get('play_store_url', config('sims.play_store_url', 'https://play.google.com/store/apps/details?id=com.sman1gianyar.sims_mobile')),

            // iOS
            'force_ios_update'   => (bool) AppSetting::get('force_ios_update', config('sims.force_ios_update', false)),
            'min_ios_version'    => (string) AppSetting::get('min_ios_version', config('sims.min_ios_version', '1.6.0')),
            'latest_ios_version' => (string) AppSetting::get('latest_ios_version', config('sims.latest_ios_version', $legacyLatest)),
            'app_store_url'      => (string) AppSetting::get('app_store_url', config('sims.app_store_url', 'https://apps.apple.com/')),

            // Pesan umum
            'mobile_update_title'   => (string) AppSetting::get('mobile_update_title', 'Pembaruan Aplikasi Wajib'),
            'mobile_update_message' => (string) AppSetting::get('mobile_update_message', 'Versi baru aplikasi SIMAK DOSMAN telah tersedia. Anda wajib memperbarui aplikasi ke versi terbaru untuk dapat melanjutkan penggunaan aplikasi.'),
        ];
    }

    /**
     * Membaca mobile/pubspec.yaml (format: version: 1.6.4+2046) dan menambahkannya
     * otomatis ke daftar pilihan dropdown jika belum tercatat.
     */
    public static function syncPubspecVersionToHistory(): ?array
    {
        $pubspecPath = base_path('mobile/pubspec.yaml');
        if (! is_file($pubspecPath)) {
            return null;
        }
        $content = @file_get_contents($pubspecPath);
        if (! is_string($content)) {
            return null;
        }
        if (! preg_match('/^\s*version:\s*([0-9]+\.[0-9]+\.[0-9]+)(?:\+([0-9]+))?/m', $content, $m)) {
            return null;
        }

        $ver   = trim($m[1]);
        $build = isset($m[2]) && $m[2] !== '' ? trim($m[2]) : null;
        $label = $build ? "v{$ver} (Build {$build} • Terbaru di Kode)" : "v{$ver}";

        $history = self::getStoredHistory();
        if (! isset($history[$ver]) || ($build && ! str_contains((string) $history[$ver], $build))) {
            $history[$ver] = $label;
            AppSetting::set('mobile_release_history', json_encode($history, JSON_UNESCAPED_UNICODE));
        }

        return ['version' => $ver, 'build' => $build, 'label' => $label];
    }

    /**
     * @return array<string, string>
     */
    public static function getStoredHistory(): array
    {
        $raw = (string) AppSetting::get('mobile_release_history', '{}');
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Menggabungkan seluruh versi (config, riwayat build AAB/IPA, pubspec.yaml, dan nilai aktif)
     * menjadi opsi dropdown terurut dari versi terbaru ke terlama.
     *
     * @return array<string, string>
     */
    public function getVersionOptions(): array
    {
        $options = [];

        // 1. Versi bawaan dari config/sims.php
        $known = config('sims.known_versions', []);
        if (is_array($known)) {
            foreach ($known as $ver => $label) {
                $v = ltrim(trim((string) $ver), 'vV');
                if ($v !== '') {
                    $options[$v] = (string) $label;
                }
            }
        }

        // 2. Versi dari riwayat build yang tersimpan di DB (termasuk hasil build AAB & pubspec.yaml)
        foreach (self::getStoredHistory() as $ver => $label) {
            $v = ltrim(trim((string) $ver), 'vV');
            if ($v !== '') {
                $options[$v] = (string) $label;
            }
        }

        // 3. Pastikan nilai yang sedang dipilih selalu ada di dropdown
        foreach (['min_android_version', 'latest_android_version', 'min_ios_version', 'latest_ios_version'] as $field) {
            $val = ltrim(trim((string) ($this->data[$field] ?? '')), 'vV');
            if ($val !== '' && ! isset($options[$val])) {
                $options[$val] = "v{$val}";
            }
        }

        // Urutkan dari versi paling baru ke paling lama
        uksort($options, static fn (string $a, string $b): int => version_compare($b, $a));

        return $options;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add_version')
                ->label('Tambah Versi Build ke Dropdown')
                ->icon('heroicon-o-plus-circle')
                ->color('gray')
                ->form([
                    TextInput::make('version')
                        ->label('Nomor Versi (X.Y.Z)')
                        ->placeholder('Contoh: 1.6.5')
                        ->regex('/^\d+\.\d+\.\d+$/')
                        ->required(),
                    TextInput::make('build_number')
                        ->label('Nomor Build (Opsional)')
                        ->placeholder('Contoh: 2047'),
                    TextInput::make('note')
                        ->label('Catatan Singkat (Opsional)')
                        ->placeholder('Contoh: Rilis Play Store / App Store'),
                ])
                ->action(function (array $data): void {
                    $ver   = ltrim(trim((string) $data['version']), 'vV');
                    $build = trim((string) ($data['build_number'] ?? ''));
                    $note  = trim((string) ($data['note'] ?? ''));

                    $meta = array_filter([
                        $build !== '' ? "Build {$build}" : null,
                        $note !== '' ? $note : null,
                    ]);
                    $label = $meta ? "v{$ver} (" . implode(' • ', $meta) . ')' : "v{$ver}";

                    $history = self::getStoredHistory();
                    $history[$ver] = $label;
                    AppSetting::set('mobile_release_history', json_encode($history, JSON_UNESCAPED_UNICODE));

                    Notification::make()
                        ->title('Versi Ditambahkan ke Dropdown')
                        ->body("{$label} kini tersedia di pilihan dropdown Android & iOS.")
                        ->success()
                        ->send();
                }),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Android (Google Play Store)')
                    ->description('Kontrol versi minimal & paksa update khusus untuk pengguna HP Android. Versi build AAB terbaru otomatis ditambahkan ke dropdown.')
                    ->schema([
                        Toggle::make('force_android_update')
                            ->label('Aktifkan Paksa Update Android')
                            ->helperText('Jika aktif, HP Android dengan versi di bawah Versi Minimal Wajib Android akan diminta update ke Play Store.')
                            ->default(true),
                        Grid::make(2)
                            ->schema([
                                Select::make('min_android_version')
                                    ->label('Versi Minimal Wajib Android')
                                    ->helperText('Klik untuk memilih versi minimal yang diizinkan masuk di Android.')
                                    ->options(fn (): array => $this->getVersionOptions())
                                    ->searchable()
                                    ->required(),
                                Select::make('latest_android_version')
                                    ->label('Versi Terbaru Android (Play Store)')
                                    ->helperText('Versi yang saat ini sudah live di Google Play Store.')
                                    ->options(fn (): array => $this->getVersionOptions())
                                    ->searchable()
                                    ->required(),
                            ]),
                        TextInput::make('play_store_url')
                            ->label('URL Google Play Store')
                            ->required()
                            ->url(),
                    ]),

                Section::make('iOS (Apple App Store)')
                    ->description('Kontrol versi minimal & paksa update khusus untuk pengguna iPhone / iPad. Terpisah dari Android agar tidak memblokir pengguna iOS saat versi App Store masih menunggu review Apple.')
                    ->schema([
                        Toggle::make('force_ios_update')
                            ->label('Aktifkan Paksa Update iOS')
                            ->helperText('Aktifkan HANYA setelah versi terbaru benar-benar sudah rilis di Apple App Store.')
                            ->default(false),
                        Grid::make(2)
                            ->schema([
                                Select::make('min_ios_version')
                                    ->label('Versi Minimal Wajib iOS')
                                    ->helperText('Klik untuk memilih versi minimal yang diizinkan masuk di iOS.')
                                    ->options(fn (): array => $this->getVersionOptions())
                                    ->searchable()
                                    ->required(),
                                Select::make('latest_ios_version')
                                    ->label('Versi Terbaru iOS (App Store)')
                                    ->helperText('Versi yang saat ini sudah live di Apple App Store.')
                                    ->options(fn (): array => $this->getVersionOptions())
                                    ->searchable()
                                    ->required(),
                            ]),
                        TextInput::make('app_store_url')
                            ->label('URL Apple App Store (iOS)')
                            ->helperText('Masukkan link resmi aplikasi SIMAK DOSMAN di App Store.')
                            ->required()
                            ->url(),
                    ]),

                Section::make('Pesan Layar Pembaruan')
                    ->schema([
                        TextInput::make('mobile_update_title')
                            ->label('Judul Layar Peringatan Update')
                            ->required(),
                        Textarea::make('mobile_update_message')
                            ->label('Pesan Peringatan Update')
                            ->rows(3)
                            ->required(),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $forceAndroid  = (bool) ($this->data['force_android_update'] ?? true);
        $minAndroid    = trim((string) ($this->data['min_android_version'] ?? '1.6.3'));
        $latestAndroid = trim((string) ($this->data['latest_android_version'] ?? '1.6.4'));

        $forceIos  = (bool) ($this->data['force_ios_update'] ?? false);
        $minIos    = trim((string) ($this->data['min_ios_version'] ?? '1.6.0'));
        $latestIos = trim((string) ($this->data['latest_ios_version'] ?? '1.6.4'));

        // Simpan Android + legacy fallback
        AppSetting::set('force_android_update', $forceAndroid);
        AppSetting::set('min_android_version', $minAndroid);
        AppSetting::set('latest_android_version', $latestAndroid);
        AppSetting::set('play_store_url', trim((string) ($this->data['play_store_url'] ?? '')));

        AppSetting::set('force_mobile_update', $forceAndroid);
        AppSetting::set('min_mobile_version', $minAndroid);
        AppSetting::set('latest_mobile_version', $latestAndroid);

        // Simpan iOS
        AppSetting::set('force_ios_update', $forceIos);
        AppSetting::set('min_ios_version', $minIos);
        AppSetting::set('latest_ios_version', $latestIos);
        AppSetting::set('app_store_url', trim((string) ($this->data['app_store_url'] ?? '')));

        // Simpan pesan
        AppSetting::set('mobile_update_title', trim((string) ($this->data['mobile_update_title'] ?? 'Pembaruan Aplikasi Wajib')));
        AppSetting::set('mobile_update_message', trim((string) ($this->data['mobile_update_message'] ?? '')));

        Notification::make()
            ->title('Pengaturan Versi Aplikasi Disimpan')
            ->body("Android min: v{$minAndroid} (" . ($forceAndroid ? 'Aktif' : 'Nonaktif') . ") • iOS min: v{$minIos} (" . ($forceIos ? 'Aktif' : 'Nonaktif') . ').')
            ->success()
            ->send();
    }
}
