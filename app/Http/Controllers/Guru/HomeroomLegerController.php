<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\HomeroomLeger;
use App\Models\SchoolClass;
use App\Services\LegerRankingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class HomeroomLegerController extends Controller
{
    public function index(Request $request): View
    {
        $teacher = Auth::user();
        $homeroomClasses = SchoolClass::where('homeroom_teacher_id', $teacher->id)
            ->orderBy('name')
            ->get();
        $homeroomClassIds = $homeroomClasses->pluck('id')->all();

        $latestSemesterId = HomeroomLeger::where('source_type', 'erapor')
            ->whereNotNull('semester_id')
            ->max('semester_id');

        $legers = HomeroomLeger::with(['schoolClass.homeroomTeacher', 'teacher'])
            ->where(function ($q) use ($teacher, $homeroomClassIds, $latestSemesterId): void {
                $q->where('teacher_id', $teacher->id);
                if (! empty($homeroomClassIds) && $latestSemesterId) {
                    $q->orWhere(function ($sub) use ($homeroomClassIds, $latestSemesterId): void {
                        $sub->where('source_type', 'erapor')
                            ->where('semester_id', $latestSemesterId)
                            ->whereIn('school_class_id', $homeroomClassIds);
                    });
                }
            })
            ->orderByDesc('semester_id')
            ->orderByDesc('created_at')
            ->get();

        $selectedId = $request->integer('leger_id');
        $activeLeger = $selectedId
            ? $legers->firstWhere('id', $selectedId)
            : $legers->first();

        return view('guru.homeroom-leger.index', compact(
            'teacher',
            'homeroomClasses',
            'legers',
            'activeLeger'
        ));
    }

    public function upload(Request $request, LegerRankingService $service): RedirectResponse
    {
        $request->validate([
            'leger_file'      => 'required|file|mimes:xlsx,xls|max:10240',
            'school_class_id' => 'nullable|integer|exists:school_classes,id',
        ], [
            'leger_file.required' => 'Pilih file Excel leger (.xlsx / .xls) dari e-Rapor terlebih dahulu.',
            'leger_file.mimes'    => 'Format file harus Excel (.xlsx atau .xls).',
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
            return back()->withErrors(['leger_file' => $e->getMessage()]);
        }

        // Cocokkan kelas dari Excel jika belum dipilih manual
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

        return redirect()
            ->route('guru.homeroom-leger.index', ['leger_id' => $leger->id])
            ->with('success', "Leger kelas {$leger->class_name} berhasil diolah ({$leger->total_students} siswa dirangking otomatis).");
    }

    public function exportPdf(Request $request, HomeroomLeger $leger)
    {
        $user = Auth::user();
        $isOwner = $user && (int) $leger->teacher_id === (int) $user->id;
        $isHomeroomOfClass = $user && $leger->school_class_id && SchoolClass::where('id', $leger->school_class_id)
            ->where('homeroom_teacher_id', $user->id)
            ->exists();

        if ($user && ! $isOwner && ! $isHomeroomOfClass && $user->role !== 'admin') {
            abort(403, 'Anda tidak berhak mengunduh laporan leger ini.');
        }

        return $this->renderPdfResponse(
            $leger,
            $this->resolveRankMode($request),
            $this->resolvePrintDate($request)
        );
    }

    public function exportPdfSigned(Request $request, HomeroomLeger $leger)
    {
        return $this->renderPdfResponse(
            $leger,
            $this->resolveRankMode($request),
            $this->resolvePrintDate($request)
        );
    }

    public function destroy(HomeroomLeger $leger): RedirectResponse
    {
        $user = Auth::user();
        if (($leger->source_type === 'erapor' && $user->role !== 'admin') || ((int) $leger->teacher_id !== (int) $user->id && $user->role !== 'admin')) {
            abort(403);
        }

        $leger->delete();

        return redirect()
            ->route('guru.homeroom-leger.index')
            ->with('success', 'Data leger berhasil dihapus.');
    }

    private function resolveRankMode(Request $request): string
    {
        $mode = (string) $request->query('rank_mode', 'all');
        return in_array($mode, ['all', 'top3_label', 'top3_only'], true) ? $mode : 'all';
    }

    private function resolvePrintDate(Request $request): Carbon
    {
        $raw = trim((string) $request->query('print_date', ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
            try {
                return Carbon::createFromFormat('!Y-m-d', $raw);
            } catch (\Throwable $e) {
                // fallback ke tanggal sekarang
            }
        }

        return now();
    }

    private function renderPdfResponse(HomeroomLeger $leger, string $rankMode = 'all', ?Carbon $printDate = null)
    {
        $leger->loadMissing(['teacher', 'schoolClass.homeroomTeacher']);
        $teacher = ($leger->teacher && $leger->teacher->role === 'guru')
            ? $leger->teacher
            : ($leger->schoolClass?->homeroomTeacher ?? $leger->teacher);
        $rankings = is_array($leger->rankings_json) ? $leger->rankings_json : [];

        $pdf = Pdf::loadView('exports.homeroom-leger-ranking-pdf', [
            'leger'     => $leger,
            'teacher'   => $teacher,
            'rankings'  => $rankings,
            'rankMode'  => $rankMode,
            'printDate' => $printDate ?? now(),
        ])->setPaper('a4', 'portrait');

        $safeClass = preg_replace('/[^A-Za-z0-9_-]+/', '-', $leger->class_name ?: 'kelas');
        $filename = "Ranking-Leger-{$safeClass}-{$leger->id}.pdf";

        return $pdf->stream($filename);
    }
}
