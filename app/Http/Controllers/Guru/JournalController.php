<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\TeacherJournal;
use App\Models\TeacherJournalAbsence;
use App\Models\TujuanPembelajaran;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

use App\Models\Schedule;
use App\Models\SessionAttendance;
use App\Models\TeacherAttendance;

class JournalController extends Controller
{
    public function index(Request $request): View
    {
        $teacher = Auth::user();
        $month   = $request->integer('month', now()->month);
        $year    = $request->integer('year', now()->year);
        $classId = $request->input('class_id');

        $query = TeacherJournal::where('teacher_id', $teacher->id)
            ->with([
                'teacher:id,name',
                'schoolClass:id,name',
                'schoolClass.students:id,class_id',
                'subject:id,name',
                'tp:id,code,description',
                'absences.student:id,name,nis'
            ])
            ->whereMonth('date', $month)
            ->whereYear('date', $year)
            ->orderByDesc('date')
            ->orderByDesc('period');

        if ($classId) {
            $query->where('class_id', $classId);
        }

        $journals = $query->get();
        $classes  = $this->classesForTeacher($teacher, $classId ? [$classId] : []);
        $total    = $journals->count();

        return view('guru.journal.index', compact('journals', 'classes', 'month', 'year', 'classId', 'total'));
    }

