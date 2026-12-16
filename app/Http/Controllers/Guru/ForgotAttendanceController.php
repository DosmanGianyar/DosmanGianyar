<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Attendance;
use App\Models\ForgotAttendanceRequest;
use App\Models\SchoolClass;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ForgotAttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $guru          = Auth::user();
        $homeroomClass = $guru->homeroomClass;
        $status        = $request->input('status', 'pending');
        $classId       = $request->input('class_id');
        $search        = trim((string) $request->input('q', ''));

        $requests = ForgotAttendanceRequest::with(['student.schoolClass', 'reviewer'])
            ->when($status !== 'all', fn($q) => $q->where('status', $status))
            ->when($classId, fn($q) => $q->whereHas('student', fn($s) => $s->where('class_id', $classId)))
            ->when($search !== '', fn($q) => $q->whereHas('student', function ($s) use ($search) {
                $s->where('name', 'like', "%{$search}%")
                    ->orWhere('nisn', 'like', "%{$search}%")
                    ->orWhere('nis', 'like', "%{$search}%");
            }))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $classes      = SchoolClass::orderBy('name')->get(['id', 'name']);
        $pendingCount = ForgotAttendanceRequest::where('status', 'pending')->count();

        return view('guru.forgot-attendance.index', compact(
            'requests', 'homeroomClass', 'status', 'classes', 'classId', 'search', 'pendingCount'
        ));
    }

    public function approve(Request $request, ForgotAttendanceRequest $forgotAttendance): RedirectResponse
    {
        $this->authorizeReview($forgotAttendance);

        $data = $request->validate([
            'teacher_note' => 'nullable|string|max:255',
        ]);

        $forgotAttendance->loadMissing('student.schoolClass');

        $type = $forgotAttendance->type ?: 'masuk';
        $att = Attendance::where('user_id', $forgotAttendance->student_id)
            ->whereDate('date', $forgotAttendance->date)
            ->first() ?? new Attendance([
                'user_id' => $forgotAttendance->student_id,
                'date'    => $forgotAttendance->date->toDateString(),
            ]);

        $att->status          = 'hadir';
        $att->via_lupa_absen  = true;
        $att->lupa_absen_type = $type;

        if ($type === 'masuk') {
            if (! $att->check_in_time) $att->check_in_time = '07:00:00';
        } elseif ($type === 'pulang') {
            if (! $att->check_out_time) $att->check_out_time = '15:30:00';
        } else {
            if (! $att->check_in_time) $att->check_in_time = '07:00:00';
            if (! $att->check_out_time) $att->check_out_time = '15:30:00';
        }
        $att->save();

        $forgotAttendance->update([
            'status'       => 'approved',
            'reviewed_by'  => Auth::id(),
            'reviewed_at'  => now(),
            'teacher_note' => $data['teacher_note'] ?? null,
        ]);

        ActivityLog::record('forgot_attendance_approve', $forgotAttendance, [
            'channel'      => 'web_guru',
            'student_id'   => $forgotAttendance->student_id,
            'student_name' => $forgotAttendance->student?->name,
            'class_name'   => $forgotAttendance->student?->schoolClass?->name,
            'type'         => $type,
            'date'         => $forgotAttendance->date?->toDateString(),
            'teacher_note' => $data['teacher_note'] ?? null,
            'summary'      => "Menyetujui {$forgotAttendance->typeLabel()} siswa {$forgotAttendance->student?->name}" . ($forgotAttendance->student?->schoolClass?->name ? " ({$forgotAttendance->student->schoolClass->name})" : '') . " tgl {$forgotAttendance->date?->format('d/m/Y')}",
        ]);

        NotificationService::send(
            userId: $forgotAttendance->student_id,
            title:  'Lupa Absen Disetujui',
            body:   'Pengajuan ' . $forgotAttendance->typeLabel() . ' tanggal ' . $forgotAttendance->date->isoFormat('D MMMM Y') . ' telah disetujui. Presensi dicatat sebagai Hadir.',
            type:   'success',
            url:    route('siswa.forgot-attendance.index'),
        );

        return back()->with('success', 'Pengajuan disetujui. Presensi siswa dicatat sebagai Hadir (' . $forgotAttendance->typeLabel() . ').');
    }

    public function reject(Request $request, ForgotAttendanceRequest $forgotAttendance): RedirectResponse
    {
        $this->authorizeReview($forgotAttendance);

        $data = $request->validate([
            'teacher_note' => 'required|string|max:255',
        ]);

        $forgotAttendance->loadMissing('student.schoolClass');

        $forgotAttendance->update([
            'status'       => 'rejected',
            'reviewed_by'  => Auth::id(),
            'reviewed_at'  => now(),
            'teacher_note' => $data['teacher_note'],
        ]);

        ActivityLog::record('forgot_attendance_reject', $forgotAttendance, [
            'channel'      => 'web_guru',
            'student_id'   => $forgotAttendance->student_id,
            'student_name' => $forgotAttendance->student?->name,
            'class_name'   => $forgotAttendance->student?->schoolClass?->name,
            'type'         => $forgotAttendance->type ?: 'masuk',
            'date'         => $forgotAttendance->date?->toDateString(),
            'teacher_note' => $data['teacher_note'],
            'summary'      => "Menolak {$forgotAttendance->typeLabel()} siswa {$forgotAttendance->student?->name}" . ($forgotAttendance->student?->schoolClass?->name ? " ({$forgotAttendance->student->schoolClass->name})" : '') . " — {$data['teacher_note']}",
        ]);

        NotificationService::send(
            userId: $forgotAttendance->student_id,
            title:  'Lupa Absen Ditolak',
            body:   'Pengajuan lupa absen tanggal ' . $forgotAttendance->date->isoFormat('D MMMM Y') . ' ditolak. Alasan: ' . $data['teacher_note'],
            type:   'warning',
            url:    route('siswa.forgot-attendance.index'),
        );

        return back()->with('success', 'Pengajuan ditolak.');
    }

    private function authorizeReview(ForgotAttendanceRequest $forgotAttendance): void
    {
        if (! $forgotAttendance->isPending()) abort(403, 'Pengajuan ini sudah diproses.');
    }
}
