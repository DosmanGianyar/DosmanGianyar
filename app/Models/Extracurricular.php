<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Extracurricular extends Model
{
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
            ->withTimestamps();
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'extracurricular_students', 'extracurricular_id', 'student_id')
            ->withPivot(['role', 'can_manage_content', 'content_managed_at', 'content_managed_by'])
            ->withTimestamps();
    }

    public function leaders(): BelongsToMany
    {
        return $this->students()->wherePivotIn('role', ['ketua', 'wakil_ketua']);
    }
}
