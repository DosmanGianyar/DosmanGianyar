<?php

namespace App\Console\Commands;

use App\Services\DapodikSyncService;
use App\Services\DapodikWebServiceClient;
use Illuminate\Console\Command;

class DapodikSyncCommand extends Command
{
    protected $signature = 'dapodik:sync
                            {--test : Tes koneksi ke Web Service Dapodik}
                            {--dry-run : Simulasi tanpa mengubah database}';

    protected $description = 'Tarik dan sinkronkan data Kelas (Rombel) & Siswa dari Web Service Dapodik ke SIMAK';

    public function handle(DapodikWebServiceClient $client, DapodikSyncService $syncService): int
    {
        try {
            if ($this->option('test')) {
                $info = $client->testConnection();
                $this->info("Terhubung ke Dapodik: {$info['school_name']} (NPSN: {$info['npsn']})");
                if (! empty($info['semester_id'])) {
                    $this->line("Semester ID: {$info['semester_id']}");
                }

                return self::SUCCESS;
            }

            $config = $client->getConfig();
            $this->info('Mengambil data Rombel & Peserta Didik dari Web Service Dapodik...');

            $rombelRows = $client->fetchRombonganBelajar();
            $pdRows = $client->fetchPesertaDidik();

            if ($this->option('dry-run')) {
                $preview = $syncService->preview(
                    $rombelRows,
                    $pdRows,
                    $config['overwrite_contact'],
                    $config['sync_homeroom']
                );

                $this->info('=== SIMULASI PREVIEW DAPODIK (DATABASE TIDAK DIUBAH) ===');
                $this->line("Rombel reguler : {$preview['rombel_total']} (cocok: {$preview['classes_matched']}, baru: {$preview['classes_to_create']})");
                $this->line("Peserta didik  : {$preview['pd_total']} unik");
                $this->line("Akan ditambah  : {$preview['to_create']}");
                $this->line("Akan diperbarui: {$preview['to_update']} (pindah kelas: {$preview['to_move_class']})");
                $this->line("Sudah sesuai   : {$preview['unchanged']}");
                $this->line('Tidak ada di Dapodik: ' . count($preview['missing_in_dapodik']));

                return self::SUCCESS;
            }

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

            $created = 0;
            $updated = 0;
            $movedClass = 0;
            $unchanged = 0;
            $skipped = 0;

            foreach (array_chunk($students, 50) as $chunk) {
                $res = $syncService->syncStudentChunk(
                    $chunk,
                    $classSummary['rombel_id_map'],
                    $classSummary['rombel_name_map'],
                    $config['overwrite_contact']
                );
                $created += $res['created'];
                $updated += $res['updated'];
                $movedClass += $res['moved_class'];
                $unchanged += $res['unchanged'];
                $skipped += $res['skipped'];
            }

            $final = $syncService->finalizeSync(
                array_values(array_unique($pulledNisns)),
                array_values(array_unique($pulledNis)),
                [
                    'rombel_total'     => $classSummary['rombel_total'],
                    'classes_matched'  => $classSummary['matched'],
                    'classes_created'  => $classSummary['created'],
                    'homeroom_updated' => $classSummary['homeroom_updated'],
                    'created'          => $created,
                    'updated'          => $updated,
                    'moved_class'      => $movedClass,
                    'unchanged'        => $unchanged,
                    'skipped'          => $skipped,
                ]
            );

            $this->info("Sinkronisasi selesai: {$created} ditambah, {$updated} diperbarui ({$movedClass} pindah kelas), {$unchanged} sama.");
            $this->line('Siswa SIMAK tidak ditemukan di Dapodik: ' . count($final['missing_in_dapodik']));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
