<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HomeroomLeger;
use App\Models\SchoolClass;
use App\Services\LegerRankingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;

class GuruLegerApiController extends Controller
{
    // GET /api/v1/guru/leger
    public function index(): JsonResponse
    {
        $teacher = Auth::user();
        $classes = SchoolClass::where('homeroom_teacher_id', $teacher->id)
            ->orderBy('name')
            ->get(['id', 'name']);

        $legers = HomeroomLeger::where('teacher_id', $teacher->id)
            ->orderByDesc('created_at')
            ->limit(25)
            ->get()
            ->map(fn (HomeroomLeger $l) => $this->summaryResource($l));

        return response()->json([
            'homeroom_classes' => $classes,
            'web_upload_url'   => url('/guru/laporan-wali-kelas'),
            'legers'           => $legers,
        ]);
    }

    // GET /api/v1/guru/leger/{leger}
    public function show(HomeroomLeger $leger): JsonResponse
    {
        $teacher = Auth::user();
        if ((int) $leger->teacher_id !== (int) $teacher->id && $teacher->role !== 'admin') {
            return response()->json(['message' => 'Tidak diizinkan.'], 403);
        }

        return response()->json([
            'leger'    => $this->summaryResource($leger),
            'subjects' => $leger->subjects_json ?? [],
            'rankings' => $leger->rankings_json ?? [],
            'pdf_url'  => URL::temporarySignedRoute(
                'homeroom.leger.pdf.signed',
                now()->addMinutes(30),
                ['leger' => $leger->id],
                absolute: true
            ),
        ]);
    }

    // POST /api/v1/guru/leger/upload
    public function upload(Request $request, LegerRankingService $service): JsonResponse
    {
        $request->validate([
            'leger_file'      => 'required|file|mimes:xlsx,xls|max:10240',
            'school_class_id' => 'nullable|integer|exists:school_classes,id',
        ]);

        $teacher = Auth::user();
        $file = $request->file('leger_file');

        $selectedClass = $request->filled('school_class_id')
            ? SchoolClass::find($request->integer('school_class_id'))
            : SchoolClass::where('homeroom_teacher_id', $teacher->id)->first();

        try {
            $parsed = $service->parseAndRank(
                $file->getRealPath(),
                $selectedClass?->name
            );
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $matchedClassId = $selectedClass?->id;
        if (! $matchedClassId && ! empty($parsed['class_name'])) {
            $matchedClassId = SchoolClass::whereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim($parsed['class_name']))])
                ->value('id');
        }

        $leger = HomeroomLeger::create([
            'teacher_id'        => $teacher->id,
            'school_class_id'   => $matchedClassId,
            'class_name'        => $parsed['class_name'],
            'academic_year'     => $parsed['academic_year'],
            'semester'          => $parsed['semester'],
            'title'             => $parsed['title'],
            'source_filename'   => $file->getClientOriginalName(),
            'subjects_json'     => $parsed['subjects'],
            'rankings_json'     => $parsed['rankings'],
            'total_students'    => $parsed['total_students'],
            'tied_groups_count' => $parsed['tied_groups_count'],
        ]);

        return response()->json([
            'message'  => "Leger kelas {$leger->class_name} berhasil diolah ({$leger->total_students} siswa).",
            'leger'    => $this->summaryResource($leger),
            'subjects' => $leger->subjects_json ?? [],
            'rankings' => $leger->rankings_json ?? [],
            'pdf_url'  => URL::temporarySignedRoute(
                'homeroom.leger.pdf.signed',
                now()->addMinutes(30),
                ['leger' => $leger->id],
                absolute: true
            ),
        ], 201);
    }

    // DELETE /api/v1/guru/leger/{leger}
    public function destroy(HomeroomLeger $leger): JsonResponse
    {
        $teacher = Auth::user();
        if ((int) $leger->teacher_id !== (int) $teacher->id && $teacher->role !== 'admin') {
            return response()->json(['message' => 'Tidak diizinkan.'], 403);
        }

        $leger->delete();

        return response()->json(['message' => 'Data leger berhasil dihapus.']);
    }

    private function summaryResource(HomeroomLeger $l): array
    {
        $top3 = collect($l->rankings_json ?? [])->take(3)->map(fn ($r) => [
            'rank'        => $r['rank'] ?? 0,
            'name'        => $r['name'] ?? '',
            'total_score' => $r['total_score'] ?? 0,
            'average'     => $r['average'] ?? 0,
        ])->values()->all();

        return [
            'id'                => $l->id,
            'class_name'        => $l->class_name,
            'academic_year'     => $l->academic_year,
            'semester'          => $l->semester,
            'title'             => $l->title,
            'source_filename'   => $l->source_filename,
            'total_students'    => $l->total_students,
            'tied_groups_count' => $l->tied_groups_count,
            'top3'              => $top3,
            'created_at'        => $l->created_at?->format('d M Y H:i'),
        ];
    }
}
