<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Extracurricular;
use App\Models\ExtracurricularMember;
use App\Models\User;
use App\Services\ImageService;
use App\Services\OrangtuaSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class AuthController extends Controller
{
    /**
     * Login dari Flutter.
     * Binding device_id ke akun saat pertama kali login.
     * Selanjutnya, hanya device yang sama yang diperbolehkan.
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'login'     => 'required|string',
            'password'  => 'required|string',
            'device_id' => 'required|string|max:255',
        ]);

        $loginInput = trim($request->input('login'));
        $isEmailInput = str_contains($loginInput, '@');

        // Siswa/pengelola: hanya boleh login pakai NISN. Guru: NIP atau email.
        $user = $isEmailInput
            ? User::where('email', $loginInput)->first()
            : $this->findByUsername($loginInput);

        // Siswa/pengelola tidak boleh login pakai email — hanya NISN (kecuali akun demo reviewer).
        if ($isEmailInput && $user && $user->isSiswa() && ! str_contains($user->email, 'demo')) {
            return response()->json([
                'message' => 'Siswa wajib menggunakan NISN untuk login di aplikasi, bukan Alamat Email.',
                'code'    => 'MUST_USE_NISN',
            ], 422);
        }

        if (! $user || ! Hash::check($request->input('password'), $user->password)) {
            return response()->json([
                'message' => 'NISN (siswa) / NIP atau Email (guru) / No. HP (orangtua) / password salah.',
                'code'    => 'INVALID_CREDENTIALS',
            ], 401);
        }

        // Akses API hanya untuk siswa dan guru (admin pakai Filament web)
        if ($user->role === 'admin') {
            return response()->json([
                'message' => 'Admin tidak menggunakan aplikasi mobile.',
                'code'    => 'ROLE_NOT_ALLOWED',
            ], 403);
        }

        $deviceId = $request->input('device_id');

        // Daftarkan device. Jika user_devices belum ada (migration pending), lewati.
        try {
            if (! $user->registerDevice($deviceId)) {
                $max = \App\Models\User::MAX_DEVICES;
                return response()->json([
                    'message' => "Perangkat ini belum terdaftar dan akun Anda sudah mencapai batas {$max} perangkat. "
                               . 'Hubungi admin untuk menghapus salah satu perangkat lama.',
                    'code'    => 'DEVICE_LIMIT_REACHED',
                    'limit'   => $max,
                    'current' => $user->deviceCount(),
                ], 403);
            }
        } catch (\Throwable $e) {
            // user_devices table may not exist yet — skip device check
        }

        // Satu akun = satu sesi aktif (revoke token lama)
        try { $user->tokens()->delete(); } catch (\Throwable $e) { /* skip */ }

        $token = $user->createToken(
            name:       'flutter-app',
            abilities:  ['*'],
            expiresAt:  now()->addMonths(6),
        )->plainTextToken;

        ActivityLog::record('login', null, [
            'channel'   => 'mobile',
            'device_id' => $deviceId,
            'summary'   => 'Login via Aplikasi Mobile (' . $user->role . ')',
        ], $user->id);

        return response()->json([
            'token'       => $token,
            'token_type'  => 'Bearer',
            'expires_in'  => 6 * 30 * 24 * 60 * 60, // detik (~6 bulan)
            'user'        => $this->userPayload($user),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /** Ajukan permintaan reset password (diproses manual oleh admin). */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate([
            'identifier' => 'required|string',
            'birth_date' => 'required|date',
        ]);

        $identifier = trim($request->input('identifier'));
        $birthDate  = trim($request->input('birth_date'));
        $normalizedPhone = OrangtuaSyncService::normalizePhone($identifier);

        $user = User::where('nisn', $identifier)
            ->orWhere('nip', $identifier)
            ->when($normalizedPhone, fn ($q) => $q->orWhere(
                fn ($q2) => $q2->where('role', 'orangtua')->where('phone', $normalizedPhone)
            ))
            ->first();

        if (! $user) {
            return response()->json([
                'message' => 'NISN/NIP/No. HP tidak ditemukan. Periksa kembali nomor yang Anda masukkan.',
                'code'    => 'NOT_FOUND',
            ], 404);
        }

        // Verifikasi Tanggal Lahir jika tersimpan di database
        if ($user->birth_date) {
            $userBirth = \Illuminate\Support\Carbon::parse($user->birth_date)->format('Y-m-d');
            $inputBirth = \Illuminate\Support\Carbon::parse($birthDate)->format('Y-m-d');
            if ($userBirth !== $inputBirth) {
                return response()->json([
                    'message' => 'Tanggal lahir tidak cocok dengan data NISN/NIP tersebut. Silakan periksa kembali.',
                    'code'    => 'BIRTH_DATE_MISMATCH',
                ], 422);
            }
        }

        // Auto-reset khusus akun demo Play Store
        if ($user->email === 'playstore.demo@sims.sch.id' || $user->nisn === '0000000001') {
            $user->update([
                'password'             => Hash::make('PlayReview123'),
                'must_change_password' => false,
            ]);
            $user->resetDevices();

            return response()->json([
                'message' => '⚡ Password Akun Demo Play Store telah berhasil di-reset kembali ke: PlayReview123',
            ]);
        }

        $existingPending = \App\Models\PasswordResetRequest::where('user_id', $user->id)
            ->where('status', 'pending')
            ->exists();

        if ($existingPending) {
            return response()->json([
                'message' => 'Permintaan reset password Anda sebelumnya masih menunggu diproses admin.',
            ]);
        }

        \App\Models\PasswordResetRequest::create([
            'user_id'      => $user->id,
            'identifier'   => $identifier,
            'status'       => 'pending',
            'requested_at' => now(),
        ]);

        return response()->json([
            'message' => 'Permintaan reset password berhasil dikirim. Admin akan segera memprosesnya.',
        ]);
    }

    /** Logout — hapus token aktif saja, device binding tetap. */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        ActivityLog::record('logout', null, [
            'channel' => 'mobile',
            'summary' => 'Logout dari Aplikasi Mobile' . ($user ? " ({$user->role})" : ''),
        ], $user?->id);

        $user->currentAccessToken()->delete();

        return response()->json(['message' => 'Berhasil logout.']);
    }

    /** Data user yang sedang login. */
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'user'        => $this->userPayload($user),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    // ─── Private helpers ─────────────────────────────────────────────────────

    private function findByUsername(string $input): ?User
    {
        // Siswa login dengan NISN, guru login dengan NIP, orangtua login dengan No. HP.
        $query = User::where('nisn', $input)->orWhere('nip', $input);

        $normalizedPhone = OrangtuaSyncService::normalizePhone($input);
        if ($normalizedPhone) {
            $query->orWhere(function ($q) use ($normalizedPhone) {
                $q->where('role', 'orangtua')->where('phone', $normalizedPhone);
            });
        }

        return $query->first();
    }

    private function userPayload(User $user): array
    {
        $teacherSubjects = [];
        if (in_array($user->role, ['guru', 'admin'])) {
            try {
                $user->loadMissing('subjects');
                $teacherSubjects = $user->subjects
                    ->map(fn($s) => ['id' => $s->id, 'name' => $s->name])
                    ->values()->all();
            } catch (\Throwable $e) {
                // teacher_subjects table may not exist yet — return empty array
            }
        }

        $children = [];
        if ($user->role === 'orangtua') {
            $user->loadMissing('children.schoolClass');
            $children = $user->children->map(fn (User $c) => [
                'id'         => $c->id,
                'name'       => $c->name,
                'class_name' => $c->schoolClass?->name,
                'photo_url'  => $c->photo_url,
            ])->values()->all();
        }

        return [
            'id'           => $user->id,
            'organizations' => $this->resolveUserOrganizations($user),
            'name'         => $user->name,
            'email'        => $user->email,
            'role'         => $user->role === 'siswa_demo' ? 'siswa' : $user->role,
            'nis'          => $user->nis,
            'nisn'         => $user->nisn,
            'nip'               => $user->nip,
            'nik'               => $user->nik,
            'nuptk'             => $user->nuptk,
            'teacher_code'      => $user->teacher_code,
            'employment_status' => $user->employment_status,
            'rank_grade'        => $user->rank_grade,
            'position'          => $user->position,
            'work_unit'         => $user->work_unit,
            'last_education'    => $user->last_education,
            'alma_mater'        => $user->alma_mater,
            'tmt_date'          => $user->tmt_date?->toDateString(),
            'marital_status'    => $user->marital_status,
            'parent_relation'   => $user->parent_relation,
            'occupation'        => $user->occupation,
            'company_name'      => $user->company_name,
            'income_range'      => $user->income_range,
            'subject'           => $user->subject,
            'subjects'          => $teacherSubjects,
            'photo_url'         => $user->photo_url,
            'class_id'          => $user->class_id,
            'class_name'        => $user->schoolClass?->name,
            'homeroom_class_id'   => $user->homeroomClass?->id,
            'homeroom_class_name' => $user->homeroomClass?->name,
            'device_bound' => $user->hasDeviceLocked(),
            'must_change_password' => (bool) $user->must_change_password,
            'is_bk'        => $user->role === 'guru' ? $user->isBk() : false,
            'can_edit_profile'   => $user->isSiswa() ? \App\Models\AppSetting::canStudentEditProfile() : true,
            'phone'                => $user->phone,
            'nickname'             => $user->nickname,
            'birth_place'          => $user->birth_place,
            'birth_date'           => $user->birth_date?->toDateString(),
            'religion'             => $user->religion,
            'citizenship'          => $user->citizenship,
            'child_order'          => $user->child_order,
            'siblings_count'       => $user->siblings_count,
            'step_siblings_count'  => $user->step_siblings_count,
            'foster_siblings_count'=> $user->foster_siblings_count,
            'orphan_status'        => $user->orphan_status,
            'daily_language'       => $user->daily_language,
            'gender'               => $user->gender,
            'address'              => $user->address,
            'living_with'          => $user->living_with,
            'parent_name'          => $user->parent_name,
            'parent_phone'         => $user->parent_phone,
            'angkatan'             => $user->angkatan,
            'hobbies'              => $user->hobbies,
            'aspirations'          => $user->aspirations,
            'rt_rw'                => $user->rt_rw,
            'kelurahan'            => $user->kelurahan,
            'kecamatan'            => $user->kecamatan,
            'kabupaten'            => $user->kabupaten,
            'residence_status'     => $user->residence_status,
            'transportation'       => $user->transportation,
            'distance_km'          => $user->distance_km,
            'travel_time_minutes'  => $user->travel_time_minutes,
            'father_name'          => $user->father_name,
            'father_birth_place'   => $user->father_birth_place,
            'father_birth_date'    => $user->father_birth_date?->toDateString(),
            'father_religion'      => $user->father_religion,
            'father_citizenship'   => $user->father_citizenship,
            'father_education'     => $user->father_education,
            'father_phone'         => $user->father_phone,
            'father_job'           => $user->father_job,
            'father_income'        => $user->father_income,
            'father_address'       => $user->father_address,
            'father_status'        => $user->father_status,
            'mother_name'          => $user->mother_name,
            'mother_birth_place'   => $user->mother_birth_place,
            'mother_birth_date'    => $user->mother_birth_date?->toDateString(),
            'mother_religion'      => $user->mother_religion,
            'mother_citizenship'   => $user->mother_citizenship,
            'mother_education'     => $user->mother_education,
            'mother_phone'         => $user->mother_phone,
            'mother_job'           => $user->mother_job,
            'mother_income'        => $user->mother_income,
            'mother_address'       => $user->mother_address,
            'mother_status'        => $user->mother_status,
            'guardian_name'        => $user->guardian_name,
            'guardian_birth_place' => $user->guardian_birth_place,
            'guardian_birth_date'  => $user->guardian_birth_date?->toDateString(),
            'guardian_religion'    => $user->guardian_religion,
            'guardian_citizenship' => $user->guardian_citizenship,
            'guardian_education'   => $user->guardian_education,
            'guardian_phone'       => $user->guardian_phone,
            'guardian_job'         => $user->guardian_job,
            'guardian_income'      => $user->guardian_income,
            'guardian_address'     => $user->guardian_address,
            'guardian_relation'    => $user->guardian_relation,
            'emergency_contact_name'     => $user->emergency_contact_name,
            'emergency_contact_phone'    => $user->emergency_contact_phone,
            'emergency_contact_relation' => $user->emergency_contact_relation,
            'blood_type'           => $user->blood_type,
            'medical_history'      => $user->medical_history,
            'physical_disability'  => $user->physical_disability,
            'height_cm'            => $user->height_cm,
            'weight_kg'            => $user->weight_kg,
            'prev_school_name'     => $user->prev_school_name,
            'prev_sttb_no'         => $user->prev_sttb_no,
            'prev_sttb_date'       => $user->prev_sttb_date?->toDateString(),
            'prev_study_duration'  => $user->prev_study_duration,
            'transfer_from_school' => $user->transfer_from_school,
            'transfer_reason'      => $user->transfer_reason,
            'admission_grade'      => $user->admission_grade,
            'admission_class_group'=> $user->admission_class_group,
            'admission_major'      => $user->admission_major,
            'admission_date'       => $user->admission_date?->toDateString(),
            'children'             => $children,
        ];
    }

    private function resolveUserOrganizations(User $user): array
    {
        try {
            $orgFilter = function ($query) {
                $query->where('is_active', true)
                    ->where(function ($q) {
                        $q->where('unit_type', 'organisasi')
                            ->orWhereRaw("LOWER(TRIM(name)) IN ('osis', 'mpk')");
                    });
            };

            $resolveFullName = static function (string $name): string {
                return match (strtoupper(trim($name))) {
                    'OSIS' => 'Organisasi Siswa Intra Sekolah (OSIS)',
                    'MPK'  => 'Majelis Perwakilan Kelas (MPK)',
                    default => trim($name),
                };
            };

            if ($user->isSiswa()) {
                $members = ExtracurricularMember::query()
                    ->where('user_id', $user->id)
                    ->where('status', 'active')
                    ->whereHas('extracurricular', $orgFilter)
                    ->with(['extracurricular.pembina:id,name', 'extracurricular.teachers:id,name'])
                    ->orderBy('extracurricular_id')
                    ->get();

                return $members->map(function (ExtracurricularMember $member) use ($resolveFullName) {
                    $extra = $member->extracurricular;
                    $unitName = strtoupper(trim((string) ($extra?->name ?? 'OSIS')));

                    return [
                        'extracurricular_id' => (int) $member->extracurricular_id,
                        'name'               => $unitName,
                        'full_name'          => $resolveFullName($unitName),
                        'role'               => $member->role,
                        'position'           => $member->positionLabel(),
                        'division'           => $member->division ?: null,
                        'period'             => $member->period ?: null,
                        'can_manage_content' => (bool) ($member->can_manage_content || $member->role === 'ketua'),
                        'pembina_names'      => $extra?->pembina_names !== '—' ? $extra?->pembina_names : null,
                        'members_count'      => null,
                    ];
                })->values()->all();
            }

            if (in_array($user->role, ['guru', 'admin'], true)) {
                $units = Extracurricular::query()
                    ->where($orgFilter)
                    ->where(function ($q) use ($user) {
                        $q->where('pembina_id', $user->id)
                            ->orWhereHas('teachers', fn ($t) => $t->where('users.id', $user->id));
                    })
                    ->with(['teachers' => fn ($t) => $t->where('users.id', $user->id)])
                    ->withCount(['activeMembers as members_count'])
                    ->orderBy('name')
                    ->get();

                return $units->map(function (Extracurricular $unit) use ($resolveFullName) {
                    $unitName = strtoupper(trim((string) $unit->name));
                    $teacherPivot = $unit->teachers->first()?->pivot;
                    $rawPosition = trim((string) ($teacherPivot?->position ?? ''));

                    if ($rawPosition === '') {
                        $position = 'Pembina ' . $unitName;
                    } elseif (stripos($rawPosition, $unitName) !== false) {
                        $position = $rawPosition;
                    } elseif (in_array(strtolower($rawPosition), ['pembina', 'sekretaris', 'bendahara', 'pengarah'], true)) {
                        $position = $rawPosition . ' Pembina ' . $unitName;
                        if (strtolower($rawPosition) === 'pembina') {
                            $position = 'Pembina ' . $unitName;
                        }
                    } else {
                        $position = $rawPosition . ' ' . $unitName;
                    }

                    return [
                        'extracurricular_id' => (int) $unit->id,
                        'name'               => $unitName,
                        'full_name'          => $resolveFullName($unitName),
                        'role'               => 'pembina',
                        'position'           => $position,
                        'division'           => $teacherPivot?->division ?: null,
                        'period'             => $teacherPivot?->period ?: null,
                        'can_manage_content' => true,
                        'pembina_names'      => null,
                        'members_count'      => (int) ($unit->members_count ?? 0),
                    ];
                })->values()->all();
            }
        } catch (\Throwable $e) {
            return [];
        }

        return [];
    }

    /** Update profil. */
    public function updateProfile(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->isSiswa() && ! \App\Models\AppSetting::canStudentEditProfile()) {
            return response()->json([
                'message' => 'Pengisian & pembaruan data profil siswa sedang dikunci oleh pihak sekolah.',
            ], 403);
        }

        $validated = $request->validate([
            'name'                 => 'sometimes|nullable|string|max:100',
            'email'                => 'nullable|email|max:255|unique:users,email,' . $user->id,
            'phone'                => 'nullable|string|max:50',
            'nip'                  => 'nullable|string|max:30|unique:users,nip,' . $user->id,
            'nik'                  => 'nullable|string|max:30',
            'nuptk'                => 'nullable|string|max:30',
            'teacher_code'         => 'nullable|string|max:50|unique:users,teacher_code,' . $user->id,
            'employment_status'    => 'nullable|string|max:50',
            'rank_grade'           => 'nullable|string|max:50',
            'position'             => 'nullable|string|max:100',
            'work_unit'            => 'nullable|string|max:100',
            'last_education'       => 'nullable|string|max:50',
            'alma_mater'           => 'nullable|string|max:150',
            'tmt_date'             => 'nullable|date',
            'marital_status'       => 'nullable|string|max:30',
            'parent_relation'      => 'nullable|string|max:50',
            'occupation'           => 'nullable|string|max:100',
            'company_name'         => 'nullable|string|max:150',
            'income_range'         => 'nullable|string|max:100',
            'subject'              => 'nullable|string|max:255',
            'subject_ids'          => 'nullable|array',
            'subject_ids.*'        => 'integer|exists:subjects,id',
            'gender'               => 'nullable|in:L,P',
            'birth_date'           => 'nullable|date',
            'nickname'             => 'nullable|string|max:50',
            'birth_place'          => 'nullable|string|max:100',
            'religion'             => 'nullable|string|max:50',
            'citizenship'          => 'nullable|string|max:50',
            'child_order'          => 'nullable|integer|min:1',
            'siblings_count'       => 'nullable|integer|min:0',
            'step_siblings_count'  => 'nullable|integer|min:0',
            'foster_siblings_count'=> 'nullable|integer|min:0',
            'orphan_status'        => 'nullable|string|max:50',
            'daily_language'       => 'nullable|string|max:100',
            'address'              => 'nullable|string|max:255',
            'living_with'          => 'nullable|string|max:100',
            'hobbies'              => 'nullable|string|max:255',
            'aspirations'          => 'nullable|string|max:255',
            'rt_rw'                => 'nullable|string|max:50',
            'kelurahan'            => 'nullable|string|max:100',
            'kecamatan'            => 'nullable|string|max:100',
            'kabupaten'            => 'nullable|string|max:100',
            'residence_status'     => 'nullable|string|max:50',
            'transportation'       => 'nullable|string|max:50',
            'distance_km'          => 'nullable|numeric|min:0|max:500',
            'travel_time_minutes'  => 'nullable|integer|min:0|max:1440',
            'father_name'          => 'nullable|string|max:255',
            'father_birth_place'   => 'nullable|string|max:100',
            'father_birth_date'    => 'nullable|date',
            'father_religion'      => 'nullable|string|max:50',
            'father_citizenship'   => 'nullable|string|max:50',
            'father_education'     => 'nullable|string|max:100',
            'father_phone'         => 'nullable|string|max:50',
            'father_job'           => 'nullable|string|max:100',
            'father_income'        => 'nullable|string|max:100',
            'father_address'       => 'nullable|string|max:255',
            'father_status'        => 'nullable|string|max:50',
            'mother_name'          => 'nullable|string|max:255',
            'mother_birth_place'   => 'nullable|string|max:100',
            'mother_birth_date'    => 'nullable|date',
            'mother_religion'      => 'nullable|string|max:50',
            'mother_citizenship'   => 'nullable|string|max:50',
            'mother_education'     => 'nullable|string|max:100',
            'mother_phone'         => 'nullable|string|max:50',
            'mother_job'           => 'nullable|string|max:100',
            'mother_income'        => 'nullable|string|max:100',
            'mother_address'       => 'nullable|string|max:255',
            'mother_status'        => 'nullable|string|max:50',
            'guardian_name'        => 'nullable|string|max:255',
            'guardian_birth_place' => 'nullable|string|max:100',
            'guardian_birth_date'  => 'nullable|date',
            'guardian_religion'    => 'nullable|string|max:50',
            'guardian_citizenship' => 'nullable|string|max:50',
            'guardian_education'   => 'nullable|string|max:100',
            'guardian_phone'       => 'nullable|string|max:50',
            'guardian_job'         => 'nullable|string|max:100',
            'guardian_income'      => 'nullable|string|max:100',
            'guardian_address'     => 'nullable|string|max:255',
            'guardian_relation'    => 'nullable|string|max:100',
            'emergency_contact_name'     => 'nullable|string|max:255',
            'emergency_contact_phone'    => 'nullable|string|max:50',
            'emergency_contact_relation' => 'nullable|string|max:100',
            'blood_type'           => 'nullable|string|max:10',
            'medical_history'      => 'nullable|string',
            'physical_disability'  => 'nullable|string|max:100',
            'height_cm'            => 'nullable|integer|min:30|max:250',
            'weight_kg'            => 'nullable|integer|min:10|max:300',
            'prev_school_name'     => 'nullable|string|max:255',
            'prev_sttb_no'         => 'nullable|string|max:100',
            'prev_sttb_date'       => 'nullable|date',
            'prev_study_duration'  => 'nullable|string|max:50',
            'transfer_from_school' => 'nullable|string|max:255',
            'transfer_reason'      => 'nullable|string|max:255',
            'admission_grade'      => 'nullable|string|max:50',
            'admission_class_group'=> 'nullable|string|max:50',
            'admission_major'      => 'nullable|string|max:50',
            'admission_date'       => 'nullable|date',
        ]);

        $subjectIds = $validated['subject_ids'] ?? null;
        unset($validated['subject_ids']);

        if (in_array($user->role, ['guru', 'admin']) && is_array($subjectIds)) {
            $user->subjects()->sync($subjectIds);
            if (! empty($subjectIds) && empty($validated['subject'])) {
                $validated['subject'] = \App\Models\Subject::whereIn('id', $subjectIds)->orderBy('name')->pluck('name')->join(', ');
            }
        }

        if ($user->isOrangtua()) {
            if (array_key_exists('phone', $validated) && filled($validated['phone'])) {
                $normPhone = OrangtuaSyncService::normalizePhone((string) $validated['phone']);
                if ($normPhone) {
                    $existsOther = User::where('role', 'orangtua')
                        ->where('phone', $normPhone)
                        ->where('id', '!=', $user->id)
                        ->exists();
                    if ($existsOther) {
                        return response()->json([
                            'message' => 'Nomor HP tersebut sudah terdaftar pada akun orang tua lain.',
                            'errors'  => ['phone' => ['Nomor HP tersebut sudah terdaftar pada akun orang tua lain.']],
                        ], 422);
                    }
                    $validated['phone'] = $normPhone;
                }
            } else {
                unset($validated['phone']);
            }

            if (array_key_exists('name', $validated)) {
                $trimmedName = trim((string) $validated['name']);
                if ($trimmedName === '') {
                    return response()->json([
                        'message' => 'Nama lengkap orang tua tidak boleh kosong.',
                        'errors'  => ['name' => ['Nama lengkap orang tua tidak boleh kosong.']],
                    ], 422);
                }
                $validated['name'] = $trimmedName;
            }
        }

        if (isset($validated['email'])) {
            $validated['email'] = strtolower(trim((string) $validated['email']));
        }

        $user->update($validated);

        if ($user->isOrangtua()) {
            $user->children()->update(array_filter([
                'parent_name'  => $user->name,
                'parent_phone' => $user->phone,
            ]));
        }

        return response()->json([
            'message' => 'Profil berhasil diperbarui.',
            'user'    => $this->userPayload($user->fresh()),
        ]);
    }

    /** Ganti alamat email secara mandiri. */
    public function updateEmail(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'email' => 'required|email:filter|max:255|unique:users,email,' . $user->id,
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.email'    => 'Format alamat email tidak valid.',
            'email.unique'   => 'Alamat email ini sudah terdaftar pada akun lain.',
        ]);

        $email = strtolower(trim((string) $validated['email']));
        $user->update(['email' => $email]);

        return response()->json([
            'message' => 'Alamat email berhasil diperbarui.',
            'user'    => $this->userPayload($user->fresh()),
        ]);
    }

    /** Ganti foto profil (multipart). */
    public function updatePhoto(Request $request): JsonResponse
    {
        $request->validate([
            'photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ], [
            'photo.required' => 'Pilih foto terlebih dahulu.',
            'photo.image'    => 'File harus berupa gambar.',
            'photo.mimes'    => 'Format foto harus JPG, PNG, atau WebP.',
            'photo.max'      => 'Ukuran foto maksimal 5 MB.',
        ]);

        /** @var User $user */
        $user = $request->user();

        if ($user->photo) {
            Storage::disk('public')->delete($user->photo);
        }

        $path = ImageService::storeAvatar($request->file('photo'), 'avatars');
        $user->update(['photo' => $path]);

        return response()->json([
            'message'   => 'Foto profil berhasil diperbarui.',
            'photo_url' => $user->fresh()->photo_url,
            'user'      => $this->userPayload($user->fresh()),
        ]);
    }

    /** Ganti password. */
    public function changePassword(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $mode = (string) $request->input('verification_mode', 'password');

        if ($mode === 'identity') {
            if (! $user->isSiswa()) {
                return response()->json([
                    'message' => 'Verifikasi tanpa password lama hanya tersedia untuk akun siswa.',
                ], 403);
            }

            $request->validate([
                'verification_nisn'       => 'required|string|max:30',
                'verification_birth_date' => 'required|date',
                'password'                => ['required', 'string', 'min:8', 'confirmed', 'regex:/^\S+$/'],
            ], [
                'verification_nisn.required'       => 'NISN wajib diisi.',
                'verification_birth_date.required' => 'Tanggal lahir wajib diisi.',
                'verification_birth_date.date'     => 'Format tanggal lahir tidak valid.',
                'password.required'                => 'Password baru wajib diisi.',
                'password.min'                     => 'Password baru minimal 8 karakter.',
                'password.confirmed'               => 'Konfirmasi password baru tidak cocok.',
                'password.regex'                   => 'Password baru tidak boleh mengandung spasi.',
            ]);

            if (empty($user->nisn) || empty($user->birth_date)) {
                return response()->json([
                    'message' => 'Data NISN atau tanggal lahir akun Anda belum lengkap. Silakan gunakan password saat ini atau hubungi Admin.',
                ], 422);
            }

            $inputNisn  = preg_replace('/\s+/', '', trim((string) $request->input('verification_nisn')));
            $userNisn   = preg_replace('/\s+/', '', trim((string) $user->nisn));
            $inputBirth = \Carbon\Carbon::parse((string) $request->input('verification_birth_date'))->format('Y-m-d');
            $userBirth  = $user->birth_date->format('Y-m-d');

            if (! hash_equals($userNisn, $inputNisn) || ! hash_equals($userBirth, $inputBirth)) {
                return response()->json([
                    'message' => 'NISN atau Tanggal Lahir tidak sesuai dengan data akun Anda.',
                ], 422);
            }
        } else {
            $request->validate([
                'current_password' => 'required|string',
                'password'         => ['required', 'string', 'min:8', 'confirmed', 'regex:/^\S+$/'],
            ], [
                'current_password.required' => 'Password saat ini wajib diisi.',
                'password.required'         => 'Password baru wajib diisi.',
                'password.min'              => 'Password baru minimal 8 karakter.',
                'password.confirmed'        => 'Konfirmasi password baru tidak cocok.',
                'password.regex'            => 'Password baru tidak boleh mengandung spasi.',
            ]);

            if (! Hash::check($request->input('current_password'), $user->password)) {
                return response()->json(['message' => 'Password saat ini salah.'], 422);
            }
        }

        $user->update([
            'password'             => Hash::make($request->input('password')),
            'must_change_password' => false,
        ]);

        return response()->json(['message' => 'Password berhasil diperbarui.']);
    }

    /** Cek versi aplikasi mobile & status force update. */
    public function appVersion(Request $request): JsonResponse
    {
        $rawPlatform = strtolower(trim((string) ($request->query('platform') ?? $request->header('X-App-Platform', ''))));
        if (! in_array($rawPlatform, ['android', 'ios'], true)) {
            $ua = strtolower((string) $request->userAgent());
            $rawPlatform = (str_contains($ua, 'iphone') || str_contains($ua, 'ipad') || str_contains($ua, 'cfnetwork') || str_contains($ua, 'darwin') || str_contains($ua, 'ios'))
                ? 'ios'
                : 'android';
        }

        $isIos = $rawPlatform === 'ios';

        if ($isIos) {
            $minVersion    = (string) \App\Models\AppSetting::get('min_ios_version', config('sims.min_ios_version', '1.6.0'));
            $latestVersion = (string) \App\Models\AppSetting::get('latest_ios_version', config('sims.latest_ios_version', '1.6.4'));
            $forceUpdate   = (bool) \App\Models\AppSetting::get('force_ios_update', config('sims.force_ios_update', false));
            $updateUrl     = (string) \App\Models\AppSetting::get('app_store_url', config('sims.app_store_url', 'https://apps.apple.com/'));
            $defaultMsg    = 'Versi baru aplikasi SIMAK DOSMAN telah tersedia di App Store. Silakan perbarui aplikasi untuk melanjutkan.';
        } else {
            $legacyMin     = (string) \App\Models\AppSetting::get('min_mobile_version', config('sims.min_android_version', '1.6.3'));
            $legacyLatest  = (string) \App\Models\AppSetting::get('latest_mobile_version', config('sims.latest_android_version', '1.6.4'));
            $legacyForce   = (bool) \App\Models\AppSetting::get('force_mobile_update', config('sims.force_android_update', true));

            $minVersion    = (string) \App\Models\AppSetting::get('min_android_version', $legacyMin);
            $latestVersion = (string) \App\Models\AppSetting::get('latest_android_version', $legacyLatest);
            $forceUpdate   = (bool) \App\Models\AppSetting::get('force_android_update', $legacyForce);
            $updateUrl     = (string) \App\Models\AppSetting::get('play_store_url', config('sims.play_store_url', 'https://play.google.com/store/apps/details?id=com.sman1gianyar.sims_mobile'));
            $defaultMsg    = 'Versi baru aplikasi SIMAK DOSMAN telah tersedia di Play Store. Anda wajib memperbarui aplikasi ke versi terbaru untuk dapat melanjutkan penggunaan aplikasi.';
        }

        $title   = (string) \App\Models\AppSetting::get('mobile_update_title', 'Pembaruan Aplikasi Wajib');
        $message = (string) \App\Models\AppSetting::get('mobile_update_message', $defaultMsg);

        return response()->json([
            'platform'             => $rawPlatform,
            'latest_version'       => $latestVersion,
            'min_required_version' => $minVersion,
            'force_update'         => $forceUpdate,
            'update_url'           => $updateUrl,
            'title'                => $title,
            'message'              => $message,
        ]);
    }
}
