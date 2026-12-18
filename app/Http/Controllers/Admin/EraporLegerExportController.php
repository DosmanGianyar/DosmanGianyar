<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HomeroomLeger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EraporLegerExportController extends Controller
{
    public function pdf(Request $request, HomeroomLeger $leger): Response
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        $leger->loadMissing(['teacher', 'schoolClass.homeroomTeacher']);
        $rankings = is_array($leger->rankings_json) ? $leger->rankings_json : [];
        $rankMode = $this->resolveRankMode($request);
        $printDate = $this->resolvePrintDate($request);

        $teacher = ($leger->teacher && $leger->teacher->role === 'guru')
            ? $leger->teacher
            : ($leger->schoolClass?->homeroomTeacher ?? $leger->teacher);

        $pdf = Pdf::loadView('exports.homeroom-leger-ranking-pdf', [
            'leger'     => $leger,
            'teacher'   => $teacher,
            'rankings'  => $rankings,
            'rankMode'  => $rankMode,
            'printDate' => $printDate,
        ])->setPaper('a4', 'portrait');

        $safeClass = preg_replace('/[^A-Za-z0-9_-]+/', '-', $leger->class_name ?: 'kelas');
        $semTag = $leger->semester_id ?: 'erapor';
        $filename = "Ranking-Leger-{$safeClass}-{$semTag}.pdf";

        return $pdf->stream($filename);
    }

    public function csv(Request $request, HomeroomLeger $leger): StreamedResponse
    {
        $rankings = is_array($leger->rankings_json) ? $leger->rankings_json : [];
        $subjects = is_array($leger->subjects_json) ? $leger->subjects_json : [];
        $rankMode = $this->resolveRankMode($request);

        if ($rankMode === 'top3_only') {
            $rankings = array_values(array_filter(
                $rankings,
                fn (array $row): bool => (int) ($row['rank'] ?? 99) <= 3
            ));
        }

        $safeClass = preg_replace('/[^A-Za-z0-9_-]+/', '-', $leger->class_name ?: 'kelas');
        $semTag = $leger->semester_id ?: 'leger';
        $filename = "Ranking-Leger-{$safeClass}-{$semTag}.csv";

        return response()->streamDownload(function () use ($rankings, $subjects, $rankMode): void {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM agar Excel langsung membaca karakter UTF-8 dengan benar
            fwrite($out, "\xEF\xBB\xBF");

            $headers = [
                'Ranking',
                'Nama Siswa',
                'Jenis Kelamin (L/P)',
                'NISN',
                'Jumlah Mapel',
                'Jumlah Nilai',
                'Nilai Wajib TKA',
                'Rata-rata',
                'Nilai Min',
                'Nilai Maks',
                'Sakit',
                'Izin',
                'Alpa',
                'Ekstra SB',
                'Ekstra B',
                'Nilai Sama',
                'Keterangan / Rekomendasi',
            ];
            foreach ($subjects as $subj) {
                $code = trim((string) ($subj['code'] ?? ''));
                $name = trim((string) ($subj['name'] ?? ''));
                $headers[] = $name && $name !== $code ? "{$code} ({$name})" : $code;
            }
            fputcsv($out, $headers);

            foreach ($rankings as $row) {
                $rank = (int) ($row['rank'] ?? 0);
                $rankDisplay = ($rankMode === 'top3_label' && $rank > 3) ? '-' : ($rank ?: '');
                $fallbackDesc = ($rankMode === 'top3_label')
                    ? ($rank > 0 && $rank <= 3 ? "Peringkat {$rank}" : '-')
                    : ($rank > 0 ? "Peringkat {$rank}" : '-');

                $line = [
                    $rankDisplay,
                    mb_strtoupper((string) ($row['name'] ?? ''), 'UTF-8'),
                    ($row['gender'] ?? '') !== '' ? $row['gender'] : '-',
                    $row['nisn'] ?: ($row['nis'] ?: '-'),
                    $row['subject_count'] ?? 0,
                    $row['total_score'] ?? 0,
                    $row['tka_total'] ?? '',
                    $row['average'] ?? 0,
                    $row['min_score'] ?? 0,
                    $row['max_score'] ?? 0,
                    $row['sakit'] ?? 0,
                    $row['izin'] ?? 0,
                    $row['alpa'] ?? 0,
                    $row['extra_sb'] ?? 0,
                    $row['extra_b'] ?? 0,
                    ! empty($row['is_tied']) ? 'Ya' : 'Tidak',
                    $row['tie_recommendation'] ?? $fallbackDesc,
                ];
                $scores = is_array($row['scores'] ?? null) ? $row['scores'] : [];
                foreach ($subjects as $subj) {
                    $code = (string) ($subj['code'] ?? '');
                    $line[] = $scores[$code] ?? '';
                }
                fputcsv($out, $line);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function resolveRankMode(Request $request): string
    {
        $mode = (string) $request->query('rank_mode', 'all');
        return in_array($mode, ['all', 'top3_label', 'top3_only'], true) ? $mode : 'all';
    }

    private function resolvePrintDate(Request $request): Carbon
    {
        $raw = trim((string) $request->query('print_date', ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
            try {
                return Carbon::createFromFormat('!Y-m-d', $raw);
            } catch (\Throwable $e) {
                // fallback ke tanggal sekarang
            }
        }

        return now();
    }
}
