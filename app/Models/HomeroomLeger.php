<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HomeroomLeger extends Model
{
    protected $fillable = [
        'teacher_id',
        'school_class_id',
        'class_name',
        'academic_year',
        'semester',
        'title',
        'source_filename',
        'subjects_json',
        'rankings_json',
        'total_students',
        'tied_groups_count',
    ];

    protected $casts = [
        'subjects_json'     => 'array',
        'rankings_json'     => 'array',
        'total_students'    => 'integer',
        'tied_groups_count' => 'integer',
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
