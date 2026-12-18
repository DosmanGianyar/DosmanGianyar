<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

class LegerRankingService
{
    /**
     * Parse file Excel leger e-Rapor (.xlsx / .xls) dan hitung perangkingan otomatis
     * berdasarkan total nilai seluruh mata pelajaran terbesar + rekomendasi jika nilai sama.
     *
     * @return array{
     *   title: string,
     *   class_name: string,
     *   academic_year: ?string,
     *   semester: ?string,
     *   subjects: array<int, array{code: string, name: string}>,
     *   rankings: array<int, array<string, mixed>>,
     *   tied_groups_count: int,
     *   total_students: int
     * }
     */
    public function parseAndRank(string $filePath, ?string $fallbackClassName = null): array
    {
        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getActiveSheet();
        $highestRow = $sheet->getHighestDataRow();
        $highestColIndex = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        if ($highestRow < 5 || $highestColIndex < 5) {
            throw new RuntimeException('Format file Excel leger tidak dikenali atau data terlalu sedikit.');
        }

        // 1. Baca metadata judul, tahun pelajaran, semester, dan kelas (baris 1-6)
        $title = '';
        $className = $fallbackClassName ?: '';
        $academicYear = null;
        $semester = null;

        for ($r = 1; $r <= min(6, $highestRow); $r++) {
            $rowTexts = [];
            for ($c = 1; $c <= min(8, $highestColIndex); $c++) {
                $val = trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($c) . $r)->getCalculatedValue());
                if ($val !== '') {
                    $rowTexts[] = $val;
                }
            }
            $joined = implode(' ', $rowTexts);
            if ($title === '' && stripos($joined, 'LEGER') !== false) {
                $title = $joined;
                if (preg_match('/(20\d{2}\s*\/\s*20\d{2})/', $joined, $m)) {
                    $academicYear = preg_replace('/\s+/', '', $m[1]);
                }
                if (stripos($joined, 'GENAP') !== false) {
                    $semester = 'Genap';
                } elseif (stripos($joined, 'GANJIL') !== false) {
                    $semester = 'Ganjil';
                }
            }
            if (preg_match('/\bKELAS\b/i', $joined)) {
                // Ambil nilai setelah ":" atau sel setelah label Kelas
                if (preg_match('/:\s*([^\r\n]+)/', $joined, $m)) {
                    $candidate = trim($m[1]);
                    if ($candidate !== '') {
                        $className = $candidate;
                    }
                }
            }
        }

        if ($title === '') {
            $title = 'LEGER NILAI RAPOR SISWA';
        }
        if ($className === '') {
            $className = 'Kelas';
        }

        // 2. Temukan baris header utama (baris yang memuat NAMA SISWA)
        $headerRow = null;
        $nameCol = 2;
        $genderCol = null;
        $nisnCol = null;
        $nisCol = null;
        $mapelStartCol = null;
        $mapelEndCol = null;
        $absenceStartCol = null;
        $absenceEndCol = null;
        $extraStartCol = null;

        for ($r = 1; $r <= min(12, $highestRow); $r++) {
            for ($c = 1; $c <= $highestColIndex; $c++) {
                $val = strtoupper(trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($c) . $r)->getCalculatedValue()));
                if ($val === 'NAMA SISWA' || $val === 'NAMA PESERTA DIDIK' || $val === 'NAMA') {
                    $headerRow = $r;
                    $nameCol = $c;
                }
            }
            if ($headerRow !== null) {
                break;
            }
        }

        if ($headerRow === null) {
            throw new RuntimeException('Kolom "NAMA SISWA" tidak ditemukan. Pastikan file adalah leger Excel hasil unduhan e-Rapor.');
        }

        // Scan kolom pada baris header utama
        for ($c = 1; $c <= $highestColIndex; $c++) {
            $val = strtoupper(trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($c) . $headerRow)->getCalculatedValue()));
            if ($val === 'NISN') {
                $nisnCol = $c;
            } elseif ($val === 'NIS' || $val === 'NIPD') {
                $nisCol = $c;
            } elseif ($val === 'L/P' || $val === 'JK' || $val === 'JENIS KELAMIN' || $val === 'KELAMIN') {
                $genderCol = $c;
            } elseif (str_contains($val, 'MATA PELAJARAN') || $val === 'MAPEL') {
                $mapelStartCol = $c;
            } elseif (str_contains($val, 'KETIDAKHADIRAN') || str_contains($val, 'ABSENSI')) {
                $absenceStartCol = $c;
            } elseif (str_contains($val, 'EKSTRA')) {
                $extraStartCol = $c;
            }
        }

        // Tentukan rentang kolom Mata Pelajaran, Ketidakhadiran, dan Ekstra
        $subjectCodeRow = $headerRow + 1;
        if ($mapelStartCol === null) {
            $mapelStartCol = max($nameCol, $nisnCol ?? 0, $nisCol ?? 0) + 1;
        }
        if ($absenceStartCol !== null) {
            $mapelEndCol = $absenceStartCol - 1;
        } elseif ($extraStartCol !== null) {
            $mapelEndCol = $extraStartCol - 1;
        } else {
            $mapelEndCol = $highestColIndex;
        }

        if ($absenceStartCol !== null) {
            $absenceEndCol = $extraStartCol !== null ? $extraStartCol - 1 : min($absenceStartCol + 2, $highestColIndex);
        }

        // Cari sub-kolom Sakit / Izin / Alpa di baris headerRow..headerRow+4
        $sakitCol = $absenceStartCol;
        $izinCol = $absenceStartCol ? $absenceStartCol + 1 : null;
        $alpaCol = $absenceStartCol ? $absenceStartCol + 2 : null;
        if ($absenceStartCol !== null && $absenceEndCol !== null) {
            for ($r = $headerRow; $r <= min($headerRow + 4, $highestRow); $r++) {
                for ($c = $absenceStartCol; $c <= $absenceEndCol; $c++) {
                    $v = strtoupper(trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($c) . $r)->getCalculatedValue()));
                    if ($v === 'SAKIT' || $v === 'S') {
                        $sakitCol = $c;
                    } elseif ($v === 'IZIN' || $v === 'I') {
                        $izinCol = $c;
                    } elseif ($v === 'ALPA' || $v === 'ALPHA' || $v === 'A' || str_contains($v, 'TANPA')) {
                        $alpaCol = $c;
                    }
                }
            }
        }

        // 3. Baca KETERANGAN MAPEL di bagian bawah sheet
        $mapelLegend = [];
        $legendStartRow = null;
        for ($r = $headerRow + 1; $r <= $highestRow; $r++) {
            $aVal = strtoupper(trim((string) $sheet->getCell("A{$r}")->getCalculatedValue()));
            $bVal = strtoupper(trim((string) $sheet->getCell("B{$r}")->getCalculatedValue()));
            if (str_contains($aVal, 'KETERANGAN MAPEL') || str_contains($bVal, 'KETERANGAN MAPEL')) {
                $legendStartRow = $r;
                break;
            }
        }
        if ($legendStartRow !== null) {
            for ($r = $legendStartRow + 1; $r <= $highestRow; $r++) {
                $line = trim((string) $sheet->getCell("B{$r}")->getCalculatedValue());
                if ($line === '') {
                    $line = trim((string) $sheet->getCell("A{$r}")->getCalculatedValue());
                }
                if ($line !== '' && str_contains($line, ':')) {
                    [$code, $fullName] = explode(':', $line, 2);
                    $codeKey = trim($code);
                    $fullVal = trim($fullName);
                    if ($codeKey !== '' && $fullVal !== '') {
                        $mapelLegend[strtoupper($codeKey)] = $fullVal;
                    }
                }
            }
        }

        // 4. Daftar kode mata pelajaran dari baris $subjectCodeRow
        $subjects = [];
        for ($c = $mapelStartCol; $c <= $mapelEndCol; $c++) {
            $code = trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($c) . $subjectCodeRow)->getCalculatedValue());
            if ($code === '') {
                continue;
            }
            $subjects[] = [
                'col'  => $c,
                'code' => $code,
                'name' => $mapelLegend[strtoupper($code)] ?? $code,
            ];
        }

        if (empty($subjects)) {
            throw new RuntimeException('Kolom mata pelajaran tidak ditemukan pada file leger.');
        }

        // 5. Cari baris awal data siswa (baris pertama setelah subjectCodeRow yang kolom NO-nya angka 1 atau NAMA terisi dan bukan header)
        $dataStartRow = $subjectCodeRow + 1;
        while ($dataStartRow <= $highestRow) {
            $noVal = trim((string) $sheet->getCell("A{$dataStartRow}")->getCalculatedValue());
            $nameVal = trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($nameCol) . $dataStartRow)->getCalculatedValue());
            if ($nameVal !== '' && is_numeric($noVal)) {
                break;
            }
            $dataStartRow++;
        }

        $dataEndRow = $legendStartRow ? $legendStartRow - 1 : $highestRow;
        $students = [];

        for ($r = $dataStartRow; $r <= $dataEndRow; $r++) {
            $name = trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($nameCol) . $r)->getCalculatedValue());
            if ($name === '' || stripos($name, 'KETERANGAN') !== false) {
                continue;
            }
            $noRaw = trim((string) $sheet->getCell("A{$r}")->getCalculatedValue());
            if ($noRaw !== '' && ! is_numeric($noRaw)) {
                continue;
            }

            $nisn   = $nisnCol ? trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($nisnCol) . $r)->getFormattedValue()) : '';
            $nis    = $nisCol ? trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($nisCol) . $r)->getFormattedValue()) : '';
            $genderRaw = $genderCol ? strtoupper(trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($genderCol) . $r)->getCalculatedValue())) : '';
            $gender = str_starts_with($genderRaw, 'L') ? 'L' : (str_starts_with($genderRaw, 'P') ? 'P' : '');

            $scores = [];
            $numericValues = [];
            foreach ($subjects as $subj) {
                $raw = $sheet->getCell(Coordinate::stringFromColumnIndex($subj['col']) . $r)->getCalculatedValue();
                if ($raw !== null && $raw !== '' && is_numeric($raw)) {
                    $num = round((float) $raw, 2);
                    $scores[$subj['code']] = $num;
                    $numericValues[] = $num;
                }
            }

            if (empty($numericValues)) {
                continue;
            }

            $total = round(array_sum($numericValues), 2);
            $count = count($numericValues);
            $average = round($total / $count, 2);
            $minScore = min($numericValues);
            $maxScore = max($numericValues);
            $highCount = count(array_filter($numericValues, fn (float $v) => $v >= 95.0));

            $sakit = $sakitCol ? (int) ($sheet->getCell(Coordinate::stringFromColumnIndex($sakitCol) . $r)->getCalculatedValue() ?? 0) : 0;
            $izin  = $izinCol ? (int) ($sheet->getCell(Coordinate::stringFromColumnIndex($izinCol) . $r)->getCalculatedValue() ?? 0) : 0;
            $alpa  = $alpaCol ? (int) ($sheet->getCell(Coordinate::stringFromColumnIndex($alpaCol) . $r)->getCalculatedValue() ?? 0) : 0;

            $extraSb = 0;
            $extraB  = 0;
            if ($extraStartCol !== null) {
                for ($c = $extraStartCol; $c <= $highestColIndex; $c++) {
                    $ev = strtoupper(trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($c) . $r)->getCalculatedValue()));
                    if ($ev === 'SB' || $ev === 'SANGAT BAIK' || $ev === 'A') {
                        $extraSb++;
                    } elseif ($ev === 'B' || $ev === 'BAIK') {
                        $extraB++;
                    }
                }
            }

            $students[] = [
                'name'          => $name,
                'gender'        => $gender,
                'nisn'          => $nisn,
                'nis'           => $nis,
                'scores'        => $scores,
                'subject_count' => $count,
                'total_score'   => $total,
                'average'       => $average,
                'min_score'     => $minScore,
                'max_score'     => $maxScore,
                'high_count'    => $highCount,
                'sakit'         => max(0, $sakit),
                'izin'          => max(0, $izin),
                'alpa'          => max(0, $alpa),
                'total_absence' => max(0, $sakit) + max(0, $izin) + max(0, $alpa),
                'extra_sb'      => $extraSb,
                'extra_b'       => $extraB,
            ];
        }

        if (empty($students)) {
            throw new RuntimeException('Tidak ada baris nilai siswa yang valid pada file leger.');
        }

        $cleanSubjects = array_map(fn (array $s) => [
            'code' => $s['code'],
            'name' => $s['name'],
        ], $subjects);

        $ranked = $this->rankStudents($students, $cleanSubjects);

        return [
            'title'             => $title,
            'class_name'        => $className,
            'academic_year'     => $academicYear,
            'semester'          => $semester,
            'subjects'          => $cleanSubjects,
            'rankings'          => $ranked['rankings'],
            'tied_groups_count' => $ranked['tied_groups_count'],
            'total_students'    => $ranked['total_students'],
        ];
    }

    /**
     * Mengurutkan daftar siswa berdasarkan jumlah nilai terbesar dan menentukan peringkat
     * dengan tie-breaker bertingkat (prioritas #1: nilai mapel wajib TKA — Matematika Umum,
     * Bahasa Indonesia, Bahasa Inggris) serta rekomendasi objektif bila ada jumlah nilai yang sama.
     *
     * @param array<int, array<string, mixed>> $students
     * @param array<int, array{code?: string, name?: string}> $subjects
     * @return array{rankings: array<int, array<string, mixed>>, tied_groups_count: int, total_students: int}
     */
    public function rankStudents(array $students, array $subjects = []): array
    {
        if (empty($students)) {
            return [
                'rankings'          => [],
                'tied_groups_count' => 0,
                'total_students'    => 0,
            ];
        }

        $tkaCodes = $this->detectTkaSubjectCodes($subjects, $students);

        foreach ($students as $idx => $st) {
            $students[$idx]['name'] = mb_strtoupper(trim((string) ($st['name'] ?? '')), 'UTF-8');
            $scores = is_array($st['scores'] ?? null) ? $st['scores'] : [];
            $tkaMtk = $this->extractSubjectScore($scores, $tkaCodes['mtk']);
            $tkaBin = $this->extractSubjectScore($scores, $tkaCodes['bin']);
            $tkaBing = $this->extractSubjectScore($scores, $tkaCodes['bing']);

            $tkaVals = array_values(array_filter([$tkaMtk, $tkaBin, $tkaBing], fn ($v) => $v !== null));
            $students[$idx]['tka_mtk'] = $tkaMtk;
            $students[$idx]['tka_bin'] = $tkaBin;
            $students[$idx]['tka_bing'] = $tkaBing;
            $students[$idx]['tka_total'] = round(array_sum($tkaVals), 2);
            $students[$idx]['tka_count'] = count($tkaVals);
        }

        usort($students, function (array $a, array $b): int {
            return ($b['total_score'] <=> $a['total_score'])
                ?: ($b['tka_total'] <=> $a['tka_total'])
                ?: ((float) ($b['tka_mtk'] ?? -1) <=> (float) ($a['tka_mtk'] ?? -1))
                ?: ((float) ($b['tka_bin'] ?? -1) <=> (float) ($a['tka_bin'] ?? -1))
                ?: ((float) ($b['tka_bing'] ?? -1) <=> (float) ($a['tka_bing'] ?? -1))
                ?: ($b['extra_sb'] <=> $a['extra_sb'])
                ?: ($b['extra_b'] <=> $a['extra_b'])
                ?: ($a['alpa'] <=> $b['alpa'])
                ?: ($a['total_absence'] <=> $b['total_absence'])
                ?: ($b['min_score'] <=> $a['min_score'])
                ?: ($b['average'] <=> $a['average'])
                ?: ($b['max_score'] <=> $a['max_score'])
                ?: strcasecmp((string) $a['name'], (string) $b['name']);
        });

        $groupedByTotal = [];
        foreach ($students as $idx => $st) {
            $key = number_format((float) $st['total_score'], 2, '.', '');
            $groupedByTotal[$key][] = $idx;
        }

        $tiedGroupsCount = 0;
        foreach ($groupedByTotal as $indices) {
            $groupSize = count($indices);
            if ($groupSize > 1) {
                $tiedGroupsCount++;
            }

            foreach ($indices as $posInGroup => $idx) {
                $st = $students[$idx];
                $students[$idx]['rank'] = $idx + 1;
                $students[$idx]['is_tied'] = $groupSize > 1;
                $students[$idx]['tie_group_size'] = $groupSize;
                $students[$idx]['tie_recommendation'] = null;

                if ($groupSize > 1) {
                    $reasons = [];
                    $tkaDetail = $this->formatTkaBreakdown($st);

                    if ($posInGroup === 0) {
                        $next = $students[$indices[1]];
                        if ($st['tka_total'] > $next['tka_total']) {
                            $stTka = $this->formatTkaNumber($st['tka_total']);
                            $nextTka = $this->formatTkaNumber($next['tka_total']);
                            $reasons[] = "nilai wajib TKA lebih tinggi ({$stTka} vs {$nextTka}" . ($tkaDetail !== '' ? "; {$tkaDetail}" : '') . ')';
                        } elseif (($st['tka_mtk'] ?? -1) > ($next['tka_mtk'] ?? -1)) {
                            $reasons[] = "nilai Matematika wajib TKA lebih tinggi ({$st['tka_mtk']} vs {$next['tka_mtk']})";
                        } elseif (($st['tka_bin'] ?? -1) > ($next['tka_bin'] ?? -1)) {
                            $reasons[] = "nilai B. Indonesia wajib TKA lebih tinggi ({$st['tka_bin']} vs {$next['tka_bin']})";
                        } elseif (($st['tka_bing'] ?? -1) > ($next['tka_bing'] ?? -1)) {
                            $reasons[] = "nilai B. Inggris wajib TKA lebih tinggi ({$st['tka_bing']} vs {$next['tka_bing']})";
                        }

                        if ($st['extra_sb'] > $next['extra_sb']) {
                            $reasons[] = "predikat ekstra SB lebih banyak ({$st['extra_sb']} vs {$next['extra_sb']})";
                        } elseif ($st['extra_b'] > $next['extra_b']) {
                            $reasons[] = "predikat ekstra B lebih banyak ({$st['extra_b']} vs {$next['extra_b']})";
                        }
                        if ($st['alpa'] < $next['alpa']) {
                            $reasons[] = "alpa lebih sedikit ({$st['alpa']} vs {$next['alpa']})";
                        } elseif ($st['total_absence'] < $next['total_absence']) {
                            $reasons[] = "ketidakhadiran lebih sedikit ({$st['total_absence']} vs {$next['total_absence']} hari)";
                        }
                        if ($st['min_score'] > $next['min_score']) {
                            $reasons[] = "nilai terendah lebih baik ({$st['min_score']} vs {$next['min_score']})";
                        }
                        if ($st['average'] > $next['average']) {
                            $reasons[] = "rata-rata lebih tinggi ({$st['average']} vs {$next['average']})";
                        }
                        $detail = ! empty($reasons)
                            ? implode(', ', array_slice($reasons, 0, 2))
                            : 'pertimbangan konsistensi nilai & kehadiran';
                        $students[$idx]['tie_recommendation'] = "Jumlah nilai sama ({$st['total_score']}). Rekomendasi peringkat lebih tinggi: {$detail}.";
                    } else {
                        $prev = $students[$indices[$posInGroup - 1]];
                        $reasons[] = "jumlah nilai sama ({$st['total_score']}) dengan {$prev['name']}";

                        $tkaDiffers = ($st['tka_total'] < $prev['tka_total'])
                            || ($st['tka_total'] == $prev['tka_total'] && (
                                ($st['tka_mtk'] ?? -1) !== ($prev['tka_mtk'] ?? -1)
                                || ($st['tka_bin'] ?? -1) !== ($prev['tka_bin'] ?? -1)
                                || ($st['tka_bing'] ?? -1) !== ($prev['tka_bing'] ?? -1)
                            ));

                        if ($tkaDiffers && $st['tka_count'] > 0) {
                            $stTka = $this->formatTkaNumber($st['tka_total']);
                            $reasons[] = "nilai wajib TKA {$stTka}" . ($tkaDetail !== '' ? " ({$tkaDetail})" : '');
                        } elseif ($st['extra_sb'] < $prev['extra_sb'] || ($st['extra_sb'] === $prev['extra_sb'] && $st['extra_b'] < $prev['extra_b'])) {
                            $reasons[] = "ekstra SB:{$st['extra_sb']} B:{$st['extra_b']}";
                        } elseif ($st['total_absence'] > $prev['total_absence']) {
                            $reasons[] = "ketidakhadiran {$st['total_absence']} hari";
                        } elseif ($st['min_score'] < $prev['min_score']) {
                            $reasons[] = "nilai terendah {$st['min_score']}";
                        }
                        $students[$idx]['tie_recommendation'] = ucfirst(implode('; ', $reasons)) . '.';
                    }
                }
            }
        }

        return [
            'rankings'          => $students,
            'tied_groups_count' => $tiedGroupsCount,
            'total_students'    => count($students),
        ];
    }

    /**
     * Deteksi kode mata pelajaran wajib TKA (Matematika Umum, Bahasa Indonesia, Bahasa Inggris)
     * tanpa mencampur dengan Matematika/Bahasa Inggris Tingkat Lanjut atau Peminatan.
     *
     * @param array<int, array{code?: string, name?: string}> $subjects
     * @param array<int, array<string, mixed>> $students
     * @return array{mtk: array<int, string>, bin: array<int, string>, bing: array<int, string>}
     */
    private function detectTkaSubjectCodes(array $subjects, array $students): array
    {
        $mtkCodes = [];
        $binCodes = [];
        $bingCodes = [];

        foreach ($subjects as $subj) {
            $code = trim((string) ($subj['code'] ?? ''));
            $name = strtoupper(trim((string) ($subj['name'] ?? '')));
            $codeUpper = strtoupper($code);

            if ($code === '') {
                continue;
            }

            $isAdvanced = str_contains($name, 'LANJUT')
                || str_contains($name, 'PEMINATAN')
                || str_contains($codeUpper, ' TL')
                || str_ends_with($codeUpper, 'TL');

            if (! $isAdvanced) {
                if (
                    str_contains($name, 'MATEMATIKA')
                    || in_array($codeUpper, ['MU', 'MTK', 'MAT', 'MTK-W', 'MTK WAJIB'], true)
                ) {
                    $mtkCodes[] = $code;
                } elseif (
                    (str_contains($name, 'BAHASA INDONESIA') && ! str_contains($name, 'DAERAH'))
                    || in_array($codeUpper, ['BI', 'BIN', 'BIND', 'B.IND', 'B.INDO'], true)
                ) {
                    $binCodes[] = $code;
                } elseif (
                    str_contains($name, 'BAHASA INGGRIS')
                    || in_array($codeUpper, ['BING', 'B.ING', 'ING'], true)
                ) {
                    $bingCodes[] = $code;
                }
            }
        }

        // Fallback apabila daftar $subjects tidak dikirim: periksa key pada scores siswa
        $scoreKeys = [];
        foreach ($students as $st) {
            if (is_array($st['scores'] ?? null)) {
                foreach (array_keys($st['scores']) as $k) {
                    $scoreKeys[(string) $k] = true;
                }
            }
        }
        $allKeys = array_keys($scoreKeys);

        if (empty($mtkCodes)) {
            foreach ($allKeys as $k) {
                if (in_array(strtoupper(trim($k)), ['MU', 'MTK', 'MAT', 'MTK-W', 'MTK WAJIB'], true)) {
                    $mtkCodes[] = $k;
                }
            }
        }
        if (empty($binCodes)) {
            foreach ($allKeys as $k) {
                if (in_array(strtoupper(trim($k)), ['BI', 'BIN', 'BIND', 'B.IND', 'B.INDO'], true)) {
                    $binCodes[] = $k;
                }
            }
        }
        if (empty($bingCodes)) {
            foreach ($allKeys as $k) {
                if (in_array(strtoupper(trim($k)), ['BING', 'B.ING', 'ING'], true)) {
                    $bingCodes[] = $k;
                }
            }
        }

        return [
            'mtk'  => array_values(array_unique($mtkCodes)),
            'bin'  => array_values(array_unique($binCodes)),
            'bing' => array_values(array_unique($bingCodes)),
        ];
    }

    /**
     * @param array<string, mixed> $scores
     * @param array<int, string> $candidateCodes
     */
    private function extractSubjectScore(array $scores, array $candidateCodes): ?float
    {
        if (empty($candidateCodes) || empty($scores)) {
            return null;
        }

        $lowerMap = [];
        foreach ($scores as $k => $v) {
            $lowerMap[strtoupper(trim((string) $k))] = $v;
        }

        foreach ($candidateCodes as $code) {
            if (array_key_exists($code, $scores) && is_numeric($scores[$code])) {
                return round((float) $scores[$code], 2);
            }
            $upper = strtoupper(trim($code));
            if (array_key_exists($upper, $lowerMap) && is_numeric($lowerMap[$upper])) {
                return round((float) $lowerMap[$upper], 2);
            }
        }

        return null;
    }

    private function formatTkaNumber(float $val): string
    {
        return fmod($val, 1.0) === 0.0
            ? number_format($val, 0, ',', '')
            : number_format($val, 2, ',', '');
    }

    private function formatTkaBreakdown(array $student): string
    {
        $parts = [];
        if (($student['tka_mtk'] ?? null) !== null) {
            $parts[] = 'MTK:' . $this->formatTkaNumber((float) $student['tka_mtk']);
        }
        if (($student['tka_bin'] ?? null) !== null) {
            $parts[] = 'B.Ind:' . $this->formatTkaNumber((float) $student['tka_bin']);
        }
        if (($student['tka_bing'] ?? null) !== null) {
            $parts[] = 'B.Ing:' . $this->formatTkaNumber((float) $student['tka_bing']);
        }
        return implode(', ', $parts);
    }
}
