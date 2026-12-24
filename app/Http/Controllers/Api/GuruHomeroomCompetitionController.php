<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\StudentAchievement;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GuruHomeroomCompetitionController extends Controller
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
                    'total_students'     => 0,
                    'achieved_count'     => 0,
                    'not_achieved_count' => 0,
                    'percentage'         => 0,
                ],
                'students'          => [],
            ]);
        }

        $students = User::whereIn('role', ['siswa', 'pengelola'])
            ->where('class_id', $class->id)
            ->orderBy('name')
            ->get(['id', 'name', 'nisn', 'phone', 'parent_phone']);

        $studentIds = $students->pluck('id')->all();
        $achievementsByStudent = StudentAchievement::whereIn('student_id', $studentIds)
            ->where('status', '!=', 'rejected')
            ->orderByDesc('achievement_date')
            ->get(['id', 'student_id', 'title', 'report_type', 'level', 'rank', 'status', 'certificate_pending', 'student_phone'])
            ->groupBy('student_id');

        $rows = [];
        $achievedCount = 0;

        foreach ($students as $s) {
            $list = $achievementsByStudent->get($s->id, collect());
            $total = $list->count();
            $juara = $list->filter(fn ($a) => ! $a->isParticipation())->count();
            $part = $list->filter(fn ($a) => $a->isParticipation())->count();
            $hasAchieved = $total > 0;
            if ($hasAchieved) {
                $achievedCount += 1;
            }
            $latestPhone = $list->pluck('student_phone')->filter()->first() ?: $s->phone ?: $s->parent_phone;

            $rows[] = [
                'id'                 => $s->id,
                'name'               => $s->name,
                'nisn'               => $s->nisn,
                'phone'              => $latestPhone,
                'achieved'           => $hasAchieved,
                'total_competitions' => $total,
                'juara_count'        => $juara,
                'partisipasi_count'  => $part,
                'items'              => $list->take(3)->map(fn ($a) => [
                    'title'               => $a->title,
                    'report_type'         => $a->report_type ?: 'juara',
                    'rank'                => $a->rank,
                    'level'               => $a->level,
                    'status'              => $a->status,
                    'certificate_pending' => (bool) $a->certificate_pending,
                ])->values(),
            ];
        }

        $totalStudents = count($rows);
        $notAchievedCount = max(0, $totalStudents - $achievedCount);
        $pct = $totalStudents > 0 ? round(($achievedCount / $totalStudents) * 100, 1) : 0;

        $availableClasses = $isStaffAll
            ? SchoolClass::orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()
            : [['id' => $class->id, 'name' => $class->name]];

        return response()->json([
            'has_class'         => true,
            'class'             => [
                'id'   => $class->id,
                'name' => $class->name,
            ],
            'homeroom_teacher'  => $class->homeroomTeacher?->name ?? $user->name,
            'available_classes' => $availableClasses,
            'summary'           => [
                'total_students'     => $totalStudents,
                'achieved_count'     => $achievedCount,
                'not_achieved_count' => $notAchievedCount,
                'percentage'         => $pct,
            ],
            'students'          => $rows,
        ]);
    }
}