    public function create(Request $request): View
    {
        $teacher      = Auth::user();
        $preClassId   = $request->input('class_id');
        $preSubjectId = $request->input('subject_id');
        $prePeriod    = $request->input('period');
        $oldClassId   = $request->hasSession() ? old('class_id') : null;

        $classes  = $this->classesForTeacher($teacher, array_filter([$preClassId, $oldClassId]));
        $subjects = Subject::orderBy('name')->get();

        $dayOfWeek = now()->dayOfWeek; // 0=Sun, 1=Mon...6=Sat
        $scheduleDay = ($dayOfWeek >= 1 && $dayOfWeek <= 6) ? $dayOfWeek : null;

        $todaySchedules = [];
        if ($scheduleDay) {
            $schedules = Schedule::where('teacher_id', $teacher->id)
                ->where('day', $scheduleDay)
                ->orderBy('period')
                ->get();

            foreach ($schedules as $sch) {
                $todaySchedules[$sch->class_id] = [
                    'period'     => $sch->period,
                    'subject_id' => $sch->subject_id,
                ];
            }
        }

        $mySubjectIds = $teacher->subjects()->pluck('subjects.id')->toArray();

        $tps = TujuanPembelajaran::where(function ($q) use ($teacher, $mySubjectIds) {
                $q->where('teacher_id', $teacher->id);
                if (count($mySubjectIds)) {
                    $q->orWhereIn('subject_id', $mySubjectIds);
                }
            })
            ->where('is_active', true)
            ->with('subject:id,name')
            ->orderBy('subject_id')
            ->orderByDesc('id')
            ->get();

        return view('guru.journal.create', compact('classes', 'subjects', 'tps', 'todaySchedules', 'preClassId', 'preSubjectId', 'prePeriod'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'class_id'                     => 'required|exists:classes,id',
            'subject_id'                   => 'nullable|exists:subjects,id',
            'date'                         => 'required|date',
            'period'                       => 'nullable|integer|min:1|max:12',
            'period_end'                   => 'nullable|integer|min:1|max:12|gte:period',
            'tp_id'                        => 'nullable|exists:tujuan_pembelajaran,id',
            'material'                     => 'required|string|max:1000',
            'activity'                     => 'required|string|max:1000',
            'notes'                        => 'nullable|string|max:500',
            'absent_students'              => 'nullable|array',
            'absent_students.*.student_id' => 'required|exists:users,id',
            'absent_students.*.status'     => 'required|string|in:tidak_hadir,izin,sakit,dispensasi,alpa',
            'photos'                       => 'nullable|array|max:' . TeacherJournal::MAX_PHOTOS,
            'photos.*'                     => 'image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $teacher = Auth::user();

        $storedPhotos = [];
        if ($request->hasFile('photos')) {
            foreach (array_slice($request->file('photos'), 0, TeacherJournal::MAX_PHOTOS) as $file) {
                if ($file && $file->isValid()) {
                    $storedPhotos[] = $file->store('journal-photos/' . now()->format('Y/m'), 'public');
                }
            }
        }

        $lo = null;
        if ($request->filled('tp_id')) {
            $mySubjectIds = $teacher->subjects()->pluck('subjects.id')->toArray();
            $tp = TujuanPembelajaran::where(function ($q) use ($teacher, $mySubjectIds) {
                    $q->where('teacher_id', $teacher->id);
                    if (count($mySubjectIds)) {
                        $q->orWhereIn('subject_id', $mySubjectIds);
                    }
                })
                ->find($request->tp_id);
            if ($tp) {
                $lo = ($tp->code ? "[{$tp->code}] " : '') . $tp->description;
            }
        }

        DB::beginTransaction();
        try {
            $journal = TeacherJournal::create([
                'teacher_id'          => $teacher->id,
                'class_id'            => $request->class_id,
                'subject_id'          => $request->subject_id ?: null,
                'tp_id'               => $request->tp_id ?: null,
                'date'                => $request->date,
                'period'              => $request->period ?: null,
                'period_end'          => $request->period_end ?: null,
                'learning_objectives' => $lo,
                'material'            => $request->material,
                'activity'            => $request->activity,
                'notes'               => $request->notes ?: null,
                'photos'              => ! empty($storedPhotos) ? $storedPhotos : null,
            ]);

            foreach ($request->input('absent_students', []) as $abs) {
                if (!empty($abs['student_id']) && !empty($abs['status'])) {
                    $status = in_array($abs['status'], ['alpa', 'tidak_hadir']) ? 'tidak_hadir' : $abs['status'];
                    TeacherJournalAbsence::create([
                        'journal_id' => $journal->id,
                        'student_id' => $abs['student_id'],
                        'status'     => $status,
                    ]);
                }
            }

            $this->syncSessionAttendance($journal, $request->input('absent_students', []));

            DB::commit();
            return redirect()->route('guru.journal.index')
                ->with('success', 'Jurnal mengajar berhasil disimpan.');
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal menyimpan: ' . $e->getMessage())->withInput();
        }
    }

    public function edit(TeacherJournal $journal): View
    {
        abort_unless($journal->teacher_id === Auth::id(), 403, 'Akses ditolak.');

        $teacher    = Auth::user();
        $oldClassId = request()->hasSession() ? old('class_id') : null;
        $classes    = $this->classesForTeacher($teacher, array_filter([$journal->class_id, $oldClassId]));
        $subjects   = Subject::orderBy('name')->get();

        $mySubjectIds = $teacher->subjects()->pluck('subjects.id')->toArray();

        $tps = TujuanPembelajaran::where(function ($q) use ($teacher, $mySubjectIds) {
                $q->where('teacher_id', $teacher->id);
                if (count($mySubjectIds)) {
                    $q->orWhereIn('subject_id', $mySubjectIds);
                }
            })
            ->where('is_active', true)
            ->with('subject:id,name')
            ->orderBy('subject_id')
            ->orderByDesc('id')
            ->get();

        $journal->load(['absences.student:id,name,nis']);

        $students = User::where('role', 'siswa')
            ->where('class_id', $journal->class_id)
            ->orderBy('name')
            ->get(['id', 'name', 'nis']);

        $existingAbsences = $journal->absences->keyBy('student_id');

        return view('guru.journal.edit', compact('journal', 'classes', 'subjects', 'tps', 'students', 'existingAbsences'));
    }

    public function update(Request $request, TeacherJournal $journal): RedirectResponse
    {
        abort_unless($journal->teacher_id === Auth::id(), 403, 'Akses ditolak.');

        $request->validate([
            'class_id'                     => 'required|exists:classes,id',
            'subject_id'                   => 'nullable|exists:subjects,id',
            'date'                         => 'required|date',
            'period'                       => 'nullable|integer|min:1|max:12',
            'period_end'                   => 'nullable|integer|min:1|max:12|gte:period',
            'tp_id'                        => 'nullable|exists:tujuan_pembelajaran,id',
            'material'                     => 'required|string|max:1000',
            'activity'                     => 'required|string|max:1000',
            'notes'                        => 'nullable|string|max:500',
            'absent_students'              => 'nullable|array',
            'absent_students.*.student_id' => 'required|exists:users,id',
            'absent_students.*.status'     => 'required|string|in:tidak_hadir,izin,sakit,dispensasi,alpa',
            'remove_photos'                => 'nullable|array',
            'remove_photos.*'              => 'string',
            'photos'                       => 'nullable|array|max:' . TeacherJournal::MAX_PHOTOS,
            'photos.*'                     => 'image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $teacher = Auth::user();

        $lo = null;
        if ($request->filled('tp_id')) {
            $mySubjectIds = $teacher->subjects()->pluck('subjects.id')->toArray();
            $tp = TujuanPembelajaran::where(function ($q) use ($teacher, $mySubjectIds) {
                    $q->where('teacher_id', $teacher->id);
                    if (count($mySubjectIds)) {
                        $q->orWhereIn('subject_id', $mySubjectIds);
                    }
                })
                ->find($request->tp_id);
            if ($tp) {
                $lo = ($tp->code ? "[{$tp->code}] " : '') . $tp->description;
            }
        }

        DB::beginTransaction();
        try {
            $currentPhotos = $journal->photoPaths();
            $toRemove = array_map('strval', (array) $request->input('remove_photos', []));
            if (! empty($toRemove)) {
                $kept = [];
                foreach ($currentPhotos as $p) {
                    if (in_array($p, $toRemove, true)) {
                        if (! str_starts_with($p, 'http')) {
                            Storage::disk('public')->delete($p);
                        }
                    } else {
                        $kept[] = $p;
                    }
                }
                $currentPhotos = $kept;
            }

            if ($request->hasFile('photos')) {
                $remainingSlots = max(0, TeacherJournal::MAX_PHOTOS - count($currentPhotos));
                foreach (array_slice($request->file('photos'), 0, $remainingSlots) as $file) {
                    if ($file && $file->isValid()) {
                        $currentPhotos[] = $file->store('journal-photos/' . now()->format('Y/m'), 'public');
                    }
                }
            }

            $journal->update([
                'class_id'            => $request->class_id,
                'subject_id'          => $request->subject_id ?: null,
                'tp_id'               => $request->tp_id ?: null,
                'date'                => $request->date,
                'period'              => $request->period ?: null,
                'period_end'          => $request->period_end ?: null,
                'learning_objectives' => $lo,
                'material'            => $request->material,
                'activity'            => $request->activity,
                'notes'               => $request->notes ?: null,
                'photos'              => ! empty($currentPhotos) ? array_values($currentPhotos) : null,
            ]);

            $journal->absences()->delete();

            foreach ($request->input('absent_students', []) as $abs) {
                if (!empty($abs['student_id']) && !empty($abs['status'])) {
                    $status = in_array($abs['status'], ['alpa', 'tidak_hadir']) ? 'tidak_hadir' : $abs['status'];
                    TeacherJournalAbsence::create([
                        'journal_id' => $journal->id,
                        'student_id' => $abs['student_id'],
                        'status'     => $status,
                    ]);
                }
            }

            $this->syncSessionAttendance($journal, $request->input('absent_students', []));

            DB::commit();
            return redirect()->route('guru.journal.index')
                ->with('success', 'Jurnal mengajar berhasil diperbarui.');
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal memperbarui jurnal: ' . $e->getMessage())->withInput();
        }
    }

    public function print(Request $request): View
    {
        $teacher = $request->filled('teacher_id')
            ? (User::where('role', 'guru')->find($request->input('teacher_id')) ?: Auth::user())
            : Auth::user();

        $startDate = $request->input('start_date');
        $endDate   = $request->input('end_date');
        $month     = $request->filled('month') ? (int) $request->input('month') : null;
        $year      = $request->filled('year') ? (int) $request->input('year') : null;
        $classId   = $request->input('class_id');

        $query = TeacherJournal::where('teacher_id', $teacher->id)
            ->with(['schoolClass:id,name', 'subject:id,name', 'tp:id,code,description', 'absences.student:id,name,nis'])
            ->orderBy('date')
            ->orderBy('period');

        if ($startDate && $endDate) {
            $query->whereBetween('date', [$startDate, $endDate]);
            $sDate = \Illuminate\Support\Carbon::parse($startDate);
            $eDate = \Illuminate\Support\Carbon::parse($endDate);
            $periodLabel = $sDate->isoFormat('D MMMM Y') . ' s/d ' . $eDate->isoFormat('D MMMM Y');
        } elseif ($month && $year) {
            $firstDay = \Illuminate\Support\Carbon::create($year, $month, 1)->startOfDay();
            $lastDay  = $firstDay->copy()->endOfMonth()->endOfDay();
            $query->whereBetween('date', [$firstDay->toDateString(), $lastDay->toDateString()]);
            $periodLabel = 'Bulan ' . $firstDay->isoFormat('MMMM Y');
        } elseif ($month) {
            $y = now()->year;
            $firstDay = \Illuminate\Support\Carbon::create($y, $month, 1)->startOfDay();
            $lastDay  = $firstDay->copy()->endOfMonth()->endOfDay();
            $query->whereBetween('date', [$firstDay->toDateString(), $lastDay->toDateString()]);
            $periodLabel = 'Bulan ' . $firstDay->isoFormat('MMMM Y');
        } elseif ($year) {
            $query->whereYear('date', $year);
            $periodLabel = 'Tahun ' . $year;
        } else {
            $m = now()->month;
            $y = now()->year;
            $firstDay = \Illuminate\Support\Carbon::create($y, $m, 1)->startOfDay();
            $lastDay  = $firstDay->copy()->endOfMonth()->endOfDay();
            $query->whereBetween('date', [$firstDay->toDateString(), $lastDay->toDateString()]);
            $month = $m;
            $year  = $y;
            $periodLabel = 'Bulan ' . $firstDay->isoFormat('MMMM Y');
        }

        if ($classId) {
            $query->where('class_id', $classId);
        }

        $journals      = $query->get();
        $classes       = $this->classesForTeacher($teacher, $classId ? [$classId] : []);
        $teachers      = User::where('role', 'guru')->orderBy('name')->get(['id', 'name']);
        $className     = $classId ? SchoolClass::find($classId)?->name : null;
        $includePhotos = $request->boolean('include_photos', false);

        return view('guru.journal.print', compact(
            'teacher', 'journals', 'classes', 'teachers', 'classId', 'className',
            'periodLabel', 'startDate', 'endDate', 'month', 'year', 'includePhotos'
        ));
    }

    public function printWeekly(Request $request): View
    {
        $teacher = $request->filled('teacher_id')
            ? (User::where('role', 'guru')->find($request->input('teacher_id')) ?: Auth::user())
            : Auth::user();
        $classId  = $request->input('class_id');
        $weekDate = $request->input('week_date', now()->toDateString());

        $carbonDate  = \Illuminate\Support\Carbon::parse($weekDate);
        $startOfWeek = $carbonDate->copy()->startOfWeek(\Illuminate\Support\Carbon::MONDAY);
        $endOfWeek   = $carbonDate->copy()->startOfWeek(\Illuminate\Support\Carbon::MONDAY)->addDays(5); // Senin - Sabtu

        $query = TeacherJournal::where('teacher_id', $teacher->id)
            ->with(['schoolClass:id,name', 'subject:id,name', 'tp:id,code,description', 'absences.student:id,name,nis'])
            ->whereBetween('date', [$startOfWeek->toDateString(), $endOfWeek->toDateString()])
            ->orderBy('date')
            ->orderBy('period');

        if ($classId) {
            $query->where('class_id', $classId);
        }

        $journals      = $query->get();
        $classes       = $this->classesForTeacher($teacher, $classId ? [$classId] : []);
        $teachers      = User::where('role', 'guru')->orderBy('name')->get(['id', 'name']);
        $className     = $classId ? SchoolClass::find($classId)?->name : null;
        $includePhotos = $request->boolean('include_photos', false);

        return view('guru.journal.print_weekly', compact(
            'teacher', 'journals', 'classes', 'teachers', 'classId', 'className',
            'startOfWeek', 'endOfWeek', 'weekDate', 'includePhotos'
        ));
    }

    public function printWeeklyAttendance(Request $request): View
    {
        $teacher = $request->filled('teacher_id')
            ? (User::where('role', 'guru')->find($request->input('teacher_id')) ?: Auth::user())
            : Auth::user();
        $classes = $this->classesForTeacher($teacher, $request->filled('class_id') ? [$request->input('class_id')] : []);
        $classId = $request->input('class_id') ?: ($classes->first()?->id);

        $month = (int) $request->input('month', now()->month);
        $year  = (int) $request->input('year', now()->year);

        if ($request->filled('week_date') && ! $request->filled('month')) {
            $parsedDate = \Illuminate\Support\Carbon::parse($request->input('week_date'));
            $month      = (int) $parsedDate->month;
            $year       = (int) $parsedDate->year;
        }

        $startOfMonth = \Illuminate\Support\Carbon::create($year, $month, 1)->startOfDay();
        $endOfMonth   = $startOfMonth->copy()->endOfMonth()->endOfDay();
        $totalDays    = (int) $endOfMonth->day;

        $selectedClass = $classId ? SchoolClass::find($classId) : null;
        $students      = $selectedClass
            ? User::where('role', 'siswa')->where('class_id', $selectedClass->id)->orderBy('name')->get(['id', 'name', 'nis'])
            : collect();

        // Ambil Hari Libur di bulan ini (termasuk libur rentang tanggal)
        $holidays = collect();
        $rawHolidays = \App\Models\Holiday::overlappingRange($startOfMonth, $endOfMonth)->get();
        foreach ($rawHolidays as $h) {
            $from = $h->date->gt($startOfMonth) ? $h->date->copy() : $startOfMonth->copy();
            $to   = $h->effectiveEndDate()->lt($endOfMonth) ? $h->effectiveEndDate()->copy() : $endOfMonth->copy();
            for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                $holidays->put($d->format('Y-m-d'), $h);
            }
        }

        // Ambil Jurnal Mengajar di bulan ini
        $journals = TeacherJournal::where('class_id', $classId)
            ->with(['absences'])
            ->whereBetween('date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
            ->get();

        // Ambil Absensi Gerbang Pagi di bulan ini
        $studentIds = $students->pluck('id')->toArray();
        $morningAttendances = \App\Models\Attendance::whereIn('user_id', $studentIds)
            ->whereBetween('date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
            ->get()
            ->groupBy(fn ($att) => $att->user_id . '_' . $att->date->format('Y-m-d'));

        $dayNamesMap = [
            1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu',
        ];

        $dayShortMap = [
            1 => 'Sn', 2 => 'Sl', 3 => 'Rb', 4 => 'Km', 5 => 'Jm', 6 => 'Sb', 7 => 'Mg',
        ];

        $days = [];
        $holidayNotes = [];

        for ($d = 1; $d <= $totalDays; $d++) {
            $dt      = \Illuminate\Support\Carbon::create($year, $month, $d);
            $dateStr = $dt->toDateString();
            $dayIso  = (int) $dt->dayOfWeekIso;

            $isSunday    = ($dayIso === 7);
            $holiday     = $holidays->get($dateStr);
            $isHoliday   = $isSunday || ($holiday !== null && $holiday->type === 'libur');
            $holidayDesc = $holiday ? $holiday->description : ($isSunday ? 'Libur Minggu' : null);

            if ($holidayDesc && ! $isSunday) {
                $holidayNotes[$d] = "$d " . $dt->isoFormat('MMMM') . ": $holidayDesc";
            }

            $days[] = [
                'day_num'      => $d,
                'date_str'     => $dateStr,
                'day_name'     => $dayNamesMap[$dayIso] ?? '—',
                'day_short'    => $dayShortMap[$dayIso] ?? '—',
                'is_sunday'    => $isSunday,
                'is_holiday'   => $isHoliday,
                'holiday_desc' => $holidayDesc,
            ];
        }

        // Matriks Absensi Siswa Bulanan (Tgl 1 - Tgl Terakhir)
        $attendanceMatrix = $students->map(function ($s) use ($days, $journals, $morningAttendances) {
            $row = [
                'student' => $s,
                'days'    => [],
                'sakit'   => 0,
                'izin'    => 0,
                'alpa'    => 0,
                'dispen'  => 0,
                'hadir'   => 0,
                'libur'   => 0,
            ];

            foreach ($days as $day) {
                $dateStr   = $day['date_str'];
                $isHoliday = $day['is_holiday'];

                if ($isHoliday) {
                    $st = 'L'; // Libur
                } elseif ($dateStr > now()->toDateString()) {
                    $st = '—';
                } else {
                    $absRecord = null;
                    $matchingJournals = $journals->filter(function ($j) use ($dateStr) {
                        if (! $j->date) return false;
                        $d = ($j->date instanceof \Carbon\Carbon || $j->date instanceof \Illuminate\Support\Carbon)
                            ? $j->date->format('Y-m-d')
                            : (string) $j->date;
                        return $d === $dateStr;
                    });

                    foreach ($matchingJournals as $j) {
                        $found = $j->absences->firstWhere('student_id', $s->id);
                        if ($found) {
                            $absRecord = $found;
                            break;
                        }
                    }

                    if ($absRecord) {
                        $st = match ($absRecord->status) {
                            'sakit'                                   => 'S',
                            'izin'                                    => 'I',
                            'dispensasi'                              => 'D',
                            'alpa', 'tidak_hadir', 'tanpa_keterangan' => 'A',
                            default                                   => 'H',
                        };
                    } else {
                        $key = $s->id . '_' . $dateStr;
                        $mAttList = $morningAttendances->get($key);
                        $mAtt = $mAttList ? $mAttList->first() : null;
                        if ($mAtt) {
                            $st = match ($mAtt->status) {
                                'sakit'                                   => 'S',
                                'izin'                                    => 'I',
                                'dispensasi'                              => 'D',
                                'alpa', 'tanpa_keterangan', 'tidak_hadir' => 'A',
                                default                                   => 'H',
                            };
                        } else {
                            $st = 'A'; // Tanggal lewat tanpa scan -> Alpa
                        }
                    }
                }

                match ($st) {
                    'S' => $row['sakit']++,
                    'I' => $row['izin']++,
                    'A' => $row['alpa']++,
                    'D' => $row['dispen']++,
                    'H' => $row['hadir']++,
                    'L' => $row['libur']++,
                    default => null,
                };

                $row['days'][$dateStr] = $st;
            }

            return $row;
        });

        return view('guru.journal.print_weekly_attendance', compact(
            'teacher', 'selectedClass', 'students', 'days', 'attendanceMatrix',
            'month', 'year', 'classId', 'classes', 'startOfMonth', 'endOfMonth',
            'holidayNotes'
        ));
    }

    public function destroy(TeacherJournal $journal): RedirectResponse
    {
        abort_unless($journal->teacher_id === Auth::id(), 403, 'Akses ditolak.');
        $journal->delete();
        return back()->with('success', 'Jurnal berhasil dihapus.');
    }

    public function studentsByClass(Request $request): JsonResponse
    {
        $classId = $request->input('class_id');
        $date    = $request->input('date', today()->toDateString());

        $students = User::where('role', 'siswa')
            ->where('class_id', $classId)
            ->orderBy('name')
            ->get(['id', 'name', 'nis']);

        $studentIds = $students->pluck('id')->toArray();
        $attendances = \App\Models\Attendance::whereIn('user_id', $studentIds)
            ->whereDate('date', $date)
            ->get()
            ->keyBy('user_id');

        $result = $students->map(function ($s) use ($attendances) {
            $att = $attendances->get($s->id);
            $morningStatus = $att?->status;
            $isViaLupaAbsen = (bool) ($att?->via_lupa_absen ?? false);

            if ($isViaLupaAbsen || $morningStatus === 'lupa_absen') {
                $effectiveMorningStatus = 'lupa_absen';
                $morningStatusLabel = 'Lupa Absen';
            } elseif ($morningStatus === 'terlambat') {
                $effectiveMorningStatus = 'terlambat';
                $morningStatusLabel = 'Terlambat';
            } elseif ($morningStatus === 'hadir') {
                $effectiveMorningStatus = 'hadir';
                $morningStatusLabel = 'Hadir';
            } elseif ($morningStatus === 'sakit') {
                $effectiveMorningStatus = 'sakit';
                $morningStatusLabel = 'Sakit';
            } elseif ($morningStatus === 'izin') {
                $effectiveMorningStatus = 'izin';
                $morningStatusLabel = 'Izin';
            } elseif ($morningStatus === 'dispensasi') {
                $effectiveMorningStatus = 'dispensasi';
                $morningStatusLabel = 'Dispensasi';
            } elseif ($morningStatus === 'alpa') {
                $effectiveMorningStatus = 'alpa';
                $morningStatusLabel = 'Alpa';
            } else {
                $effectiveMorningStatus = 'belum_absen';
                $morningStatusLabel = 'Belum Absen Pagi';
            }

            $suggestedStatus = match ($effectiveMorningStatus) {
                'sakit'               => 'sakit',
                'izin'                => 'izin',
                'dispensasi'          => 'dispensasi',
                'alpa', 'belum_absen' => 'alpa',
                default               => 'hadir',
            };

            return [
                'id'                   => $s->id,
                'name'                 => $s->name,
                'nis'                  => $s->nis,
                'morning_status'       => $effectiveMorningStatus,
                'morning_status_label' => $morningStatusLabel,
                'suggested_status'     => $suggestedStatus,
                'via_lupa_absen'       => $isViaLupaAbsen,
            ];
        });

        return response()->json($result);
    }

    private function syncSessionAttendance(TeacherJournal $journal, array $absentStudents): void
    {
        if (! $journal->period || ! $journal->class_id) {
            return;
        }

        $dateStr = $journal->date ? $journal->date->format('Y-m-d') : null;
        if (! $dateStr) {
            return;
        }

        $pStart = (int) $journal->period;
        $pEnd   = (int) ($journal->period_end ?: $pStart);

        $absMap = [];
        foreach ($absentStudents as $abs) {
            if (!empty($abs['student_id']) && !empty($abs['status'])) {
                $absMap[$abs['student_id']] = in_array($abs['status'], ['alpa', 'tidak_hadir']) ? 'tidak_hadir' : $abs['status'];
            }
        }

        $students = User::where('role', 'siswa')->where('class_id', $journal->class_id)->get(['id']);

        for ($p = $pStart; $p <= $pEnd; $p++) {
            $tAtt = TeacherAttendance::updateOrCreate(
                [
                    'teacher_id' => $journal->teacher_id,
                    'class_id'   => $journal->class_id,
                    'date'       => $dateStr,
                    'period'     => $p,
                ],
                [
                    'subject_id' => $journal->subject_id,
                    'status'     => 'hadir',
                    'note'       => $journal->notes,
                ]
            );

            foreach ($students as $st) {
                $stStatus = $absMap[$st->id] ?? 'hadir';
                SessionAttendance::updateOrCreate(
                    [
                        'student_id' => $st->id,
                        'date'       => $dateStr,
                        'period'     => $p,
                    ],
                    [
                        'teacher_attendance_id' => $tAtt->id,
                        'class_id'              => $journal->class_id,
                        'subject_id'            => $journal->subject_id,
                        'status'                => $stStatus,
                    ]
                );
            }
        }
    }

    private function classesForTeacher(User $teacher, array $extraClassIds = []): \Illuminate\Database\Eloquent\Collection
    {
        $scheduledClassIds = Schedule::where('teacher_id', $teacher->id)
            ->whereNotNull('class_id')
            ->distinct()
            ->pluck('class_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($scheduledClassIds)) {
            return SchoolClass::orderBy('name')->get();
        }

        $extraIds   = array_values(array_filter(array_map('intval', $extraClassIds)));
        $allowedIds = array_values(array_unique(array_merge($scheduledClassIds, $extraIds)));

        return SchoolClass::whereIn('id', $allowedIds)
            ->orderBy('name')
            ->get();
    }
}
