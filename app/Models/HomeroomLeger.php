<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HomeroomLeger extends Model
{
    protected $fillable = [
        'teacher_id',
        'homeroom_teacher_name',
        'school_class_id',
        'erapor_rombel_id',
        'class_name',
        'academic_year',
        'semester',
        'semester_id',
        'title',
        'source_filename',
        'source_type',
        'subjects_json',
        'rankings_json',
        'total_students',
        'tied_groups_count',
        'synced_at',
    ];

    protected $casts = [
        'subjects_json'     => 'array',
        'rankings_json'     => 'array',
        'total_students'    => 'integer',
        'tied_groups_count' => 'integer',
        'synced_at'         => 'datetime',
    ];

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }
}
