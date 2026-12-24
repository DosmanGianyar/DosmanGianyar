<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AchievementEvent extends Model
{
    protected $fillable = [
        'name',
        'organizer',
        'field_category',
        'level',
        'curation_eligibility',
        'event_url',
        'juknis_file',
        'notes',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function achievements(): HasMany
    {
        return $this->hasMany(StudentAchievement::class, 'achievement_event_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function curationEligibilityLabel(): string
    {
        return match ($this->curation_eligibility) {
            'curated_simt'  => 'Terkurasi Resmi SIMT',
            'not_curatable' => 'Tidak Bisa Dikurasi',
            default         => 'Kandidat / Perlu Cek SIMT',
        };
    }

    public function curationEligibilityColor(): string
    {
        return match ($this->curation_eligibility) {
            'curated_simt'  => 'success',
            'not_curatable' => 'gray',
            default         => 'warning',
        };
    }

    public function levelLabel(): string
    {
        return match ($this->level) {
            'sekolah'       => 'Sekolah',
            'kabupaten'     => 'Kabupaten/Kota',
            'provinsi'      => 'Provinsi',
            'nasional'      => 'Nasional',
            'internasional' => 'Internasional',
            default         => ucfirst((string) $this->level),
        };
    }

    public function fieldCategoryLabel(): string
    {
        return match ($this->field_category) {
            'sains_riset'   => 'Sains & Riset',
            'olahraga'      => 'Olahraga',
            'seni_budaya'   => 'Seni & Budaya',
            'bahasa_debat'  => 'Bahasa & Debat',
            'keagamaan'     => 'Keagamaan',
            'akademik'      => 'Akademik',
            default         => 'Lainnya',
        };
    }
}
