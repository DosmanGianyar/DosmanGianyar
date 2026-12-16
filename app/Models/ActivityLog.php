<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Log;

class ActivityLog extends Model
{
    public    $timestamps = false;
    protected $fillable   = ['user_id', 'action', 'subject_type', 'subject_id', 'changes', 'ip_address', 'user_agent', 'created_at'];
    protected $casts      = ['changes' => 'array', 'created_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(string $action, ?Model $subject = null, ?array $changes = null, ?int $userId = null): void
    {
        try {
            $req = request();
            $ua = $req ? (string) $req->userAgent() : '';
            $ua = $ua !== '' ? mb_substr($ua, 0, 255) : null;

            static::create([
                'user_id'      => $userId ?? auth()->id(),
                'action'       => $action,
                'subject_type' => $subject ? get_class($subject) : null,
                'subject_id'   => $subject?->getKey(),
                'changes'      => $changes,
                'ip_address'   => $req?->ip(),
                'user_agent'   => $ua,
                'created_at'   => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('ActivityLog record failed: ' . $e->getMessage());
        }
    }

    public static function actionLabels(): array
    {
        return [
            'login'                           => 'Login',
            'logout'                          => 'Logout',
            'permit_approve'                  => 'Setujui Izin/Sakit',
            'permit_reject'                   => 'Tolak Izin/Sakit',
            'forgot_attendance_approve'       => 'Setujui Lupa Absen',
            'forgot_attendance_reject'        => 'Tolak Lupa Absen',
            'early_checkout_approve'          => 'Setujui Pulang Awal',
            'early_checkout_reject'           => 'Tolak Pulang Awal',
            'achievement_approve'             => 'Setujui Prestasi',
            'achievement_revision'            => 'Minta Revisi Prestasi',
            'achievement_reject'              => 'Tolak Prestasi',
            'conduct_verify'                  => 'Verifikasi Disiplin',
            'conduct_reject'                  => 'Tolak Disiplin',
            'password_reset_approve'          => 'Setujui Reset Password',
            'password_reset_reject'           => 'Tolak Reset Password',
            'extra_member_approve'            => 'Setujui Anggota Ekstra',
            'extra_member_reject'             => 'Tolak Anggota Ekstra',
            'piket_duty_start'                => 'Mulai Shift Piket',
            'piket_duty_end'                  => 'Selesai Shift Piket',
            'piket_permit_approve'            => 'Piket: Setujui Izin/Sakit',
            'piket_permit_reject'             => 'Piket: Tolak Izin/Sakit',
            'piket_forgot_attendance_approve' => 'Piket: Setujui Lupa Absen',
            'piket_forgot_attendance_reject'  => 'Piket: Tolak Lupa Absen',
            'piket_early_checkout_approve'    => 'Piket: Setujui Pulang Awal',
            'piket_early_checkout_reject'     => 'Piket: Tolak Pulang Awal',
            'piket_late_verify'               => 'Piket: Verifikasi Terlambat',
            'piket_late_reject'               => 'Piket: Tolak Terlambat',
            'piket_dispensation_create'       => 'Piket: Buat Dispensasi',
            'piket_exit_pass_return'          => 'Piket: Siswa Kembali',
            'dapodik_sync'                    => 'Sinkron Dapodik',
            'import'                          => 'Import Data',
        ];
    }

    public static function authActions(): array
    {
        return ['login', 'logout', 'piket_duty_start', 'piket_duty_end'];
    }

    public static function verificationActions(): array
    {
        return [
            'permit_approve',
            'permit_reject',
            'forgot_attendance_approve',
            'forgot_attendance_reject',
            'early_checkout_approve',
            'early_checkout_reject',
            'achievement_approve',
            'achievement_revision',
            'achievement_reject',
            'conduct_verify',
            'conduct_reject',
            'password_reset_approve',
            'password_reset_reject',
            'extra_member_approve',
            'extra_member_reject',
            'piket_permit_approve',
            'piket_permit_reject',
            'piket_forgot_attendance_approve',
            'piket_forgot_attendance_reject',
            'piket_early_checkout_approve',
            'piket_early_checkout_reject',
            'piket_late_verify',
            'piket_late_reject',
        ];
    }

    public function actionLabel(): string
    {
        $labels = static::actionLabels();
        return $labels[$this->action] ?? ucwords(str_replace('_', ' ', (string) $this->action));
    }

    private function changesData(): array
    {
        $raw = $this->getAttribute('changes');
        return is_array($raw) ? $raw : [];
    }

    public function actorDisplayName(): string
    {
        $changes = $this->changesData();
        if (! empty($changes['piket_teacher_name'])) {
            return "{$changes['piket_teacher_name']} (Piket)";
        }

        return $this->user?->name ?? 'Sistem / Anonim';
    }

    public function channelKey(): string
    {
        $changes = $this->changesData();
        if (! empty($changes['channel'])) {
            return (string) $changes['channel'];
        }
        if (str_starts_with((string) $this->action, 'piket_')) {
            return 'piket';
        }
        return 'web';
    }

    public function channelLabel(): string
    {
        return match ($this->channelKey()) {
            'admin'    => 'Panel Admin',
            'web_guru' => 'Portal Guru',
            'web'      => 'Portal Web',
            'mobile'   => 'Aplikasi Mobile',
            'piket'    => 'Meja Piket',
            default    => 'Sistem',
        };
    }

    public function summaryText(): string
    {
        $changes = $this->changesData();
        if (! empty($changes['summary'])) {
            return (string) $changes['summary'];
        }

        $parts = [];
        if (! empty($changes['piket_teacher_name']) && empty($changes['teacher_name'])) {
            $parts[] = 'Guru: ' . $changes['piket_teacher_name'];
        }
        if (! empty($changes['teacher_name'])) {
            $parts[] = 'Guru: ' . $changes['teacher_name'];
        }
        if (! empty($changes['student_name'])) {
            $parts[] = 'Siswa: ' . $changes['student_name'];
        } elseif (! empty($changes['student_id'])) {
            $parts[] = 'Siswa ID #' . $changes['student_id'];
        }
        if (! empty($changes['class_name'])) {
            $parts[] = 'Kelas ' . $changes['class_name'];
        }
        if (! empty($changes['type'])) {
            $parts[] = 'Jenis: ' . $changes['type'];
        }
        if (! empty($changes['rejection_note'])) {
            $parts[] = 'Alasan: ' . $changes['rejection_note'];
        } elseif (! empty($changes['reviewer_note'])) {
            $parts[] = 'Catatan: ' . $changes['reviewer_note'];
        } elseif (! empty($changes['teacher_note'])) {
            $parts[] = 'Catatan: ' . $changes['teacher_note'];
        } elseif (! empty($changes['reason'])) {
            $parts[] = 'Alasan: ' . $changes['reason'];
        }

        if (! empty($parts)) {
            return implode(' · ', $parts);
        }

        if ($this->subject_type && $this->subject_id) {
            return class_basename($this->subject_type) . ' #' . $this->subject_id;
        }

        return '—';
    }
}
