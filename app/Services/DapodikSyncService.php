<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\AppSetting;
use App\Models\ChatRoom;
use App\Models\ChatRoomParticipant;
use App\Models\SchoolClass;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DapodikSyncService
{
    public function filterRegularRombel(array $rombelRows): array
    {
        return array_values(array_filter($rombelRows, function ($row) {
            if (! is_array($row)) {
                return false;
            }

            $name = trim((string) ($row['nama'] ?? ''));
            if ($name === '') {
                return false;
            }

            if (array_key_exists('jenis_rombel', $row) && $row['jenis_rombel'] !== null && $row['jenis_rombel'] !== '') {
                return (string) $row['jenis_rombel'] === '1';
            }

            if (! empty($row['jenis_rombel_str'])) {
                $str = strtolower((string) $row['jenis_rombel_str']);
                if (str_contains($str, 'ekstra') || str_contains($str, 'teori') || str_contains($str, 'praktik')) {
                    return false;
                }

                return str_contains($str, 'kelas') || str_contains($str, 'reguler');
            }

            return true;
        }));
    }

    public function resolveClassMatch(string $rombelName, ?array $allClassesCache = null): ?SchoolClass
    {
        $trimmed = trim($rombelName);
        if ($trimmed === '') {
            return null;
        }

        $classes = $allClassesCache ?? SchoolClass::all()->all();
        $lowerTarget = strtolower($trimmed);

        foreach ($classes as $class) {
            if (strtolower(trim((string) $class->name)) === $lowerTarget) {
                return $class;
            }
        }

        $normTarget = $this->normalizeClassKey($trimmed);
        if ($normTarget !== '') {
            $normMatches = array_values(array_filter(
                $classes,
                fn (SchoolClass $c) => $this->normalizeClassKey((string) $c->name) === $normTarget
            ));
            if (count($normMatches) === 1) {
                return $normMatches[0];
            }

            $trimZeroTarget = $this->trimClassLeadingZeros($normTarget);
            $zeroMatches = array_values(array_filter(
                $classes,
                fn (SchoolClass $c) => $this->trimClassLeadingZeros($this->normalizeClassKey((string) $c->name)) === $trimZeroTarget
            ));
            if (count($zeroMatches) === 1) {
                return $zeroMatches[0];
            }
        }

        return null;
    }

    public function normalizeGrade(?string $tingkatId, string $className): ?string
    {
        $cleanId = trim((string) $tingkatId);
        if ($cleanId !== '' && preg_match('/^\d{1,2}$/', $cleanId)) {
            return (string) ((int) $cleanId);
        }

        if (preg_match('/^(XII|XI|X)\b/i', trim($className), $m) || preg_match('/^(XII|XI|X)[\-\s_0-9]/i', trim($className), $m)) {
            return match (strtoupper($m[1])) {
                'X'   => '10',
                'XI'  => '11',
                'XII' => '12',
                default => null,
            };
        }

        return null;
    }

    public function matchHomeroomTeacher(?string $teacherName): ?int
    {
        $raw = trim((string) $teacherName);
        if ($raw === '') {
            return null;
        }

        $teachers = User::where('role', 'guru')->get(['id', 'name']);
        $lowerRaw = mb_strtolower($raw);

        $exact = $teachers->filter(fn (User $t) => mb_strtolower(trim((string) $t->name)) === $lowerRaw);
        if ($exact->count() === 1) {
            return $exact->first()->id;
        }

        $strippedTarget = $this->stripPersonTitles($raw);
        if ($strippedTarget === '') {
            return null;
        }

        $fuzzy = $teachers->filter(fn (User $t) => $this->stripPersonTitles((string) $t->name) === $strippedTarget);
        if ($fuzzy->count() === 1) {
            return $fuzzy->first()->id;
        }

        return null;
    }

    public function syncClasses(array $rombelRows, bool $syncHomeroom = true, bool $dryRun = false): array
    {
        $regularRombels = $this->filterRegularRombel($rombelRows);
        $allClasses = SchoolClass::all()->all();

        $matched = 0;
        $created = 0;
        $homeroomUpdated = 0;
        $newClassNames = [];
        $rombelIdMap = [];
        $rombelNameMap = [];
        $newRombelIds = [];
        $newRombelNames = [];
        $warnings = [];

        foreach ($regularRombels as $row) {
            $name = trim((string) ($row['nama'] ?? ''));
            if ($name === '') {
                continue;
            }

            $rombelId = trim((string) ($row['rombongan_belajar_id'] ?? ''));
            $grade = $this->normalizeGrade(
                isset($row['tingkat_pendidikan_id']) ? (string) $row['tingkat_pendidikan_id'] : null,
                $name
            );
            $teacherName = trim((string) ($row['nama_ptk'] ?? $row['nama_wali'] ?? $row['ptk_id_str'] ?? ''));
            $matchedTeacherId = $syncHomeroom ? $this->matchHomeroomTeacher($teacherName) : null;

            $existingClass = $this->resolveClassMatch($name, $allClasses);

            if ($existingClass) {
                $matched++;
                $rombelNameMap[strtolower($name)] = $existingClass->id;
                if ($rombelId !== '') {
                    $rombelIdMap[$rombelId] = $existingClass->id;
                }

                if ($syncHomeroom && $matchedTeacherId && (int) $existingClass->homeroom_teacher_id !== $matchedTeacherId) {
                    if (! $dryRun) {
                        $existingClass->update(['homeroom_teacher_id' => $matchedTeacherId]);
                    }
                    $homeroomUpdated++;
                }
            } else {
                $created++;
                $newClassNames[] = $name;

                if ($dryRun) {
                    $newRombelNames[strtolower($name)] = $name;
                    if ($rombelId !== '') {
                        $newRombelIds[$rombelId] = $name;
                    }
                } else {
                    $newClass = SchoolClass::create([
                        'name'                => $name,
                        'grade'               => $grade,
                        'homeroom_teacher_id' => $matchedTeacherId,
                    ]);
                    $allClasses[] = $newClass;
                    $rombelNameMap[strtolower($name)] = $newClass->id;
                    if ($rombelId !== '') {
                        $rombelIdMap[$rombelId] = $newClass->id;
                    }
                    if ($matchedTeacherId) {
                        $homeroomUpdated++;
                    }
                }
            }

            if ($syncHomeroom && $teacherName !== '' && $matchedTeacherId === null) {
                $warnings[] = "Wali kelas '{$teacherName}' pada rombel '{$name}' belum cocok otomatis dengan data guru SIMAK.";
            }
        }

        return [
            'rombel_total'     => count($regularRombels),
            'matched'          => $matched,
            'created'          => $created,
            'homeroom_updated' => $homeroomUpdated,
            'new_class_names'  => $newClassNames,
            'rombel_id_map'    => $rombelIdMap,
            'rombel_name_map'  => $rombelNameMap,
            'new_rombel_ids'   => $newRombelIds,
            'new_rombel_names' => $newRombelNames,
            'warnings'         => array_values(array_unique($warnings)),
        ];
    }

    public function deduplicateStudents(array $pdRows, array $regularRombelIds = []): array
    {
        $regularSet = array_flip(array_map('strval', $regularRombelIds));
        $buckets = [];

        foreach ($pdRows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $nisn = trim((string) ($row['nisn'] ?? ''));
            $pdId = trim((string) ($row['peserta_didik_id'] ?? ''));
            $nipd = trim((string) ($row['nipd'] ?? $row['nis'] ?? ''));

            if ($nisn !== '') {
                $key = 'nisn:' . $nisn;
            } elseif ($pdId !== '') {
                $key = 'pdid:' . $pdId;
            } elseif ($nipd !== '') {
                $key = 'nipd:' . $nipd;
            } else {
                $key = 'idx:' . count($buckets);
            }

            $score = 0;
            $rId = trim((string) ($row['rombongan_belajar_id'] ?? ''));
            $rName = trim((string) ($row['nama_rombel'] ?? ''));
            if ($rId !== '' && isset($regularSet[$rId])) {
                $score += 2;
            }
            if ($rName !== '') {
                $score += 1;
            }

            if (! isset($buckets[$key]) || $score > $buckets[$key]['score']) {
                $buckets[$key] = ['score' => $score, 'row' => $row];
            }
        }

        return array_values(array_map(fn (array $item) => $item['row'], $buckets));
    }

    public function mapStudentRow(array $row, array $rombelIdMap = [], array $rombelNameMap = [], ?array $allClassesCache = null): array
    {
        $nisn = $this->cleanString($row['nisn'] ?? null);
        $nis = $this->cleanString($row['nipd'] ?? $row['nis'] ?? null);
        $name = $this->cleanString($row['nama'] ?? null);
        $gender = $this->normalizeGender((string) ($row['jenis_kelamin'] ?? ''));

        $rawEmail = strtolower(trim((string) ($row['email'] ?? '')));
        $email = ($rawEmail !== '' && filter_var($rawEmail, FILTER_VALIDATE_EMAIL)) ? $rawEmail : null;

        $rawPhone = $row['nomor_telepon_seluler'] ?? $row['nomor_telepon_rumah'] ?? null;
        $phone = User::formatPhoneNumber(is_scalar($rawPhone) ? (string) $rawPhone : null);

        $rombelId = trim((string) ($row['rombongan_belajar_id'] ?? ''));
        $rombelName = trim((string) ($row['nama_rombel'] ?? ''));

        $classId = null;
        if ($rombelId !== '' && isset($rombelIdMap[$rombelId])) {
            $classId = (int) $rombelIdMap[$rombelId];
        } elseif ($rombelName !== '' && isset($rombelNameMap[strtolower($rombelName)])) {
            $classId = (int) $rombelNameMap[strtolower($rombelName)];
        } elseif ($rombelName !== '') {
            $classId = $this->resolveClassMatch($rombelName, $allClassesCache)?->id;
        }

        $rt = $this->cleanString($row['rt'] ?? null);
        $rw = $this->cleanString($row['rw'] ?? null);
        $rtRw = ($rt || $rw) ? trim(($rt ?? '0') . '/' . ($rw ?? '0'), '/') : null;

        $height = isset($row['tinggi_badan']) && is_numeric($row['tinggi_badan']) && (int) $row['tinggi_badan'] > 0
            ? (int) $row['tinggi_badan']
            : null;
        $weight = isset($row['berat_badan']) && is_numeric($row['berat_badan']) && (int) $row['berat_badan'] > 0
            ? (int) $row['berat_badan']
            : null;
        $childOrder = isset($row['anak_keberapa']) && is_numeric($row['anak_keberapa']) && (int) $row['anak_keberapa'] > 0
            ? (int) $row['anak_keberapa']
            : null;

        $fatherName = $this->cleanString($row['nama_ayah'] ?? null);
        $motherName = $this->cleanString($row['nama_ibu'] ?? null);
        $guardianName = $this->cleanString($row['nama_wali'] ?? null);

        $fields = array_filter([
            'name'             => $name,
            'nis'              => $nis,
            'gender'           => $gender,
            'nik'              => $this->cleanString($row['nik'] ?? null),
            'birth_place'      => $this->cleanString($row['tempat_lahir'] ?? null),
            'birth_date'       => $this->parseDate($row['tanggal_lahir'] ?? null),
            'religion'         => $this->cleanString($row['agama_id_str'] ?? $row['agama'] ?? null),
            'address'          => $this->cleanString($row['alamat_jalan'] ?? null),
            'rt_rw'            => $rtRw,
            'kelurahan'        => $this->cleanString($row['desa_kelurahan'] ?? $row['kelurahan'] ?? null),
            'kecamatan'        => $this->cleanString($row['kecamatan'] ?? null),
            'kabupaten'        => $this->cleanString($row['kabupaten'] ?? $row['nama_kabupaten'] ?? null),
            'residence_status' => $this->cleanString($row['jenis_tinggal_id_str'] ?? null),
            'transportation'   => $this->cleanString($row['alat_transportasi_id_str'] ?? null),
            'child_order'      => $childOrder,
            'height_cm'        => $height,
            'weight_kg'        => $weight,
            'father_name'      => $fatherName,
            'father_job'       => $this->cleanString($row['pekerjaan_ayah_id_str'] ?? null),
            'father_education' => $this->cleanString($row['pendidikan_ayah_id_str'] ?? null),
            'father_income'    => $this->cleanString($row['penghasilan_ayah_id_str'] ?? null),
            'mother_name'      => $motherName,
            'mother_job'       => $this->cleanString($row['pekerjaan_ibu_id_str'] ?? null),
            'mother_education' => $this->cleanString($row['pendidikan_ibu_id_str'] ?? null),
            'mother_income'    => $this->cleanString($row['penghasilan_ibu_id_str'] ?? null),
            'guardian_name'    => $guardianName,
            'guardian_job'     => $this->cleanString($row['pekerjaan_wali_id_str'] ?? null),
            'guardian_education' => $this->cleanString($row['pendidikan_wali_id_str'] ?? null),
            'guardian_income'  => $this->cleanString($row['penghasilan_wali_id_str'] ?? null),
            'prev_school_name' => $this->cleanString($row['sekolah_asal'] ?? null),
            'admission_date'   => $this->parseDate($row['tanggal_masuk_sekolah'] ?? null),
        ], fn ($v) => $v !== null && $v !== '');

        if ($classId !== null) {
            $fields['class_id'] = $classId;
        }

        return [
            'nisn'                  => $nisn,
            'nis'                   => $nis,
            'name'                  => $name,
            'email'                 => $email,
            'phone'                 => $phone,
            'rombel_id'             => $rombelId,
            'rombel_name'           => $rombelName,
            'class_id'              => $classId,
            'parent_name_candidate' => $fatherName ?: ($motherName ?: $guardianName),
            'fields'                => $fields,
        ];
    }

    public function preview(array $rombelRows, array $pdRows, bool $overwriteContact = true, bool $syncHomeroom = true): array
    {
        $classSummary = $this->syncClasses($rombelRows, $syncHomeroom, true);
        $regularRombelIds = array_merge(
            array_keys($classSummary['rombel_id_map']),
            array_keys($classSummary['new_rombel_ids'])
        );

        $students = $this->deduplicateStudents($pdRows, $regularRombelIds);
        $allClasses = SchoolClass::all()->all();

        $toCreate = 0;
        $toUpdate = 0;
        $toMoveClass = 0;
        $unchanged = 0;
        $skipped = 0;
        $sampleChanges = [];
        $pulledNisns = [];
        $pulledNis = [];

        foreach ($students as $row) {
            $mapped = $this->mapStudentRow($row, $classSummary['rombel_id_map'], $classSummary['rombel_name_map'], $allClasses);

            if ($mapped['nisn']) {
                $pulledNisns[] = $mapped['nisn'];
            }
            if ($mapped['nis']) {
                $pulledNis[] = $mapped['nis'];
            }

            if (! $mapped['name'] && ! $mapped['nisn'] && ! $mapped['nis']) {
                $skipped++;
                continue;
            }

            $existing = $this->findExistingStudent($mapped['nisn'], $mapped['nis'], $mapped['email']);

            if (! $existing) {
                if (! $mapped['name']) {
                    $skipped++;
                    continue;
                }

                $toCreate++;
                if (count($sampleChanges) < 20) {
                    $sampleChanges[] = [
                        'action' => 'Baru',
                        'nisn'   => $mapped['nisn'] ?: '-',
                        'name'   => $mapped['name'],
                        'detail' => 'Kelas: ' . ($mapped['rombel_name'] ?: '-'),
                    ];
                }
                continue;
            }

            $changes = $this->computeStudentChanges($existing, $mapped, $overwriteContact);
            $newRombelName = null;
            if ($mapped['rombel_id'] !== '' && isset($classSummary['new_rombel_ids'][$mapped['rombel_id']])) {
                $newRombelName = $classSummary['new_rombel_ids'][$mapped['rombel_id']];
            } elseif ($mapped['rombel_name'] !== '' && isset($classSummary['new_rombel_names'][strtolower($mapped['rombel_name'])])) {
                $newRombelName = $classSummary['new_rombel_names'][strtolower($mapped['rombel_name'])];
            }

            if (isset($changes['class_id']) || $newRombelName !== null) {
                $toMoveClass++;
            }

            if (! empty($changes) || $newRombelName !== null) {
                $toUpdate++;
                if (count($sampleChanges) < 20) {
                    $changedKeys = array_keys($changes);
                    if ($newRombelName !== null && ! in_array('class_id', $changedKeys, true)) {
                        $changedKeys[] = 'class_id (' . $newRombelName . ')';
                    }
                    $sampleChanges[] = [
                        'action' => 'Update',
                        'nisn'   => $existing->nisn ?: ($mapped['nisn'] ?: '-'),
                        'name'   => $existing->name,
                        'detail' => implode(', ', $changedKeys),
                    ];
                }
            } else {
                $unchanged++;
            }
        }

        $missing = $this->findMissingSimakStudents($pulledNisns, $pulledNis);

        return [
            'rombel_total'        => $classSummary['rombel_total'],
            'classes_matched'     => $classSummary['matched'],
            'classes_to_create'   => $classSummary['created'],
            'new_class_names'     => $classSummary['new_class_names'],
            'homeroom_to_update'  => $classSummary['homeroom_updated'],
            'pd_total'            => count($students),
            'to_create'           => $toCreate,
            'to_update'           => $toUpdate,
            'to_move_class'       => $toMoveClass,
            'unchanged'           => $unchanged,
            'skipped'             => $skipped,
            'sample_changes'      => $sampleChanges,
            'warnings'            => $classSummary['warnings'],
            'missing_in_dapodik'  => $missing,
        ];
    }

    public function syncStudentChunk(array $pdChunk, array $rombelIdMap, array $rombelNameMap, bool $overwriteContact = true): array
    {
        $created = 0;
        $updated = 0;
        $movedClass = 0;
        $unchanged = 0;
        $skipped = 0;
        $errors = [];
        $warnings = [];

        $allClasses = SchoolClass::all()->all();
        $classChangesToSyncChat = [];

        User::withoutEvents(function () use (
            $pdChunk,
            $rombelIdMap,
            $rombelNameMap,
            $overwriteContact,
            $allClasses,
            &$created,
            &$updated,
            &$movedClass,
            &$unchanged,
            &$skipped,
            &$errors,
            &$warnings,
            &$classChangesToSyncChat
        ) {
            foreach ($pdChunk as $row) {
                if (! is_array($row)) {
                    $skipped++;
                    continue;
                }

                $mapped = $this->mapStudentRow($row, $rombelIdMap, $rombelNameMap, $allClasses);

                if (! $mapped['name'] && ! $mapped['nisn'] && ! $mapped['nis']) {
                    $skipped++;
                    continue;
                }

                $existing = $this->findExistingStudent($mapped['nisn'], $mapped['nis'], $mapped['email']);

                if ($existing) {
                    $changes = $this->computeStudentChanges($existing, $mapped, $overwriteContact);

                    if (isset($changes['email']) && filled($changes['email'])) {
                        $nonStudentConflict = User::where('email', $changes['email'])
                            ->where('id', '!=', $existing->id)
                            ->whereNotIn('role', ['siswa', 'pengelola'])
                            ->exists();

                        if ($nonStudentConflict) {
                            $warnings[] = "Email {$changes['email']} untuk siswa {$existing->name} dipakai akun non-siswa; email dilewati.";
                            unset($changes['email']);
                        } else {
                            $conflicts = User::where('email', $changes['email'])
                                ->where('id', '!=', $existing->id)
                                ->get();
                            foreach ($conflicts as $cu) {
                                $cu->update(['email' => 'old_' . $cu->id . '_' . time() . '@siswa.sims.sch.id']);
                            }
                        }
                    }

                    if (isset($changes['nis']) && filled($changes['nis'])) {
                        $nonStudentNisConflict = User::where('nis', $changes['nis'])
                            ->where('id', '!=', $existing->id)
                            ->whereNotIn('role', ['siswa', 'pengelola'])
                            ->exists();

                        if ($nonStudentNisConflict) {
                            unset($changes['nis']);
                        } else {
                            User::where('nis', $changes['nis'])
                                ->where('id', '!=', $existing->id)
                                ->update(['nis' => null]);
                        }
                    }

                    if (! empty($changes)) {
                        $oldClassId = $existing->class_id ? (int) $existing->class_id : null;
                        $existing->update($changes);
                        $updated++;

                        if (isset($changes['class_id'])) {
                            $movedClass++;
                            $classChangesToSyncChat[] = [
                                'user'         => $existing->fresh(),
                                'old_class_id' => $oldClassId,
                            ];
                        }
                    } else {
                        $unchanged++;
                    }
                } else {
                    if (! $mapped['name']) {
                        $errors[] = 'Siswa baru dengan NISN ' . ($mapped['nisn'] ?: '-') . ' dilewati karena nama kosong.';
                        $skipped++;
                        continue;
                    }

                    $email = $mapped['email'];
                    if (! $email || User::where('email', $email)->exists()) {
                        $emailKey = $mapped['nisn'] ?: ($mapped['nis'] ?: 'siswa' . random_int(1000, 9999));
                        $email = $emailKey . '@siswa.sims.sch.id';
                        while (User::where('email', $email)->exists()) {
                            $email = $emailKey . '_' . random_int(100, 999) . '@siswa.sims.sch.id';
                        }
                    }

                    if ($mapped['nis']) {
                        $nonStudentNisConflict = User::where('nis', $mapped['nis'])
                            ->whereNotIn('role', ['siswa', 'pengelola'])
                            ->exists();
                        if ($nonStudentNisConflict) {
                            $mapped['fields']['nis'] = null;
                        } else {
                            User::where('nis', $mapped['nis'])->update(['nis' => null]);
                        }
                    }

                    if ($mapped['nisn']) {
                        User::where('nisn', $mapped['nisn'])->update(['nisn' => null]);
                    }

                    $defaultPassword = $mapped['nisn'] ?: ($mapped['nis'] ?: $email);

                    $payload = array_merge($mapped['fields'], [
                        'name'                 => $mapped['name'],
                        'email'                => $email,
                        'password'             => Hash::make($defaultPassword, ['rounds' => 4]),
                        'must_change_password' => true,
                        'role'                 => 'siswa',
                        'nisn'                 => $mapped['nisn'],
                        'qr_code_token'        => (string) Str::uuid(),
                    ]);

                    if ($mapped['phone']) {
                        $payload['phone'] = $mapped['phone'];
                    }
                    if ($mapped['parent_name_candidate']) {
                        $payload['parent_name'] = $mapped['parent_name_candidate'];
                    }

                    $createdUser = User::create($payload);
                    $created++;

                    if ($createdUser->class_id) {
                        $classChangesToSyncChat[] = [
                            'user'         => $createdUser,
                            'old_class_id' => null,
                        ];
                    }
                }
            }
        });

        foreach ($classChangesToSyncChat as $item) {
            $this->syncStudentChatRooms($item['user'], $item['old_class_id']);
        }

        return [
            'created'     => $created,
            'updated'     => $updated,
            'moved_class' => $movedClass,
            'unchanged'   => $unchanged,
            'skipped'     => $skipped,
            'errors'      => $errors,
            'warnings'    => $warnings,
        ];
    }

    public function finalizeSync(array $pulledNisns, array $pulledNis, array $summary): array
    {
        try {
            OrangtuaSyncService::syncAll();
        } catch (\Throwable) {
            // Abaikan error sync orangtua agar hasil sinkronisasi utama tetap tampil
        }

        $missing = $this->findMissingSimakStudents($pulledNisns, $pulledNis);

        $storedSummary = [
            'synced_at'          => now()->toIso8601String(),
            'rombel_total'       => (int) ($summary['rombel_total'] ?? 0),
            'classes_matched'    => (int) ($summary['classes_matched'] ?? 0),
            'classes_created'    => (int) ($summary['classes_created'] ?? 0),
            'homeroom_updated'   => (int) ($summary['homeroom_updated'] ?? 0),
            'created'            => (int) ($summary['created'] ?? 0),
            'updated'            => (int) ($summary['updated'] ?? 0),
            'moved_class'        => (int) ($summary['moved_class'] ?? 0),
            'unchanged'          => (int) ($summary['unchanged'] ?? 0),
            'skipped'            => (int) ($summary['skipped'] ?? 0),
            'missing_count'      => count($missing),
        ];

        AppSetting::set(DapodikWebServiceClient::KEY_LAST_SYNC, $storedSummary);

        try {
            ActivityLog::record('dapodik_sync', null, $storedSummary);
        } catch (\Throwable) {
            // Abaikan jika logging gagal (mis. context CLI tanpa tabel/request)
        }

        return [
            'summary'            => $storedSummary,
            'missing_in_dapodik' => $missing,
        ];
    }

    public function findMissingSimakStudents(array $pulledNisns, array $pulledNis): array
    {
        $nisnSet = array_flip(array_values(array_filter(array_map('trim', $pulledNisns))));
        $nisSet = array_flip(array_values(array_filter(array_map('trim', $pulledNis))));

        $students = User::with('schoolClass:id,name')
            ->whereIn('role', ['siswa', 'pengelola'])
            ->orderBy('name')
            ->get(['id', 'name', 'nisn', 'nis', 'class_id']);

        $missing = [];
        foreach ($students as $student) {
            $sNisn = trim((string) $student->nisn);
            $sNis = trim((string) $student->nis);

            $foundByNisn = $sNisn !== '' && isset($nisnSet[$sNisn]);
            $foundByNis = $sNis !== '' && isset($nisSet[$sNis]);

            if (! $foundByNisn && ! $foundByNis) {
                $missing[] = [
                    'id'         => $student->id,
                    'name'       => $student->name,
                    'nisn'       => $student->nisn ?: '-',
                    'nis'        => $student->nis ?: '-',
                    'class_name' => $student->schoolClass?->name ?: '-',
                ];
            }
        }

        return $missing;
    }

    private function findExistingStudent(?string $nisn, ?string $nis, ?string $email): ?User
    {
        if ($nisn) {
            $found = User::where('nisn', $nisn)->whereIn('role', ['siswa', 'pengelola'])->first();
            if ($found) {
                return $found;
            }
        }

        if ($nis) {
            $found = User::where('nis', $nis)->whereIn('role', ['siswa', 'pengelola'])->first();
            if ($found) {
                return $found;
            }
        }

        if ($email && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $found = User::where('email', $email)->whereIn('role', ['siswa', 'pengelola'])->first();
            if ($found) {
                return $found;
            }
        }

        return null;
    }

    private function computeStudentChanges(User $existing, array $mapped, bool $overwriteContact): array
    {
        $changes = [];

        if ($mapped['nisn'] && empty($existing->nisn)) {
            $changes['nisn'] = $mapped['nisn'];
        }

        foreach ($mapped['fields'] as $field => $newVal) {
            if (in_array($field, ['birth_date', 'admission_date'], true)) {
                $oldFormatted = $existing->{$field}?->format('Y-m-d');
                if ($oldFormatted !== $newVal) {
                    $changes[$field] = $newVal;
                }
                continue;
            }

            if (in_array($field, ['class_id', 'child_order', 'height_cm', 'weight_kg'], true)) {
                if ((int) $existing->{$field} !== (int) $newVal) {
                    $changes[$field] = (int) $newVal;
                }
                continue;
            }

            if ($this->isDifferent($existing->{$field}, $newVal)) {
                $changes[$field] = $newVal;
            }
        }

        if ($mapped['email']) {
            $existingEmail = trim((string) $existing->email);
            $canUpdateEmail = $overwriteContact
                || $existingEmail === ''
                || str_ends_with(strtolower($existingEmail), '@siswa.sims.sch.id');

            if ($canUpdateEmail && strtolower($existingEmail) !== strtolower($mapped['email'])) {
                $changes['email'] = $mapped['email'];
            }
        }

        if ($mapped['phone']) {
            $existingPhone = trim((string) $existing->phone);
            $canUpdatePhone = $overwriteContact || $existingPhone === '';

            if ($canUpdatePhone && $this->isDifferent($existingPhone, $mapped['phone'])) {
                $changes['phone'] = $mapped['phone'];
            }
        }

        if ($mapped['parent_name_candidate'] && trim((string) $existing->parent_name) === '') {
            $changes['parent_name'] = $mapped['parent_name_candidate'];
        }

        return $changes;
    }

    private function syncStudentChatRooms(?User $user, ?int $oldClassId): void
    {
        if (! $user) {
            return;
        }

        try {
            if ($oldClassId) {
                $oldGroupRoom = ChatRoom::where('school_class_id', $oldClassId)
                    ->where('type', 'class_group')
                    ->first();
                if ($oldGroupRoom) {
                    ChatRoomParticipant::where('chat_room_id', $oldGroupRoom->id)
                        ->where('user_id', $user->id)
                        ->delete();
                }
            }

            if ($user->class_id) {
                $newClass = SchoolClass::find($user->class_id);
                if ($newClass) {
                    $chatService = app(ChatService::class);
                    $chatService->getOrCreateClassGroupRoom($newClass);
                    $chatService->getOrCreateRoomForStudent($user, 'trio');
                }
            }
        } catch (\Throwable) {
            // Jangan gagalkan sinkronisasi Dapodik apabila grup chat gagal diperbarui
        }
    }

    private function normalizeClassKey(string $name): string
    {
        return preg_replace('/[\s\-_]+/', '', strtolower(trim($name))) ?? '';
    }

    private function trimClassLeadingZeros(string $normalizedKey): string
    {
        return preg_replace('/(\D)0+(\d+)$/', '$1$2', $normalizedKey) ?? $normalizedKey;
    }

    private function stripPersonTitles(string $name): string
    {
        $base = explode(',', $name)[0] ?? $name;
        $base = preg_replace('/^(drs|dra|dr|ir|prof|hj|h|i|ni|putu|made|komang|ketut)\.\s+/i', '$1 ', trim($base)) ?? $base;
        $base = preg_replace('/^(drs|dra|dr|ir|prof|hj|h)\.?\s+/i', '', trim($base)) ?? $base;
        $base = preg_replace('/\s+/', ' ', $base) ?? $base;

        return mb_strtolower(trim($base));
    }

    private function normalizeGender(string $value): ?string
    {
        $v = strtoupper(trim($value));
        if (in_array($v, ['L', 'LAKI-LAKI', 'LAKI LAKI', 'LAKILAKI'], true)) {
            return 'L';
        }
        if (in_array($v, ['P', 'PEREMPUAN', 'WANITA'], true)) {
            return 'P';
        }

        return null;
    }

    private function parseDate(mixed $value): ?string
    {
        if (empty($value) || ! is_scalar($value)) {
            return null;
        }

        $str = trim((string) $value);
        if ($str === '' || $str === '0000-00-00') {
            return null;
        }

        try {
            return Carbon::parse($str)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function cleanString(mixed $value): ?string
    {
        if ($value === null || ! is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function isDifferent(mixed $oldVal, mixed $newVal): bool
    {
        return trim((string) $oldVal) !== trim((string) $newVal);
    }
}
