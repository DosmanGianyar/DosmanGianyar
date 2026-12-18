<?php

namespace App\Services;

use App\Models\HomeroomLeger;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class EraporLegerSyncService
{
    public function __construct(
        private readonly LegerRankingService $rankingService
    ) {}

    /**
     * Ambil daftar semester yang memiliki data nilai akhir dari bridge e-Rapor CT 120.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchSemesters(): array
    {
        $url = trim((string) config('integrations.erapor.bridge_url', ''));
        $secret = trim((string) config('integrations.erapor.bridge_secret', ''));

        if ($url === '' || $secret === '') {
            throw new RuntimeException('Konfigurasi ERAPOR_BRIDGE_URL / ERAPOR_BRIDGE_SECRET belum diatur.');
        }

        $res = Http::connectTimeout(5)
            ->timeout(20)
            ->withHeaders(['X-Sync-Secret' => $secret])
            ->get($url, ['action' => 'semesters']);

        if (! $res->successful()) {
            throw new RuntimeException('Gagal menghubungi bridge e-Rapor (HTTP ' . $res->status() . ').');
        }

        $data = $res->json();
        if (! is_array($data) || empty($data['ok'])) {
            throw new RuntimeException($data['error'] ?? 'Respon semester dari e-Rapor tidak valid.');
        }

        return is_array($data['semesters'] ?? null) ? $data['semesters'] : [];
    }

    /**
     * Tarik seluruh leger kelas untuk 1 semester dari e-Rapor, hitung jumlah nilai & perangkingan,
     * lalu simpan ke tabel homeroom_legers agar langsung tersedia di Admin & Portal Wali Kelas.
     *
     * @return array{
     *   semester_id: string,
     *   semester_name: string,
     *   classes_synced: int,
     *   students_synced: int,
     *   tied_groups_total: int,
     *   unmatched_classes: array<int, string>
     * }
     */
    public function syncSemester(string $semesterId, User $triggeredBy): array
    {
        $url = trim((string) config('integrations.erapor.bridge_url', ''));
        $secret = trim((string) config('integrations.erapor.bridge_secret', ''));

        if ($url === '' || $secret === '') {
            throw new RuntimeException('Konfigurasi ERAPOR_BRIDGE_URL / ERAPOR_BRIDGE_SECRET belum diatur.');
        }

        $res = Http::connectTimeout(5)
            ->timeout(60)
            ->withHeaders(['X-Sync-Secret' => $secret])
            ->get($url, [
                'action'      => 'leger',
                'semester_id' => $semesterId,
            ]);

        if (! $res->successful()) {
            throw new RuntimeException('Gagal menarik data leger e-Rapor (HTTP ' . $res->status() . ').');
        }

        $payload = $res->json();
        if (! is_array($payload) || empty($payload['ok'])) {
            throw new RuntimeException($payload['error'] ?? 'Respon data leger dari e-Rapor tidak valid.');
        }

        $semInfo = is_array($payload['semester'] ?? null) ? $payload['semester'] : [];
        $tahunAjaran = trim((string) ($semInfo['tahun_ajaran_id'] ?? ''));
        $academicYear = preg_match('/^\d{4}$/', $tahunAjaran)
            ? ($tahunAjaran . '/' . ((int) $tahunAjaran + 1))
            : null;
        $semesterLabel = match ((string) ($semInfo['semester'] ?? '')) {
            '1'     => 'Ganjil',
            '2'     => 'Genap',
            default => trim((string) ($semInfo['nama_semester'] ?? '')) ?: null,
        };
        $semesterName = trim((string) ($semInfo['nama_semester'] ?? ($academicYear . ' ' . $semesterLabel)));

        // Indeks kelas SIMAK untuk pencocokan otomatis (mis. "X 1" -> "X-01", "XI A" -> "XI-A")
        $classesByNorm = [];
        $simakClasses = SchoolClass::with('homeroomTeacher')->get();
        foreach ($simakClasses as $sc) {
            $classesByNorm[$this->normalizeClassKey($sc->name)] = $sc;
        }

        // Indeks guru by NIP & nama ternormalisasi + gender siswa fallback by NISN
        $teachers = User::where('role', 'guru')->get(['id', 'name', 'nip']);
        $teacherIdByNip = [];
        $teacherIdByName = [];
        foreach ($teachers as $t) {
            $cleanNip = preg_replace('/\s+/', '', (string) $t->nip);
            if ($cleanNip !== '') {
                $teacherIdByNip[$cleanNip] = $t->id;
            }
            $normFull = $this->normalizeTeacherName((string) $t->name, false);
            if ($normFull !== '') {
                $teacherIdByName[$normFull] ??= $t->id;
            }
            $normBase = $this->normalizeTeacherName((string) $t->name, true);
            if ($normBase !== '') {
                $teacherIdByName[$normBase] ??= $t->id;
            }
        }

        $genderByNisn = User::whereIn('role', ['siswa', 'pengelola'])
            ->whereNotNull('nisn')
            ->where('nisn', '!=', '')
            ->whereIn('gender', ['L', 'P'])
            ->pluck('gender', 'nisn')
            ->all();

        $classesSynced = 0;
        $studentsSynced = 0;
        $tiedGroupsTotal = 0;
        $unmatchedClasses = [];
        $now = now();

        foreach (($payload['classes'] ?? []) as $cls) {
            $eraporClassName = trim((string) ($cls['nm_kelas'] ?? ''));
            if ($eraporClassName === '') {
                continue;
            }

            $normKey = $this->normalizeClassKey($eraporClassName);
            /** @var SchoolClass|null $matchedClass */
            $matchedClass = $classesByNorm[$normKey] ?? null;
            if (! $matchedClass) {
                $unmatchedClasses[] = $eraporClassName;
            }

            $displayClassName = $matchedClass?->name ?: $eraporClassName;
            $waliNip = preg_replace('/\s+/', '', (string) ($cls['wali_kelas_nip'] ?? ''));
            $waliName = trim((string) ($cls['wali_kelas_nama'] ?? ''));

            $teacherId = ($waliNip !== '' ? ($teacherIdByNip[$waliNip] ?? null) : null)
                ?? ($waliName !== '' ? (
                    $teacherIdByName[$this->normalizeTeacherName($waliName, false)]
                    ?? $teacherIdByName[$this->normalizeTeacherName($waliName, true)]
                    ?? null
                ) : null)
                ?? $matchedClass?->homeroom_teacher_id
                ?? $triggeredBy->id;

            $homeroomTeacherName = $waliName !== ''
                ? $waliName
                : ($matchedClass?->homeroomTeacher?->name ?: null);

            $rawStudents = is_array($cls['students'] ?? null) ? $cls['students'] : [];
            $preparedStudents = [];

            foreach ($rawStudents as $st) {
                $scores = is_array($st['scores'] ?? null) ? $st['scores'] : [];
                $numericValues = array_values(array_filter(
                    array_map(fn ($v) => is_numeric($v) ? round((float) $v, 2) : null, $scores),
                    fn ($v) => $v !== null
                ));

                if (empty($numericValues)) {
                    continue;
                }

                $total = round(array_sum($numericValues), 2);
                $count = count($numericValues);
                $average = round($total / $count, 2);
                $minScore = min($numericValues);
                $maxScore = max($numericValues);
                $highCount = count(array_filter($numericValues, fn (float $v) => $v >= 95.0));

                $sakit = max(0, (int) ($st['sakit'] ?? 0));
                $izin  = max(0, (int) ($st['izin'] ?? 0));
                $alpa  = max(0, (int) ($st['alpa'] ?? 0));
                $nisn  = trim((string) ($st['nisn'] ?? ''));
                $gender = strtoupper(trim((string) ($st['gender'] ?? '')));
                if (! in_array($gender, ['L', 'P'], true) && $nisn !== '') {
                    $gender = (string) ($genderByNisn[$nisn] ?? '');
                }

                $preparedStudents[] = [
                    'name'          => mb_strtoupper(trim((string) ($st['name'] ?? '-')), 'UTF-8'),
                    'gender'        => in_array($gender, ['L', 'P'], true) ? $gender : '',
                    'nisn'          => $nisn,
                    'nis'           => trim((string) ($st['nis'] ?? '')),
                    'scores'        => $scores,
                    'subject_count' => $count,
                    'total_score'   => $total,
                    'average'       => $average,
                    'min_score'     => $minScore,
                    'max_score'     => $maxScore,
                    'high_count'    => $highCount,
                    'sakit'         => $sakit,
                    'izin'          => $izin,
                    'alpa'          => $alpa,
                    'total_absence' => $sakit + $izin + $alpa,
                    'extra_sb'      => max(0, (int) ($st['extra_sb'] ?? 0)),
                    'extra_b'       => max(0, (int) ($st['extra_b'] ?? 0)),
                ];
            }

            if (empty($preparedStudents)) {
                continue;
            }

            $subjects = array_values(array_map(fn ($s) => [
                'code' => (string) ($s['code'] ?? ''),
                'name' => (string) ($s['name'] ?? ''),
            ], is_array($cls['subjects'] ?? null) ? $cls['subjects'] : []));

            $ranked = $this->rankingService->rankStudents($preparedStudents, $subjects);

            HomeroomLeger::updateOrCreate(
                [
                    'source_type' => 'erapor',
                    'semester_id' => $semesterId,
                    'class_name'  => $displayClassName,
                ],
                [
                    'teacher_id'            => $teacherId,
                    'homeroom_teacher_name' => $homeroomTeacherName,
                    'school_class_id'       => $matchedClass?->id,
                    'erapor_rombel_id'      => (string) ($cls['rombel_id'] ?? ''),
                    'academic_year'         => $academicYear,
                    'semester'              => $semesterLabel,
                    'title'                 => "LEGER NILAI E-RAPOR {$semesterName}",
                    'source_filename'       => "erapor:{$semesterId}",
                    'subjects_json'         => $subjects,
                    'rankings_json'         => $ranked['rankings'],
                    'total_students'        => $ranked['total_students'],
                    'tied_groups_count'     => $ranked['tied_groups_count'],
                    'synced_at'             => $now,
                ]
            );

            $classesSynced++;
            $studentsSynced += $ranked['total_students'];
            $tiedGroupsTotal += $ranked['tied_groups_count'];
        }

        return [
            'semester_id'       => $semesterId,
            'semester_name'     => $semesterName,
            'classes_synced'    => $classesSynced,
            'students_synced'   => $studentsSynced,
            'tied_groups_total' => $tiedGroupsTotal,
            'unmatched_classes' => $unmatchedClasses,
        ];
    }

    public function normalizeClassKey(string $name): string
    {
        $clean = strtoupper(trim($name));
        $clean = preg_replace('/[^A-Z0-9]+/', ' ', $clean);
        $parts = array_values(array_filter(explode(' ', trim((string) $clean))));
        if (count($parts) >= 2 && is_numeric($parts[1])) {
            $parts[1] = (string) ((int) $parts[1]); // "01" -> "1"
        }
        return strtolower(implode('-', $parts));
    }

    private function normalizeTeacherName(string $name, bool $stripTitles = false): string
    {
        $clean = trim($name);
        if ($stripTitles && str_contains($clean, ',')) {
            $clean = trim(explode(',', $clean, 2)[0]);
        }
        $clean = preg_replace('/\s+/', ' ', mb_strtolower($clean, 'UTF-8'));
        return trim((string) $clean);
    }
}
