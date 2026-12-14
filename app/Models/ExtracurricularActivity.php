<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExtracurricularActivity extends Model
{
    protected $fillable = [
        'extracurricular_id',
        'submitted_by',
        'title',
        'activity_type',
        'start_date',
        'end_date',
        'start_time',
        'end_time',
        'location',
        'description',
        'estimated_participants',
        'proposal_file',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_note',
    ];

    protected $casts = [
        'start_date'             => 'date',
        'end_date'               => 'date',
        'reviewed_at'            => 'datetime',
        'estimated_participants' => 'integer',
    ];

    public const ACTIVITY_TYPES = [
        'kemah'          => 'Kemah / Perkemahan',
        'lomba'          => 'Lomba / Kompetisi',
        'latihan_khusus' => 'Latihan Khusus / Gabungan',
        'bakti_sosial'   => 'Bakti Sosial / Pengabdian',
        'pelantikan'     => 'Pelantikan / LDKS',
        'kegiatan'       => 'Kegiatan Lainnya',
    ];

    public function extracurricular(): BelongsTo
    {
        return $this->belongsTo(Extracurricular::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function typeLabel(): string
    {
        return self::ACTIVITY_TYPES[$this->activity_type] ?? ucfirst((string) $this->activity_type);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending'  => 'Menunggu Izin',
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            default    => (string) $this->status,
        };
    }

    public function getProposalFileUrlAttribute(): ?string
    {
        if (! $this->proposal_file) {
            return null;
        }

        return str_starts_with($this->proposal_file, 'http')
            ? $this->proposal_file
            : asset('storage/' . ltrim($this->proposal_file, '/'));
    }
}
