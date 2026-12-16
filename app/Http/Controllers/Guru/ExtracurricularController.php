<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\Extracurricular;
use App\Models\ExtracurricularAttendance;
use App\Models\ExtracurricularMember;
use App\Models\ExtracurricularSession;
use App\Models\SchoolClass;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ExtracurricularController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $query = Extracurricular::active()
            ->with(['pembina:id,name', 'teachers:id,name'])
            ->withCount(['pendingMembers', 'sessions as journals_count']);

        if (! $this->isAdminRole($user)) {
            $query->where(function ($q) use ($user) {
                $q->where('pembina_id', $user->id)
                    ->orWhereHas('teachers', fn ($t) => $t->where('users.id', $user->id));
            });
        }

        $extras = $query->orderBy('name')->get();

        $lastDates = ExtracurricularSession::whereIn('extracurricular_id', $extras->pluck('id'))
            ->selectRaw('extracurricular_id, MAX(session_date) as last_date')
            ->groupBy('extracurricular_id')
            ->pluck('last_date', 'extracurricular_id');

        $items = $extras->map(function (Extracurricular $extra) use ($lastDates) {
            $lastDate = $lastDates[$extra->id] ?? null;
            return (object) [
                'extra'                 => $extra,
                'active_members_count'  => $this->collectActiveMembers($extra)->count(),
                'pending_members_count' => (int) ($extra->pending_members_count ?? 0),
                'journals_count'        => (int) ($extra->journals_count ?? 0),
                'last_session_date'     => $lastDate ? Carbon::parse($lastDate) : null,
            ];
        });

        return view('guru.extracurricular.index', [
            'items' => $items,
        ]);
    }

    public function show(Request $request, Extracurricular $extracurricular): View
    {
        /** @var User $user */
        $user = $request->user();
        $extracurricular->loadMissing(['teachers:id,name', 'pembina:id,name']);
        $this->authorizeExtra($user, $extracurricular);

        $tab = $request->query('tab') === 'members' ? 'members' : 'journals';

        $journalsQuery = ExtracurricularSession::where('extracurricular_id', $extracurricular->id)
            ->with(['creator:id,name', 'attendances']);

        $selectedMonth = $request->filled('month') ? (int) $request->query('month') : null;
        $selectedYear  = $request->filled('year') ? (int) $request->query('year') : null;
        if ($selectedMonth && $selectedYear) {
            $journalsQuery->whereMonth('session_date', $selectedMonth)
                ->whereYear('session_date', $selectedYear);
        } elseif ($selectedYear) {
            $journalsQuery->whereYear('session_date', $selectedYear);
        }

        $sessions = $journalsQuery
            ->orderByDesc('session_date')
            ->orderByDesc('start_time')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $allMembers = $this->collectActiveMembers($extracurricular);

        $sessionIds = ExtracurricularSession::where('extracurricular_id', $extracurricular->id)->pluck('id');
        $totalSessions = $sessionIds->count();
        $attByUser = $sessionIds->isEmpty()
            ? collect()
            : ExtracurricularAttendance::whereIn('session_id', $sessionIds)
                ->get()
                ->groupBy('user_id');

        $classIds = $allMembers->pluck('class_id')->filter()->unique()->values();
        $classes = $classIds->isEmpty()
            ? collect()
            : SchoolClass::whereIn('id', $classIds)->orderBy('name')->get(['id', 'name']);

        $filterClassId = $request->filled('class_id') ? (int) $request->query('class_id') : null;
        $search = trim((string) $request->query('q', ''));

        $filteredMembers = $allMembers
            ->when($filterClassId, fn (Collection $c) => $c->where('class_id', $filterClassId))
            ->when($search !== '', function (Collection $c) use ($search) {
                $needle = mb_strtolower($search);
                return $c->filter(function (array $m) use ($needle) {
                    return str_contains(mb_strtolower((string) $m['name']), $needle)
                        || str_contains(mb_strtolower((string) ($m['nis'] ?? '')), $needle)
                        || str_contains(mb_strtolower((string) ($m['class_name'] ?? '')), $needle);
                });
            })
            ->map(function (array $m) use ($attByUser, $totalSessions) {
                /** @var Collection $userAtts */
                $userAtts = $attByUser->get($m['user_id'], collect());
                $m['hadir_count']    = $userAtts->where('status', 'hadir')->count();
                $m['izin_count']     = $userAtts->where('status', 'izin')->count();
                $m['sakit_count']    = $userAtts->where('status', 'sakit')->count();
                $m['alpa_count']     = $userAtts->where('status', 'alpa')->count();
                $m['total_sessions'] = $totalSessions;
                return $m;
            })
            ->values();

        return view('guru.extracurricular.show', [
            'extracurricular' => $extracurricular,
            'tab'             => $tab,
            'sessions'        => $sessions,
            'totalMembers'    => $allMembers->count(),
            'totalSessions'   => $totalSessions,
            'members'         => $filteredMembers,
            'classes'         => $classes,
            'filterClassId'   => $filterClassId,
            'search'          => $search,
            'selectedMonth'   => $selectedMonth,
            'selectedYear'    => $selectedYear,
        ]);
    }

    public function createJournal(Request $request, Extracurricular $extracurricular): View
    {
        /** @var User $user */
        $user = $request->user();
        $extracurricular->loadMissing(['teachers:id,name', 'pembina:id,name']);
        $this->authorizeExtra($user, $extracurricular);

        $members = $this->collectActiveMembers($extracurricular)->map(function (array $m) {
            $m['attendance'] = 'hadir';
            $m['note']       = '';
            return $m;
        })->values();

        return view('guru.extracurricular.journal-form', [
            'extracurricular' => $extracurricular,
            'session'         => null,
            'members'         => $members,
        ]);
    }

    public function storeJournal(Request $request, Extracurricular $extracurricular): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $extracurricular->loadMissing(['teachers:id,name', 'pembina:id,name']);
        $this->authorizeExtra($user, $extracurricular);

        $data = $request->validate([
            'title'               => 'required|string|max:150',
            'session_date'        => 'required|date',
            'start_time'          => 'required|date_format:H:i',
            'end_time'            => 'required|date_format:H:i|after:start_time',
            'location'            => 'nullable|string|max:120',
            'material'            => 'required|string|max:1500',
            'activity'            => 'required|string|max:2000',
            'obstacles'           => 'nullable|string|max:1000',
            'notes'               => 'nullable|string|max:1000',
            'is_open'             => 'nullable|boolean',
            'photo'               => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'attendances'         => 'nullable|array',
            'attendances.*.status'=> 'nullable|string|in:hadir,izin,sakit,alpa',
            'attendances.*.note'  => 'nullable|string|max:255',
        ], [
            'end_time.after' => 'Jam selesai harus lebih akhir dari jam mulai.',
            'photo.max'      => 'Ukuran foto dokumentasi maksimal 5 MB.',
        ]);

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = Storage::disk('public')->putFile('extracurricular-journals', $request->file('photo'));
        }

        try {
            DB::transaction(function () use ($data, $request, $extracurricular, $user, $photoPath) {
                $session = ExtracurricularSession::create([
                    'extracurricular_id' => $extracurricular->id,
                    'title'              => $data['title'],
                    'session_date'       => $data['session_date'],
                    'start_time'         => $data['start_time'],
                    'end_time'           => $data['end_time'],
                    'location'           => $data['location'] ?? null,
                    'material'           => $data['material'],
                    'activity'           => $data['activity'],
                    'obstacles'          => $data['obstacles'] ?? null,
                    'notes'              => $data['notes'] ?? null,
                    'photo'              => $photoPath,
                    'created_by'         => $user->id,
                    'updated_by'         => $user->id,
                    'is_open'            => $request->boolean('is_open'),
                ]);

                $this->upsertAttendances($session->id, $data['attendances'] ?? [], $user->id);
            });
        } catch (\Throwable $e) {
            if ($photoPath) {
                Storage::disk('public')->delete($photoPath);
            }
            return back()
                ->withInput()
                ->withErrors(['general' => 'Gagal menyimpan jurnal & absensi ekstra: ' . $e->getMessage()]);
        }

        return redirect()
            ->route('guru.extracurricular.show', $extracurricular)
            ->with('success', 'Jurnal & absensi kegiatan ekstra berhasil disimpan.');
    }

    public function editJournal(Request $request, ExtracurricularSession $session): View
    {
        /** @var User $user */
        $user = $request->user();
        $session->load([
            'extracurricular.teachers:id,name',
            'extracurricular.pembina:id,name',
            'attendances.user.schoolClass:id,name',
        ]);

        $extracurricular = $session->extracurricular;
        abort_if(! $extracurricular, 404);
        $this->authorizeExtra($user, $extracurricular);

        $activeMembers = $this->collectActiveMembers($extracurricular);
        $attByUser = $session->attendances->keyBy('user_id');

        $memberRows = $activeMembers->map(function (array $m) use ($attByUser) {
            $att = $attByUser->get($m['user_id']);
            $m['attendance'] = $att?->status ?? 'hadir';
            $m['note']       = $att?->note ?? '';
            return $m;
        })->values();

        $activeIds = $activeMembers->pluck('user_id')->all();
        foreach ($session->attendances as $att) {
            if (! in_array((int) $att->user_id, $activeIds, true) && $att->user) {
                $memberRows->push([
                    'user_id'    => (int) $att->user_id,
                    'user'       => $att->user,
                    'name'       => $att->user->name,
                    'nis'        => $att->user->nis,
                    'nisn'       => $att->user->nisn,
                    'class_id'   => $att->user->class_id ? (int) $att->user->class_id : null,
                    'class_name' => $att->user->schoolClass?->name ?? '—',
                    'role'       => 'member',
                    'role_label' => 'Anggota',
                    'attendance' => $att->status,
                    'note'       => $att->note ?? '',
                ]);
            }
        }

        return view('guru.extracurricular.journal-form', [
            'extracurricular' => $extracurricular,
            'session'         => $session,
            'members'         => $memberRows->values(),
        ]);
    }

    public function updateJournal(Request $request, ExtracurricularSession $session): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $session->load(['extracurricular.teachers:id,name', 'extracurricular.pembina:id,name']);
        $extracurricular = $session->extracurricular;
        abort_if(! $extracurricular, 404);
        $this->authorizeExtra($user, $extracurricular);

        $data = $request->validate([
            'title'               => 'required|string|max:150',
            'session_date'        => 'required|date',
            'start_time'          => 'required|date_format:H:i',
            'end_time'            => 'required|date_format:H:i|after:start_time',
            'location'            => 'nullable|string|max:120',
            'material'            => 'required|string|max:1500',
            'activity'            => 'required|string|max:2000',
            'obstacles'           => 'nullable|string|max:1000',
            'notes'               => 'nullable|string|max:1000',
            'is_open'             => 'nullable|boolean',
            'remove_photo'        => 'nullable|boolean',
            'photo'               => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'attendances'         => 'nullable|array',
            'attendances.*.status'=> 'nullable|string|in:hadir,izin,sakit,alpa',
            'attendances.*.note'  => 'nullable|string|max:255',
        ], [
            'end_time.after' => 'Jam selesai harus lebih akhir dari jam mulai.',
            'photo.max'      => 'Ukuran foto dokumentasi maksimal 5 MB.',
        ]);

        $oldPhoto = $session->photo;
        $newPhotoPath = null;
        if ($request->hasFile('photo')) {
            $newPhotoPath = Storage::disk('public')->putFile('extracurricular-journals', $request->file('photo'));
        }

        try {
            DB::transaction(function () use ($data, $request, $session, $user, $oldPhoto, $newPhotoPath) {
                $photoValue = $oldPhoto;
                if ($newPhotoPath) {
                    $photoValue = $newPhotoPath;
                } elseif ($request->boolean('remove_photo')) {
                    $photoValue = null;
                }

                $session->update([
                    'title'        => $data['title'],
                    'session_date' => $data['session_date'],
                    'start_time'   => $data['start_time'],
                    'end_time'     => $data['end_time'],
                    'location'     => $data['location'] ?? null,
                    'material'     => $data['material'],
                    'activity'     => $data['activity'],
                    'obstacles'    => $data['obstacles'] ?? null,
                    'notes'        => $data['notes'] ?? null,
                    'is_open'      => $request->boolean('is_open'),
                    'photo'        => $photoValue,
                    'updated_by'   => $user->id,
                ]);

                $this->upsertAttendances($session->id, $data['attendances'] ?? [], $user->id);
            });
        } catch (\Throwable $e) {
            if ($newPhotoPath) {
                Storage::disk('public')->delete($newPhotoPath);
            }
            return back()
                ->withInput()
                ->withErrors(['general' => 'Gagal memperbarui jurnal & absensi ekstra: ' . $e->getMessage()]);
        }

        if ($oldPhoto && ($newPhotoPath || $request->boolean('remove_photo'))) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return redirect()
            ->route('guru.extracurricular.show', $extracurricular)
            ->with('success', 'Jurnal & absensi kegiatan ekstra berhasil diperbarui.');
    }

    public function destroyJournal(Request $request, ExtracurricularSession $session): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $session->load(['extracurricular.teachers:id,name', 'extracurricular.pembina:id,name']);
        $extracurricular = $session->extracurricular;
        abort_if(! $extracurricular, 404);
        $this->authorizeExtra($user, $extracurricular);

        $photo = $session->photo;
        DB::transaction(function () use ($session) {
            $session->attendances()->delete();
            $session->delete();
        });

        if ($photo) {
            Storage::disk('public')->delete($photo);
        }

        return redirect()
            ->route('guru.extracurricular.show', $extracurricular)
            ->with('success', 'Jurnal kegiatan ekstra berhasil dihapus.');
    }

    public function sessionPdf(Request $request, ExtracurricularSession $session): Response
    {
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        /** @var User $user */
        $user = $request->user();
        $session->load([
            'extracurricular.teachers:id,name',
            'extracurricular.pembina:id,name',
            'attendances.user.schoolClass:id,name',
        ]);

        $extracurricular = $session->extracurricular;
        abort_if(! $extracurricular, 404);
        $this->authorizeExtra($user, $extracurricular);

        $activeMembers = $this->collectActiveMembers($extracurricular);
        $attByUser = $session->attendances->keyBy('user_id');

        $rows = $activeMembers->map(function (array $m) use ($attByUser) {
            $att = $attByUser->get($m['user_id']);
            return (object) [
                'user'              => $m['user'],
                'role'              => $m['role'],
                'attendance_status' => $att?->status ?? 'alpa',
            ];
        })->values();

        $activeIds = $activeMembers->pluck('user_id')->all();
        foreach ($session->attendances as $att) {
            if (! in_array((int) $att->user_id, $activeIds, true) && $att->user) {
                $rows->push((object) [
                    'user'              => $att->user,
                    'role'              => 'member',
                    'attendance_status' => $att->status,
                ]);
            }
        }

        $hadirCount = $rows->where('attendance_status', 'hadir')->count();
        $izinCount  = $rows->where('attendance_status', 'izin')->count();
        $sakitCount = $rows->where('attendance_status', 'sakit')->count();
        $alpaCount  = $rows->where('attendance_status', 'alpa')->count();

        $pdf = Pdf::loadView('exports.extracurricular_attendance_pdf', [
            'session'    => $session,
            'rows'       => $rows,
            'hadirCount' => $hadirCount,
            'izinCount'  => $izinCount,
            'sakitCount' => $sakitCount,
            'alpaCount'  => $alpaCount,
            'totalCount' => $rows->count(),
        ])->setPaper('a4', 'portrait');

        $filename = 'rekap-ekstra-' . str($extracurricular->name)->slug() . '-' . $session->session_date->format('Ymd') . '.pdf';

        return $pdf->download($filename);
    }

    public function exportMembersCsv(Request $request, Extracurricular $extracurricular): Response
    {
        /** @var User $user */
        $user = $request->user();
        $extracurricular->loadMissing(['teachers:id,name', 'pembina:id,name']);
        $this->authorizeExtra($user, $extracurricular);

        $members = $this->collectActiveMembers($extracurricular);

        if ($request->filled('grade')) {
            $grade = (string) $request->query('grade');
            $members = $members->filter(
                fn (array $m) => (string) ($m['user']?->schoolClass?->grade ?? '') === $grade
            );
        }

        if ($request->filled('class_id')) {
            $classId = (int) $request->query('class_id');
            $members = $members->filter(fn (array $m) => (int) ($m['class_id'] ?? 0) === $classId);
        }

        $members = $members->values();

        $sessionIds = ExtracurricularSession::where('extracurricular_id', $extracurricular->id)->pluck('id');
        $totalSessions = $sessionIds->count();
        $attByUser = $sessionIds->isEmpty()
            ? collect()
            : ExtracurricularAttendance::whereIn('session_id', $sessionIds)
                ->get()
                ->groupBy('user_id');

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, [
            'No',
            'Nama Lengkap',
            'NIS',
            'NISN',
            'Kelas',
            'Jabatan',
            'Hadir',
            'Izin',
            'Sakit',
            'Alpa',
            'Total Sesi',
        ]);

        foreach ($members as $index => $m) {
            /** @var Collection $userAtts */
            $userAtts = $attByUser->get($m['user_id'], collect());
            fputcsv($handle, [
                $index + 1,
                $m['name'],
                $m['nis'] ?? '',
                $m['nisn'] ?? '',
                $m['class_name'],
                $m['role_label'],
                $userAtts->where('status', 'hadir')->count(),
                $userAtts->where('status', 'izin')->count(),
                $userAtts->where('status', 'sakit')->count(),
                $userAtts->where('status', 'alpa')->count(),
                $totalSessions,
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        $filename = 'daftar-siswa-' . str($extracurricular->name)->slug() . '.csv';

        return response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    private function isAdminRole(User $user): bool
    {
        return in_array($user->role, ['admin', 'admin_kesiswaan'], true);
    }

    private function authorizeExtra(User $user, Extracurricular $extra): void
    {
        if (! $this->isAdminRole($user) && ! $extra->isTeacherPembina($user->id)) {
            abort(403, 'Anda bukan pembina ekstrakurikuler ini.');
        }
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function collectActiveMembers(Extracurricular $extra): Collection
    {
        $rolePriority = fn (string $role): int => match ($role) {
            'ketua'       => 1,
            'wakil_ketua' => 2,
            default       => 3,
        };

        $roleLabel = fn (string $role): string => match ($role) {
            'ketua'       => 'Ketua',
            'wakil_ketua' => 'Wakil Ketua',
            default       => 'Anggota',
        };

        $map = [];

        $memberRows = ExtracurricularMember::with([
            'user:id,name,nis,nisn,class_id',
            'user.schoolClass:id,name,grade',
        ])
            ->where('extracurricular_id', $extra->id)
            ->where('status', 'active')
            ->get();

        foreach ($memberRows as $m) {
            if (! $m->user) {
                continue;
            }
            $role = ($m->role === 'anggota' || empty($m->role)) ? 'member' : $m->role;
            $map[$m->user_id] = [
                'user_id'    => (int) $m->user_id,
                'user'       => $m->user,
                'name'       => $m->user->name,
                'nis'        => $m->user->nis,
                'nisn'       => $m->user->nisn,
                'class_id'   => $m->user->class_id ? (int) $m->user->class_id : null,
                'class_name' => $m->user->schoolClass?->name ?? '—',
                'role'       => $role,
                'role_label' => $roleLabel($role),
                'joined_at'  => $m->approved_at?->toIso8601String() ?? $m->created_at?->toIso8601String(),
            ];
        }

        if (Schema::hasTable('extracurricular_students')) {
            $pivotRows = DB::table('extracurricular_students')
                ->where('extracurricular_id', $extra->id)
                ->get(['student_id', 'role', 'created_at']);

            $missingIds = $pivotRows
                ->pluck('student_id')
                ->map(fn ($id) => (int) $id)
                ->filter(fn (int $id) => ! isset($map[$id]))
                ->unique()
                ->values();

            $missingUsers = $missingIds->isEmpty()
                ? collect()
                : User::with('schoolClass:id,name,grade')
                    ->whereIn('id', $missingIds)
                    ->get(['id', 'name', 'nis', 'nisn', 'class_id'])
                    ->keyBy('id');

            foreach ($pivotRows as $p) {
                $uid = (int) $p->student_id;
                $pivotRole = ($p->role === 'anggota' || empty($p->role)) ? 'member' : $p->role;

                if (isset($map[$uid])) {
                    if ($rolePriority($pivotRole) < $rolePriority($map[$uid]['role'])) {
                        $map[$uid]['role']       = $pivotRole;
                        $map[$uid]['role_label'] = $roleLabel($pivotRole);
                    }
                    continue;
                }

                $student = $missingUsers->get($uid);
                if (! $student) {
                    continue;
                }

                $map[$uid] = [
                    'user_id'    => $uid,
                    'user'       => $student,
                    'name'       => $student->name,
                    'nis'        => $student->nis,
                    'nisn'       => $student->nisn,
                    'class_id'   => $student->class_id ? (int) $student->class_id : null,
                    'class_name' => $student->schoolClass?->name ?? '—',
                    'role'       => $pivotRole,
                    'role_label' => $roleLabel($pivotRole),
                    'joined_at'  => $p->created_at ? Carbon::parse($p->created_at)->toIso8601String() : null,
                ];
            }
        }

        return collect($map)
            ->sort(function (array $a, array $b) use ($rolePriority) {
                $prioCmp = $rolePriority($a['role']) <=> $rolePriority($b['role']);
                if ($prioCmp !== 0) {
                    return $prioCmp;
                }
                return strcasecmp($a['name'], $b['name']);
            })
            ->values();
    }

    /**
     * @param array<int|string, array<string, mixed>> $attendancesInput
     */
    private function upsertAttendances(int $sessionId, array $attendancesInput, int $markedBy): void
    {
        if (empty($attendancesInput)) {
            return;
        }

        $candidateIds = collect(array_keys($attendancesInput))
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();

        if ($candidateIds->isEmpty()) {
            return;
        }

        $validIds = User::whereIn('id', $candidateIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $validSet = array_flip($validIds);

        foreach ($attendancesInput as $rawUserId => $row) {
            $uid = (int) $rawUserId;
            if (! isset($validSet[$uid]) || ! is_array($row)) {
                continue;
            }
            $status = (string) ($row['status'] ?? '');
            if (! in_array($status, ['hadir', 'izin', 'sakit', 'alpa'], true)) {
                continue;
            }
            $note = isset($row['note']) ? trim((string) $row['note']) : null;

            ExtracurricularAttendance::updateOrCreate(
                [
                    'session_id' => $sessionId,
                    'user_id'    => $uid,
                ],
                [
                    'status'    => $status,
                    'note'      => $note !== '' ? $note : null,
                    'marked_by' => $markedBy,
                    'marked_at' => now(),
                ]
            );
        }
    }
}
