<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Holiday extends Model
{
    protected $fillable = ['date', 'end_date', 'description', 'type', 'applies_to'];

    protected function casts(): array
    {
        return [
            'date'     => 'date',
            'end_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (Holiday $holiday) {
            static::purgeAlpaForHoliday($holiday);
        });
    }

    public function effectiveEndDate(): Carbon
    {
        return ($this->end_date && $this->end_date->gt($this->date))
            ? $this->end_date->copy()
            : $this->date->copy();
    }

    public function durationDays(): int
    {
        if (! $this->date) {
            return 1;
        }
        return (int) $this->date->copy()->startOfDay()->diffInDays($this->effectiveEndDate()->startOfDay()) + 1;
    }

    public function dateRangeLabel(): string
    {
        if (! $this->date) {
            return '—';
        }
        $startStr = $this->date->copy()->locale('id')->translatedFormat('d F Y');
        if ($this->end_date && $this->end_date->gt($this->date)) {
            $endStr = $this->end_date->copy()->locale('id')->translatedFormat('d F Y');
            return "{$startStr} s.d. {$endStr}";
        }
        return $startStr;
    }

    public function scopeCoveringDate($query, Carbon $date)
    {
        $ds = $date->toDateString();
        return $query->whereDate('date', '<=', $ds)
            ->whereRaw('COALESCE(end_date, date) >= ?', [$ds]);
    }

    public function scopeOverlappingRange($query, Carbon $start, Carbon $end)
    {
        $s = $start->toDateString();
        $e = $end->toDateString();
        return $query->whereDate('date', '<=', $e)
            ->whereRaw('COALESCE(end_date, date) >= ?', [$s]);
    }

    public static function purgeAlpaForHoliday(Holiday $holiday): void
    {
        if ($holiday->type !== 'libur' || ! $holiday->date) return;

        $startStr = $holiday->date->toDateString();
        $endStr   = $holiday->effectiveEndDate()->toDateString();

        $query = Attendance::whereBetween('date', [$startStr, $endStr])
            ->where('status', 'alpa');

        if ($holiday->applies_to === 'kelas_tertentu') {
            $classIds = $holiday->schoolClasses()->pluck('classes.id');
            if ($classIds->isNotEmpty()) {
                $studentIds = User::whereIn('class_id', $classIds)->pluck('id');
                $query->whereIn('user_id', $studentIds);
            }
        }

        $query->delete();
    }

    public function schoolClasses(): BelongsToMany
    {
        return $this->belongsToMany(SchoolClass::class, 'holiday_class', 'holiday_id', 'school_class_id')
            ->withTimestamps();
    }

    /**
     * Is the given date an off-day for the given class?
     * Weekend = off, UNLESS a sekolah_khusus entry overrides it for this class.
     * Weekday = off only if a libur entry applies to this class.
     */
    public static function isOffDayFor(Carbon $date, ?int $classId): bool
    {
        $setting = AttendanceSetting::forDay((int) $date->dayOfWeekIso);
        if ($setting && ! $setting->is_active) {
            return ! static::specialSchoolDayExistsFor($date, $classId);
        }
        return static::holidayExistsFor($date, $classId);
    }

    public static function holidayExistsFor(Carbon $date, ?int $classId): bool
    {
        return static::coveringDate($date)
            ->where('type', 'libur')
            ->where(fn ($q) => $q
                ->where('applies_to', 'semua')
                ->orWhere(fn ($q2) => $q2
                    ->where('applies_to', 'kelas_tertentu')
                    ->whereHas('schoolClasses', fn ($q3) => $q3->where('classes.id', $classId))
                )
            )
            ->exists();
    }

    public static function specialSchoolDayExistsFor(Carbon $date, ?int $classId): bool
    {
        return static::coveringDate($date)
            ->where('type', 'sekolah_khusus')
            ->where(fn ($q) => $q
                ->where('applies_to', 'semua')
                ->orWhere(fn ($q2) => $q2
                    ->where('applies_to', 'kelas_tertentu')
                    ->whereHas('schoolClasses', fn ($q3) => $q3->where('classes.id', $classId))
                )
            )
            ->exists();
    }

    /** Date => true map of libur days in range for this class. */
    public static function getHolidayDates(Carbon $start, Carbon $end, ?int $classId): array
    {
        $holidays = static::overlappingRange($start, $end)
            ->where('type', 'libur')
            ->where(fn ($q) => $q
                ->where('applies_to', 'semua')
                ->orWhere(fn ($q2) => $q2
                    ->where('applies_to', 'kelas_tertentu')
                    ->whereHas('schoolClasses', fn ($q3) => $q3->where('classes.id', $classId))
                )
            )
            ->get(['date', 'end_date']);

        return static::expandToDateMap($holidays, $start, $end);
    }

    /** Date => true map of sekolah_khusus days in range for this class. */
    public static function getSpecialSchoolDates(Carbon $start, Carbon $end, ?int $classId): array
    {
        $holidays = static::overlappingRange($start, $end)
            ->where('type', 'sekolah_khusus')
            ->where(fn ($q) => $q
                ->where('applies_to', 'semua')
                ->orWhere(fn ($q2) => $q2
                    ->where('applies_to', 'kelas_tertentu')
                    ->whereHas('schoolClasses', fn ($q3) => $q3->where('classes.id', $classId))
                )
            )
            ->get(['date', 'end_date']);

        return static::expandToDateMap($holidays, $start, $end);
    }

    protected static function expandToDateMap($holidays, Carbon $rangeStart, Carbon $rangeEnd): array
    {
        $map = [];
        $rStart = $rangeStart->copy()->startOfDay();
        $rEnd   = $rangeEnd->copy()->startOfDay();

        foreach ($holidays as $h) {
            if (! $h->date) {
                continue;
            }
            $hStart = $h->date->copy()->startOfDay();
            $hEnd   = $h->effectiveEndDate()->startOfDay();

            $from = $hStart->gt($rStart) ? $hStart : $rStart->copy();
            $to   = $hEnd->lt($rEnd) ? $hEnd : $rEnd->copy();

            for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                $map[$d->format('Y-m-d')] = true;
            }
        }

        return $map;
    }

    protected static ?array $cachedInactiveDays = null;

    /**
     * Get day_of_week (1=Monday ... 7=Sunday) list for days set as inactive in AttendanceSetting.
     */
    public static function getInactiveDaysOfWeek(): array
    {
        if (static::$cachedInactiveDays === null) {
            static::$cachedInactiveDays = AttendanceSetting::where('is_active', false)
                ->pluck('day_of_week')
                ->map(fn ($d) => (int) $d)
                ->all();
            if (empty(static::$cachedInactiveDays)) {
                static::$cachedInactiveDays = [7]; // Default Sunday as inactive if settings not initialized
            }
        }
        return static::$cachedInactiveDays;
    }

    /**
     * Is this day a school day based on pre-fetched maps and active attendance settings?
     * Use in bulk date-range loops to avoid per-day DB queries.
     */
    public static function isSchoolDay(Carbon $date, array $holidays, array $specialDays, ?array $inactiveDays = null): bool
    {
        $ds = $date->format('Y-m-d');
        $inactiveDays = $inactiveDays ?? static::getInactiveDaysOfWeek();
        $dayOfWeek = (int) $date->dayOfWeekIso;

        if (in_array($dayOfWeek, $inactiveDays, true)) {
            return isset($specialDays[$ds]);
        }

        return ! isset($holidays[$ds]);
    }
}
