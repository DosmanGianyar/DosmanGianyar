<?php

namespace App\Http\Controllers\Guru;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\EarlyCheckoutRequest;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class EarlyCheckoutRequestController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->input('status', 'pending');

        $requests = EarlyCheckoutRequest::with(['student.schoolClass'])
            ->orderByDesc('date')
            ->orderBy('requested_time')
            ->when($status !== 'all', fn($q) => $q->where('status', $status))
            ->paginate(15)
            ->withQueryString();

        $pendingCount = EarlyCheckoutRequest::where('status', 'pending')->count();

        return view('guru.early-checkout.index', compact('requests', 'status', 'pendingCount'));
    }

    public function approve(Request $request, EarlyCheckoutRequest $earlyCheckout): RedirectResponse
    {
        $this->authorizePending($earlyCheckout);

        $data = $request->validate([
            'reviewer_note' => 'nullable|string|max:255',
        ]);

        $earlyCheckout->loadMissing('student.schoolClass');

        $earlyCheckout->update([
            'status'        => 'approved',
            'reviewed_by'   => Auth::id(),
            'reviewed_at'   => now(),
            'reviewer_note' => $data['reviewer_note'] ?? null,
        ]);

        ActivityLog::record('early_checkout_approve', $earlyCheckout, [
            'channel'       => 'web_guru',
            'student_id'    => $earlyCheckout->student_id,
            'student_name'  => $earlyCheckout->student?->name,
            'class_name'    => $earlyCheckout->student?->schoolClass?->name,
            'date'          => $earlyCheckout->date?->toDateString(),
            'reviewer_note' => $data['reviewer_note'] ?? null,
            'summary'       => "Menyetujui Izin Pulang Awal siswa {$earlyCheckout->student?->name}" . ($earlyCheckout->student?->schoolClass?->name ? " ({$earlyCheckout->student->schoolClass->name})" : '') . " tgl {$earlyCheckout->date?->format('d/m/Y')}",
        ]);

        if ($earlyCheckout->isTanpaAbsen()) {
            $category = $earlyCheckout->absence_category ?? 'izin';
            \App\Models\Attendance::updateOrCreate(
                ['user_id' => $earlyCheckout->student_id, 'date' => $earlyCheckout->date],
                [
                    'status' => $category,
                ]
            );

            NotificationService::send(
                userId: $earlyCheckout->student_id,
                title:  'Pengajuan Pulang Awal (' . ucfirst($category) . ') Disetujui',
                body:   'Pengajuan pulang lebih awal tanggal ' . $earlyCheckout->date->isoFormat('D MMMM Y') . ' disetujui. Status absensi dicatat sebagai ' . ucfirst($category) . '.',
                type:   'success',
                url:    route('siswa.early-checkout.index'),
            );
        } else {
            NotificationService::send(
                userId: $earlyCheckout->student_id,
                title:  'Izin Pulang Awal Disetujui',
                body:   'Pengajuan pulang lebih awal tanggal ' . $earlyCheckout->date->isoFormat('D MMMM Y') . ' pukul ' . $earlyCheckout->requestedTimeFormatted() . ' telah disetujui.',
                type:   'success',
                url:    route('siswa.early-checkout.index'),
            );
        }

        return back()->with('success', 'Pengajuan disetujui.');
    }

    public function reject(Request $request, EarlyCheckoutRequest $earlyCheckout): RedirectResponse
    {
        $this->authorizePending($earlyCheckout);

        $data = $request->validate([
            'reviewer_note' => 'required|string|max:255',
        ]);

        $earlyCheckout->loadMissing('student.schoolClass');

        $earlyCheckout->update([
            'status'        => 'rejected',
            'reviewed_by'   => Auth::id(),
            'reviewed_at'   => now(),
            'reviewer_note' => $data['reviewer_note'],
        ]);

        ActivityLog::record('early_checkout_reject', $earlyCheckout, [
            'channel'       => 'web_guru',
            'student_id'    => $earlyCheckout->student_id,
            'student_name'  => $earlyCheckout->student?->name,
            'class_name'    => $earlyCheckout->student?->schoolClass?->name,
            'date'          => $earlyCheckout->date?->toDateString(),
            'reviewer_note' => $data['reviewer_note'],
            'summary'       => "Menolak Izin Pulang Awal siswa {$earlyCheckout->student?->name}" . ($earlyCheckout->student?->schoolClass?->name ? " ({$earlyCheckout->student->schoolClass->name})" : '') . " — {$data['reviewer_note']}",
        ]);

        NotificationService::send(
            userId: $earlyCheckout->student_id,
            title:  'Izin Pulang Awal Ditolak',
            body:   'Pengajuan pulang lebih awal tanggal ' . $earlyCheckout->date->isoFormat('D MMMM Y') . ' ditolak. Alasan: ' . $data['reviewer_note'],
            type:   'warning',
            url:    route('siswa.early-checkout.index'),
        );

        return back()->with('success', 'Pengajuan ditolak.');
    }

    private function authorizePending(EarlyCheckoutRequest $earlyCheckout): void
    {
        if (! $earlyCheckout->isPending()) abort(403, 'Pengajuan ini sudah diproses.');
    }
}
