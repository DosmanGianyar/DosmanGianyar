<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExtracurricularMember;
use App\Models\SchoolClass;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class GuruHomeroomExtracurricularController extends Controller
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
                    'total_students'         => 0,
                    'students_with_extra'    => 0,
                    'students_without_extra' => 0,
                ],
                'students'          => [],
                'pdf_url'           => null,
            ]);
        }

        $payload = $this->buildClassExtracurricularData($class);

        $availableClasses = $isStaffAll
            ? SchoolClass::orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()
            : [['id' => $class->id, 'name' => $class->name]];

        $pdfUrl = URL::temporarySignedRoute(
            'api.guru.homeroom-extracurriculars.pdf',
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

        $payload = $this->buildClassExtracurricularData($class);

        $pdf = Pdf::loadView('exports.homeroom-extracurriculars-pdf', [
            'schoolClass' => $class,
            'teacher'     => $teacher,
            'summary'     => $payload['summary'],
            'students'    => $payload['students'],
            'printedAt'   => now()->isoFormat('D MMMM Y'),
        ])->setPaper('a4', 'portrait');

        $safeName = preg_replace('/[^A-Za-z0-9_-]/', '_', $class->name);
        return $pdf->stream("Ekstrakurikuler_Kelas_{$safeName}.pdf");
    }

    /**
     * @return array{summary: array<string, int>, students: array<int, array<string, mixed>>}
     */
    private function buildClassExtracurricularData(SchoolClass $class): array
    {
        $students = User::where('role', 'siswa')
            ->where('class_id', $class->id)
            ->orderBy('name')
            ->get(['id', 'name', 'nis']);

        $studentIds = $students->pluck('id')->all();

        $membersByUser = [];
        if (! empty($studentIds)) {
            $members = ExtracurricularMember::query()
                ->with('extracurricular:id,name,is_active')
                ->whereIn('user_id', $studentIds)
                ->whereIn('status', ['active', 'pending_join'])
                ->get();

            foreach ($members as $m) {
                if (! $m->extracurricular) {
                    continue;
                }
                $uid = (int) $m->user_id;
                $eid = (int) $m->extracurricular_id;
                $name = trim((string) $m->extracurricular->name);
                $lower = strtolower($name);
                $isOrg = in_array($lower, ['osis', 'mpk'], true);

                $membersByUser[$uid][$eid] = [
                    'id'           => $eid,
                    'name'         => $name,
                    'role'         => (string) ($m->role ?: 'member'),
                    'position'     => (string) ($m->position ?? ''),
                    'status'       => (string) $m->status,
                    'status_label' => $m->status === 'pending_join' ? 'Menunggu Persetujuan' : 'Aktif',
                    'is_org'       => $isOrg,
                ];
            }

            // Gabungkan jika ada data lama pada pivot extracurricular_students
            try {
                $pivotRows = DB::table('extracurricular_students')
                    ->join('extracurriculars', 'extracurriculars.id', '=', 'extracurricular_students.extracurricular_id')
                    ->whereIn('extracurricular_students.user_id', $studentIds)
                    ->select('extracurricular_students.user_id', 'extracurriculars.id', 'extracurriculars.name')
                    ->get();

                foreach ($pivotRows as $row) {
                    $uid = (int) $row->user_id;
                    $eid = (int) $row->id;
                    if (! isset($membersByUser[$uid][$eid])) {
                        $name = trim((string) $row->name);
                        $membersByUser[$uid][$eid] = [
                            'id'           => $eid,
                            'name'         => $name,
                            'role'         => 'member',
                            'position'     => '',
                            'status'       => 'active',
                            'status_label' => 'Aktif',
                            'is_org'       => in_array(strtolower($name), ['osis', 'mpk'], true),
                        ];
                    }
                }
            } catch (\Throwable $e) {
                // Abaikan jika tabel pivot tidak ada
            }
        }

        $withExtra = 0;
        $withoutExtra = 0;
        $formatted = [];

        foreach ($students as $s) {
            $extras = array_values($membersByUser[(int) $s->id] ?? []);
            usort($extras, static fn ($a, $b) => strcmp($a['name'], $b['name']));

            if (count($extras) > 0) {
                $withExtra++;
            } else {
                $withoutExtra++;
            }

            $formatted[] = [
                'id'               => (int) $s->id,
                'name'             => (string) $s->name,
                'nis'              => (string) ($s->nis ?? '—'),
                'extracurriculars' => $extras,
                'total_extras'     => count($extras),
            ];
        }

        return [
            'summary' => [
                'total_students'         => count($formatted),
                'students_with_extra'    => $withExtra,
                'students_without_extra' => $withoutExtra,
            ],
            'students' => $formatted,
        ];
    }
}
