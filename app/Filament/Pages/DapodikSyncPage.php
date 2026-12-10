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
    public ?array $schoolProfile = null;

    public ?array $previewResults = null;
    public ?array $results = null;

    // ── Chunked sync progress state ──────────────────────────────────────────
    public bool   $processing        = false;
    public int    $totalRows         = 0;
    public int    $processedRows     = 0;
    public string $tempDataPath      = '';
    public int    $gtkTotal          = 0;
    public int    $gtkCreated        = 0;
    public int    $gtkUpdated        = 0;
    public int    $rombelTotal       = 0;
    public int    $classesMatched    = 0;
    public int    $classesCreated    = 0;
    public int    $homeroomUpdated   = 0;
    public int    $roomsCreated      = 0;
    public int    $subjectsCreated   = 0;
    public int    $assignmentsLinked = 0;
    public array  $newClassNames     = [];
    public array  $newSubjectNames   = [];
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
                            ->placeholder('http://192.168.50.xxx:5774')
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
                            ->label('Ikuti penuh Dapodik (timpa Email & No. HP siswa/GTK sesuai Dapodik)')
                            ->helperText('Aktif: biodata, kelas, email & HP diperbarui mengikuti Dapodik (foto, password & role admin tetap aman).')
                            ->default(true),

                        Toggle::make('dapodik_sync_homeroom')
                            ->label('Sinkronkan Wali Kelas otomatis dari data Rombel')
                            ->helperText('Mencocokkan wali kelas lewat PTK ID / nama ke akun Guru SIMAK.')
                            ->default(true),

                        Toggle::make('dapodik_sync_gtk')
                            ->label('Sinkronkan Data Guru & Pegawai (GTK)')
                            ->helperText('Tarik Guru & Tenaga Kependidikan dari getGtk (NUPTK, golongan, jenis PTK, TMT, pendidikan).')
                            ->default(true),

                        Toggle::make('dapodik_sync_subjects')
                            ->label('Sinkronkan Mata Pelajaran & Guru Pengampu (Pembelajaran Rombel)')
                            ->helperText('Buat daftar Mata Pelajaran & tautkan Guru pengampu otomatis dari struktur pembelajaran Dapodik.')
                            ->default(true),

                        Toggle::make('dapodik_sync_rooms')
                            ->label('Sinkronkan Daftar Ruangan dari Rombel ke Sarpras')
                            ->helperText('Tambahkan nama ruang kelas yang belum terdaftar ke master Ruangan SIMAK.')
                            ->default(false)
                            ->columnSpanFull(),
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
                ->body("Terhubung ke {$info['school_name']} (NPSN: {$info['npsn']}). Profil sekolah disimpan.")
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

            $client->testConnection();
            $gtkRows = $config['sync_gtk'] ? $client->fetchGtk() : [];
            $rombelRows = $client->fetchRombonganBelajar();
            $pdRows = $client->fetchPesertaDidik();

            $this->previewResults = $syncService->preview(
                $rombelRows,
                $pdRows,
                $config['overwrite_contact'],
                $config['sync_homeroom'],
                $gtkRows,
                $config['sync_gtk'],
                $config['sync_subjects'],
                $config['sync_rooms']
            );
            $this->results = null;
            $this->refreshConfigState();

            Notification::make()
                ->title('Simulasi Preview Selesai')
                ->body("Ditemukan {$this->previewResults['pd_total']} peserta didik, {$this->previewResults['rombel_total']} rombel reguler, {$this->previewResults['gtk_total']} GTK.")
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

            $client->testConnection();
            $gtkRows = $config['sync_gtk'] ? $client->fetchGtk() : [];
            $rombelRows = $client->fetchRombonganBelajar();
            $pdRows = $client->fetchPesertaDidik();

            $gtkSummary = $config['sync_gtk']
                ? $syncService->syncGtk($gtkRows, $config['overwrite_contact'], false)
                : ['gtk_total' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'ptk_id_map' => [], 'warnings' => [], 'errors' => []];

            $classSummary = $syncService->syncClasses(
                $rombelRows,
                $config['sync_homeroom'],
                false,
                $gtkSummary['ptk_id_map'],
                $config['sync_rooms']
            );

            $subjectSummary = $config['sync_subjects']
                ? $syncService->syncSubjectsAndTeaching($rombelRows, $gtkSummary['ptk_id_map'], false)
                : ['subjects_total' => 0, 'subjects_created' => 0, 'subjects_matched' => 0, 'assignments_linked' => 0, 'new_subject_names' => []];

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
            $userKey = auth()->id() ?? 'cli';
            $tempPath = $tempDir . '/dapodik_ws_' . $userKey . '.json';
            $changesLogPath = $tempDir . '/dapodik_ws_changes_' . $userKey . '.jsonl';
            @unlink($changesLogPath);

            $initialChanges = array_merge(
                $gtkSummary['change_details'] ?? [],
                $classSummary['change_details'] ?? []
            );
            $this->appendChangeDetailsLog($changesLogPath, $initialChanges);

            file_put_contents($tempPath, json_encode([
                'rombel_id_map'     => $classSummary['rombel_id_map'],
                'rombel_name_map'   => $classSummary['rombel_name_map'],
                'overwrite_contact' => $config['overwrite_contact'],
                'pulled_nisns'      => array_values(array_unique($pulledNisns)),
                'pulled_nis'        => array_values(array_unique($pulledNis)),
                'changes_log_path'  => $changesLogPath,
                'rows'              => $students,
            ]));

            $this->tempDataPath = $tempPath;
            $this->totalRows = count($students);
            $this->processedRows = 0;
            $this->processing = true;

            $this->gtkTotal = $gtkSummary['gtk_total'];
            $this->gtkCreated = $gtkSummary['created'];
            $this->gtkUpdated = $gtkSummary['updated'];

            $this->rombelTotal = $classSummary['rombel_total'];
            $this->classesMatched = $classSummary['matched'];
            $this->classesCreated = $classSummary['created'];
            $this->homeroomUpdated = $classSummary['homeroom_updated'];
            $this->roomsCreated = $classSummary['rooms_created'];
            $this->newClassNames = $classSummary['new_class_names'];

            $this->subjectsCreated = $subjectSummary['subjects_created'];
            $this->assignmentsLinked = $subjectSummary['assignments_linked'];
            $this->newSubjectNames = $subjectSummary['new_subject_names'];

            $this->createdCount = 0;
            $this->updatedCount = 0;
            $this->movedClassCount = 0;
            $this->unchangedCount = 0;
            $this->skippedCount = 0;
            $this->errorsList = $gtkSummary['errors'];
            $this->warningsList = array_values(array_unique(array_merge($gtkSummary['warnings'], $classSummary['warnings'])));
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

        if (! empty($stored['changes_log_path']) && ! empty($chunkResult['change_details'])) {
            $this->appendChangeDetailsLog((string) $stored['changes_log_path'], $chunkResult['change_details']);
        }

        if ($this->processedRows >= $this->totalRows || empty($chunk)) {
            $this->finishSync($stored);
        }
    }

    public function downloadChangesCsv(): ?StreamedResponse
    {
        $changes = $this->results['change_details']
            ?? $this->previewResults['change_details']
            ?? [];

        if (empty($changes)) {
            Notification::make()
                ->title('Tidak ada perbedaan data untuk diunduh')
                ->warning()
                ->send();
            return null;
        }

        $filename = 'daftar-perubahan-dapodik-' . date('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($changes) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'No',
                'Kategori',
                'Status Perubahan',
                'Atas Nama',
                'Identitas',
                'Data / Kolom Berbeda',
                'Data di SIMAK (Lama)',
                'Data dari Dapodik (Baru)',
                'Keterangan',
            ]);

            $no = 1;
            foreach ($changes as $entry) {
                $diffs = $entry['diffs'] ?? [];
                if (empty($diffs)) {
                    fputcsv($handle, [
                        $no++,
                        $this->sanitizeCsvCell((string) ($entry['entity_type'] ?? '-')),
                        $this->sanitizeCsvCell((string) ($entry['action'] ?? '-')),
                        $this->sanitizeCsvCell((string) ($entry['name'] ?? '-')),
                        $this->sanitizeCsvCell((string) ($entry['identifier'] ?? '-')),
                        '-',
                        '-',
                        '-',
                        '-',
                    ]);
                    continue;
                }

                foreach ($diffs as $diff) {
                    $kindLabel = match ($diff['kind'] ?? 'changed') {
                        'created' => 'Data baru ditambahkan ke SIMAK',
                        'filled'  => 'SIMAK kosong, diisi otomatis dari Dapodik',
                        default   => 'Data berbeda, diperbarui dari Dapodik',
                    };

                    fputcsv($handle, [
                        $no++,
                        $this->sanitizeCsvCell((string) ($entry['entity_type'] ?? '-')),
                        $this->sanitizeCsvCell((string) ($entry['action'] ?? '-')),
                        $this->sanitizeCsvCell((string) ($entry['name'] ?? '-')),
                        $this->sanitizeCsvCell((string) ($entry['identifier'] ?? '-')),
                        $this->sanitizeCsvCell((string) ($diff['label'] ?? $diff['field'] ?? '-')),
                        $this->sanitizeCsvCell((string) ($diff['from'] ?? '-')),
                        $this->sanitizeCsvCell((string) ($diff['to'] ?? '-')),
                        $kindLabel,
                    ]);
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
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

        $changeDetails = [];
        $changesLogPath = (string) ($stored['changes_log_path'] ?? '');
        if ($changesLogPath !== '' && file_exists($changesLogPath)) {
            $lines = file($changesLogPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach ($lines as $line) {
                $decoded = json_decode($line, true);
                if (is_array($decoded)) {
                    $changeDetails[] = $decoded;
                }
            }
            @unlink($changesLogPath);
        }

        $syncService = app(DapodikSyncService::class);
        $final = $syncService->finalizeSync(
            $stored['pulled_nisns'] ?? [],
            $stored['pulled_nis'] ?? [],
            [
                'gtk_total'          => $this->gtkTotal,
                'gtk_created'        => $this->gtkCreated,
                'gtk_updated'        => $this->gtkUpdated,
                'rombel_total'       => $this->rombelTotal,
                'classes_matched'    => $this->classesMatched,
                'classes_created'    => $this->classesCreated,
                'homeroom_updated'   => $this->homeroomUpdated,
                'rooms_created'      => $this->roomsCreated,
                'subjects_created'   => $this->subjectsCreated,
                'assignments_linked' => $this->assignmentsLinked,
                'created'            => $this->createdCount,
                'updated'            => $this->updatedCount,
                'moved_class'        => $this->movedClassCount,
                'unchanged'          => $this->unchangedCount,
                'skipped'            => $this->skippedCount,
            ]
        );

        $this->results = [
            'gtk_total'          => $this->gtkTotal,
            'gtk_created'        => $this->gtkCreated,
            'gtk_updated'        => $this->gtkUpdated,
            'rombel_total'       => $this->rombelTotal,
            'classes_matched'    => $this->classesMatched,
            'classes_created'    => $this->classesCreated,
            'homeroom_updated'   => $this->homeroomUpdated,
            'rooms_created'      => $this->roomsCreated,
            'subjects_created'   => $this->subjectsCreated,
            'assignments_linked' => $this->assignmentsLinked,
            'new_class_names'    => $this->newClassNames,
            'new_subject_names'  => $this->newSubjectNames,
            'created'            => $this->createdCount,
            'updated'            => $this->updatedCount,
            'moved_class'        => $this->movedClassCount,
            'unchanged'          => $this->unchangedCount,
            'skipped'            => $this->skippedCount,
            'errors'             => $this->errorsList,
            'warnings'           => $this->warningsList,
            'change_details'     => $changeDetails,
            'missing_in_dapodik' => $final['missing_in_dapodik'],
        ];

        $this->refreshConfigState();

        Notification::make()
            ->title("Sinkronisasi Dapodik selesai: {$this->createdCount} siswa baru, {$this->updatedCount} diperbarui")
            ->success()
            ->send();
    }

    private function refreshConfigState(): void
    {
        $config = app(DapodikWebServiceClient::class)->getConfig();
        $this->hasStoredToken = $config['has_token'];
        $this->lastConnection = $config['last_connection'];
        $this->lastSync = $config['last_sync'];
        $this->schoolProfile = $config['school_profile'];

        $this->data = [
            'dapodik_url'               => $config['url'],
            'dapodik_npsn'              => $config['npsn'],
            'dapodik_token'             => '',
            'dapodik_overwrite_contact' => $config['overwrite_contact'],
            'dapodik_sync_homeroom'     => $config['sync_homeroom'],
            'dapodik_sync_gtk'          => $config['sync_gtk'],
            'dapodik_sync_subjects'     => $config['sync_subjects'],
            'dapodik_sync_rooms'        => $config['sync_rooms'],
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
            'sync_gtk'          => $state['dapodik_sync_gtk'] ?? true,
            'sync_subjects'     => $state['dapodik_sync_subjects'] ?? true,
            'sync_rooms'        => $state['dapodik_sync_rooms'] ?? false,
        ];
    }

    private function appendChangeDetailsLog(string $path, array $entries): void
    {
        if (empty($entries)) {
            return;
        }

        $payload = '';
        foreach ($entries as $entry) {
            $encoded = json_encode($entry, JSON_UNESCAPED_UNICODE);
            if ($encoded !== false) {
                $payload .= $encoded . "\n";
            }
        }

        if ($payload !== '') {
            file_put_contents($path, $payload, FILE_APPEND);
        }
    }

    private function sanitizeCsvCell(string $value): string
    {
        if ($value !== '' && preg_match('/^[=+\-@\t\r]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }
}
