<?php

namespace App\Console\Commands;

use App\Services\DapodikSyncService;
use App\Services\DapodikWebServiceClient;
use Illuminate\Console\Command;

class DapodikSyncCommand extends Command
{
    protected $signature = 'dapodik:sync
                            {--test : Tes koneksi ke Web Service Dapodik}
                            {--dry-run : Simulasi tanpa mengubah database}
                            {--only=all : Bagian yang disinkronkan (all|siswa|gtk|kelas)}';

    protected $description = 'Tarik dan sinkronkan Profil Sekolah, GTK, Kelas (Rombel), Mapel & Siswa dari Web Service Dapodik ke SIMAK';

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

            $only = strtolower(trim((string) ($this->option('only') ?? 'all')));
            if (! in_array($only, ['all', 'siswa', 'gtk', 'kelas'], true)) {
                $this->error('Opsi --only harus bernilai all, siswa, gtk, atau kelas.');

                return self::FAILURE;
            }

            $config = $client->getConfig();
            $this->info('Menghubungi Web Service Dapodik...');
            $client->testConnection();

            $syncGtk = $only === 'gtk' || ($only === 'all' && $config['sync_gtk']);
            $syncClasses = in_array($only, ['all', 'kelas', 'siswa'], true);
            $syncSubjects = $only === 'all' && $config['sync_subjects'];
            $syncRooms = $only === 'all' && $config['sync_rooms'];
            $syncStudents = in_array($only, ['all', 'siswa'], true);

            $gtkRows = $syncGtk ? $client->fetchGtk() : [];
            $rombelRows = ($syncClasses || $syncSubjects) ? $client->fetchRombonganBelajar() : [];
            $pdRows = $syncStudents ? $client->fetchPesertaDidik() : [];

            if ($this->option('dry-run')) {
                $preview = $syncService->preview(
                    $rombelRows,
                    $pdRows,
                    $config['overwrite_contact'],
                    $config['sync_homeroom'],
                    $gtkRows,
                    $syncGtk,
                    $syncSubjects,
                    $syncRooms
                );

                $this->info('=== SIMULASI PREVIEW DAPODIK (DATABASE TIDAK DIUBAH) ===');
                if ($syncGtk) {
                    $this->line("GTK            : {$preview['gtk_total']} (+{$preview['gtk_to_create']} baru, {$preview['gtk_to_update']} update)");
                }
                if ($syncClasses) {
                    $this->line("Rombel reguler : {$preview['rombel_total']} (cocok: {$preview['classes_matched']}, baru: {$preview['classes_to_create']}, ruangan baru: {$preview['rooms_to_create']})");
                }
                if ($syncSubjects) {
                    $this->line("Mata Pelajaran : {$preview['subjects_total']} (+{$preview['subjects_to_create']} baru, {$preview['assignments_to_link']} pengampu)");
                }
                if ($syncStudents) {
                    $this->line("Peserta didik  : {$preview['pd_total']} unik (+{$preview['to_create']} baru, {$preview['to_update']} update, {$preview['to_move_class']} pindah kelas)");
                    $this->line('Tidak ada di Dapodik: ' . count($preview['missing_in_dapodik']));
                }

                return self::SUCCESS;
            }

            $gtkSummary = $syncGtk
                ? $syncService->syncGtk($gtkRows, $config['overwrite_contact'], false)
                : ['gtk_total' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'ptk_id_map' => [], 'warnings' => [], 'errors' => []];

            $classSummary = $syncClasses
                ? $syncService->syncClasses($rombelRows, $config['sync_homeroom'], false, $gtkSummary['ptk_id_map'], $syncRooms)
                : ['rombel_total' => 0, 'matched' => 0, 'created' => 0, 'homeroom_updated' => 0, 'rooms_created' => 0, 'rombel_id_map' => [], 'rombel_name_map' => []];

            $subjectSummary = $syncSubjects
                ? $syncService->syncSubjectsAndTeaching($rombelRows, $gtkSummary['ptk_id_map'], false)
                : ['subjects_total' => 0, 'subjects_created' => 0, 'subjects_matched' => 0, 'assignments_linked' => 0];

            $created = 0;
            $updated = 0;
            $movedClass = 0;
            $unchanged = 0;
            $skipped = 0;
            $pulledNisns = [];
            $pulledNis = [];

            if ($syncStudents) {
                $students = $syncService->deduplicateStudents($pdRows, array_keys($classSummary['rombel_id_map']));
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
            }

            $final = $syncService->finalizeSync(
                array_values(array_unique($pulledNisns)),
                array_values(array_unique($pulledNis)),
                [
                    'gtk_total'          => $gtkSummary['gtk_total'],
                    'gtk_created'        => $gtkSummary['created'],
                    'gtk_updated'        => $gtkSummary['updated'],
                    'rombel_total'       => $classSummary['rombel_total'],
                    'classes_matched'    => $classSummary['matched'],
                    'classes_created'    => $classSummary['created'],
                    'homeroom_updated'   => $classSummary['homeroom_updated'],
                    'rooms_created'      => $classSummary['rooms_created'],
                    'subjects_created'   => $subjectSummary['subjects_created'],
                    'assignments_linked' => $subjectSummary['assignments_linked'],
                    'created'            => $created,
                    'updated'            => $updated,
                    'moved_class'        => $movedClass,
                    'unchanged'          => $unchanged,
                    'skipped'            => $skipped,
                ]
            );

            $this->info("Sinkronisasi selesai: GTK +{$gtkSummary['created']}/{$gtkSummary['updated']}, Kelas +{$classSummary['created']}, Mapel +{$subjectSummary['subjects_created']} ({$subjectSummary['assignments_linked']} pengampu), Siswa +{$created}/{$updated} ({$movedClass} pindah kelas).");
            if ($syncStudents) {
                $this->line('Siswa SIMAK tidak ditemukan di Dapodik: ' . count($final['missing_in_dapodik']));
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
