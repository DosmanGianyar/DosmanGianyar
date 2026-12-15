<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class TeacherJournal extends Model
{
    public const MAX_PHOTOS = 2;

    protected $fillable = [
        'teacher_id', 'class_id', 'subject_id', 'tp_id',
        'date', 'period', 'period_end', 'learning_objectives',
        'material', 'activity', 'notes', 'photos',
    ];

    protected $casts = [
        'date'   => 'date',
        'photos' => 'array',
    ];

    /**
     * @return array<int, string>
     */
    public function photoPaths(): array
    {
        $raw = $this->photos;
        if (! is_array($raw)) {
            return [];
        }
        return array_values(array_slice(array_filter(array_map('strval', $raw)), 0, self::MAX_PHOTOS));
    }

    /**
     * @return array<int, string>
     */
    public function photoUrls(): array
    {
        return array_map(
            static fn (string $path): string => str_starts_with($path, 'http')
                ? $path
                : asset('storage/' . ltrim($path, '/')),
            $this->photoPaths()
        );
    }

    /**
     * @return array<int, array{path: string, url: string}>
     */
    public function photoItems(): array
    {
        return array_map(
            static fn (string $path): array => [
                'path' => $path,
                'url'  => str_starts_with($path, 'http')
                    ? $path
                    : asset('storage/' . ltrim($path, '/')),
            ],
            $this->photoPaths()
        );
    }

    public function teacher(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function schoolClass(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function subject(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function tp(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(TujuanPembelajaran::class, 'tp_id');
    }

    public function absences(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TeacherJournalAbsence::class, 'journal_id');
    }

    protected static function booted(): void
    {
        static::deleting(function (TeacherJournal $journal) {
            // 0. Clean up stored teaching photos
            foreach ($journal->photoPaths() as $path) {
                try {
                    if (! str_starts_with($path, 'http')) {
                        Storage::disk('public')->delete($path);
                    }
                } catch (\Throwable $e) {}
            }

            // 1. Delete absences
            try {
                $journal->absences()->delete();
            } catch (\Throwable $e) {}

            // 2. Cascade delete matching TeacherAttendance and SessionAttendance
            $dateStr = $journal->date ? $journal->date->format('Y-m-d') : null;
            if ($dateStr && $journal->class_id) {
                $pStart = (int) ($journal->period ?? 1);
                $pEnd   = (int) ($journal->period_end ?? $pStart);

                $teacherAtts = TeacherAttendance::where('class_id', $journal->class_id)
                    ->whereDate('date', $dateStr)
                    ->where(function ($q) use ($pStart, $pEnd) {
                        $q->whereBetween('period', [$pStart, $pEnd]);
                    })
                    ->get();

                foreach ($teacherAtts as $att) {
                    $att->sessionAttendances()->delete();
                    $att->deleteQuietly();
                }

                SessionAttendance::where('class_id', $journal->class_id)
                    ->whereDate('date', $dateStr)
                    ->whereBetween('period', [$pStart, $pEnd])
                    ->delete();
            }
        });
    }
}
