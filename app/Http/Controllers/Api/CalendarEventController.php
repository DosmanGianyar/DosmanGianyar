<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Extracurricular;
use App\Models\ExtracurricularActivity;
use App\Models\ExtracurricularMember;
use App\Models\SchoolEvent;
use App\Models\User;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CalendarEventController extends Controller
{
    /**
     * GET /api/v1/calendar-events?month=YYYY-MM
     * Mengembalikan daftar agenda kalender (SchoolEvent + ExtracurricularActivity yang disetujui)
     * beserta hak akses pembuatan agenda untuk user login.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $permission = $this->resolveCreatePermission($user);

        $monthParam = trim((string) $request->query('month', ''));
        $rangeStart = null;
        $rangeEnd = null;
        if (preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
            try {
                $parsed = Carbon::createFromFormat('Y-m', $monthParam)->startOfMonth();
                $rangeStart = $parsed->copy()->subDays(7)->toDateString();
                $rangeEnd = $parsed->copy()->endOfMonth()->addDays(7)->toDateString();
            } catch (\Throwable) {
                $rangeStart = null;
                $rangeEnd = null;
            }
        }

        // 1. Agenda dari school_events
        $schoolQuery = SchoolEvent::with(['creator:id,name,role', 'extracurricular:id,name'])
            ->where('is_published', true)
            ->orderBy('event_date')
            ->orderBy('start_time');

        if ($rangeStart && $rangeEnd) {
            $schoolQuery->where(function ($q) use ($rangeStart, $rangeEnd) {
                $q->whereBetween('event_date', [$rangeStart, $rangeEnd])
                    ->orWhere(function ($q2) use ($rangeStart, $rangeEnd) {
                        $q2->where('event_date', '<=', $rangeEnd)
                            ->whereNotNull('end_date')
                            ->where('end_date', '>=', $rangeStart);
                    });
            });
        } else {
            $schoolQuery->where(function ($q) {
                $today = now()->subDays(30)->toDateString();
                $q->where('event_date', '>=', $today)
                    ->orWhere('end_date', '>=', $today);
            })->limit(100);
        }

        $schoolEvents = $schoolQuery->get()->map(function (SchoolEvent $e) use ($user): array {
            $start = $e->event_date?->toDateString() ?? date('Y-m-d');
            $end = $e->end_date?->toDateString() ?? $start;
            return [
                'id'                 => $e->id,
                'source'             => 'school_event',
                'title'              => $e->title,
                'description'        => $e->description ?? '',
                'event_date'         => $start,
                'end_date'           => $end,
                'start_time'         => $e->start_time,
                'end_time'           => $e->end_time,
                'location'           => $e->location ?? '',
                'type'               => $e->type ?? 'kegiatan',
                'type_label'         => $e->typeLabel(),
                'organizer'          => $e->organizer_label ?: ($e->extracurricular?->name ?: 'Sekolah'),
                'extracurricular_id' => $e->extracurricular_id,
                'creator_name'       => $e->creator?->name ?? 'Admin',
                'can_delete'         => (int) $e->created_by === (int) $user->id || in_array($user->role, ['admin', 'admin_humas', 'admin_kesiswaan'], true),
            ];
        });

        // 2. Agenda dari extracurricular_activities yang sudah disetujui
        $activityQuery = ExtracurricularActivity::with(['extracurricular:id,name', 'submitter:id,name'])
            ->where('status', 'approved')
            ->orderBy('start_date');

        if ($rangeStart && $rangeEnd) {
            $activityQuery->where(function ($q) use ($rangeStart, $rangeEnd) {
                $q->whereBetween('start_date', [$rangeStart, $rangeEnd])
                    ->orWhere(function ($q2) use ($rangeStart, $rangeEnd) {
                        $q2->where('start_date', '<=', $rangeEnd)
                            ->where('end_date', '>=', $rangeStart);
                    });
            });
        } else {
            $activityQuery->where('end_date', '>=', now()->subDays(30)->toDateString())->limit(60);
        }

        $activityEvents = $activityQuery->get()->map(function (ExtracurricularActivity $a): array {
            $start = $a->start_date?->toDateString() ?? date('Y-m-d');
            $end = $a->end_date?->toDateString() ?? $start;
            return [
                'id'                 => $a->id,
                'source'             => 'extracurricular_activity',
                'title'              => $a->title,
                'description'        => $a->description ?? '',
                'event_date'         => $start,
                'end_date'           => $end,
                'start_time'         => $a->start_time,
                'end_time'           => $a->end_time,
                'location'           => $a->location ?? '',
                'type'               => $a->activity_type ?? 'kegiatan',
                'type_label'         => $a->typeLabel(),
                'organizer'          => $a->extracurricular?->name ?? 'Ekstrakurikuler',
                'extracurricular_id' => $a->extracurricular_id,
                'creator_name'       => $a->submitter?->name ?? 'Ketua Ekstra',
                'can_delete'         => false,
            ];
        });

        $merged = $schoolEvents
            ->concat($activityEvents)
            ->sortBy(fn (array $item) => ($item['event_date'] ?? '') . ' ' . ($item['start_time'] ?? '00:00'))
            ->values();

        return response()->json([
            'can_create'        => $permission['can_create'],
            'organizer_options' => $permission['organizer_options'],
            'events'            => $merged,
        ]);
    }

    /**
     * POST /api/v1/calendar-events
     * Ketua Ekstra, OSIS/MPK, Guru, atau Admin membuat agenda kegiatan di kalender
     * dan otomatis memicu notifikasi push (FCM) + notifikasi in-app.
     */
    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $permission = $this->resolveCreatePermission($user);

        if (! $permission['can_create']) {
            return response()->json([
                'message' => 'Hanya Ketua Ekstra, OSIS, Guru, atau Admin yang dapat membuat agenda kalender.',
            ], 403);
        }

        $data = $request->validate([
            'title'              => 'required|string|max:150',
            'event_date'         => 'required|date',
            'end_date'           => 'nullable|date|after_or_equal:event_date',
            'start_time'         => 'nullable|string|max:10',
            'end_time'           => 'nullable|string|max:10',
            'location'           => 'nullable|string|max:150',
            'type'               => 'nullable|string|in:kegiatan,lomba,rapat,upacara,wisuda,lainnya',
            'description'        => 'nullable|string|max:2000',
            'extracurricular_id' => 'nullable|integer|exists:extracurriculars,id',
            'organizer_label'    => 'nullable|string|max:120',
            'notify_scope'       => 'nullable|string|in:all,unit',
        ], [
            'title.required'          => 'Judul agenda wajib diisi.',
            'event_date.required'     => 'Tanggal mulai agenda wajib diisi.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ]);

        $extraId = isset($data['extracurricular_id']) ? (int) $data['extracurricular_id'] : null;
        $organizerLabel = trim((string) ($data['organizer_label'] ?? ''));

        // Validasi hak unit jika user hanya Ketua Ekstra / OSIS (bukan staf/guru/admin)
        if (! $permission['is_staff']) {
            $allowedExtraIds = collect($permission['organizer_options'])
                ->pluck('extracurricular_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($extraId === null || ! in_array($extraId, $allowedExtraIds, true)) {
                $firstOption = $permission['organizer_options'][0] ?? null;
                $extraId = $firstOption['extracurricular_id'] ?? null;
                if ($organizerLabel === '' && $firstOption) {
                    $organizerLabel = (string) $firstOption['label'];
                }
            }
        }

        if ($organizerLabel === '') {
            if ($extraId) {
                $organizerLabel = Extracurricular::where('id', $extraId)->value('name') ?: 'Ekstrakurikuler';
            } else {
                $organizerLabel = $user->role === 'guru' ? 'Guru / Sekolah' : 'Sekolah';
            }
        }

        $endDate = ! empty($data['end_date']) && $data['end_date'] !== $data['event_date']
            ? $data['end_date']
            : null;

        $event = SchoolEvent::create([
            'title'              => trim($data['title']),
            'description'        => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
            'event_date'         => $data['event_date'],
            'end_date'           => $endDate,
            'start_time'         => filled($data['start_time'] ?? null) ? trim((string) $data['start_time']) : null,
            'end_time'           => filled($data['end_time'] ?? null) ? trim((string) $data['end_time']) : null,
            'location'           => filled($data['location'] ?? null) ? trim((string) $data['location']) : null,
            'type'               => $data['type'] ?? 'kegiatan',
            'is_published'       => true,
            'created_by'         => $user->id,
            'extracurricular_id' => $extraId,
            'organizer_label'    => $organizerLabel,
        ]);

        // Kirim notifikasi setelah response selesai agar aksi simpan tetap cepat
        $notifyScope = $data['notify_scope'] ?? ($permission['is_staff'] || $this->isOsisName($organizerLabel) ? 'all' : 'unit');
        $this->dispatchEventNotification($event, $notifyScope, (int) $user->id);

        return response()->json([
            'message' => 'Agenda berhasil ditambahkan ke kalender & notifikasi dikirim.',
            'event'   => [
                'id'                 => $event->id,
                'source'             => 'school_event',
                'title'              => $event->title,
                'description'        => $event->description ?? '',
                'event_date'         => $event->event_date?->toDateString(),
                'end_date'           => $event->end_date?->toDateString() ?? $event->event_date?->toDateString(),
                'start_time'         => $event->start_time,
                'end_time'           => $event->end_time,
                'location'           => $event->location ?? '',
                'type'               => $event->type,
                'type_label'         => $event->typeLabel(),
                'organizer'          => $event->organizer_label ?: 'Sekolah',
                'extracurricular_id' => $event->extracurricular_id,
                'creator_name'       => $user->name,
                'can_delete'         => true,
            ],
        ], 201);
    }

    /**
     * DELETE /api/v1/calendar-events/{event}
     */
    public function destroy(Request $request, SchoolEvent $event): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $isAdmin = in_array($user->role, ['admin', 'admin_humas', 'admin_kesiswaan'], true);

        if ((int) $event->created_by !== (int) $user->id && ! $isAdmin) {
            return response()->json(['message' => 'Anda tidak berhak menghapus agenda ini.'], 403);
        }

        $event->delete();

        return response()->json(['message' => 'Agenda berhasil dihapus dari kalender.']);
    }

    private function dispatchEventNotification(SchoolEvent $event, string $notifyScope, int $creatorId): void
    {
        $dateText = $event->event_date?->format('d M Y') ?? '';
        if ($event->end_date && $event->end_date->toDateString() !== $event->event_date?->toDateString()) {
            $dateText .= ' – ' . $event->end_date->format('d M Y');
        }
        $timeText = $event->start_time ? ' · ' . $event->start_time . ($event->end_time ? '–' . $event->end_time : '') . ' WITA' : '';
        $locText  = $event->location ? ' · ' . $event->location : '';
        $orgText  = $event->organizer_label ?: 'Sekolah';

        $notifTitle = "Agenda Baru ({$orgText}): {$event->title}";
        $notifBody  = trim("{$dateText}{$timeText}{$locText}");
        $extraId    = $event->extracurricular_id;

        app()->terminating(function () use ($notifyScope, $extraId, $creatorId, $notifTitle, $notifBody): void {
            try {
                if ($notifyScope === 'unit' && $extraId) {
                    $memberIds = ExtracurricularMember::where('extracurricular_id', $extraId)
                        ->where('status', 'active')
                        ->pluck('user_id')
                        ->all();

                    $extra = Extracurricular::with('teachers:id')->find($extraId);
                    $teacherIds = $extra
                        ? array_filter(array_merge([$extra->pembina_id], $extra->teachers->pluck('id')->all()))
                        : [];

                    $targetIds = array_values(array_diff(
                        array_unique(array_merge($memberIds, $teacherIds)),
                        [$creatorId]
                    ));

                    NotificationService::sendToMany(
                        $targetIds,
                        $notifTitle,
                        $notifBody,
                        'event',
                        '/kalender-kegiatan'
                    );
                } else {
                    NotificationService::broadcastToRole(
                        ['siswa', 'guru', 'pegawai', 'orangtua', 'pengelola'],
                        $notifTitle,
                        $notifBody,
                        'event',
                        '/kalender-kegiatan'
                    );
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal mengirim notifikasi agenda kalender', [
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }

    private function resolveCreatePermission(User $user): array
    {
        $staffRoles = ['admin', 'guru', 'pegawai', 'kepala_sekolah', 'admin_humas', 'admin_kesiswaan'];
        $isStaff = in_array($user->role, $staffRoles, true);

        $options = [];
        if ($isStaff) {
            $options[] = [
                'extracurricular_id' => null,
                'label'              => $user->role === 'guru' ? 'Guru / Sekolah' : 'Sekolah / Humas',
                'is_school_wide'     => true,
            ];
        }

        // Ekstra di mana user adalah Ketua aktif, atau anggota aktif OSIS/MPK
        $memberships = ExtracurricularMember::with('extracurricular:id,name,unit_type,is_active')
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->get();

        foreach ($memberships as $m) {
            $extra = $m->extracurricular;
            if (! $extra || ! $extra->is_active) {
                continue;
            }
            $isOsis = $this->isOsisName((string) $extra->name) || $extra->unit_type === 'organisasi';
            if ($m->role === 'ketua' || $isOsis) {
                $options[] = [
                    'extracurricular_id' => $extra->id,
                    'label'              => $extra->name,
                    'is_school_wide'     => $isOsis,
                ];
            }
        }

        // Pembina ekstra (untuk guru)
        if ($isStaff) {
            $pembinaExtras = Extracurricular::where('is_active', true)
                ->where(function ($q) use ($user) {
                    $q->where('pembina_id', $user->id)
                        ->orWhereHas('teachers', fn ($t) => $t->where('users.id', $user->id));
                })
                ->orderBy('name')
                ->get(['id', 'name', 'unit_type']);

            $existingIds = collect($options)->pluck('extracurricular_id')->filter()->all();
            foreach ($pembinaExtras as $extra) {
                if (in_array($extra->id, $existingIds, true)) {
                    continue;
                }
                $options[] = [
                    'extracurricular_id' => $extra->id,
                    'label'              => $extra->name,
                    'is_school_wide'     => $this->isOsisName((string) $extra->name),
                ];
            }
        }

        return [
            'can_create'        => $isStaff || ! empty($options),
            'is_staff'          => $isStaff,
            'organizer_options' => $options,
        ];
    }

    private function isOsisName(string $name): bool
    {
        $upper = strtoupper(trim($name));
        return str_contains($upper, 'OSIS') || str_contains($upper, 'MPK');
    }
}
