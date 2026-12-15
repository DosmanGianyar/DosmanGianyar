<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class GuruHomeroomParentLoginController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $isStaffAll = in_array($user->role, ['admin', 'superadmin', 'admin_kesiswaan', 'admin_kurikulum', 'piket'], true);

        $class = null;
        if ($isStaffAll && $request->filled('class_id')) {
            $class = SchoolClass::with('homeroomTeacher:id,name,nip')->find($request->integer('class_id'));
        }
        if (! $class) {
            $class = $user->homeroomClass()->with('homeroomTeacher:id,name,nip')->first();
        }
        if (! $class && $isStaffAll) {
            $class = SchoolClass::with('homeroomTeacher:id,name,nip')->orderBy('name')->first();
        }

        if (! $class) {
            return response()->json([
                'has_class'         => false,
                'message'           => 'Anda belum ditetapkan sebagai Wali Kelas pada kelas mana pun.',
                'class'             => null,
                'homeroom_teacher'  => null,
                'available_classes' => [],
                'summary'           => [
                    'total_students'      => 0,
                    'logged_in_count'     => 0,
                    'not_logged_in_count' => 0,
                    'no_account_count'    => 0,
                ],
                'students'          => [],
                'pdf_url'           => null,
            ]);
        }

        $payload = $this->buildParentLoginData($class);

        $availableClasses = $isStaffAll
            ? SchoolClass::orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()
            : [['id' => $class->id, 'name' => $class->name]];

        $pdfUrl = URL::temporarySignedRoute(
            'api.guru.homeroom-parent-logins.pdf',
            now()->addMinutes(30),
            ['class' => $class->id, 'teacher_id' => $class->homeroom_teacher_id ?: $user->id]
        );

        return response()->json([
            'has_class'         => true,
            'class'             => [
                'id'   => $class->id,
                'name' => $class->name,
            ],
            'homeroom_teacher'  => $class->homeroomTeacher?->name ?? $user->name,
            'available_classes' => $availableClasses,
            'summary'           => $payload['summary'],
            'students'          => $payload['students'],
            'pdf_url'           => $pdfUrl,
        ]);
    }

    public function pdf(Request $request, SchoolClass $class): Response
    {
        $class->loadMissing('homeroomTeacher:id,name,nip');
        $teacher = $class->homeroomTeacher
            ?: ($request->filled('teacher_id') ? User::find($request->integer('teacher_id')) : null);

        $payload = $this->buildParentLoginData($class);

        $pdf = Pdf::loadView('exports.homeroom-parent-logins-pdf', [
            'schoolClass' => $class,
            'teacher'     => $teacher,
            'summary'     => $payload['summary'],
            'students'    => $payload['students'],
            'printedAt'   => now()->isoFormat('D MMMM Y'),
        ])->setPaper('a4', 'portrait');

        $safeName = preg_replace('/[^A-Za-z0-9_-]/', '_', $class->name);
        return $pdf->stream("Status_Login_Ortu_Kelas_{$safeName}.pdf");
    }

    /**
     * @return array{summary: array<string, int>, students: array<int, array<string, mixed>>}
     */
    private function buildParentLoginData(SchoolClass $class): array
    {
        $students = User::whereIn('role', ['siswa', 'pengelola'])
            ->where('class_id', $class->id)
            ->with(['parentAccounts:id,name,phone,email,device_id,device_locked_at,must_change_password'])
            ->orderBy('name')
            ->get([
                'id', 'name', 'nis',
                'father_name', 'father_status', 'father_phone',
                'mother_name', 'mother_status', 'mother_phone',
                'guardian_name', 'guardian_phone',
                'parent_name', 'parent_phone',
            ]);

        // Kumpulkan semua parent_id untuk cek token login (personal_access_tokens) dalam 1 query
        $parentIds = [];
        foreach ($students as $s) {
            foreach ($s->parentAccounts as $p) {
                $parentIds[] = (int) $p->id;
            }
        }
        $parentIds = array_values(array_unique($parentIds));

        $tokenStatsByParent = [];
        if (! empty($parentIds)) {
            $rows = DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->whereIn('tokenable_id', $parentIds)
                ->selectRaw('tokenable_id, COUNT(*) as token_count, MAX(COALESCE(last_used_at, created_at)) as last_activity')
                ->groupBy('tokenable_id')
                ->get();

            foreach ($rows as $row) {
                $tokenStatsByParent[(int) $row->tokenable_id] = [
                    'count'         => (int) $row->token_count,
                    'last_activity' => $row->last_activity,
                ];
            }
        }

        // Cek juga fcm_tokens jika tabel ada
        $fcmParentIds = [];
        if (! empty($parentIds)) {
            try {
                $fcmParentIds = DB::table('fcm_tokens')
                    ->whereIn('user_id', $parentIds)
                    ->pluck('user_id')
                    ->map(fn ($v) => (int) $v)
                    ->unique()
                    ->all();
            } catch (\Throwable $e) {
                // Abaikan jika tabel tidak ada
            }
        }

        $loggedInCount = 0;
        $notLoggedInCount = 0;
        $noAccountCount = 0;
        $formatted = [];

        foreach ($students as $student) {
            [$resolvedName, $relationLabel] = $this->resolveParentName($student);

            $parents = $student->parentAccounts;
            $hasAccount = $parents->isNotEmpty();

            $hasLoggedIn = false;
            $lastLoginCarbon = null;
            $accountPhone = $student->parent_phone ?: ($student->father_phone ?: ($student->mother_phone ?: $student->guardian_phone));

            foreach ($parents as $p) {
                $pid = (int) $p->id;
                if (! $accountPhone && $p->phone) {
                    $accountPhone = $p->phone;
                }
                if ($resolvedName === '' && $p->name) {
                    $resolvedName = trim((string) $p->name);
                    $relationLabel = 'Orang Tua';
                }

                $tokenInfo = $tokenStatsByParent[$pid] ?? null;
                $hasDevice = ! empty($p->device_id) || $p->device_locked_at !== null;
                $hasToken  = $tokenInfo !== null && $tokenInfo['count'] > 0;
                $hasFcm    = in_array($pid, $fcmParentIds, true);

                if ($hasDevice || $hasToken || $hasFcm) {
                    $hasLoggedIn = true;
                }

                $candidates = array_filter([
                    $p->device_locked_at ? Carbon::parse($p->device_locked_at) : null,
                    ($tokenInfo && $tokenInfo['last_activity']) ? Carbon::parse($tokenInfo['last_activity']) : null,
                ]);
                foreach ($candidates as $dt) {
                    if ($lastLoginCarbon === null || $dt->gt($lastLoginCarbon)) {
                        $lastLoginCarbon = $dt;
                    }
                }
            }

            if ($hasLoggedIn) {
                $loggedInCount++;
                $statusKey = 'logged_in';
                $statusLabel = 'Sudah Login';
            } elseif ($hasAccount) {
                $notLoggedInCount++;
                $statusKey = 'not_logged_in';
                $statusLabel = 'Belum Login';
            } else {
                $noAccountCount++;
                $statusKey = 'no_account';
                $statusLabel = 'Belum Ada Akun';
            }

            $formatted[] = [
                'id'                    => (int) $student->id,
                'name'                  => (string) $student->name,
                'nis'                   => (string) ($student->nis ?? '—'),
                'parent_name'           => $resolvedName !== '' ? $resolvedName : '—',
                'parent_relation_label' => $relationLabel,
                'parent_phone'          => (string) ($accountPhone ?: '—'),
                'has_account'           => $hasAccount,
                'has_logged_in'         => $hasLoggedIn,
                'status_key'            => $statusKey,
                'status_label'          => $statusLabel,
                'last_login_at'         => $lastLoginCarbon?->toIso8601String(),
                'last_login_human'      => $lastLoginCarbon?->timezone('Asia/Makassar')->isoFormat('D MMM Y, HH:mm') . ($lastLoginCarbon ? ' WITA' : ''),
            ];
        }

        return [
            'summary' => [
                'total_students'      => count($formatted),
                'logged_in_count'     => $loggedInCount,
                'not_logged_in_count' => $notLoggedInCount,
                'no_account_count'    => $noAccountCount,
            ],
            'students' => $formatted,
        ];
    }

    /**
     * Prioritas nama orang tua dari Dapodik:
     * 1. Nama Ayah (jika ada & tidak almarhum/meninggal)
     * 2. Nama Ibu (jika ayah kosong/alm & ibu ada & tidak almarhumah/meninggal)
     * 3. Nama Wali (jika ayah & ibu kosong/alm)
     * 4. Fallback parent_name
     *
     * @return array{0: string, 1: string}
     */
    private function resolveParentName(User $student): array
    {
        if ($this->isLivingParentName($student->father_name, $student->father_status)) {
            return [trim((string) $student->father_name), 'Ayah'];
        }
        if ($this->isLivingParentName($student->mother_name, $student->mother_status)) {
            return [trim((string) $student->mother_name), 'Ibu'];
        }
        if ($this->isValidName($student->guardian_name)) {
            return [trim((string) $student->guardian_name), 'Wali'];
        }
        if ($this->isValidName($student->parent_name)) {
            return [trim((string) $student->parent_name), 'Orang Tua'];
        }
        return ['', 'Orang Tua'];
    }

    private function isValidName(?string $name): bool
    {
        $clean = trim((string) $name);
        if ($clean === '' || in_array(strtolower($clean), ['-', '—', '0', 'tidak ada', 'kosong', 'n/a'], true)) {
            return false;
        }
        return true;
    }

    private function isLivingParentName(?string $name, ?string $status): bool
    {
        if (! $this->isValidName($name)) {
            return false;
        }
        $deceasedRegex = '/\b(alm\.?|almarhum(ah)?|meninggal(\s+dunia)?|wafat|tiada)\b/i';
        if (preg_match($deceasedRegex, (string) $name)) {
            return false;
        }
        if ($status && preg_match($deceasedRegex, (string) $status)) {
            return false;
        }
        return true;
    }
}
