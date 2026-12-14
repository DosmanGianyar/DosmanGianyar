<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Extracurricular;
use App\Models\ExtracurricularActivity;
use App\Models\ExtracurricularAttendance;
use App\Models\ExtracurricularGrade;
use App\Models\ExtracurricularMember;
use App\Models\ExtracurricularSession;
use App\Services\ImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ExtracurricularController extends Controller
{
    // ─── Ekstra ──────────────────────────────────────────────────────────────

    /**
     * Semua ekstra aktif + status user saat ini (member/pending/null).
     */
    public function index(Request $request): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user    = $request->user();
        $extras  = Extracurricular::active()
            ->where(function ($q) {
                $q->whereNull('unit_type')
                    ->orWhere('unit_type', '!=', 'organisasi');
            })
            ->whereRaw("LOWER(TRIM(name)) NOT IN ('osis', 'mpk')")
            ->with(['pembina:id,name', 'teachers:id,name'])
            ->withCount('activeMembers')
            ->orderBy('name')
            ->get();

        $myStatus = ExtracurricularMember::where('user_id', $user->id)
            ->pluck('status', 'extracurricular_id');
        $myRole = ExtracurricularMember::where('user_id', $user->id)
            ->where('status', 'active')
            ->pluck('role', 'extracurricular_id');

        return response()->json([
            'extracurriculars' => $extras->map(fn ($e) => [
                'id'                  => $e->id,
                'name'                => $e->name,
                'description'         => $e->description,
                'logo_url'            => $e->logo ? Storage::disk('public')->url($e->logo) : null,
                'pembina_name'        => $e->pembina_names,
                'active_members'      => $e->active_members_count,
                'max_members'         => $e->max_members,
                'is_full'             => $e->isFull(),
                'my_status'           => $myStatus[$e->id] ?? null,
                'my_role'             => $myRole[$e->id] ?? null,
            ]),
        ]);
    }

    /**
     * Ekstra yang diikuti user (semua status: active / pending_join / pending_leave).
     */
    public function myExtras(Request $request): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        $members = ExtracurricularMember::with(['extracurricular.pembina:id,name', 'extracurricular.teachers:id,name'])
            ->where('user_id', $user->id)
            ->get();

        $latestGrades = ExtracurricularGrade::where('user_id', $user->id)
            ->orderByDesc('academic_year')
            ->orderByDesc('semester')
            ->get()
            ->groupBy('extracurricular_id')
            ->map(fn ($items) => $items->first());

        return response()->json([
            'my_extracurriculars' => $members->map(function ($m) use ($latestGrades) {
                $grade = $latestGrades->get($m->extracurricular_id);

                return [
                    'id'             => $m->extracurricular->id,
                    'name'           => $m->extracurricular->name,
                    'unit_type'      => $m->extracurricular->unit_type ?: (in_array(strtoupper(trim((string) $m->extracurricular->name)), ['OSIS', 'MPK'], true) ? 'organisasi' : 'ekstrakurikuler'),
                    'description'    => $m->extracurricular->description,
                    'logo_url'       => $m->extracurricular->logo ? Storage::disk('public')->url($m->extracurricular->logo) : null,
                    'pembina_name'   => $m->extracurricular?->pembina_names,
                    'my_role'        => $m->role,
                    'position'       => $m->positionLabel(),
                    'my_status'      => $m->status,
                    'role_label'     => $m->positionLabel(),
                    'status_label'   => $m->statusLabel(),
                    'joined_at'      => $m->created_at->toIso8601String(),
                    'latest_grade'   => $grade ? [
                        'academic_year'   => $grade->academic_year,
                        'semester'        => $grade->semester,
                        'predicate'       => $grade->predicate,
                        'predicate_label' => $grade->predicateLabel(),
                        'description'     => $grade->description,
                    ] : null,
                ];
            }),
        ]);
    }

    /**
     * Ajukan bergabung ke ekstra.
     */
    public function join(Request $request, Extracurricular $extracurricular): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        if (!$extracurricular->is_active) {
            return response()->json(['message' => 'Ekstrakurikuler ini tidak aktif.'], 422);
        }

        $existing = ExtracurricularMember::where('extracurricular_id', $extracurricular->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing) {
            return response()->json(['message' => 'Kamu sudah terdaftar atau memiliki permintaan aktif di ekstra ini.'], 422);
        }

        if ($extracurricular->isFull()) {
            return response()->json(['message' => 'Kuota anggota ekstra ini sudah penuh.'], 422);
        }

        $joinedCount = ExtracurricularMember::where('user_id', $user->id)
            ->whereIn('status', ['active', 'pending_join'])
            ->count();

        if ($joinedCount >= 3) {
            return response()->json(['message' => 'Setiap siswa maksimal hanya dapat mendaftar 3 ekstrakurikuler.'], 422);
        }

        ExtracurricularMember::create([
            'extracurricular_id' => $extracurricular->id,
            'user_id'            => $user->id,
            'role'               => 'member',
            'status'             => 'pending_join',
        ]);

        return response()->json(['message' => 'Permintaan bergabung berhasil dikirim. Menunggu persetujuan.']);
    }

    /**
     * Ajukan keluar dari ekstra.
     */
    public function leave(Request $request, Extracurricular $extracurricular): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user   = $request->user();
        $member = ExtracurricularMember::where('extracurricular_id', $extracurricular->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();

        if (!$member) {
            return response()->json(['message' => 'Kamu bukan anggota aktif ekstra ini.'], 422);
        }

        $member->update(['status' => 'pending_leave']);

        return response()->json(['message' => 'Permintaan keluar berhasil dikirim. Menunggu persetujuan.']);
    }

    // ─── Sesi ────────────────────────────────────────────────────────────────

    /**
     * List sesi dari semua ekstra yang diikuti user aktif.
     */
    public function sessions(Request $request): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        $myExtraIds = ExtracurricularMember::where('user_id', $user->id)
            ->where('status', 'active')
            ->pluck('extracurricular_id');

        $pembinaExtraIds = Extracurricular::where('pembina_id', $user->id)
            ->orWhereHas('teachers', fn ($q) => $q->where('users.id', $user->id))
            ->pluck('id');

        $allExtraIds = $myExtraIds->merge($pembinaExtraIds)->unique();

        $filter    = $request->query('filter', 'upcoming'); // upcoming | past
        $sessQuery = ExtracurricularSession::with('extracurricular:id,name')
            ->whereIn('extracurricular_id', $allExtraIds);

        $sessions = $filter === 'past'
            ? $sessQuery->past()->limit(30)->get()
            : $sessQuery->upcoming()->limit(20)->get();

        return response()->json([
            'sessions' => $sessions->map(fn ($s) => $this->sessionResource($s, $user->id)),
        ]);
    }

    /**
     * Detail sesi + daftar anggota + status absen mereka.
     */
    public function sessionDetail(Request $request, ExtracurricularSession $session): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        $session->load('extracurricular.pembina:id,name', 'extracurricular.teachers:id,name', 'creator:id,name');

        // Cek akses: anggota aktif, pembina ekstra ini, atau admin
        $myMember = ExtracurricularMember::where('extracurricular_id', $session->extracurricular_id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();

        $isPembina = $session->extracurricular?->isTeacherPembina($user->id) ?? false;
        $isAdmin   = in_array($user->role, ['admin', 'admin_kesiswaan'], true);

        if (!$myMember && !$isPembina && !$isAdmin) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        // Anggota aktif + status absen
        $members = ExtracurricularMember::with('user:id,name,nis,class_id')
            ->where('extracurricular_id', $session->extracurricular_id)
            ->where('status', 'active')
            ->get();

        $attendances = ExtracurricularAttendance::where('session_id', $session->id)
            ->pluck('status', 'user_id');

        $effectiveRole = $myMember?->role ?? ($isPembina ? 'pembina' : ($isAdmin ? 'admin' : 'member'));

        return response()->json([
            'session'   => $this->sessionResource($session, $user->id),
            'my_role'   => $effectiveRole,
            'members'   => $members->map(fn ($m) => [
                'user_id'    => $m->user_id,
                'name'       => $m->user?->name,
                'nis'        => $m->user?->nis,
                'role'       => $m->role,
                'attendance' => $attendances[$m->user_id] ?? null,
            ]),
        ]);
    }

    /**
     * Buat sesi baru (ketua/pembina saja).
     */
    public function createSession(Request $request): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        $data = $request->validate([
            'extracurricular_id' => 'required|exists:extracurriculars,id',
            'title'              => 'required|string|max:120',
            'session_date'       => 'required|date',
            'start_time'         => 'required|date_format:H:i',
            'end_time'           => 'required|date_format:H:i|after:start_time',
            'location'           => 'nullable|string|max:100',
            'notes'              => 'nullable|string',
        ]);

        $this->requireKetuaOrPembina($user, (int) $data['extracurricular_id']);

        $session = ExtracurricularSession::create(array_merge($data, [
            'created_by' => $user->id,
            'is_open'    => false,
        ]));

        return response()->json([
            'message' => 'Sesi berhasil dibuat.',
            'session' => $this->sessionResource($session->fresh(), $user->id),
        ], 201);
    }

    /**
     * Buka / tutup absen sesi.
     */
    public function toggleOpen(Request $request, ExtracurricularSession $session): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();
        $this->requireKetuaOrPembina($user, $session->extracurricular_id);

        $session->update(['is_open' => !$session->is_open]);

        return response()->json([
            'message' => $session->is_open ? 'Absen dibuka.' : 'Absen ditutup.',
            'is_open' => $session->is_open,
        ]);
    }

    /**
     * Centang / update kehadiran per anggota.
     * Body: [{ user_id: int, status: 'hadir'|'alpa' }, ...]
     */
    public function markAttendance(Request $request, ExtracurricularSession $session): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();
        $this->requireKetuaOrPembina($user, $session->extracurricular_id);

        $data = $request->validate([
            'attendances'             => 'required|array|min:1',
            'attendances.*.user_id'   => 'required|integer|exists:users,id',
            'attendances.*.status'    => 'required|in:hadir,izin,sakit,alpa',
        ]);

        foreach ($data['attendances'] as $item) {
            ExtracurricularAttendance::updateOrCreate(
                ['session_id' => $session->id, 'user_id' => $item['user_id']],
                ['status' => $item['status'], 'marked_by' => $user->id, 'marked_at' => now()]
            );
        }

        return response()->json(['message' => 'Kehadiran berhasil dicatat.']);
    }

    // ─── Perijinan & Jadwal Kegiatan Ekstra (Kemah, Lomba, dll.) ─────────────

    /**
     * Daftar jadwal kegiatan & pengajuan perijinan ekstra yang diikuti user.
     */
    public function activities(Request $request): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        $memberExtraIds = ExtracurricularMember::where('user_id', $user->id)
            ->where('status', 'active')
            ->pluck('extracurricular_id')
            ->all();

        $ketuaExtraIds = ExtracurricularMember::where('user_id', $user->id)
            ->where('status', 'active')
            ->where('role', 'ketua')
            ->pluck('extracurricular_id')
            ->all();

        $pembinaExtraIds = Extracurricular::where('pembina_id', $user->id)
            ->orWhereHas('teachers', fn ($q) => $q->where('users.id', $user->id))
            ->pluck('id')
            ->all();

        $allExtraIds = array_values(array_unique(array_merge($memberExtraIds, $pembinaExtraIds)));
        $managerExtraIds = array_values(array_unique(array_merge($ketuaExtraIds, $pembinaExtraIds)));

        if (empty($allExtraIds)) {
            return response()->json(['activities' => []]);
        }

        $query = ExtracurricularActivity::with(['extracurricular:id,name', 'submitter:id,name', 'reviewer:id,name'])
            ->whereIn('extracurricular_id', $allExtraIds)
            ->where(function ($q) use ($managerExtraIds, $user) {
                $q->where('status', 'approved')
                    ->orWhere('submitted_by', $user->id);
                if (! empty($managerExtraIds)) {
                    $q->orWhereIn('extracurricular_id', $managerExtraIds);
                }
            })
            ->orderByDesc('start_date')
            ->orderByDesc('created_at')
            ->limit(60);

        if ($request->filled('extracurricular_id')) {
            $query->where('extracurricular_id', (int) $request->extracurricular_id);
        }

        $items = $query->get()->map(fn (ExtracurricularActivity $a) => $this->activityResource($a, $user->id));

        return response()->json(['activities' => $items]);
    }

    /**
     * Ketua Ekstra / Pembina mengajukan perijinan + catatan jadwal kegiatan.
     */
    public function storeActivity(Request $request): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        $data = $request->validate([
            'extracurricular_id'     => 'required|integer|exists:extracurriculars,id',
            'title'                  => 'required|string|max:180',
            'activity_type'          => 'nullable|string|in:kemah,lomba,latihan_khusus,bakti_sosial,pelantikan,kegiatan',
            'start_date'             => 'required|date',
            'end_date'               => 'required|date|after_or_equal:start_date',
            'start_time'             => 'nullable|string|max:10',
            'end_time'               => 'nullable|string|max:10',
            'location'               => 'required|string|max:255',
            'description'            => 'required|string|max:2000',
            'estimated_participants' => 'nullable|integer|min:1|max:2000',
            'proposal_file'          => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:5120',
        ], [
            'title.required'       => 'Nama kegiatan wajib diisi.',
            'start_date.required'  => 'Tanggal mulai kegiatan wajib diisi.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'location.required'    => 'Lokasi kegiatan wajib diisi.',
            'description.required' => 'Catatan/rangkaian jadwal kegiatan wajib diisi.',
        ]);

        $this->requireKetuaOrPembina($user, (int) $data['extracurricular_id']);

        $proposalPath = null;
        if ($request->hasFile('proposal_file')) {
            $file = $request->file('proposal_file');
            $ext = strtolower((string) $file->getClientOriginalExtension());
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $proposalPath = ImageService::compressAndStore($file, 'extracurricular-activities', 1400, 82);
            } else {
                $proposalPath = $file->store('extracurricular-activities', 'public');
            }
        }

        $activity = ExtracurricularActivity::create([
            'extracurricular_id'     => (int) $data['extracurricular_id'],
            'submitted_by'           => $user->id,
            'title'                  => trim($data['title']),
            'activity_type'          => $data['activity_type'] ?? 'kegiatan',
            'start_date'             => $data['start_date'],
            'end_date'               => $data['end_date'],
            'start_time'             => filled($data['start_time'] ?? null) ? trim((string) $data['start_time']) : null,
            'end_time'               => filled($data['end_time'] ?? null) ? trim((string) $data['end_time']) : null,
            'location'               => trim($data['location']),
            'description'            => trim($data['description']),
            'estimated_participants' => $data['estimated_participants'] ?? null,
            'proposal_file'          => $proposalPath,
            'status'                 => 'pending',
        ]);

        $activity->load(['extracurricular:id,name', 'submitter:id,name', 'reviewer:id,name']);

        return response()->json([
            'message'  => 'Pengajuan izin & jadwal kegiatan berhasil dikirim untuk disetujui.',
            'activity' => $this->activityResource($activity, $user->id),
        ], 201);
    }

    /**
     * Batalkan pengajuan kegiatan yang masih berstatus pending.
     */
    public function deleteActivity(Request $request, ExtracurricularActivity $activity): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();
        $this->requireKetuaOrPembina($user, (int) $activity->extracurricular_id);

        if ($activity->status !== 'pending' && $user->role !== 'admin') {
            return response()->json([
                'message' => 'Hanya pengajuan yang masih menunggu izin yang dapat dibatalkan.',
            ], 422);
        }

        $activity->delete();

        return response()->json(['message' => 'Pengajuan kegiatan berhasil dibatalkan.']);
    }

    private function activityResource(ExtracurricularActivity $a, int $userId): array
    {
        return [
            'id'                     => $a->id,
            'extracurricular_id'     => $a->extracurricular_id,
            'extracurricular_name'   => $a->extracurricular?->name ?? 'Ekstrakurikuler',
            'submitted_by'           => $a->submitted_by,
            'submitter_name'         => $a->submitter?->name ?? 'Ketua Ekstra',
            'title'                  => $a->title,
            'activity_type'          => $a->activity_type,
            'activity_type_label'    => $a->typeLabel(),
            'start_date'             => $a->start_date?->toDateString(),
            'end_date'               => $a->end_date?->toDateString(),
            'start_time'             => $a->start_time,
            'end_time'               => $a->end_time,
            'location'               => $a->location,
            'description'            => $a->description,
            'estimated_participants' => $a->estimated_participants,
            'proposal_file_url'      => $a->proposal_file_url,
            'status'                 => $a->status,
            'status_label'           => $a->statusLabel(),
            'reviewer_name'          => $a->reviewer?->name,
            'review_note'            => $a->review_note,
            'can_cancel'             => $a->status === 'pending' && (int) $a->submitted_by === $userId,
            'created_at'             => $a->created_at?->toIso8601String(),
        ];
    }

    // ─── Private helpers ─────────────────────────────────────────────────────

    private function sessionResource(ExtracurricularSession $s, int $userId): array
    {
        return [
            'id'                   => $s->id,
            'extracurricular_id'   => $s->extracurricular_id,
            'extracurricular_name' => $s->extracurricular?->name,
            'title'                => $s->title,
            'session_date'         => $s->session_date->toDateString(),
            'start_time'           => substr($s->start_time, 0, 5),
            'end_time'             => substr($s->end_time, 0, 5),
            'location'             => $s->location,
            'notes'                => $s->notes,
            'is_open'              => $s->is_open,
            'hadir_count'          => $s->hadirCount(),
            'alpa_count'           => $s->alpaCount(),
        ];
    }

    private function requireKetuaOrPembina(\App\Models\User $user, int $extraId): void
    {
        $extra = Extracurricular::findOrFail($extraId);

        $isKetua = ExtracurricularMember::where('extracurricular_id', $extraId)
            ->where('user_id', $user->id)
            ->where('role', 'ketua')
            ->where('status', 'active')
            ->exists();

        $isPembina = $extra->isTeacherPembina($user->id);
        $isAdmin   = $user->role === 'admin';

        if (!$isKetua && !$isPembina && !$isAdmin) {
            abort(403, 'Hanya ketua atau pembina yang dapat melakukan aksi ini.');
        }
    }
}
