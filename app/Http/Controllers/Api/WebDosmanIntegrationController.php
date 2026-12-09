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

        $login = trim($validated['login']);
        $user = str_contains($login, '@')
            ? User::where('email', $login)->first()
            : User::where('nisn', $login)->orWhere('nip', $login)->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'valid' => false,
                'message' => 'Identitas atau password tidak valid.',
            ], 401);
        }

        if (! in_array($user->role, ['siswa', 'pengelola', 'guru', 'pegawai'], true)) {
            return response()->json([
                'valid' => false,
                'message' => 'Role akun tidak diizinkan mengelola konten Web DOSMAN.',
            ], 403);
        }

        $managedExtras = $this->managedExtracurriculars($user);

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
            ->with(['pembina:id,name,nip,email', 'teachers:id,name,nip,email'])
            ->orderBy('name')
            ->get();

        $payload = $extras->map(function (Extracurricular $extra): array {
            $studentManagers = collect();

            if (Schema::hasTable('extracurricular_members')) {
                $query = ExtracurricularMember::with('user:id,name,nis,nisn,role')
                    ->where('extracurricular_id', $extra->id)
                    ->where('status', 'active');

                if (Schema::hasColumn('extracurricular_members', 'can_manage_content')) {
                    $query->where(function ($q) {
                        $q->where('can_manage_content', true)
                            ->orWhere('role', 'ketua');
                    });
                } else {
                    $query->where('role', 'ketua');
                }

                $studentManagers = $query->get()->map(function (ExtracurricularMember $member): array {
                    $user = $member->user;
                    return [
                        'external_id' => (string) $user->id,
                        'name' => $user->name,
                        'nisn' => $user->nisn,
                        'nis' => $user->nis,
                        'role' => 'ketua',
                        'can_manage_content' => true,
                        'is_active' => $member->status === 'active',
                    ];
                });
            }

            if (Schema::hasTable('extracurricular_students')) {
                $pivotColumns = ['extracurricular_id', 'student_id', 'role'];
                $selectColumns = $pivotColumns;
                if (Schema::hasColumn('extracurricular_students', 'can_manage_content')) {
                    $selectColumns[] = 'can_manage_content';
                }

                $pivotRows = DB::table('extracurricular_students')
                    ->where('extracurricular_id', $extra->id)
                    ->get($selectColumns);

                foreach ($pivotRows as $pivotRow) {
                    $isManager = $pivotRow->role === 'ketua'
                        || (Schema::hasColumn('extracurricular_students', 'can_manage_content')
                            && (bool) ($pivotRow->can_manage_content ?? false));

                    if (! $isManager) {
                        continue;
                    }

                    $user = User::select('id', 'name', 'nis', 'nisn', 'role')
                        ->where('id', $pivotRow->student_id)
                        ->first();

                    if (! $user) {
                        continue;
                    }

                    $existing = $studentManagers->firstWhere('external_id', (string) $user->id);
                    if ($existing) {
                        continue;
                    }

                    $studentManagers->push([
                        'external_id' => (string) $user->id,
                        'name' => $user->name,
                        'nisn' => $user->nisn,
                        'nis' => $user->nis,
                        'role' => $pivotRow->role === 'ketua' ? 'ketua' : 'pengelola_konten',
                        'can_manage_content' => true,
                        'is_active' => true,
                    ]);
                }
            }

            $pembinaIds = collect();
            if ($extra->pembina_id) {
                $pembinaIds->push((int) $extra->pembina_id);
            }
            $pembinaIds = $pembinaIds
                ->merge($extra->teachers->pluck('id'))
                ->filter()
                ->unique()
                ->values();

            $pembinas = $pembinaIds->map(function (int $id): ?array {
                $teacher = User::select('id', 'name', 'nip', 'email', 'role')
                    ->where('id', $id)
                    ->first();

                if (! $teacher) {
                    return null;
                }

                return [
                    'external_id' => (string) $teacher->id,
                    'name' => $teacher->name,
                    'nip' => $teacher->nip,
                    'email' => $teacher->email,
                    'role' => 'pembina',
                    'can_manage_content' => true,
                    'is_active' => true,
                ];
            })->filter()->values();

            return [
                'external_id' => (string) $extra->id,
                'name' => $extra->name,
                'description' => $extra->description,
                'is_active' => (bool) $extra->is_active,
                'pembinas' => $pembinas,
                'student_managers' => $studentManagers->values(),
            ];
        });

        return response()->json([
            'synced_at' => now()->toIso8601String(),
            'extracurriculars' => $payload,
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
        $items = collect();

        $teacherExtraIds = Extracurricular::query()
            ->where('pembina_id', $user->id)
            ->orWhereHas('teachers', fn ($q) => $q->where('users.id', $user->id))
            ->pluck('id');

        foreach ($teacherExtraIds as $id) {
            $extra = Extracurricular::find($id);
            if ($extra) {
                $items->push(['external_id' => (string) $extra->id, 'name' => $extra->name, 'role' => 'pembina']);
            }
        }

        if (Schema::hasTable('extracurricular_members')) {
            $query = ExtracurricularMember::with('extracurricular:id,name')
                ->where('user_id', $user->id)
                ->where('status', 'active');

            if (Schema::hasColumn('extracurricular_members', 'can_manage_content')) {
                $query->where(function ($q) {
                    $q->where('can_manage_content', true)->orWhere('role', 'ketua');
                });
            } else {
                $query->where('role', 'ketua');
            }

            foreach ($query->get() as $member) {
                if ($member->extracurricular) {
                    $items->push([
                        'external_id' => (string) $member->extracurricular_id,
                        'name' => $member->extracurricular->name,
                        'role' => $member->role === 'ketua' ? 'ketua' : 'pengelola_konten',
                    ]);
                }
            }
        }

        return $items->unique('external_id')->values()->all();
    }
}
