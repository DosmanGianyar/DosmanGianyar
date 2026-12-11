<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\AppSetting;
use App\Models\ChatRoom;
use App\Models\ChatRoomParticipant;
use App\Models\Room;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DapodikSyncService
{
    private const STAFF_ROLES = [
        'guru', 'pegawai', 'admin',
        'admin_kesiswaan', 'admin_kurikulum', 'admin_sarpras',
        'admin_humas', 'admin_perpustakaan', 'admin_prestasi', 'admin_reset_password',
    ];

    private const GTK_FIELD_LABELS = [
        'dapodik_id'        => 'PTK ID Dapodik',
        'name'              => 'Nama Lengkap',
        'nip'               => 'NIP',
        'nuptk'             => 'NUPTK',
        'nik'               => 'NIK',
        'gender'            => 'Jenis Kelamin',
        'birth_place'       => 'Tempat Lahir',
        'birth_date'        => 'Tanggal Lahir',
        'religion'          => 'Agama',
        'employment_status' => 'Status Kepegawaian',
        'rank_grade'        => 'Pangkat/Golongan',
        'ptk_type'          => 'Jenis PTK',
        'last_education'    => 'Pendidikan Terakhir',
        'study_field'       => 'Bidang Studi',
        'tmt_date'          => 'TMT Pengangkatan',
        'address'           => 'Alamat',
        'position'          => 'Jabatan',
        'subject'           => 'Mata Pelajaran',
        'email'             => 'Email',
        'phone'             => 'No. HP',
    ];

    private const CLASS_FIELD_LABELS = [
        'dapodik_id'          => 'ID Rombel Dapodik',
        'grade'               => 'Tingkat',
        'curriculum'          => 'Kurikulum',
        'semester_id'         => 'Semester',
        'room_name'           => 'Ruang Kelas',
        'major'               => 'Jurusan',
        'homeroom_teacher_id' => 'Wali Kelas',
    ];

    private const STUDENT_FIELD_LABELS = [
        'dapodik_id'            => 'ID Dapodik',
        'dapodik_registrasi_id' => 'ID Registrasi Dapodik',
        'name'                  => 'Nama Lengkap',
        'nis'                   => 'NIS',
        'nisn'                  => 'NISN',
        'gender'                => 'Jenis Kelamin',
        'class_id'              => 'Kelas',
        'email'                 => 'Email',
        'phone'                 => 'No. HP',
        'nik'                   => 'NIK',
        'no_kk'                 => 'No. KK',
        'birth_certificate_no'  => 'No. Akta Lahir',
        'birth_place'           => 'Tempat Lahir',
        'birth_date'            => 'Tanggal Lahir',
        'religion'              => 'Agama',
        'address'               => 'Alamat',
        'rt_rw'                 => 'RT/RW',
        'kelurahan'             => 'Desa/Kelurahan',
        'kecamatan'             => 'Kecamatan',
        'kabupaten'             => 'Kabupaten',
        'postal_code'           => 'Kode Pos',
        'home_latitude'         => 'Lintang Rumah',
        'home_longitude'        => 'Bujur Rumah',
        'residence_status'      => 'Jenis Tinggal',
        'transportation'        => 'Alat Transportasi',
        'distance_km'           => 'Jarak Rumah (km)',
        'travel_time_minutes'   => 'Waktu Tempuh (menit)',
        'child_order'           => 'Anak Ke-',
        'siblings_count'        => 'Jumlah Saudara',
        'height_cm'             => 'Tinggi Badan (cm)',
        'weight_kg'             => 'Berat Badan (kg)',
        'special_needs'         => 'Kebutuhan Khusus',
        'registration_type'     => 'Jenis Pendaftaran',
        'curriculum'            => 'Kurikulum',
        'prev_school_name'      => 'Sekolah Asal',
        'prev_sttb_no'          => 'No. Seri Ijazah',
        'prev_exam_no'          => 'No. Peserta Ujian',
        'admission_date'        => 'Tanggal Masuk Sekolah',
        'is_kip_recipient'      => 'Penerima KIP',
        'kip_number'            => 'Nomor KIP',
        'kip_name'              => 'Nama pada KIP',
        'is_kps_recipient'      => 'Penerima KPS',
        'kps_number'            => 'Nomor KPS',
        'is_pip_eligible'       => 'Layak PIP',
        'pip_eligible_reason'   => 'Alasan Layak PIP',
        'father_name'           => 'Nama Ayah',
        'father_nik'            => 'NIK Ayah',
        'father_job'            => 'Pekerjaan Ayah',
        'father_education'      => 'Pendidikan Ayah',
        'father_income'         => 'Penghasilan Ayah',
        'mother_name'           => 'Nama Ibu',
        'mother_nik'            => 'NIK Ibu',
        'mother_job'            => 'Pekerjaan Ibu',
        'mother_education'      => 'Pendidikan Ibu',
        'mother_income'         => 'Penghasilan Ibu',
        'guardian_name'         => 'Nama Wali',
        'guardian_nik'          => 'NIK Wali',
        'guardian_job'          => 'Pekerjaan Wali',
        'guardian_education'    => 'Pendidikan Wali',
        'guardian_income'       => 'Penghasilan Wali',
        'parent_name'           => 'Nama Orang Tua',
    ];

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

        $teachers = User::whereIn('role', ['guru', 'admin'])->get(['id', 'name', 'role']);
        $preferred = $teachers->where('role', 'guru');
        if ($preferred->isEmpty()) {
            $preferred = $teachers;
        }

        $lowerRaw = mb_strtolower($raw);
        $exact = $teachers->filter(fn (User $t) => mb_strtolower(trim((string) $t->name)) === $lowerRaw);
        if ($exact->count() === 1) {
            return $exact->first()->id;
        }

        $strippedTarget = $this->stripPersonTitles($raw);
        if ($strippedTarget === '') {
            return null;
        }

        $fuzzy = $preferred->filter(fn (User $t) => $this->stripPersonTitles((string) $t->name) === $strippedTarget);
        if ($fuzzy->count() === 1) {
            return $fuzzy->first()->id;
        }

        $fuzzyAll = $teachers->filter(fn (User $t) => $this->stripPersonTitles((string) $t->name) === $strippedTarget);
        if ($fuzzyAll->count() === 1) {
            return $fuzzyAll->first()->id;
        }

        return null;
    }

    public function syncGtk(array $gtkRows, bool $overwriteContact = true, bool $dryRun = false): array
    {
        $created = 0;
        $updated = 0;
        $unchanged = 0;
        $skipped = 0;
        $ptkIdMap = [];
        $warnings = [];
        $errors = [];
        $changeDetails = [];

        $staffList = User::whereIn('role', self::STAFF_ROLES)->get()->all();

        $run = function () use (
            $gtkRows,
            $overwriteContact,
            $dryRun,
            &$staffList,
            &$created,
            &$updated,
            &$unchanged,
            &$skipped,
            &$ptkIdMap,
            &$warnings,
            &$errors,
            &$changeDetails
        ) {
            foreach ($gtkRows as $row) {
                if (! is_array($row)) {
                    $skipped++;
                    continue;
                }

                $ptkId = $this->cleanString($row['ptk_id'] ?? null);
                $name = $this->cleanString($row['nama'] ?? null);
                $nip = $this->cleanIdentifier($row['nip'] ?? null);
                $nuptk = $this->cleanIdentifier($row['nuptk'] ?? null);
                $nik = $this->cleanIdentifier($row['nik'] ?? null);

                if (! $name && ! $ptkId && ! $nip && ! $nuptk) {
                    $skipped++;
                    continue;
                }

                $rawEmail = strtolower(trim((string) ($row['email'] ?? '')));
                $email = ($rawEmail !== '' && filter_var($rawEmail, FILTER_VALIDATE_EMAIL)) ? $rawEmail : null;
                $rawPhone = $row['nomor_telepon_seluler'] ?? $row['no_hp'] ?? $row['nomor_telepon_rumah'] ?? null;
                $phone = User::formatPhoneNumber(is_scalar($rawPhone) ? (string) $rawPhone : null);

                $ptkType = $this->cleanString($row['jenis_ptk_id_str'] ?? $row['jenis_ptk'] ?? null);
                $jabatanPtk = $this->cleanString($row['jabatan_ptk_id_str'] ?? null);
                $positionCandidate = $jabatanPtk ?? $ptkType;
                $studyField = $this->cleanString($row['bidang_studi_terakhir'] ?? null);

                $fields = array_filter([
                    'dapodik_id'        => $ptkId,
                    'name'              => $name,
                    'nip'               => $nip,
                    'nuptk'             => $nuptk,
                    'nik'               => $nik,
                    'gender'            => $this->normalizeGender((string) ($row['jenis_kelamin'] ?? '')),
                    'birth_place'       => $this->cleanString($row['tempat_lahir'] ?? null),
                    'birth_date'        => $this->parseDate($row['tanggal_lahir'] ?? null),
                    'religion'          => $this->cleanString($row['agama_id_str'] ?? $row['agama'] ?? null),
                    'employment_status' => $this->cleanString($row['status_kepegawaian_id_str'] ?? null),
                    'rank_grade'        => $this->cleanString($row['pangkat_golongan_terakhir'] ?? null),
                    'ptk_type'          => $ptkType,
                    'last_education'    => $this->normalizeEducation($this->cleanString($row['pendidikan_terakhir'] ?? null)),
                    'study_field'       => $studyField,
                    'tmt_date'          => $this->parseDate($row['tmt_pengangkatan'] ?? $row['tanggal_surat_tugas'] ?? null),
                    'address'           => $this->cleanString($row['alamat_jalan'] ?? null),
                ], fn ($v) => $v !== null && $v !== '');

                $existing = $this->findExistingStaff(
                    $staffList,
                    $ptkId,
                    $nip,
                    $nuptk,
                    $nik,
                    $email,
                    $name,
                    $phone,
                    $fields['birth_date'] ?? null,
                    $warnings
                );

                if ($existing) {
                    if ($ptkId) {
                        $ptkIdMap[$ptkId] = $existing->id;
                    }

                    $changes = [];
                    foreach ($fields as $field => $newVal) {
                        if (in_array($field, ['birth_date', 'tmt_date'], true)) {
                            if ($existing->{$field}?->format('Y-m-d') !== $newVal) {
                                $changes[$field] = $newVal;
                            }
                            continue;
                        }

                        if ($this->isDifferent($existing->{$field}, $newVal)) {
                            $changes[$field] = $newVal;
                        }
                    }

                    if ($positionCandidate && trim((string) $existing->position) === '') {
                        $changes['position'] = $positionCandidate;
                    }
                    if ($studyField && trim((string) $existing->subject) === '') {
                        $changes['subject'] = $studyField;
                    }

                    if ($email) {
                        $existingEmail = trim((string) $existing->email);
                        $canUpdateEmail = $overwriteContact
                            || $existingEmail === ''
                            || str_ends_with(strtolower($existingEmail), '.sims.sch.id');

                        if ($canUpdateEmail && strtolower($existingEmail) !== strtolower($email)) {
                            $emailTaken = User::where('email', $email)->where('id', '!=', $existing->id)->exists();
                            if ($emailTaken) {
                                $warnings[] = "Email GTK {$email} ({$existing->name}) sudah digunakan akun lain; email dilewati.";
                            } else {
                                $changes['email'] = $email;
                            }
                        }
                    }

                    if ($phone) {
                        $existingPhone = trim((string) $existing->phone);
                        if (($overwriteContact || $existingPhone === '') && $this->isDifferent($existingPhone, $phone)) {
                            $changes['phone'] = $phone;
                        }
                    }

                    if (isset($changes['nip']) && filled($changes['nip'])) {
                        $nipTaken = User::where('nip', $changes['nip'])->where('id', '!=', $existing->id)->exists();
                        if ($nipTaken) {
                            $warnings[] = "NIP {$changes['nip']} ({$existing->name}) sudah digunakan akun lain; NIP dilewati.";
                            unset($changes['nip']);
                        }
                    }

                    if (! empty($changes)) {
                        $diffs = $this->buildFieldDiffs($existing, $changes, self::GTK_FIELD_LABELS);
                        $changeDetails[] = [
                            'entity_type' => 'GTK',
                            'action'      => $this->resolveUpdateAction($diffs),
                            'name'        => $existing->name,
                            'identifier'  => $existing->nip ?: ($existing->nuptk ?: ($existing->nik ?: '-')),
                            'diffs'       => $diffs,
                        ];

                        if (! $dryRun) {
                            $existing->update($changes);
                        }
                        $updated++;
                    } else {
                        $unchanged++;
                    }
                } else {
                    if (! $name) {
                        $errors[] = 'GTK baru dilewati karena nama kosong.';
                        $skipped++;
                        continue;
                    }

                    $targetRole = $this->resolveStaffRoleFromPtkType($ptkType);

                    $resolvedEmail = $email;
                    if (! $resolvedEmail || User::where('email', $resolvedEmail)->exists()) {
                        $emailKey = $nip ?: ($nuptk ?: 'gtk' . random_int(1000, 9999));
                        $domain = $targetRole === 'pegawai' ? '@pegawai.sims.sch.id' : '@guru.sims.sch.id';
                        $resolvedEmail = $emailKey . $domain;
                        while (User::where('email', $resolvedEmail)->exists()) {
                            $resolvedEmail = $emailKey . '_' . random_int(100, 999) . $domain;
                        }
                    }

                    if ($nip && User::where('nip', $nip)->exists()) {
                        $warnings[] = "NIP {$nip} untuk GTK baru {$name} sudah terdaftar; NIP dikosongkan.";
                        unset($fields['nip']);
                    }

                    if (! $dryRun) {
                        $defaultPass = $fields['nip'] ?? $nuptk ?? $resolvedEmail;
                        $payload = array_merge($fields, [
                            'name'                 => $name,
                            'email'                => $resolvedEmail,
                            'password'             => Hash::make($defaultPass, ['rounds' => 4]),
                            'must_change_password' => true,
                            'role'                 => $targetRole,
                            'qr_code_token'        => (string) Str::uuid(),
                        ]);

                        if ($phone) {
                            $payload['phone'] = $phone;
                        }
                        if ($positionCandidate) {
                            $payload['position'] = $positionCandidate;
                        }
                        if ($studyField) {
                            $payload['subject'] = $studyField;
                        }

                        $newStaff = User::create($payload);
                        $staffList[] = $newStaff;
                        if ($ptkId) {
                            $ptkIdMap[$ptkId] = $newStaff->id;
                        }
                    }
                    $newGtkDiffs = [
                        [
                            'field' => 'role',
                            'label' => 'Peran Akun',
                            'from'  => '(belum ada di SIMAK)',
                            'to'    => strtoupper($targetRole),
                            'kind'  => 'created',
                        ],
                    ];
                    if ($positionCandidate) {
                        $newGtkDiffs[] = [
                            'field' => 'position',
                            'label' => 'Jabatan',
                            'from'  => '(kosong)',
                            'to'    => $positionCandidate,
                            'kind'  => 'created',
                        ];
                    }
                    if ($studyField) {
                        $newGtkDiffs[] = [
                            'field' => 'study_field',
                            'label' => 'Bidang Studi',
                            'from'  => '(kosong)',
                            'to'    => $studyField,
                            'kind'  => 'created',
                        ];
                    }
                    $changeDetails[] = [
                        'entity_type' => 'GTK',
                        'action'      => 'Baru',
                        'name'        => $name,
                        'identifier'  => $fields['nip'] ?? ($nuptk ?: ($nik ?: '-')),
                        'diffs'       => $newGtkDiffs,
                    ];
                    $created++;
                }
            }
        };

        if ($dryRun) {
            $run();
        } else {
            User::withoutEvents($run);
        }

        return [
            'gtk_total'      => count($gtkRows),
            'created'        => $created,
            'updated'        => $updated,
            'unchanged'      => $unchanged,
            'skipped'        => $skipped,
            'ptk_id_map'     => $ptkIdMap,
            'warnings'       => $warnings,
            'errors'         => $errors,
            'change_details' => $changeDetails,
        ];
    }

    public function syncClasses(
        array $rombelRows,
        bool $syncHomeroom = true,
        bool $dryRun = false,
        array $ptkIdMap = [],
        bool $syncRooms = false
    ): array {
        $regularRombels = $this->filterRegularRombel($rombelRows);
        $allClasses = SchoolClass::all()->all();
        $teacherIdNameMap = User::whereIn('role', self::STAFF_ROLES)->pluck('name', 'id')->all();
        $existingRooms = Room::all()->pluck('name')->map(fn ($n) => strtolower(trim((string) $n)))->all();
        $seenRooms = array_flip($existingRooms);

        $matched = 0;
        $created = 0;
        $homeroomUpdated = 0;
        $roomsCreated = 0;
        $newClassNames = [];
        $rombelIdMap = [];
        $rombelNameMap = [];
        $newRombelIds = [];
        $newRombelNames = [];
        $warnings = [];
        $changeDetails = [];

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
            $curriculum = $this->cleanString($row['kurikulum_id_str'] ?? $row['nama_kurikulum'] ?? null);
            $semesterId = $this->cleanString($row['semester_id'] ?? null);
            $roomName = $this->cleanString($row['nama_ruang'] ?? $row['id_ruang_str'] ?? null);
            $major = $this->cleanString($row['jurusan_id_str'] ?? null);
            if ($major && in_array(strtolower($major), ['tidak ada', '-'], true)) {
                $major = null;
            }

            $ptkId = $this->cleanString($row['ptk_id'] ?? null);
            $teacherName = trim((string) ($row['nama_ptk'] ?? $row['nama_wali'] ?? $row['ptk_id_str'] ?? ''));

            $matchedTeacherId = null;
            if ($syncHomeroom) {
                if ($ptkId && isset($ptkIdMap[$ptkId])) {
                    $matchedTeacherId = (int) $ptkIdMap[$ptkId];
                } elseif ($ptkId) {
                    $byDapodik = User::where('dapodik_id', $ptkId)->whereIn('role', self::STAFF_ROLES)->value('id');
                    if ($byDapodik) {
                        $matchedTeacherId = (int) $byDapodik;
                    }
                }
                if ($matchedTeacherId === null && $teacherName !== '') {
                    $matchedTeacherId = $this->matchHomeroomTeacher($teacherName);
                }
            }

            if ($syncRooms && $roomName !== null) {
                $roomKey = strtolower($roomName);
                if (! isset($seenRooms[$roomKey])) {
                    $seenRooms[$roomKey] = true;
                    $roomsCreated++;
                    if (! $dryRun) {
                        Room::create(['name' => $roomName]);
                    }
                }
            }

            $existingClass = null;
            if ($rombelId !== '') {
                foreach ($allClasses as $c) {
                    if ($c->dapodik_id === $rombelId) {
                        $existingClass = $c;
                        break;
                    }
                }
            }
            if (! $existingClass) {
                $existingClass = $this->resolveClassMatch($name, $allClasses);
            }

            if ($existingClass) {
                $matched++;
                $rombelNameMap[strtolower($name)] = $existingClass->id;
                if ($rombelId !== '') {
                    $rombelIdMap[$rombelId] = $existingClass->id;
                }

                $classUpdates = [];
                if ($rombelId !== '' && $existingClass->dapodik_id !== $rombelId) {
                    $classUpdates['dapodik_id'] = $rombelId;
                }
                if ($grade !== null && trim((string) $existingClass->grade) === '') {
                    $classUpdates['grade'] = $grade;
                }
                if ($curriculum !== null && $existingClass->curriculum !== $curriculum) {
                    $classUpdates['curriculum'] = $curriculum;
                }
                if ($semesterId !== null && $existingClass->semester_id !== $semesterId) {
                    $classUpdates['semester_id'] = $semesterId;
                }
                if ($roomName !== null && $existingClass->room_name !== $roomName) {
                    $classUpdates['room_name'] = $roomName;
                }
                if ($major !== null && $existingClass->major !== $major) {
                    $classUpdates['major'] = $major;
                }
                if ($syncHomeroom && $matchedTeacherId && (int) $existingClass->homeroom_teacher_id !== $matchedTeacherId) {
                    $classUpdates['homeroom_teacher_id'] = $matchedTeacherId;
                    $homeroomUpdated++;
                }

                if (! empty($classUpdates)) {
                    $diffs = $this->buildFieldDiffs($existingClass, $classUpdates, self::CLASS_FIELD_LABELS, [], $teacherIdNameMap);
                    $changeDetails[] = [
                        'entity_type' => 'Kelas',
                        'action'      => $this->resolveUpdateAction($diffs),
                        'name'        => $existingClass->name,
                        'identifier'  => 'Tingkat ' . ($grade ?: ($existingClass->grade ?: '-')),
                        'diffs'       => $diffs,
                    ];

                    if (! $dryRun) {
                        $existingClass->update($classUpdates);
                    }
                }
            } else {
                $created++;
                $newClassNames[] = $name;
                $newClassDiffs = [
                    [
                        'field' => 'name',
                        'label' => 'Nama Kelas',
                        'from'  => '(belum ada di SIMAK)',
                        'to'    => $name,
                        'kind'  => 'created',
                    ],
                ];
                if ($matchedTeacherId) {
                    $newClassDiffs[] = [
                        'field' => 'homeroom_teacher_id',
                        'label' => 'Wali Kelas',
                        'from'  => '(kosong)',
                        'to'    => $teacherIdNameMap[$matchedTeacherId] ?? ('#' . $matchedTeacherId),
                        'kind'  => 'created',
                    ];
                }
                $changeDetails[] = [
                    'entity_type' => 'Kelas',
                    'action'      => 'Baru',
                    'name'        => $name,
                    'identifier'  => 'Tingkat ' . ($grade ?: '-'),
                    'diffs'       => $newClassDiffs,
                ];

                if ($dryRun) {
                    $newRombelNames[strtolower($name)] = $name;
                    if ($rombelId !== '') {
                        $newRombelIds[$rombelId] = $name;
                    }
                    if ($matchedTeacherId) {
                        $homeroomUpdated++;
                    }
                } else {
                    $newClass = SchoolClass::create([
                        'name'                => $name,
                        'grade'               => $grade,
                        'major'               => $major,
                        'dapodik_id'          => $rombelId !== '' ? $rombelId : null,
                        'curriculum'          => $curriculum,
                        'semester_id'         => $semesterId,
                        'room_name'           => $roomName,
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
            'rooms_created'    => $roomsCreated,
            'new_class_names'  => $newClassNames,
            'rombel_id_map'    => $rombelIdMap,
            'rombel_name_map'  => $rombelNameMap,
            'new_rombel_ids'   => $newRombelIds,
            'new_rombel_names' => $newRombelNames,
            'warnings'         => array_values(array_unique($warnings)),
            'change_details'   => $changeDetails,
        ];
    }

    public function syncSubjectsAndTeaching(array $rombelRows, array $ptkIdMap = [], bool $dryRun = false): array
    {
        $regularRombels = $this->filterRegularRombel($rombelRows);

        $existingSubjects = Subject::all();
        $subjectByLower = [];
        $usedCodes = [];
        foreach ($existingSubjects as $sub) {
            $subjectByLower[strtolower(trim((string) $sub->name))] = $sub;
            if (filled($sub->code)) {
                $usedCodes[strtoupper(trim((string) $sub->code))] = true;
            }
        }

        $existingPivots = [];
        foreach (DB::table('teacher_subjects')->get(['teacher_id', 'subject_id']) as $pivot) {
            $existingPivots[$pivot->teacher_id . ':' . $pivot->subject_id] = true;
        }

        $seenSubjectNames = [];
        $newSubjectNames = [];
        $seenAssignments = [];
        $subjectsCreated = 0;
        $subjectsMatched = 0;
        $assignmentsLinked = 0;

        foreach ($regularRombels as $rombel) {
            $pembelajaran = $rombel['pembelajaran'] ?? null;
            if (! is_array($pembelajaran)) {
                continue;
            }

            foreach ($pembelajaran as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $rawName = $this->cleanString(
                    $item['mata_pelajaran_id_str'] ?? $item['nama_mata_pelajaran'] ?? null
                );
                if (! $rawName) {
                    continue;
                }

                $subjectName = mb_substr($rawName, 0, 100);
                $lowerName = strtolower($subjectName);

                $subjectModel = $subjectByLower[$lowerName] ?? null;

                if (! isset($seenSubjectNames[$lowerName])) {
                    $seenSubjectNames[$lowerName] = true;

                    if ($subjectModel) {
                        $subjectsMatched++;
                    } else {
                        $subjectsCreated++;
                        $newSubjectNames[] = $subjectName;
                        if (! $dryRun) {
                            $code = $this->generateUniqueSubjectCode($subjectName, $usedCodes);
                            $usedCodes[$code] = true;
                            $subjectModel = Subject::create([
                                'name' => $subjectName,
                                'code' => $code,
                            ]);
                            $subjectByLower[$lowerName] = $subjectModel;
                        }
                    }
                }

                $ptkId = $this->cleanString($item['ptk_id'] ?? null);
                $ptkName = $this->cleanString($item['ptk_id_str'] ?? $item['nama_ptk'] ?? null);

                $teacherId = null;
                if ($ptkId && isset($ptkIdMap[$ptkId])) {
                    $teacherId = (int) $ptkIdMap[$ptkId];
                } elseif ($ptkId) {
                    $byDapodik = User::where('dapodik_id', $ptkId)->whereIn('role', self::STAFF_ROLES)->value('id');
                    if ($byDapodik) {
                        $teacherId = (int) $byDapodik;
                    }
                }
                if ($teacherId === null && $ptkName) {
                    $teacherId = $this->matchHomeroomTeacher($ptkName);
                }

                if ($teacherId) {
                    $assignKey = $teacherId . ':' . $lowerName;
                    if (! isset($seenAssignments[$assignKey])) {
                        $seenAssignments[$assignKey] = true;

                        if ($subjectModel) {
                            $pivotKey = $teacherId . ':' . $subjectModel->id;
                            if (! isset($existingPivots[$pivotKey])) {
                                $assignmentsLinked++;
                                $existingPivots[$pivotKey] = true;
                                if (! $dryRun) {
                                    DB::table('teacher_subjects')->insert([
                                        'teacher_id' => $teacherId,
                                        'subject_id' => $subjectModel->id,
                                        'created_at' => now(),
                                        'updated_at' => now(),
                                    ]);
                                }
                            }
                        } else {
                            // Mapel baru pada mode dry-run: otomatis dianggap akan ditautkan
                            $assignmentsLinked++;
                        }
                    }
                }
            }
        }

        return [
            'subjects_total'     => count($seenSubjectNames),
            'subjects_created'   => $subjectsCreated,
            'subjects_matched'   => $subjectsMatched,
            'assignments_linked' => $assignmentsLinked,
            'new_subject_names'  => $newSubjectNames,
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
        $dapodikId = $this->cleanString($row['peserta_didik_id'] ?? null);
        $nisn = $this->cleanIdentifier($row['nisn'] ?? null);
        $nis = $this->cleanIdentifier($row['nipd'] ?? $row['nis'] ?? null);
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

        $height = $this->positiveInt($row['tinggi_badan'] ?? null);
        $weight = $this->positiveInt($row['berat_badan'] ?? null);
        $childOrder = $this->positiveInt($row['anak_keberapa'] ?? null);
        $siblingsCount = $this->nonNegativeInt($row['jml_saudara_kandung'] ?? null);
        $travelTimeMin = $this->positiveInt($row['waktu_tempuh_ke_sekolah'] ?? null);
        $distanceKm = $this->nonNegativeFloat($row['jarak_rumah_ke_sekolah_km'] ?? null);
        $homeLat = $this->validCoord($row['lintang'] ?? null, -90, 90);
        $homeLng = $this->validCoord($row['bujur'] ?? null, -180, 180);

        $specialNeeds = $this->cleanString($row['kebutuhan_khusus'] ?? $row['kebutuhan_khusus_id_str'] ?? null);
        if ($specialNeeds && in_array(strtolower($specialNeeds), ['tidak ada', 'tidak', '-'], true)) {
            $specialNeeds = null;
        }

        $fatherName = $this->cleanString($row['nama_ayah'] ?? null);
        $motherName = $this->cleanString($row['nama_ibu'] ?? null);
        $guardianName = $this->cleanString($row['nama_wali'] ?? null);

        $fields = array_filter([
            'dapodik_id'            => $dapodikId,
            'dapodik_registrasi_id' => $this->cleanString($row['registrasi_id'] ?? null),
            'name'                  => $name,
            'nis'                   => $nis,
            'gender'                => $gender,
            'nik'                   => $this->cleanIdentifier($row['nik'] ?? null),
            'no_kk'                 => $this->cleanIdentifier($row['no_kk'] ?? $row['nomor_kk'] ?? null),
            'birth_certificate_no'  => $this->cleanString($row['no_registrasi_akta_lahir'] ?? $row['no_akta_lahir'] ?? null),
            'birth_place'           => $this->cleanString($row['tempat_lahir'] ?? null),
            'birth_date'            => $this->parseDate($row['tanggal_lahir'] ?? null),
            'religion'              => $this->cleanString($row['agama_id_str'] ?? $row['agama'] ?? null),
            'address'               => $this->cleanString($row['alamat_jalan'] ?? null),
            'rt_rw'                 => $rtRw,
            'kelurahan'             => $this->cleanString($row['desa_kelurahan'] ?? $row['kelurahan'] ?? null),
            'kecamatan'             => $this->cleanString($row['kecamatan'] ?? null),
            'kabupaten'             => $this->cleanString($row['kabupaten'] ?? $row['nama_kabupaten'] ?? null),
            'postal_code'           => $this->cleanIdentifier($row['kode_pos'] ?? null),
            'home_latitude'         => $homeLat,
            'home_longitude'        => $homeLng,
            'residence_status'      => $this->cleanString($row['jenis_tinggal_id_str'] ?? null),
            'transportation'        => $this->cleanString($row['alat_transportasi_id_str'] ?? null),
            'distance_km'           => $distanceKm,
            'travel_time_minutes'   => $travelTimeMin,
            'child_order'           => $childOrder,
            'siblings_count'        => $siblingsCount,
            'height_cm'             => $height,
            'weight_kg'             => $weight,
            'special_needs'         => $specialNeeds,
            'registration_type'     => $this->cleanString($row['jenis_pendaftaran_id_str'] ?? null),
            'curriculum'            => $this->cleanString($row['kurikulum_id_str'] ?? null),
            'prev_school_name'      => $this->cleanString($row['sekolah_asal'] ?? null),
            'prev_sttb_no'          => $this->cleanString($row['no_seri_ijazah'] ?? $row['skhun'] ?? null),
            'prev_exam_no'          => $this->cleanString($row['no_peserta_ujian'] ?? null),
            'admission_date'        => $this->parseDate($row['tanggal_masuk_sekolah'] ?? null),
            'kip_number'            => $this->cleanString($row['nomor_kip'] ?? null),
            'kip_name'              => $this->cleanString($row['nama_kip'] ?? null),
            'kps_number'            => $this->cleanString($row['no_kps'] ?? null),
            'pip_eligible_reason'   => $this->cleanString($row['alasan_layak_pip'] ?? null),
            'father_name'           => $fatherName,
            'father_nik'            => $this->cleanIdentifier($row['nik_ayah'] ?? null),
            'father_job'            => $this->cleanString($row['pekerjaan_ayah_id_str'] ?? null),
            'father_education'      => $this->cleanString($row['pendidikan_ayah_id_str'] ?? null),
            'father_income'         => $this->cleanString($row['penghasilan_ayah_id_str'] ?? null),
            'mother_name'           => $motherName,
            'mother_nik'            => $this->cleanIdentifier($row['nik_ibu'] ?? null),
            'mother_job'            => $this->cleanString($row['pekerjaan_ibu_id_str'] ?? null),
            'mother_education'      => $this->cleanString($row['pendidikan_ibu_id_str'] ?? null),
            'mother_income'         => $this->cleanString($row['penghasilan_ibu_id_str'] ?? null),
            'guardian_name'         => $guardianName,
            'guardian_nik'          => $this->cleanIdentifier($row['nik_wali'] ?? null),
            'guardian_job'          => $this->cleanString($row['pekerjaan_wali_id_str'] ?? null),
            'guardian_education'    => $this->cleanString($row['pendidikan_wali_id_str'] ?? null),
            'guardian_income'       => $this->cleanString($row['penghasilan_wali_id_str'] ?? null),
        ], fn ($v) => $v !== null && $v !== '');

        if (array_key_exists('penerima_kip', $row) && $row['penerima_kip'] !== null && $row['penerima_kip'] !== '') {
            $fields['is_kip_recipient'] = $this->parseBool($row['penerima_kip']);
        }
        if (array_key_exists('penerima_kps', $row) && $row['penerima_kps'] !== null && $row['penerima_kps'] !== '') {
            $fields['is_kps_recipient'] = $this->parseBool($row['penerima_kps']);
        }
        if (array_key_exists('layak_pip', $row) && $row['layak_pip'] !== null && $row['layak_pip'] !== '') {
            $fields['is_pip_eligible'] = $this->parseBool($row['layak_pip']);
        }

        if ($classId !== null) {
            $fields['class_id'] = $classId;
        }

        return [
            'dapodik_id'            => $dapodikId,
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

    public function preview(
        array $rombelRows,
        array $pdRows,
        bool $overwriteContact = true,
        bool $syncHomeroom = true,
        array $gtkRows = [],
        bool $syncGtk = false,
        bool $syncSubjects = false,
        bool $syncRooms = false
    ): array {
        $gtkSummary = $syncGtk
            ? $this->syncGtk($gtkRows, $overwriteContact, true)
            : ['gtk_total' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'ptk_id_map' => [], 'warnings' => [], 'errors' => [], 'change_details' => []];

        $classSummary = $this->syncClasses($rombelRows, $syncHomeroom, true, $gtkSummary['ptk_id_map'], $syncRooms);
        $subjectSummary = $syncSubjects
            ? $this->syncSubjectsAndTeaching($rombelRows, $gtkSummary['ptk_id_map'], true)
            : ['subjects_total' => 0, 'subjects_created' => 0, 'subjects_matched' => 0, 'assignments_linked' => 0, 'new_subject_names' => []];

        $regularRombelIds = array_merge(
            array_keys($classSummary['rombel_id_map']),
            array_keys($classSummary['new_rombel_ids'])
        );

        $students = $this->deduplicateStudents($pdRows, $regularRombelIds);
        $allClasses = SchoolClass::all()->all();
        $classIdNameMap = $this->buildClassIdNameMap($allClasses);

        $toCreate = 0;
        $toUpdate = 0;
        $toMoveClass = 0;
        $unchanged = 0;
        $skipped = 0;
        $sampleChanges = [];
        $studentChangeDetails = [];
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

            $existing = $this->findExistingStudent($mapped['nisn'], $mapped['nis'], $mapped['email'], $mapped['dapodik_id']);

            if (! $existing) {
                if (! $mapped['name']) {
                    $skipped++;
                    continue;
                }

                $toCreate++;
                $targetClassName = $mapped['rombel_name']
                    ?: ($mapped['class_id'] ? ($classIdNameMap[(int) $mapped['class_id']] ?? '-') : '-');

                $studentChangeDetails[] = [
                    'entity_type' => 'Siswa',
                    'action'      => 'Baru',
                    'name'        => $mapped['name'],
                    'identifier'  => $mapped['nisn'] ? ('NISN ' . $mapped['nisn']) : ($mapped['nis'] ? ('NIS ' . $mapped['nis']) : '-'),
                    'diffs'       => [
                        [
                            'field' => 'class_id',
                            'label' => 'Kelas',
                            'from'  => '(belum ada di SIMAK)',
                            'to'    => $targetClassName,
                            'kind'  => 'created',
                        ],
                    ],
                ];

                if (count($sampleChanges) < 20) {
                    $sampleChanges[] = [
                        'action' => 'Baru',
                        'nisn'   => $mapped['nisn'] ?: '-',
                        'name'   => $mapped['name'],
                        'detail' => 'Kelas: ' . $targetClassName,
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
                $diffs = $this->buildFieldDiffs($existing, $changes, self::STUDENT_FIELD_LABELS, $classIdNameMap);
                if ($newRombelName !== null && ! isset($changes['class_id'])) {
                    $oldClassName = $existing->class_id ? ($classIdNameMap[(int) $existing->class_id] ?? '(kosong)') : '(kosong)';
                    $diffs[] = [
                        'field' => 'class_id',
                        'label' => self::STUDENT_FIELD_LABELS['class_id'] ?? 'Kelas',
                        'from'  => $oldClassName,
                        'to'    => $newRombelName,
                        'kind'  => $oldClassName === '(kosong)' ? 'filled' : 'changed',
                    ];
                }

                $studentChangeDetails[] = [
                    'entity_type' => 'Siswa',
                    'action'      => $this->resolveUpdateAction($diffs),
                    'name'        => $existing->name,
                    'identifier'  => $existing->nisn ? ('NISN ' . $existing->nisn) : ($mapped['nisn'] ? ('NISN ' . $mapped['nisn']) : '-'),
                    'diffs'       => $diffs,
                ];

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
        $allChangeDetails = array_merge(
            $gtkSummary['change_details'] ?? [],
            $classSummary['change_details'] ?? [],
            $studentChangeDetails
        );

        return [
            'gtk_total'           => $gtkSummary['gtk_total'],
            'gtk_to_create'       => $gtkSummary['created'],
            'gtk_to_update'       => $gtkSummary['updated'],
            'gtk_unchanged'       => $gtkSummary['unchanged'],
            'rombel_total'        => $classSummary['rombel_total'],
            'classes_matched'     => $classSummary['matched'],
            'classes_to_create'   => $classSummary['created'],
            'new_class_names'     => $classSummary['new_class_names'],
            'homeroom_to_update'  => $classSummary['homeroom_updated'],
            'rooms_to_create'     => $classSummary['rooms_created'],
            'subjects_total'      => $subjectSummary['subjects_total'],
            'subjects_to_create'  => $subjectSummary['subjects_created'],
            'assignments_to_link' => $subjectSummary['assignments_linked'],
            'new_subject_names'   => $subjectSummary['new_subject_names'],
            'pd_total'            => count($students),
            'to_create'           => $toCreate,
            'to_update'           => $toUpdate,
            'to_move_class'       => $toMoveClass,
            'unchanged'           => $unchanged,
            'skipped'             => $skipped,
            'sample_changes'      => $sampleChanges,
            'change_details'      => $allChangeDetails,
            'warnings'            => array_values(array_unique(array_merge($gtkSummary['warnings'], $classSummary['warnings']))),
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
        $changeDetails = [];

        $allClasses = SchoolClass::all()->all();
        $classIdNameMap = $this->buildClassIdNameMap($allClasses);
        $classChangesToSyncChat = [];

        User::withoutEvents(function () use (
            $pdChunk,
            $rombelIdMap,
            $rombelNameMap,
            $overwriteContact,
            $allClasses,
            $classIdNameMap,
            &$created,
            &$updated,
            &$movedClass,
            &$unchanged,
            &$skipped,
            &$errors,
            &$warnings,
            &$changeDetails,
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

                $existing = $this->findExistingStudent($mapped['nisn'], $mapped['nis'], $mapped['email'], $mapped['dapodik_id']);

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
                        $diffs = $this->buildFieldDiffs($existing, $changes, self::STUDENT_FIELD_LABELS, $classIdNameMap);
                        $changeDetails[] = [
                            'entity_type' => 'Siswa',
                            'action'      => $this->resolveUpdateAction($diffs),
                            'name'        => $existing->name,
                            'identifier'  => $existing->nisn ? ('NISN ' . $existing->nisn) : ($mapped['nisn'] ? ('NISN ' . $mapped['nisn']) : '-'),
                            'diffs'       => $diffs,
                        ];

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

                    $targetClassName = $mapped['rombel_name']
                        ?: ($mapped['class_id'] ? ($classIdNameMap[(int) $mapped['class_id']] ?? '-') : '-');
                    $changeDetails[] = [
                        'entity_type' => 'Siswa',
                        'action'      => 'Baru',
                        'name'        => $createdUser->name,
                        'identifier'  => $createdUser->nisn ? ('NISN ' . $createdUser->nisn) : ($createdUser->nis ? ('NIS ' . $createdUser->nis) : '-'),
                        'diffs'       => [
                            [
                                'field' => 'class_id',
                                'label' => 'Kelas',
                                'from'  => '(belum ada di SIMAK)',
                                'to'    => $targetClassName,
                                'kind'  => 'created',
                            ],
                        ],
                    ];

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
            'created'        => $created,
            'updated'        => $updated,
            'moved_class'    => $movedClass,
            'unchanged'      => $unchanged,
            'skipped'        => $skipped,
            'errors'         => $errors,
            'warnings'       => $warnings,
            'change_details' => $changeDetails,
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
            'gtk_total'          => (int) ($summary['gtk_total'] ?? 0),
            'gtk_created'        => (int) ($summary['gtk_created'] ?? 0),
            'gtk_updated'        => (int) ($summary['gtk_updated'] ?? 0),
            'rombel_total'       => (int) ($summary['rombel_total'] ?? 0),
            'classes_matched'    => (int) ($summary['classes_matched'] ?? 0),
            'classes_created'    => (int) ($summary['classes_created'] ?? 0),
            'homeroom_updated'   => (int) ($summary['homeroom_updated'] ?? 0),
            'rooms_created'      => (int) ($summary['rooms_created'] ?? 0),
            'subjects_created'   => (int) ($summary['subjects_created'] ?? 0),
            'assignments_linked' => (int) ($summary['assignments_linked'] ?? 0),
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

    private function findExistingStudent(?string $nisn, ?string $nis, ?string $email, ?string $dapodikId = null): ?User
    {
        if ($dapodikId) {
            $found = User::where('dapodik_id', $dapodikId)->whereIn('role', ['siswa', 'pengelola'])->first();
            if ($found) {
                return $found;
            }
        }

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

    private function findExistingStaff(
        array $staffList,
        ?string $ptkId,
        ?string $nip,
        ?string $nuptk,
        ?string $nik,
        ?string $email,
        ?string $name,
        ?string $phone = null,
        ?string $birthDate = null,
        array &$warnings = []
    ): ?User {
        if ($ptkId) {
            foreach ($staffList as $s) {
                if ($s->dapodik_id === $ptkId) {
                    return $s;
                }
            }
        }

        if ($nip) {
            foreach ($staffList as $s) {
                if ($this->cleanIdentifier($s->nip) === $nip) {
                    return $s;
                }
            }
        }

        if ($nuptk) {
            foreach ($staffList as $s) {
                if ($this->cleanIdentifier($s->nuptk) === $nuptk) {
                    return $s;
                }
            }
        }

        if ($nik) {
            foreach ($staffList as $s) {
                if ($this->cleanIdentifier($s->nik) === $nik) {
                    return $s;
                }
            }
        }

        if ($email) {
            foreach ($staffList as $s) {
                if (strtolower(trim((string) $s->email)) === $email) {
                    return $s;
                }
            }
        }

        $strippedTarget = $name ? $this->stripPersonTitles($name) : '';
        $targetTokens = $strippedTarget !== '' ? $this->distinctiveNameTokens($strippedTarget) : [];

        // Cocokkan nomor HP (minimal 9 digit) + minimal 1 kata nama unik yang sama
        if ($phone && strlen(preg_replace('/\D+/', '', $phone) ?? '') >= 9 && ! empty($targetTokens)) {
            $normPhone = preg_replace('/\D+/', '', $phone);
            $phoneMatches = array_values(array_filter($staffList, function (User $s) use ($normPhone, $targetTokens): bool {
                $sPhone = preg_replace('/\D+/', '', (string) ($s->phone ?? ''));
                if ($sPhone === '' || $sPhone !== $normPhone) {
                    return false;
                }
                $sTokens = $this->distinctiveNameTokens($this->stripPersonTitles((string) $s->name));
                return count(array_intersect($targetTokens, $sTokens)) > 0;
            }));
            if (count($phoneMatches) === 1) {
                return $phoneMatches[0];
            }
        }

        // Cocokkan nama lengkap tanpa gelar (termasuk gelar tanpa tanda koma)
        if ($strippedTarget !== '') {
            $matches = array_values(array_filter(
                $staffList,
                fn (User $s) => $this->stripPersonTitles((string) $s->name) === $strippedTarget
            ));
            if (count($matches) === 1) {
                return $matches[0];
            }
            if (count($matches) > 1) {
                usort($matches, function (User $a, User $b): int {
                    $scoreA = (! empty($a->dapodik_id) ? 4 : 0) + (! empty($a->nip) ? 2 : 0);
                    $scoreB = (! empty($b->dapodik_id) ? 4 : 0) + (! empty($b->nip) ? 2 : 0);
                    if ($scoreA !== $scoreB) {
                        return $scoreB <=> $scoreA;
                    }
                    return $a->id <=> $b->id;
                });
                $warnings[] = "Ditemukan " . count($matches) . " akun GTK dengan nama serupa ({$name}); memakai akun ID #{$matches[0]->id} agar tidak membuat akun ganda baru.";
                return $matches[0];
            }
        }

        // Cocokkan tanggal lahir + minimal 1 kata nama unik yang sama
        if ($birthDate && ! empty($targetTokens)) {
            $bdMatches = array_values(array_filter($staffList, function (User $s) use ($birthDate, $targetTokens): bool {
                if ($s->birth_date?->format('Y-m-d') !== $birthDate) {
                    return false;
                }
                $sTokens = $this->distinctiveNameTokens($this->stripPersonTitles((string) $s->name));
                return count(array_intersect($targetTokens, $sTokens)) > 0;
            }));
            if (count($bdMatches) === 1) {
                return $bdMatches[0];
            }
        }

        // Cocokkan akun manual (belum punya dapodik_id & nip) yang ditulis singkat (mis. "Noviari" -> "NI KADEK NOVIARI")
        if ($strippedTarget !== '' && ! empty($targetTokens)) {
            $targetAllWords = array_values(array_filter(explode(' ', $strippedTarget)));
            $subsetMatches = array_values(array_filter($staffList, function (User $s) use ($targetAllWords, $targetTokens): bool {
                if (! empty($s->dapodik_id)) {
                    return false;
                }
                $sStripped = $this->stripPersonTitles((string) $s->name);
                if ($sStripped === '') {
                    return false;
                }
                $sWords = array_values(array_filter(explode(' ', $sStripped)));
                if (empty($sWords) || count($sWords) >= count($targetAllWords)) {
                    return false;
                }
                // Semua kata di akun manual harus ada di nama Dapodik
                if (count(array_diff($sWords, $targetAllWords)) > 0) {
                    return false;
                }
                // Minimal 1 kata unik (bukan sekadar awalan Bali seperti "Ni Kadek" / "I Wayan")
                $sDistinctive = $this->distinctiveNameTokens($sStripped);
                return count(array_intersect($sDistinctive, $targetTokens)) > 0;
            }));

            if (count($subsetMatches) === 1) {
                return $subsetMatches[0];
            }
        }

        return null;
    }

    /**
     * Ekstrak kata nama yang membedakan individu (mengecualikan awalan umum Bali/Indonesia).
     *
     * @return array<int, string>
     */
    private function distinctiveNameTokens(string $strippedName): array
    {
        static $commonPrefixes = [
            'i', 'ni', 'putu', 'made', 'nyoman', 'ketut', 'wayan', 'kadek', 'komang',
            'gede', 'luh', 'gusti', 'ayu', 'anak', 'agung', 'dewa', 'ida', 'bagus',
            'cokorda', 'tjokorda', 'sang', 'ngakan', 'desak', 'sri', 'dewi', 'putri',
            'putra', 'ngurah', 'oka', 'rai', 'alit', 'anom', 'bintang', 'bagas',
        ];

        $words = array_values(array_filter(
            explode(' ', $strippedName),
            static fn (string $w): bool => strlen($w) >= 3 && ! in_array($w, $commonPrefixes, true)
        ));

        return array_values(array_unique($words));
    }

    private function resolveStaffRoleFromPtkType(?string $ptkType): string
    {
        if (! $ptkType) {
            return 'guru';
        }

        $lower = strtolower($ptkType);
        foreach (['administrasi', 'tata usaha', 'pustakawan', 'laboran', 'penjaga', 'pesuruh', 'satpam', 'kebersihan', 'teknisi'] as $kw) {
            if (str_contains($lower, $kw)) {
                return 'pegawai';
            }
        }

        return 'guru';
    }

    private function normalizeEducation(?string $raw): ?string
    {
        if (! $raw) {
            return null;
        }

        $u = strtoupper(trim($raw));
        if (str_contains($u, 'S3')) {
            return 'S3 (Doktor)';
        }
        if (str_contains($u, 'S2')) {
            return 'S2 (Magister)';
        }
        if (str_contains($u, 'S1') || str_contains($u, 'D4')) {
            return 'S1 / D4';
        }
        if (str_contains($u, 'D3') || str_contains($u, 'D2') || str_contains($u, 'D1')) {
            return 'D1 / D2 / D3';
        }
        if (str_contains($u, 'SMA') || str_contains($u, 'SMK') || str_contains($u, 'SLTA')) {
            return 'SMA / SMK / Sederajat';
        }

        return $raw;
    }

    private function generateUniqueSubjectCode(string $subjectName, array $usedCodes): string
    {
        $words = preg_split('/\s+/', preg_replace('/[^A-Za-z0-9\s]/', ' ', strtoupper($subjectName)) ?? '') ?: [];
        $words = array_values(array_filter($words, fn ($w) => $w !== 'DAN' && $w !== ''));

        $base = '';
        if (count($words) >= 2) {
            foreach (array_slice($words, 0, 4) as $w) {
                $base .= substr($w, 0, 2);
            }
        } else {
            $base = substr($words[0] ?? 'MAPEL', 0, 6);
        }

        $base = substr(preg_replace('/[^A-Z0-9]/', '', $base) ?: 'MP', 0, 12);
        $code = $base;
        $counter = 2;
        while (isset($usedCodes[$code])) {
            $code = substr($base, 0, 16) . $counter;
            $counter++;
        }

        return $code;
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

            if (in_array($field, ['class_id', 'child_order', 'siblings_count', 'travel_time_minutes', 'height_cm', 'weight_kg'], true)) {
                if ((int) $existing->{$field} !== (int) $newVal) {
                    $changes[$field] = (int) $newVal;
                }
                continue;
            }

            if (in_array($field, ['distance_km', 'home_latitude', 'home_longitude'], true)) {
                if (abs((float) ($existing->{$field} ?? 0) - (float) $newVal) > 0.00001 || $existing->{$field} === null) {
                    $changes[$field] = (float) $newVal;
                }
                continue;
            }

            if (in_array($field, ['is_kip_recipient', 'is_kps_recipient', 'is_pip_eligible'], true)) {
                if ((bool) $existing->{$field} !== (bool) $newVal) {
                    $changes[$field] = (bool) $newVal;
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
        $base = preg_replace('/^(drs|dra|dr|ir|prof|hj|h|ns|apt)\.?\s+/i', '', trim($base)) ?? $base;
        // Hapus gelar akademik di belakang nama meskipun ditulis tanpa koma (mis. "Ni Kadek Noviari S.Pd")
        $base = preg_replace(
            '/\s+(s\.?\s*pd\.?(?:\s*[hi])?|m\.?\s*pd\.?(?:\s*[hi])?|s\.?\s*si\.?|m\.?\s*si\.?|s\.?\s*kom\.?|m\.?\s*kom\.?|s\.?\s*ag\.?|m\.?\s*ag\.?|s\.?\s*e\.?|m\.?\s*m\.?|s\.?\s*h\.?|m\.?\s*h\.?|s\.?\s*sos\.?|s\.?\s*sn\.?|m\.?\s*sn\.?|s\.?\s*or\.?|m\.?\s*or\.?|s\.?\s*t\.?|m\.?\s*t\.?|s\.?\s*psi\.?|a\.?\s*md\.?|gr\.?|ph\.?\s*d\.?)+$/i',
            '',
            trim($base)
        ) ?? $base;
        $base = preg_replace('/[.,]+/', ' ', $base) ?? $base;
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

        return ($trimmed === '' || $trimmed === '-') ? null : $trimmed;
    }

    private function cleanIdentifier(mixed $value): ?string
    {
        $str = $this->cleanString($value);
        if ($str === null) {
            return null;
        }

        $cleaned = preg_replace('/\s+/', '', $str) ?? $str;

        return $cleaned === '' ? null : $cleaned;
    }

    private function positiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }

    private function nonNegativeInt(mixed $value): ?int
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int >= 0 ? $int : null;
    }

    private function nonNegativeFloat(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        $num = (float) $value;

        return $num >= 0 ? $num : null;
    }

    private function validCoord(mixed $value, float $min, float $max): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        $num = (float) $value;
        if (abs($num) < 0.000001 || $num < $min || $num > $max) {
            return null;
        }

        return round($num, 7);
    }

    private function parseBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int) $value === 1;
        }

        $lower = strtolower(trim((string) $value));

        return in_array($lower, ['1', 'true', 'ya', 'yes', 'y'], true);
    }

    private function isDifferent(mixed $oldVal, mixed $newVal): bool
    {
        return trim((string) $oldVal) !== trim((string) $newVal);
    }

    /**
     * @param  SchoolClass[]  $classes
     * @return array<int, string>
     */
    private function buildClassIdNameMap(array $classes): array
    {
        $map = [];
        foreach ($classes as $c) {
            $map[(int) $c->id] = (string) $c->name;
        }

        return $map;
    }

    private function buildFieldDiffs(
        object $existing,
        array $changes,
        array $labelMap,
        array $classIdNameMap = [],
        array $teacherIdNameMap = []
    ): array {
        $diffs = [];

        foreach ($changes as $field => $newVal) {
            $oldRaw = $existing->{$field} ?? null;
            $from = $this->formatDiffValue($field, $oldRaw, $classIdNameMap, $teacherIdNameMap);
            $to = $this->formatDiffValue($field, $newVal, $classIdNameMap, $teacherIdNameMap);

            if ($from === $to) {
                continue;
            }

            $diffs[] = [
                'field' => (string) $field,
                'label' => $labelMap[$field] ?? (string) $field,
                'from'  => $from,
                'to'    => $to,
                'kind'  => $from === '(kosong)' ? 'filled' : 'changed',
            ];
        }

        return $diffs;
    }

    private function resolveUpdateAction(array $diffs): string
    {
        if (empty($diffs)) {
            return 'Berubah';
        }

        foreach ($diffs as $diff) {
            if (($diff['kind'] ?? 'changed') !== 'filled') {
                return 'Berubah';
            }
        }

        return 'Dilengkapi';
    }

    private function formatDiffValue(
        string $field,
        mixed $value,
        array $classIdNameMap = [],
        array $teacherIdNameMap = []
    ): string {
        if ($value === null) {
            return '(kosong)';
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (in_array($field, ['is_kip_recipient', 'is_kps_recipient', 'is_pip_eligible'], true)) {
            return (bool) $value ? 'Ya' : 'Tidak';
        }

        if ($field === 'class_id') {
            $id = (int) $value;
            if ($id <= 0) {
                return '(kosong)';
            }

            return $classIdNameMap[$id] ?? ('Kelas #' . $id);
        }

        if ($field === 'homeroom_teacher_id') {
            $id = (int) $value;
            if ($id <= 0) {
                return '(kosong)';
            }

            return $teacherIdNameMap[$id] ?? ('Guru #' . $id);
        }

        $str = trim((string) $value);

        return $str === '' ? '(kosong)' : $str;
    }
}
