<?php

namespace App\Filament\Pages;

use App\Services\DapodikSyncService;
use App\Services\DapodikWebServiceClient;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DapodikSyncPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon  = 'heroicon-o-arrow-path';
    protected static string|\UnitEnum|null   $navigationGroup = 'Pengguna & Master Data';
    protected static ?string                 $navigationLabel = 'Sinkronisasi Dapodik';
    protected static ?string                 $title           = 'Integrasi & Sinkronisasi Dapodik';
    protected static ?string                 $slug            = 'dapodik-sync';
    protected static ?int                    $navigationSort  = 6;

    public static function canAccess(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    protected string $view = 'filament.pages.dapodik-sync';

    public ?array $data = [];
    public bool $hasStoredToken = false;
    public ?array $lastConnection = null;
    public ?array $lastSync = null;

    public ?array $previewResults = null;
    public ?array $results = null;

    // ── Chunked sync progress state ──────────────────────────────────────────
    public bool   $processing        = false;
    public int    $totalRows         = 0;
    public int    $processedRows     = 0;
    public string $tempDataPath      = '';
    public int    $rombelTotal       = 0;
    public int    $classesMatched    = 0;
    public int    $classesCreated    = 0;
    public int    $homeroomUpdated   = 0;
    public array  $newClassNames     = [];
    public int    $createdCount      = 0;
    public int    $updatedCount      = 0;
    public int    $movedClassCount   = 0;
    public int    $unchangedCount    = 0;
    public int    $skippedCount      = 0;
    public array  $errorsList        = [];
    public array  $warningsList      = [];

    private const CHUNK_SIZE = 25;

    public function mount(): void
    {
        $this->refreshConfigState();
    }

    public function form(Schema $schema): Schema
    {
        $tokenHelper = $this->hasStoredToken
            ? 'Token sudah tersimpan aman (terenkripsi). Kosongkan jika tidak ingin mengganti token.'
            : 'Salin Bearer Token dari aplikasi Dapodik: Pengaturan → Web Service.';

        return $schema
            ->components([
                Section::make('Konfigurasi Koneksi Web Service Dapodik')
                    ->description('Tautkan SIMAK langsung ke Web Service lokal/jaringan Dapodik (port default 5774), sama seperti menautkan e-Rapor.')
                    ->schema([
                        TextInput::make('dapodik_url')
                            ->label('URL / IP Web Service Dapodik')
                            ->placeholder('http://192.168.1.10:5774 atau http://100.x.x.x:5774')
                            ->helperText('Masukkan alamat IP atau domain server Dapodik beserta port (umumnya :5774). Jangan sertakan /WebService.')
                            ->required()
                            ->maxLength(255),

                        TextInput::make('dapodik_npsn')
                            ->label('NPSN Sekolah')
                            ->placeholder('50102022')
                            ->helperText('8 digit Nomor Pokok Sekolah Nasional yang terdaftar di Dapodik.')
                            ->required()
                            ->maxLength(20),

                        TextInput::make('dapodik_token')
                            ->label('Token Web Service Dapodik')
                            ->password()
                            ->revealable()
                            ->placeholder($this->hasStoredToken ? '•••••••••••••••• (tersimpan aman)' : 'Tempel Bearer Token Dapodik di sini')
                            ->helperText($tokenHelper)
                            ->required(fn (): bool => ! $this->hasStoredToken)
                            ->dehydrated(true)
                            ->columnSpanFull(),

                        Toggle::make('dapodik_overwrite_contact')
                            ->label('Ikuti penuh Dapodik (timpa Email & No. HP siswa sesuai Dapodik)')
                            ->helperText('Aktif: biodata resmi, kelas, email & HP siswa di SIMAK diperbarui mengikuti Dapodik (foto & password tetap aman). Nonaktif: hanya mengisi email/HP jika masih kosong atau masih email sistem.')
                            ->default(true),

                        Toggle::make('dapodik_sync_homeroom')
                            ->label('Sinkronkan Wali Kelas otomatis dari data Rombel')
                            ->helperText('Jika aktif, nama wali kelas dari Dapodik akan dicocokkan ke akun Guru SIMAK pada masing-masing kelas.')
                            ->default(true),
                    ])
                    ->columns(2),
            ])
            ->statePath('data');
    }

    public function saveSettings(): void
    {
        $state = $this->form->getState();
        $client = app(DapodikWebServiceClient::class);

        try {
            $client->saveConfig($this->mapFormStateToClientInput($state));
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Pengaturan tidak valid')
                ->body($e->getMessage())
                ->danger()
                ->send();
            return;
        }

        $this->refreshConfigState();

        Notification::make()
            ->title('Pengaturan Dapodik tersimpan')
            ->body('Konfigurasi koneksi Web Service Dapodik berhasil disimpan.')
            ->success()
            ->send();
    }

    public function testConnection(): void
    {
        $state = $this->form->getState();
        $client = app(DapodikWebServiceClient::class);

        try {
            $client->saveConfig($this->mapFormStateToClientInput($state));
            $info = $client->testConnection();
            $this->refreshConfigState();

            Notification::make()
                ->title('Koneksi Dapodik berhasil!')
                ->body("Terhubung ke {$info['school_name']} (NPSN: {$info['npsn']}).")
                ->success()
                ->send();
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Gagal terhubung ke Dapodik')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function runPreview(): void
    {
        $state = $this->form->getState();
        $client = app(DapodikWebServiceClient::class);
        $syncService = app(DapodikSyncService::class);

        try {
            $client->saveConfig($this->mapFormStateToClientInput($state));
            $config = $client->getConfig();

            $rombelRows = $client->fetchRombonganBelajar();
            $pdRows = $client->fetchPesertaDidik();

            $this->previewResults = $syncService->preview(
                $rombelRows,
                $pdRows,
                $config['overwrite_contact'],
                $config['sync_homeroom']
            );
            $this->results = null;
            $this->refreshConfigState();

            Notification::make()
                ->title('Simulasi Preview Selesai')
                ->body("Ditemukan {$this->previewResults['pd_total']} peserta didik unik dari {$this->previewResults['rombel_total']} rombel reguler.")
                ->info()
                ->send();
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Gagal menjalankan preview')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function startSync(): void
    {
        $state = $this->form->getState();
        $client = app(DapodikWebServiceClient::class);
        $syncService = app(DapodikSyncService::class);

        try {
            $client->saveConfig($this->mapFormStateToClientInput($state));
            $config = $client->getConfig();

            $rombelRows = $client->fetchRombonganBelajar();
            $pdRows = $client->fetchPesertaDidik();

            $classSummary = $syncService->syncClasses($rombelRows, $config['sync_homeroom'], false);
            $students = $syncService->deduplicateStudents($pdRows, array_keys($classSummary['rombel_id_map']));

            $pulledNisns = [];
            $pulledNis = [];
            foreach ($students as $row) {
                $nisn = trim((string) ($row['nisn'] ?? ''));
                $nis = trim((string) ($row['nipd'] ?? $row['nis'] ?? ''));
                if ($nisn !== '') {
                    $pulledNisns[] = $nisn;
                }
                if ($nis !== '') {
                    $pulledNis[] = $nis;
                }
            }

            $tempDir = storage_path('app/temp');
            if (! is_dir($tempDir)) {
                mkdir($tempDir, 0755, true);
            }
            $tempPath = $tempDir . '/dapodik_ws_' . (auth()->id() ?? 'cli') . '.json';
            file_put_contents($tempPath, json_encode([
                'rombel_id_map'     => $classSummary['rombel_id_map'],
                'rombel_name_map'   => $classSummary['rombel_name_map'],
                'overwrite_contact' => $config['overwrite_contact'],
                'pulled_nisns'      => array_values(array_unique($pulledNisns)),
                'pulled_nis'        => array_values(array_unique($pulledNis)),
                'rows'              => $students,
            ]));

            $this->tempDataPath = $tempPath;
            $this->totalRows = count($students);
            $this->processedRows = 0;
            $this->processing = true;

            $this->rombelTotal = $classSummary['rombel_total'];
            $this->classesMatched = $classSummary['matched'];
            $this->classesCreated = $classSummary['created'];
            $this->homeroomUpdated = $classSummary['homeroom_updated'];
            $this->newClassNames = $classSummary['new_class_names'];

            $this->createdCount = 0;
            $this->updatedCount = 0;
            $this->movedClassCount = 0;
            $this->unchangedCount = 0;
            $this->skippedCount = 0;
            $this->errorsList = [];
            $this->warningsList = $classSummary['warnings'];
            $this->previewResults = null;
            $this->results = null;

            if ($this->totalRows === 0) {
                $this->finishSync();
            }
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Gagal memulai sinkronisasi Dapodik')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function processChunk(): void
    {
        if (! $this->processing || ! $this->tempDataPath || ! file_exists($this->tempDataPath)) {
            return;
        }

        $stored = json_decode((string) file_get_contents($this->tempDataPath), true);
        if (! is_array($stored)) {
            $this->processing = false;
            return;
        }

        $allRows = $stored['rows'] ?? [];
        $chunk = array_slice($allRows, $this->processedRows, self::CHUNK_SIZE);

        $syncService = app(DapodikSyncService::class);
        $chunkResult = $syncService->syncStudentChunk(
            $chunk,
            $stored['rombel_id_map'] ?? [],
            $stored['rombel_name_map'] ?? [],
            (bool) ($stored['overwrite_contact'] ?? true)
        );

        $this->processedRows += count($chunk);
        $this->createdCount += $chunkResult['created'];
        $this->updatedCount += $chunkResult['updated'];
        $this->movedClassCount += $chunkResult['moved_class'];
        $this->unchangedCount += $chunkResult['unchanged'];
        $this->skippedCount += $chunkResult['skipped'];
        $this->errorsList = array_merge($this->errorsList, $chunkResult['errors']);
        $this->warningsList = array_values(array_unique(array_merge($this->warningsList, $chunkResult['warnings'])));

        if ($this->processedRows >= $this->totalRows || empty($chunk)) {
            $this->finishSync($stored);
        }
    }

    public function downloadMissingStudentsCsv(): ?StreamedResponse
    {
        $missing = $this->results['missing_in_dapodik']
            ?? $this->previewResults['missing_in_dapodik']
            ?? [];

        if (empty($missing)) {
            Notification::make()
                ->title('Tidak ada data siswa untuk diunduh')
                ->warning()
                ->send();
            return null;
        }

        $filename = 'siswa-simak-tidak-ada-di-dapodik-' . date('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($missing) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['No', 'Nama Siswa', 'NISN', 'NIS', 'Kelas Saat Ini']);

            foreach ($missing as $idx => $row) {
                fputcsv($handle, [
                    $idx + 1,
                    $this->sanitizeCsvCell((string) ($row['name'] ?? '')),
                    $this->sanitizeCsvCell((string) ($row['nisn'] ?? '-')),
                    $this->sanitizeCsvCell((string) ($row['nis'] ?? '-')),
                    $this->sanitizeCsvCell((string) ($row['class_name'] ?? '-')),
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function finishSync(?array $stored = null): void
    {
        $this->processing = false;

        if ($stored === null && $this->tempDataPath && file_exists($this->tempDataPath)) {
            $stored = json_decode((string) file_get_contents($this->tempDataPath), true);
        }

        if ($this->tempDataPath && file_exists($this->tempDataPath)) {
            @unlink($this->tempDataPath);
            $this->tempDataPath = '';
        }

        $syncService = app(DapodikSyncService::class);
        $final = $syncService->finalizeSync(
            $stored['pulled_nisns'] ?? [],
            $stored['pulled_nis'] ?? [],
            [
                'rombel_total'     => $this->rombelTotal,
                'classes_matched'  => $this->classesMatched,
                'classes_created'  => $this->classesCreated,
                'homeroom_updated' => $this->homeroomUpdated,
                'created'          => $this->createdCount,
                'updated'          => $this->updatedCount,
                'moved_class'      => $this->movedClassCount,
                'unchanged'        => $this->unchangedCount,
                'skipped'          => $this->skippedCount,
            ]
        );

        $this->results = [
            'rombel_total'       => $this->rombelTotal,
            'classes_matched'    => $this->classesMatched,
            'classes_created'    => $this->classesCreated,
            'homeroom_updated'   => $this->homeroomUpdated,
            'new_class_names'    => $this->newClassNames,
            'created'            => $this->createdCount,
            'updated'            => $this->updatedCount,
            'moved_class'        => $this->movedClassCount,
            'unchanged'          => $this->unchangedCount,
            'skipped'            => $this->skippedCount,
            'errors'             => $this->errorsList,
            'warnings'           => $this->warningsList,
            'missing_in_dapodik' => $final['missing_in_dapodik'],
        ];

        $this->refreshConfigState();

        Notification::make()
            ->title("Sinkronisasi Dapodik selesai: {$this->createdCount} ditambah, {$this->updatedCount} diperbarui")
            ->success()
            ->send();
    }

    private function refreshConfigState(): void
    {
        $config = app(DapodikWebServiceClient::class)->getConfig();
        $this->hasStoredToken = $config['has_token'];
        $this->lastConnection = $config['last_connection'];
        $this->lastSync = $config['last_sync'];

        $this->data = [
            'dapodik_url'               => $config['url'],
            'dapodik_npsn'              => $config['npsn'],
            'dapodik_token'             => '',
            'dapodik_overwrite_contact' => $config['overwrite_contact'],
            'dapodik_sync_homeroom'     => $config['sync_homeroom'],
        ];
    }

    private function mapFormStateToClientInput(array $state): array
    {
        return [
            'url'               => $state['dapodik_url'] ?? '',
            'npsn'              => $state['dapodik_npsn'] ?? '',
            'token'             => $state['dapodik_token'] ?? '',
            'overwrite_contact' => $state['dapodik_overwrite_contact'] ?? true,
            'sync_homeroom'     => $state['dapodik_sync_homeroom'] ?? true,
        ];
    }

    private function sanitizeCsvCell(string $value): string
    {
        if ($value !== '' && preg_match('/^[=+\-@\t\r]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }
}
