<?php

namespace App\Models;

use App\Services\WebDosmanSyncNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Extracurricular extends Model
{
    public const MAX_CONTENT_MANAGERS = 3;

    protected $fillable = [
        'name',
        'unit_type',
        'contact_person',
        'description',
        'pembina_id',
        'logo',
        'max_members',
        'is_active',
    ];

    public function integrationUnitType(): string
    {
        if (($this->unit_type ?? null) === 'organisasi' || strcasecmp(trim((string) $this->name), 'OSIS') === 0) {
            return 'osis';
        }

        return 'ekstrakurikuler';
    }

    protected $casts = [
        'is_active'   => 'boolean',
        'max_members' => 'integer',
    ];

    // ─── Legacy & Filament Relations ──────────────────────────────────────────

    public function pembina(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pembina_id');
    }

    public function getPembinaListAttribute(): array
    {
        $names = $this->teachers->pluck('name')->filter()->values();
        if ($this->pembina && ! empty($this->pembina->name) && ! $names->contains($this->pembina->name)) {
            $names->prepend($this->pembina->name);
        }
        return $names->unique()->values()->all();
    }

    public function getPembinaNamesAttribute(): string
    {
        $list = $this->pembina_list;
        return count($list) > 0 ? implode(', ', $list) : '—';
    }

    public function isTeacherPembina(int $teacherId): bool
    {
        return $this->pembina_id === $teacherId || $this->teachers->contains('id', $teacherId);
    }

    public function members(): HasMany
    {
        return $this->hasMany(ExtracurricularMember::class, 'extracurricular_id');
    }

    public function activeMembers(): HasMany
    {
        return $this->members()->where('status', 'active');
    }

    public function pendingMembers(): HasMany
    {
        return $this->members()->whereIn('status', ['pending_join', 'pending_leave']);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ExtracurricularSession::class, 'extracurricular_id');
    }

    public function grades(): HasMany
    {
        return $this->hasMany(ExtracurricularGrade::class, 'extracurricular_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Cek apakah kuota anggota aktif sudah penuh.
     * null = tidak terbatas → selalu false.
     */
    public function isFull(): bool
    {
        if (is_null($this->max_members)) {
            return false;
        }
        return $this->activeMembers()->count() >= $this->max_members;
    }

    // ─── Multi-Pembina & Pengurus Relations ───────────────────────────────────

    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'extracurricular_teachers', 'extracurricular_id', 'teacher_id')
            ->withPivot(['position', 'division', 'period', 'sk_number'])
            ->withTimestamps();
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'extracurricular_students', 'extracurricular_id', 'student_id')
            ->withPivot(['role', 'position', 'division', 'period', 'sk_number', 'can_manage_content', 'content_managed_at', 'content_managed_by'])
            ->withTimestamps();
    }

    public function leaders(): BelongsToMany
    {
        return $this->students()->wherePivotIn('role', ['ketua', 'wakil_ketua']);
    }

    // ─── Ketua & Pengelola Konten Helpers ─────────────────────────────────────

    public function getKetuaUserIdAttribute(): ?int
    {
        $member = $this->relationLoaded('activeMembers')
            ? $this->activeMembers->firstWhere('role', 'ketua')
            : $this->activeMembers()->where('role', 'ketua')->first();

        if ($member) {
            return (int) $member->user_id;
        }

        $pivotLeader = $this->relationLoaded('students')
            ? $this->students->first(fn ($u) => ($u->pivot->role ?? null) === 'ketua')
            : $this->students()->wherePivot('role', 'ketua')->first();

        return $pivotLeader ? (int) $pivotLeader->id : null;
    }

    public function getKetuaNameAttribute(): string
    {
        $member = $this->relationLoaded('activeMembers')
            ? $this->activeMembers->firstWhere('role', 'ketua')
            : $this->activeMembers()->with('user:id,name')->where('role', 'ketua')->first();

        if ($member?->user?->name) {
            return filled($member->position)
                ? "{$member->user->name} ({$member->position})"
                : $member->user->name;
        }

        $pivotLeader = $this->relationLoaded('students')
            ? $this->students->first(fn ($u) => ($u->pivot->role ?? null) === 'ketua')
            : $this->students()->wherePivot('role', 'ketua')->first();

        if (! $pivotLeader?->name) {
            return '—';
        }

        $pivotPos = $pivotLeader->pivot->position ?? null;
        return filled($pivotPos)
            ? "{$pivotLeader->name} ({$pivotPos})"
            : $pivotLeader->name;
    }

    public function getContentManagerIdsAttribute(): array
    {
        $ids = collect();

        $activeMembers = $this->relationLoaded('activeMembers')
            ? $this->activeMembers
            : $this->activeMembers()->get();

        foreach ($activeMembers as $member) {
            if ($member->role === 'ketua' || (bool) $member->can_manage_content) {
                $ids->push((int) $member->user_id);
            }
        }

        $students = $this->relationLoaded('students')
            ? $this->students
            : $this->students()->get();

        foreach ($students as $student) {
            if (($student->pivot->role ?? null) === 'ketua' || (bool) ($student->pivot->can_manage_content ?? false)) {
                $ids->push((int) $student->id);
            }
        }

        return $ids->unique()->values()->all();
    }

    public function getContentManagerNamesAttribute(): string
    {
        $names = collect();

        $activeMembers = $this->relationLoaded('activeMembers')
            ? $this->activeMembers
            : $this->activeMembers()->with('user:id,name')->get();

        foreach ($activeMembers as $member) {
            if (($member->role === 'ketua' || (bool) $member->can_manage_content) && $member->user?->name) {
                $names->push($member->user->name);
            }
        }

        $students = $this->relationLoaded('students')
            ? $this->students
            : $this->students()->get();

        foreach ($students as $student) {
            if ((($student->pivot->role ?? null) === 'ketua' || (bool) ($student->pivot->can_manage_content ?? false)) && ! empty($student->name)) {
                $names->push($student->name);
            }
        }

        $unique = $names->unique()->values()->all();
        return count($unique) > 0 ? implode(', ', $unique) : '—';
    }

    public function syncLeadershipAndContentManagers(?int $ketuaUserId, array $contentManagerIds = [], ?int $actorId = null): void
    {
        $contentIds = collect($contentManagerIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0);

        if ($ketuaUserId) {
            $contentIds = collect([$ketuaUserId])->merge($contentIds);
        }

        $contentIds = $contentIds->unique()->take(self::MAX_CONTENT_MANAGERS)->values()->all();
        $now = now();
        $hasMemberContentCol = Schema::hasColumn('extracurricular_members', 'can_manage_content');
        $hasStudentContentCol = Schema::hasColumn('extracurricular_students', 'can_manage_content');

        // 1. Reset peran ketua lama pada extracurricular_members & extracurricular_students
        ExtracurricularMember::where('extracurricular_id', $this->id)
            ->where('role', 'ketua')
            ->when($ketuaUserId, fn ($q) => $q->where('user_id', '!=', $ketuaUserId))
            ->update(['role' => 'member']);

        if (Schema::hasTable('extracurricular_students')) {
            DB::table('extracurricular_students')
                ->where('extracurricular_id', $this->id)
                ->where('role', 'ketua')
                ->when($ketuaUserId, fn ($q) => $q->where('student_id', '!=', $ketuaUserId))
                ->update(['role' => 'anggota', 'updated_at' => $now]);
        }

        // 2. Cabut can_manage_content dari anggota yang tidak lagi menjadi pengelola konten / ketua
        if ($hasMemberContentCol) {
            ExtracurricularMember::where('extracurricular_id', $this->id)
                ->where('can_manage_content', true)
                ->when(! empty($contentIds), fn ($q) => $q->whereNotIn('user_id', $contentIds))
                ->update([
                    'can_manage_content' => false,
                    'content_managed_at' => $now,
                    'content_managed_by' => $actorId,
                ]);
        }

        if ($hasStudentContentCol) {
            DB::table('extracurricular_students')
                ->where('extracurricular_id', $this->id)
                ->where('can_manage_content', true)
                ->when(! empty($contentIds), fn ($q) => $q->whereNotIn('student_id', $contentIds))
                ->update([
                    'can_manage_content' => false,
                    'content_managed_at' => $now,
                    'content_managed_by' => $actorId,
                    'updated_at'         => $now,
                ]);
        }

        // 3. Tetapkan ketua & pengelola konten terpilih
        $allTargetUserIds = array_values(array_unique(array_merge(
            $ketuaUserId ? [$ketuaUserId] : [],
            $contentIds
        )));

        foreach ($allTargetUserIds as $uid) {
            $isKetua = $ketuaUserId === $uid;
            $memberPayload = [
                'role'        => $isKetua ? 'ketua' : 'member',
                'status'      => 'active',
                'approved_by' => $actorId,
                'approved_at' => $now,
            ];
            if ($hasMemberContentCol) {
                $memberPayload['can_manage_content'] = true;
                $memberPayload['content_managed_at'] = $now;
                $memberPayload['content_managed_by'] = $actorId;
            }

            ExtracurricularMember::updateOrCreate(
                ['extracurricular_id' => $this->id, 'user_id' => $uid],
                $memberPayload
            );

            if (Schema::hasTable('extracurricular_students')) {
                $pivotPayload = [
                    'role'       => $isKetua ? 'ketua' : 'anggota',
                    'updated_at' => $now,
                    'created_at' => $now,
                ];
                if ($hasStudentContentCol) {
                    $pivotPayload['can_manage_content'] = true;
                    $pivotPayload['content_managed_at'] = $now;
                    $pivotPayload['content_managed_by'] = $actorId;
                }

                DB::table('extracurricular_students')->updateOrInsert(
                    ['extracurricular_id' => $this->id, 'student_id' => $uid],
                    $pivotPayload
                );
            }
        }

        WebDosmanSyncNotifier::triggerAfterResponse(['reason' => 'extracurricular_managers_updated']);
    }
}
