<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SchoolClassExportController extends Controller
{
    public function pdf(Request $request): Response
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        $rawGrade = trim((string) $request->query('grade', ''));
        $grade = in_array($rawGrade, ['10', '11', '12'], true) ? $rawGrade : '';

        $query = SchoolClass::query()
            ->with('homeroomTeacher')
            ->withCount([
                'students',
                'students as male_count' => fn ($q) => $q->where('gender', 'L'),
                'students as female_count' => fn ($q) => $q->where('gender', 'P'),
            ]);

        if ($grade !== '') {
            $query->where('grade', $grade);
        }

        $classes = $query
            ->orderByRaw('CAST(grade AS UNSIGNED) ASC')
            ->orderBy('name')
            ->get();

        $totalClasses  = $classes->count();
        $totalStudents = (int) $classes->sum('students_count');
        $totalMale     = (int) $classes->sum('male_count');
        $totalFemale   = (int) $classes->sum('female_count');

        $gradeSummary = $classes
            ->groupBy('grade')
            ->map(fn ($group) => [
                'classes'  => $group->count(),
                'male'     => (int) $group->sum('male_count'),
                'female'   => (int) $group->sum('female_count'),
                'students' => (int) $group->sum('students_count'),
            ]);

        $pdf = Pdf::loadView('exports.school-classes-pdf', [
            'classes'       => $classes,
            'grade'         => $grade,
            'totalClasses'  => $totalClasses,
            'totalStudents' => $totalStudents,
            'totalMale'     => $totalMale,
            'totalFemale'   => $totalFemale,
            'gradeSummary'  => $gradeSummary,
        ])->setPaper('a4', 'portrait');

        $filename = 'data-kelas-sman1-gianyar'
            . ($grade !== '' ? '-tingkat-' . $grade : '')
            . '-' . now()->format('Ymd')
            . '.pdf';

        return $pdf->stream($filename);
    }
}
