<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Extracurricular;
use App\Models\ExtracurricularMember;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class WebDosmanIntegrationController extends Controller
{
    public function verifyLogin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'login' => 'required|string|max:255',
            'password' => 'required|string|max:255',
        ]);

        $rawLogin = trim($validated['login']);
        $normalizedCode = preg_replace('/\s+/', '', $rawLogin) ?: $rawLogin;

        $user = str_contains($rawLogin, '@')
            ? User::whereRaw('LOWER(email) = ?', [strtolower($rawLogin)])->first()
            : User::where(function ($q) use ($normalizedCode, $rawLogin) {
                $q->where('nisn', $normalizedCode)
                    ->orWhere('nip', $normalizedCode);
                if ($normalizedCode !== $rawLogin) {
                    $q->orWhere('nisn', $rawLogin)->orWhere('nip', $rawLogin);
                }
            })->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'valid' => false,
                'message' => 'Identitas atau password tidak valid.',
            ], 401);
        }

        $allowedRoles = ['siswa', 'pengelola', 'guru', 'pegawai', 'admin_kesiswaan', 'admin_humas'];
        if (! in_array($user->role, $allowedRoles, true)) {
            return response()->json([
                'valid' => false,
                'message' => 'Role akun tidak diizinkan mengelola konten Web DOSMAN.',
            ], 403);
        }

        $managedExtras = $this->managedExtracurriculars($user);
        if (empty($managedExtras)) {
            return response()->json([
                'valid' => false,
                'message' => 'Akun belum ditunjuk sebagai Ketua, Pengelola Konten, atau Pembina unit aktif di SIMAK.',
            ], 403);
        }

        return response()->json([
            'valid' => true,
            'external_id' => (string) $user->id,
            'name' => $user->name,
            'username' => $this->usernameFor($user),
            'role' => $user->role,
            'is_active' => true,
            'extracurriculars' => $managedExtras,
        ]);
    }

    public function extracurricularManagers(): JsonResponse
    {
        $extras = Extracurricular::query()
            ->with(['pembina:id,name,nip,email,role', 'teachers:id,name,nip,email,role'])
            ->orderBy('name')
            ->get();

        $hasMembersTable = Schema::hasTable('extracurricular_members');
        $hasMembersContentCol = $hasMembersTable && Schema::hasColumn('extracurricular_members', 'can_manage_content');
        $hasStudentsTable = Schema::hasTable('extracurricular_students');
        $hasStudentsContentCol = $hasStudentsTable && Schema::hasColumn('extracurricular_students', 'can_manage_content');

        $payload = $extras->map(function (Extracurricular $extra) use (
            $hasMembersTable,
            $hasMembersContentCol,
            $hasStudentsTable,
            $hasStudentsContentCol
        ): array {
            $managersByUser = [];
            $inactiveMemberIds = [];

            if ($hasMembersTable) {
                $memberRows = ExtracurricularMember::with('user:id,name,nis,nisn,role')
                    ->where('extracurricular_id', $extra->id)
                    ->get();

                foreach ($memberRows as $member) {
                    if ($member->status !== 'active') {
                        $inactiveMemberIds[(int) $member->user_id] = true;
                        continue;
                    }

                    $isManager = $member->role === 'ketua'
                        || ($hasMembersContentCol && (bool) $member->can_manage_content);

                    if (! $isManager || ! $member->user) {
                        continue;
                    }

                    $user = $member->user;
                    $role = $member->role === 'ketua' ? 'ketua' : 'pengelola_konten';
                    $managersByUser[(string) $user->id] = [
                        'external_id' => (string) $user->id,
                        'name' => $user->name,
                        'nisn' => $user->nisn,
                        'nis' => $user->nis,
                        'role' => $role,
                        'can_manage_content' => true,
                        'is_active' => true,
                    ];
                }
            }

            if ($hasStudentsTable) {
                $selectColumns = ['student_id', 'role'];
                if ($hasStudentsContentCol) {
                    $selectColumns[] = 'can_manage_content';
                }

                $pivotRows = DB::table('extracurricular_students')
                    ->where('extracurricular_id', $extra->id)
                    ->get($selectColumns);

                $candidateIds = [];
                foreach ($pivotRows as $pivotRow) {
                    $sid = (int) $pivotRow->student_id;
                    if (isset($inactiveMemberIds[$sid])) {
                        continue;
                    }
                    $isManager = $pivotRow->role === 'ketua'
                        || ($hasStudentsContentCol && (bool) ($pivotRow->can_manage_content ?? false));
                    if ($isManager) {
                        $candidateIds[] = $sid;
                    }
                }

                $usersById = empty($candidateIds)
                    ? collect()
                    : User::select('id', 'name', 'nis', 'nisn', 'role')
                        ->whereIn('id', array_unique($candidateIds))
                        ->get()
                        ->keyBy('id');

                foreach ($pivotRows as $pivotRow) {
                    $sid = (int) $pivotRow->student_id;
                    if (isset($inactiveMemberIds[$sid])) {
                        continue;
                    }

                    $isManager = $pivotRow->role === 'ketua'
                        || ($hasStudentsContentCol && (bool) ($pivotRow->can_manage_content ?? false));

                    if (! $isManager) {
                        continue;
                    }

                    $user = $usersById->get($sid);
                    if (! $user) {
                        continue;
                    }

                    $extId = (string) $user->id;
                    $pivotRole = $pivotRow->role === 'ketua' ? 'ketua' : 'pengelola_konten';

                    if (isset($managersByUser[$extId])) {
                        if ($pivotRole === 'ketua') {
                            $managersByUser[$extId]['role'] = 'ketua';
                        }
                        continue;
                    }

                    $managersByUser[$extId] = [
                        'external_id' => $extId,
                        'name' => $user->name,
                        'nisn' => $user->nisn,
                        'nis' => $user->nis,
                        'role' => $pivotRole,
                        'can_manage_content' => true,
                        'is_active' => true,
                    ];
                }
            }

            $teachersById = collect();
            if ($extra->pembina) {
                $teachersById->put((int) $extra->pembina->id, $extra->pembina);
            }
            foreach ($extra->teachers as $teacher) {
                $teachersById->put((int) $teacher->id, $teacher);
            }

            $pembinas = $teachersById->values()->map(function (User $teacher): array {
                return [
                    'external_id' => (string) $teacher->id,
                    'name' => $teacher->name,
                    'nip' => $teacher->nip,
                    'email' => $teacher->email,
                    'role' => 'pembina',
                    'can_manage_content' => true,
                    'is_active' => true,
                ];
            })->values();

            return [
                'external_id' => (string) $extra->id,
                'name' => $extra->name,
                'unit_type' => $extra->integrationUnitType(),
                'description' => $extra->description,
                'is_active' => (bool) $extra->is_active,
                'pembinas' => $pembinas,
                'student_managers' => array_values($managersByUser),
            ];
        });

        return response()->json([
            'synced_at' => now()->toIso8601String(),
            'extracurriculars' => $payload,
        ]);
    }

    public function studentOrganization(string $type): JsonResponse
    {
        $orgType = strtolower(trim($type)) === 'mpk' ? 'mpk' : 'osis';

        $extra = Extracurricular::query()
            ->with([
                'pembina:id,name',
                'teachers:id,name',
                'activeMembers.user.schoolClass:id,name',
                'students.schoolClass:id,name',
            ])
            ->whereRaw('LOWER(TRIM(name)) = ?', [$orgType])
            ->first();

        if (! $extra) {
            $extra = Extracurricular::query()
                ->with([
                    'pembina:id,name',
                    'teachers:id,name',
                    'activeMembers.user.schoolClass:id,name',
                    'students.schoolClass:id,name',
                ])
                ->whereRaw('LOWER(name) LIKE ?', ['%' . $orgType . '%'])
                ->first();
        }

        if (! $extra) {
            return response()->json([
                'synced_at' => now()->toIso8601String(),
                'found' => false,
                'org_type' => $orgType,
                'name' => strtoupper($orgType),
                'description' => '',
                'period' => '',
                'logo_url' => null,
                'advisors' => [],
                'members' => [],
            ]);
        }

        $advisors = [];
        $advisorIds = [];
        foreach ($extra->teachers as $teacher) {
            $advisorIds[(int) $teacher->id] = true;
            $advisors[] = [
                'external_id' => (string) $teacher->id,
                'name' => trim((string) $teacher->name),
                'position' => trim((string) ($teacher->pivot->position ?? '')) ?: ('Pembina ' . strtoupper($orgType)),
                'division' => trim((string) ($teacher->pivot->division ?? '')),
                'period' => trim((string) ($teacher->pivot->period ?? '')),
            ];
        }
        if ($extra->pembina && ! isset($advisorIds[(int) $extra->pembina->id])) {
            array_unshift($advisors, [
                'external_id' => (string) $extra->pembina->id,
                'name' => trim((string) $extra->pembina->name),
                'position' => 'Pembina ' . strtoupper($orgType),
                'division' => '',
                'period' => '',
            ]);
        }

        $membersById = [];
        $periods = [];

        foreach ($extra->activeMembers as $member) {
            if (! $member->user) {
                continue;
            }
            $uid = (string) $member->user->id;
            $period = trim((string) ($member->period ?? ''));
            if ($period !== '') {
                $periods[$period] = ($periods[$period] ?? 0) + 1;
            }
            $membersById[$uid] = [
                'external_id' => $uid,
                'name' => trim((string) $member->user->name),
                'class_name' => trim((string) ($member->user->schoolClass?->name ?? '')),
                'role' => trim((string) ($member->role ?? 'member')),
                'position' => trim((string) ($member->position ?? '')),
                'division' => trim((string) ($member->division ?? '')),
                'period' => $period,
            ];
        }

        foreach ($extra->students as $student) {
            $uid = (string) $student->id;
            $role = trim((string) ($student->pivot->role ?? 'anggota'));
            $position = trim((string) ($student->pivot->position ?? ''));
            $division = trim((string) ($student->pivot->division ?? ''));
            $period = trim((string) ($student->pivot->period ?? ''));
            if ($period !== '') {
                $periods[$period] = ($periods[$period] ?? 0) + 1;
            }

            if (isset($membersById[$uid])) {
                if ($membersById[$uid]['position'] === '' && $position !== '') {
                    $membersById[$uid]['position'] = $position;
                }
                if ($membersById[$uid]['division'] === '' && $division !== '') {
                    $membersById[$uid]['division'] = $division;
                }
                if ($membersById[$uid]['period'] === '' && $period !== '') {
                    $membersById[$uid]['period'] = $period;
                }
                if ($role === 'ketua' || $role === 'wakil_ketua') {
                    $membersById[$uid]['role'] = $role;
                }
                continue;
            }

            $membersById[$uid] = [
                'external_id' => $uid,
                'name' => trim((string) $student->name),
                'class_name' => trim((string) ($student->schoolClass?->name ?? '')),
                'role' => $role,
                'position' => $position,
                'division' => $division,
                'period' => $period,
            ];
        }

        arsort($periods);
        $topPeriod = array_key_first($periods) ?: '';
        if ($topPeriod === '') {
            foreach ($advisors as $adv) {
                if (! empty($adv['period'])) {
                    $topPeriod = $adv['period'];
                    break;
                }
            }
        }

        $logoPath = trim((string) ($extra->logo ?? ''));
        $logoUrl = null;
        if ($logoPath !== '') {
            $logoUrl = (str_starts_with($logoPath, 'http://') || str_starts_with($logoPath, 'https://'))
                ? $logoPath
                : asset('storage/' . ltrim($logoPath, '/'));
        }

        return response()->json([
            'synced_at' => now()->toIso8601String(),
            'found' => true,
            'org_type' => $orgType,
            'name' => trim((string) $extra->name),
            'description' => trim((string) ($extra->description ?? '')),
            'period' => $topPeriod,
            'logo_url' => $logoUrl,
            'advisors' => array_values($advisors),
            'members' => array_values($membersById),
        ]);
    }

    public function studentOrganization(string $type): JsonResponse
    {
        $orgType = strtolower(trim($type)) === 'mpk' ? 'mpk' : 'osis';

        $extra = Extracurricular::query()
            ->with([
                'pembina:id,name',
                'teachers:id,name',
                'activeMembers.user.schoolClass:id,name',
                'students.schoolClass:id,name',
            ])
            ->whereRaw('LOWER(TRIM(name)) = ?', [$orgType])
            ->first();

        if (! $extra) {
            $extra = Extracurricular::query()
                ->with([
                    'pembina:id,name',
                    'teachers:id,name',
                    'activeMembers.user.schoolClass:id,name',
                    'students.schoolClass:id,name',
                ])
                ->whereRaw('LOWER(name) LIKE ?', ['%' . $orgType . '%'])
                ->first();
        }

        if (! $extra) {
            return response()->json([
                'synced_at' => now()->toIso8601String(),
                'found' => false,
                'org_type' => $orgType,
                'name' => strtoupper($orgType),
                'description' => '',
                'period' => '',
                'logo_url' => null,
                'advisors' => [],
                'members' => [],
            ]);
        }

        $advisors = [];
        $advisorIds = [];
        foreach ($extra->teachers as $teacher) {
            $advisorIds[(int) $teacher->id] = true;
            $advisors[] = [
                'external_id' => (string) $teacher->id,
                'name' => trim((string) $teacher->name),
                'position' => trim((string) ($teacher->pivot->position ?? '')) ?: ('Pembina ' . strtoupper($orgType)),
                'division' => trim((string) ($teacher->pivot->division ?? '')),
                'period' => trim((string) ($teacher->pivot->period ?? '')),
            ];
        }
        if ($extra->pembina && ! isset($advisorIds[(int) $extra->pembina->id])) {
            array_unshift($advisors, [
                'external_id' => (string) $extra->pembina->id,
                'name' => trim((string) $extra->pembina->name),
                'position' => 'Pembina ' . strtoupper($orgType),
                'division' => '',
                'period' => '',
            ]);
        }

        $membersById = [];
        $periods = [];

        foreach ($extra->activeMembers as $member) {
            if (! $member->user) {
                continue;
            }
            $uid = (string) $member->user->id;
            $period = trim((string) ($member->period ?? ''));
            if ($period !== '') {
                $periods[$period] = ($periods[$period] ?? 0) + 1;
            }
            $membersById[$uid] = [
                'external_id' => $uid,
                'name' => trim((string) $member->user->name),
                'class_name' => trim((string) ($member->user->schoolClass?->name ?? '')),
                'role' => trim((string) ($member->role ?? 'member')),
                'position' => trim((string) ($member->position ?? '')),
                'division' => trim((string) ($member->division ?? '')),
                'period' => $period,
            ];
        }

        foreach ($extra->students as $student) {
            $uid = (string) $student->id;
            $role = trim((string) ($student->pivot->role ?? 'anggota'));
            $position = trim((string) ($student->pivot->position ?? ''));
            $division = trim((string) ($student->pivot->division ?? ''));
            $period = trim((string) ($student->pivot->period ?? ''));
            if ($period !== '') {
                $periods[$period] = ($periods[$period] ?? 0) + 1;
            }

            if (isset($membersById[$uid])) {
                if ($membersById[$uid]['position'] === '' && $position !== '') {
                    $membersById[$uid]['position'] = $position;
                }
                if ($membersById[$uid]['division'] === '' && $division !== '') {
                    $membersById[$uid]['division'] = $division;
                }
                if ($membersById[$uid]['period'] === '' && $period !== '') {
                    $membersById[$uid]['period'] = $period;
                }
                if ($role === 'ketua' || $role === 'wakil_ketua') {
                    $membersById[$uid]['role'] = $role;
                }
                continue;
            }

            $membersById[$uid] = [
                'external_id' => $uid,
                'name' => trim((string) $student->name),
                'class_name' => trim((string) ($student->schoolClass?->name ?? '')),
                'role' => $role,
                'position' => $position,
                'division' => $division,
                'period' => $period,
            ];
        }

        arsort($periods);
        $topPeriod = array_key_first($periods) ?: '';
        if ($topPeriod === '') {
            foreach ($advisors as $adv) {
                if (! empty($adv['period'])) {
                    $topPeriod = $adv['period'];
                    break;
                }
            }
        }

        $logoPath = trim((string) ($extra->logo ?? ''));
        $logoUrl = null;
        if ($logoPath !== '') {
            $logoUrl = (str_starts_with($logoPath, 'http://') || str_starts_with($logoPath, 'https://'))
                ? $logoPath
                : asset('storage/' . ltrim($logoPath, '/'));
        }

        return response()->json([
            'synced_at' => now()->toIso8601String(),
            'found' => true,
            'org_type' => $orgType,
            'name' => trim((string) $extra->name),
            'description' => trim((string) ($extra->description ?? '')),
            'period' => $topPeriod,
            'logo_url' => $logoUrl,
            'advisors' => array_values($advisors),
            'members' => array_values($membersById),
        ]);
    }

    public function extracurriculars(): JsonResponse
    {
        $extras = Extracurricular::query()
            ->where('is_active', true)
            ->with([
                'pembina:id,name',
                'teachers:id,name',
                'activeMembers.user:id,name',
                'students:id,name',
            ])
            ->orderBy('name')
            ->get()
            ->filter(function (Extracurricular $extra): bool {
                if ($extra->integrationUnitType() !== 'ekstrakurikuler') {
                    return false;
                }
                $upper = strtoupper(trim((string) $extra->name));
                return ! in_array($upper, ['OSIS', 'MPK'], true);
            })
            ->values();

        $payload = $extras->map(function (Extracurricular $extra): array {
            $logoPath = trim((string) ($extra->logo ?? ''));
            $logoUrl = null;
            if ($logoPath !== '') {
                $logoUrl = (str_starts_with($logoPath, 'http://') || str_starts_with($logoPath, 'https://'))
                    ? $logoPath
                    : asset('storage/' . ltrim($logoPath, '/'));
            }

            $ketuaRaw = trim((string) $extra->ketua_name);
            $ketuaName = ($ketuaRaw === '' || $ketuaRaw === 'â€”' || $ketuaRaw === '-') ? '' : $ketuaRaw;

            return [
                'external_id' => (string) $extra->id,
                'name' => trim((string) $extra->name),
                'description' => trim((string) ($extra->description ?? '')),
                'pembina_names' => implode(', ', $extra->pembina_list),
                'ketua_name' => $ketuaName,
                'logo_key' => $logoPath !== '' ? $logoPath : null,
                'logo_url' => $logoUrl,
                'is_active' => (bool) $extra->is_active,
            ];
        })->values();

        return response()->json([
            'synced_at' => now()->toIso8601String(),
            'extracurriculars' => $payload,
        ]);
    }

    public function studentOrganization(string $type): JsonResponse
    {
        $orgType = strtolower(trim($type)) === 'mpk' ? 'mpk' : 'osis';

        $extra = Extracurricular::query()
            ->with([
                'pembina:id,name',
                'teachers:id,name',
                'activeMembers.user.schoolClass:id,name',
                'students.schoolClass:id,name',
            ])
            ->whereRaw('LOWER(TRIM(name)) = ?', [$orgType])
            ->first();

        if (! $extra) {
            $extra = Extracurricular::query()
                ->with([
                    'pembina:id,name',
                    'teachers:id,name',
                    'activeMembers.user.schoolClass:id,name',
                    'students.schoolClass:id,name',
                ])
                ->whereRaw('LOWER(name) LIKE ?', ['%' . $orgType . '%'])
                ->first();
        }

        if (! $extra) {
            return response()->json([
                'synced_at' => now()->toIso8601String(),
                'found' => false,
                'org_type' => $orgType,
                'name' => strtoupper($orgType),
                'description' => '',
                'period' => '',
                'logo_url' => null,
                'advisors' => [],
                'members' => [],
            ]);
        }

        $advisors = [];
        $advisorIds = [];
        foreach ($extra->teachers as $teacher) {
            $advisorIds[(int) $teacher->id] = true;
            $advisors[] = [
                'external_id' => (string) $teacher->id,
                'name' => trim((string) $teacher->name),
                'position' => trim((string) ($teacher->pivot->position ?? '')) ?: ('Pembina ' . strtoupper($orgType)),
                'division' => trim((string) ($teacher->pivot->division ?? '')),
                'period' => trim((string) ($teacher->pivot->period ?? '')),
            ];
        }
        if ($extra->pembina && ! isset($advisorIds[(int) $extra->pembina->id])) {
            array_unshift($advisors, [
                'external_id' => (string) $extra->pembina->id,
                'name' => trim((string) $extra->pembina->name),
                'position' => 'Pembina ' . strtoupper($orgType),
                'division' => '',
                'period' => '',
            ]);
        }

        $membersById = [];
        $periods = [];

        foreach ($extra->activeMembers as $member) {
            if (! $member->user) {
                continue;
            }
            $uid = (string) $member->user->id;
            $period = trim((string) ($member->period ?? ''));
            if ($period !== '') {
                $periods[$period] = ($periods[$period] ?? 0) + 1;
            }
            $membersById[$uid] = [
                'external_id' => $uid,
                'name' => trim((string) $member->user->name),
                'class_name' => trim((string) ($member->user->schoolClass?->name ?? '')),
                'role' => trim((string) ($member->role ?? 'member')),
                'position' => trim((string) ($member->position ?? '')),
                'division' => trim((string) ($member->division ?? '')),
                'period' => $period,
            ];
        }

        foreach ($extra->students as $student) {
            $uid = (string) $student->id;
            $role = trim((string) ($student->pivot->role ?? 'anggota'));
            $position = trim((string) ($student->pivot->position ?? ''));
            $division = trim((string) ($student->pivot->division ?? ''));
            $period = trim((string) ($student->pivot->period ?? ''));
            if ($period !== '') {
                $periods[$period] = ($periods[$period] ?? 0) + 1;
            }

            if (isset($membersById[$uid])) {
                if ($membersById[$uid]['position'] === '' && $position !== '') {
                    $membersById[$uid]['position'] = $position;
                }
                if ($membersById[$uid]['division'] === '' && $division !== '') {
                    $membersById[$uid]['division'] = $division;
                }
                if ($membersById[$uid]['period'] === '' && $period !== '') {
                    $membersById[$uid]['period'] = $period;
                }
                if ($role === 'ketua' || $role === 'wakil_ketua') {
                    $membersById[$uid]['role'] = $role;
                }
                continue;
            }

            $membersById[$uid] = [
                'external_id' => $uid,
                'name' => trim((string) $student->name),
                'class_name' => trim((string) ($student->schoolClass?->name ?? '')),
                'role' => $role,
                'position' => $position,
                'division' => $division,
                'period' => $period,
            ];
        }

        arsort($periods);
        $topPeriod = array_key_first($periods) ?: '';
        if ($topPeriod === '') {
            foreach ($advisors as $adv) {
                if (! empty($adv['period'])) {
                    $topPeriod = $adv['period'];
                    break;
                }
            }
        }

        $logoPath = trim((string) ($extra->logo ?? ''));
        $logoUrl = null;
        if ($logoPath !== '') {
            $logoUrl = (str_starts_with($logoPath, 'http://') || str_starts_with($logoPath, 'https://'))
                ? $logoPath
                : asset('storage/' . ltrim($logoPath, '/'));
        }

        return response()->json([
            'synced_at' => now()->toIso8601String(),
            'found' => true,
            'org_type' => $orgType,
            'name' => trim((string) $extra->name),
            'description' => trim((string) ($extra->description ?? '')),
            'period' => $topPeriod,
            'logo_url' => $logoUrl,
            'advisors' => array_values($advisors),
            'members' => array_values($membersById),
        ]);
    }

    public function staffDirectory(): JsonResponse
    {
        $query = User::query()
            ->whereIn('role', ['guru', 'pegawai'])
            ->select(['id', 'name', 'role', 'nip', 'photo', 'subject', 'position', 'work_unit'])
            ->orderBy('name');

        $hasSubjectsRelation = Schema::hasTable('teacher_subjects') && Schema::hasTable('subjects');
        if ($hasSubjectsRelation) {
            $query->with('subjects:id,name');
        }

        $staff = $query->get()->map(function (User $user) use ($hasSubjectsRelation): array {
            $category = $user->role === 'pegawai' ? 'pegawai' : 'guru';

            $subjectList = [];
            $seen = [];
            $addSubject = function (?string $raw) use (&$subjectList, &$seen): void {
                if (! $raw) {
                    return;
                }
                foreach (preg_split('/[,;]+/', $raw) ?: [] as $part) {
                    $clean = trim($part);
                    if ($clean === '' || $clean === '-') {
                        continue;
                    }
                    $key = mb_strtolower($clean);
                    if (! isset($seen[$key])) {
                        $seen[$key] = true;
                        $subjectList[] = $clean;
                    }
                }
            };

            if ($hasSubjectsRelation && $user->relationLoaded('subjects')) {
                foreach ($user->subjects as $subj) {
                    $addSubject($subj->name ?? null);
                }
            }
            $addSubject($user->subject ?? null);

            $subjectText = implode(', ', $subjectList);
            if ($category === 'pegawai' && $subjectText === '') {
                $subjectText = trim((string) ($user->position ?: $user->work_unit ?: ''));
            }

            $photoKey = trim((string) ($user->photo ?? ''));
            $nipDigits = preg_replace('/\D+/', '', (string) ($user->nip ?? '')) ?: '';
            $nipBirthYear = null;
            if (preg_match('/^(19[4-9]\d|20[0-2]\d)/', $nipDigits, $matches)) {
                $nipBirthYear = (int) $matches[1];
            }

            return [
                'external_id' => (string) $user->id,
                'name' => trim((string) $user->name),
                'category' => $category,
                'subject' => $subjectText,
                'position' => trim((string) ($user->position ?? '')),
                'nip_birth_year' => $nipBirthYear,
                'photo_key' => $photoKey !== '' ? $photoKey : null,
                'photo_url' => $photoKey !== '' ? $user->photo_url : null,
            ];
        })->values();

        return response()->json([
            'synced_at' => now()->toIso8601String(),
            'staff' => $staff,
        ]);
    }

    private function usernameFor(User $user): string
    {
        if (in_array($user->role, ['siswa', 'pengelola'], true)) {
            return $user->nisn ?: $user->nis ?: (string) $user->id;
        }

        return $user->nip ?: $user->email ?: (string) $user->id;
    }

    private function managedExtracurriculars(User $user): array
    {
        $itemsByExtraId = [];
        $priority = ['pengelola_konten' => 1, 'ketua' => 2, 'pembina' => 3];

        $register = function (Extracurricular $extra, string $role) use (&$itemsByExtraId, $priority): void {
            if (! $extra->is_active) {
                return;
            }
            $key = (string) $extra->id;
            $existingPriority = isset($itemsByExtraId[$key]) ? ($priority[$itemsByExtraId[$key]['role']] ?? 0) : 0;
            if (($priority[$role] ?? 0) >= $existingPriority) {
                $itemsByExtraId[$key] = [
                    'external_id' => $key,
                    'name' => $extra->name,
                    'unit_type' => $extra->integrationUnitType(),
                    'role' => $role,
                ];
            }
        };

        $teacherExtras = Extracurricular::query()
            ->where('is_active', true)
            ->where(function ($q) use ($user) {
                $q->where('pembina_id', $user->id)
                    ->orWhereHas('teachers', fn ($t) => $t->where('users.id', $user->id));
            })
            ->get();

        foreach ($teacherExtras as $extra) {
            $register($extra, 'pembina');
        }

        $inactiveExtraIds = [];
        if (Schema::hasTable('extracurricular_members')) {
            $memberRows = ExtracurricularMember::with('extracurricular')
                ->where('user_id', $user->id)
                ->get();

            $hasContentCol = Schema::hasColumn('extracurricular_members', 'can_manage_content');
            foreach ($memberRows as $member) {
                if ($member->status !== 'active') {
                    $inactiveExtraIds[(int) $member->extracurricular_id] = true;
                    continue;
                }
                $isManager = $member->role === 'ketua'
                    || ($hasContentCol && (bool) $member->can_manage_content);
                if ($isManager && $member->extracurricular) {
                    $register($member->extracurricular, $member->role === 'ketua' ? 'ketua' : 'pengelola_konten');
                }
            }
        }

        if (Schema::hasTable('extracurricular_students')) {
            $hasStudentContentCol = Schema::hasColumn('extracurricular_students', 'can_manage_content');
            $cols = ['extracurricular_id', 'role'];
            if ($hasStudentContentCol) {
                $cols[] = 'can_manage_content';
            }

            $studentRows = DB::table('extracurricular_students')
                ->where('student_id', $user->id)
                ->get($cols);

            $extraIds = [];
            foreach ($studentRows as $row) {
                $eid = (int) $row->extracurricular_id;
                if (isset($inactiveExtraIds[$eid])) {
                    continue;
                }
                $isManager = $row->role === 'ketua'
                    || ($hasStudentContentCol && (bool) ($row->can_manage_content ?? false));
                if ($isManager) {
                    $extraIds[] = $eid;
                }
            }

            if (! empty($extraIds)) {
                $extrasById = Extracurricular::whereIn('id', array_unique($extraIds))
                    ->where('is_active', true)
                    ->get()
                    ->keyBy('id');

                foreach ($studentRows as $row) {
                    $eid = (int) $row->extracurricular_id;
                    if (isset($inactiveExtraIds[$eid])) {
                        continue;
                    }
                    $isManager = $row->role === 'ketua'
                        || ($hasStudentContentCol && (bool) ($row->can_manage_content ?? false));
                    if (! $isManager) {
                        continue;
                    }
                    $extra = $extrasById->get($eid);
                    if ($extra) {
                        $register($extra, $row->role === 'ketua' ? 'ketua' : 'pengelola_konten');
                    }
                }
            }
        }

        return array_values($itemsByExtraId);
    }
}
