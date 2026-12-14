<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name', 'nickname', 'email', 'password', 'must_change_password', 'role', 'photo', 'phone',
        'nis', 'nisn', 'gender', 'class_id', 'parent_name', 'parent_phone', 'birth_date', 'birth_place', 'religion', 'citizenship',
        'child_order', 'siblings_count', 'step_siblings_count', 'foster_siblings_count', 'orphan_status', 'daily_language',
        'address', 'living_with', 'nip', 'nik', 'nuptk', 'teacher_code', 'subject',
        'employment_status', 'rank_grade', 'position', 'work_unit',
        'last_education', 'alma_mater', 'tmt_date', 'marital_status',
        'parent_relation', 'occupation', 'company_name', 'income_range',
        'device_id', 'device_locked_at', 'qr_code_token',
        'hobbies', 'aspirations', 'rt_rw', 'kelurahan', 'kecamatan', 'kabupaten',
        'residence_status', 'transportation', 'distance_km', 'travel_time_minutes',
        'blood_type', 'medical_history', 'physical_disability', 'height_cm', 'weight_kg',
        'prev_school_name', 'prev_sttb_no', 'prev_sttb_date', 'prev_study_duration',
        'transfer_from_school', 'transfer_reason', 'admission_grade', 'admission_class_group', 'admission_major', 'admission_date',
        'father_name', 'father_phone', 'father_job', 'father_birth_place', 'father_birth_date', 'father_religion', 'father_citizenship', 'father_education', 'father_income', 'father_address', 'father_status',
        'mother_name', 'mother_phone', 'mother_job', 'mother_birth_place', 'mother_birth_date', 'mother_religion', 'mother_citizenship', 'mother_education', 'mother_income', 'mother_address', 'mother_status',
        'guardian_name', 'guardian_phone', 'guardian_job', 'guardian_birth_place', 'guardian_birth_date', 'guardian_religion', 'guardian_citizenship', 'guardian_education', 'guardian_income', 'guardian_address', 'guardian_relation',
        'emergency_contact_name', 'emergency_contact_phone', 'emergency_contact_relation',
        'dapodik_id', 'dapodik_registrasi_id', 'no_kk', 'birth_certificate_no', 'postal_code',
        'home_latitude', 'home_longitude', 'special_needs', 'registration_type', 'curriculum', 'prev_exam_no',
        'is_kip_recipient', 'kip_number', 'kip_name', 'is_kps_recipient', 'kps_number', 'is_pip_eligible', 'pip_eligible_reason',
        'father_nik', 'mother_nik', 'guardian_nik', 'ptk_type', 'study_field',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at'     => 'datetime',
            'birth_date'            => 'date',
            'tmt_date'              => 'date',
            'prev_sttb_date'        => 'date',
            'admission_date'        => 'date',
            'father_birth_date'     => 'date',
            'mother_birth_date'     => 'date',
            'guardian_birth_date'   => 'date',
            'device_locked_at'      => 'datetime',
            'password'              => 'hashed',
            'must_change_password'  => 'boolean',
            'distance_km'           => 'float',
            'home_latitude'         => 'float',
            'home_longitude'        => 'float',
            'is_kip_recipient'      => 'boolean',
            'is_kps_recipient'      => 'boolean',
            'is_pip_eligible'       => 'boolean',
            'travel_time_minutes'   => 'integer',
            'height_cm'             => 'integer',
            'weight_kg'             => 'integer',
            'child_order'           => 'integer',
            'siblings_count'        => 'integer',
            'step_siblings_count'   => 'integer',
            'foster_siblings_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (empty($user->qr_code_token)) {
                $user->qr_code_token = (string) \Illuminate\Support\Str::uuid();
            }
            if (empty($user->password)) {
                $username = match (true) {
                    $user->isGuru() || $user->isPegawai()     => $user->nip ?: ($user->email ?: 'guru123'),
                    $user->isSiswa() || $user->isPengelola()  => $user->nisn ?: ($user->nis ?: ($user->email ?: 'siswa123')),
                    $user->isOrangtua()                       => $user->phone ?: 'orangtua123',
                    default                                   => $user->email ?: 'user123',
                };
                $user->password = $username;
                $user->must_change_password = true;
            }
        });

        static::saving(function (User $user) {
            if ($user->phone) {
                $user->phone = static::formatPhoneNumber($user->phone);
            }
            if ($user->parent_phone) {
                $user->parent_phone = static::formatPhoneNumber($user->parent_phone);
            }
        });

        static::saved(function (User $user) {
            if ($user->isSiswa() && ($user->wasRecentlyCreated || $user->wasChanged('parent_phone'))) {
                \App\Services\OrangtuaSyncService::resyncStudent($user);
            }

            if ($user->isSiswa() && $user->wasChanged('class_id')) {
                // Keluarkan siswa dari grup chat kelas lama
                $oldClassId = $user->getOriginal('class_id');
                if ($oldClassId) {
                    $oldGroupRoom = \App\Models\ChatRoom::where('school_class_id', $oldClassId)
                        ->where('type', 'class_group')
                        ->first();
                    if ($oldGroupRoom) {
                        \App\Models\ChatRoomParticipant::where('chat_room_id', $oldGroupRoom->id)
                            ->where('user_id', $user->id)
                            ->delete();
                    }
                }

                // Daftarkan ke grup kelas baru dan perbarui ruang konsultasi segitiga
                if ($user->class_id) {
                    $newClass = \App\Models\SchoolClass::find($user->class_id);
                    if ($newClass) {
                        $chatService = app(\App\Services\ChatService::class);
                        $chatService->getOrCreateClassGroupRoom($newClass);
                        $chatService->getOrCreateRoomForStudent($user, 'trio');
                    }
                }
            }

            if (! $user->wasRecentlyCreated && in_array($user->role, ['siswa', 'pengelola', 'guru', 'pegawai', 'admin_kesiswaan', 'admin_humas'], true)) {
                if ($user->wasChanged('password')) {
                    \App\Services\WebDosmanSyncNotifier::triggerAfterResponse([
                        'revoke_external_id' => (string) $user->id,
                        'reason' => 'password_changed',
                    ]);
                } elseif ($user->wasChanged(['name', 'nip', 'nisn', 'nis', 'email'])) {
                    \App\Services\WebDosmanSyncNotifier::triggerAfterResponse([
                        'reason' => 'user_identity_updated',
                    ]);
                }
            }
        });
    }

    public static function formatPhoneNumber(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $cleaned = preg_replace('/[^0-9]/', '', trim($phone));
        if (empty($cleaned)) {
            return null;
        }

        if (str_starts_with($cleaned, '62')) {
            $cleaned = '0' . substr($cleaned, 2);
        }

        $cleaned = ltrim($cleaned, '0');

        if (empty($cleaned)) {
            return null;
        }

        return '0' . $cleaned;
    }

    public function setPhoneAttribute(?string $value): void
    {
        $this->attributes['phone'] = static::formatPhoneNumber($value);
    }

    public function setParentPhoneAttribute(?string $value): void
    {
        $this->attributes['parent_phone'] = static::formatPhoneNumber($value);
    }

    public function setNipAttribute(?string $value): void
    {
        $this->attributes['nip'] = $value !== null ? preg_replace('/\s+/', '', trim($value)) : null;
    }

    // ─── Filament ────────────────────────────────────────────────────────────
    public function isPembinaEkstra(): bool
    {
        return Extracurricular::where('pembina_id', $this->id)
            ->orWhereHas('teachers', fn ($q) => $q->where('users.id', $this->id))
            ->exists();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (in_array($this->role, [
            'admin', 'admin_kesiswaan', 'admin_kurikulum', 'admin_sarpras', 'admin_humas', 'admin_perpustakaan', 'admin_prestasi', 'admin_reset_password',
        ])) {
            return true;
        }

        if ($this->role === 'guru' && $this->isPembinaEkstra()) {
            return true;
        }

        return false;
    }

    // ─── Role Helpers ────────────────────────────────────────────────────────
    public function isAdmin(): bool                { return $this->role === 'admin'; }
    public function isAdminKesiswaan(): bool       { return $this->role === 'admin_kesiswaan'; }
    public function isAdminResetPassword(): bool   { return $this->role === 'admin_reset_password'; }
    public function getQrTokenAttribute(): string
    {
        if (empty($this->attributes['qr_code_token'])) {
            $token = (string) \Illuminate\Support\Str::uuid();
            $this->attributes['qr_code_token'] = $token;
            if ($this->exists) {
                $this->saveQuietly();
            }
        }
        return $this->attributes['qr_code_token'];
    }

    /**
     * URL verifikasi keabsahan kartu pelajar resmi.
     * Secara cerdas menggunakan IP LAN mesin jika diakses via localhost/127.0.0.1
     * sehingga saat discan oleh kamera smartphone di jaringan Wi-Fi lokal, halaman langsung terbuka tanpa connection refused.
     */
    public function getStudentCardVerifyUrlAttribute(): string
    {
        $token = $this->qr_token;
        $request = request();

        if ($request && in_array($request->getHost(), ['localhost', '127.0.0.1'])) {
            $localIp = gethostbyname(gethostname());
            $port = $request->getPort();
            $scheme = $request->getScheme();
            $portStr = ($port && !in_array($port, [80, 443])) ? ":{$port}" : '';
            if ($localIp && $localIp !== '127.0.0.1') {
                return "{$scheme}://{$localIp}{$portStr}/verifikasi/kartu-pelajar/{$token}";
            }
        }

        return url('/verifikasi/kartu-pelajar/' . $token);
    }

    public function isGuru(): bool            { return $this->role === 'guru'; }
    public function isPiket(): bool           { return $this->role === 'piket'; }
    public function isPegawai(): bool         { return $this->role === 'pegawai'; }
    public function isGuruOrPegawai(): bool   { return in_array($this->role, ['guru', 'pegawai']); }
    public function isSiswa(): bool           { return in_array($this->role, ['siswa', 'pengelola', 'siswa_demo']); }
    public function isSiswaDemo(): bool       { return $this->role === 'siswa_demo'; }
    public function isPengelola(): bool       { return $this->role === 'pengelola'; }
    public function isOrangtua(): bool        { return $this->role === 'orangtua'; }

    /**
     * Ringkasan akumulasi riwayat presensi & pengajuan siswa (Lupa Absen direset setiap bulan, kuota 10x/bulan).
     */
    public function getAttendanceStatsSummary(?int $year = null, ?int $month = null): array
    {
        $studentId = $this->id;
        $monthlyForgot = \App\Models\ForgotAttendanceRequest::monthlySummaryForStudent($studentId, $year, $month);

        $sakitCount      = \App\Models\Attendance::where('user_id', $studentId)->where('status', 'sakit')->count();
        $izinCount       = \App\Models\Attendance::where('user_id', $studentId)->where('status', 'izin')->count();
        $dispensasiCount = \App\Models\Attendance::where('user_id', $studentId)->where('status', 'dispensasi')->count();

        return [
            'lupa_absen_total'     => $monthlyForgot['used'],
            'lupa_absen_approved'  => $monthlyForgot['approved'],
            'lupa_absen_limit'     => $monthlyForgot['limit'],
            'lupa_absen_remaining' => $monthlyForgot['remaining'],
            'sakit'                => $sakitCount,
            'izin'                 => $izinCount,
            'dispensasi'           => $dispensasiCount,
        ];
    }

    public function getAttendanceStatsBadgesHtml(): \Illuminate\Support\HtmlString
    {
        $stats = $this->getAttendanceStatsSummary();

        $html = '<div class="mt-0.5 font-sans">
            <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-purple-50 text-purple-700 border border-purple-200/60 text-[11px] font-semibold" title="Pengajuan Lupa Absen Bulan Ini (Maks. ' . $stats['lupa_absen_limit'] . 'x/bulan)">
                📊 Lupa Absen Bulan Ini: <strong class="ml-1">' . $stats['lupa_absen_total'] . '/' . $stats['lupa_absen_limit'] . 'x</strong> <span class="ml-1 text-[10px] text-purple-500 font-normal">(ACC: ' . $stats['lupa_absen_approved'] . ')</span>
            </span>
        </div>';

        return new \Illuminate\Support\HtmlString($html);
    }

    public function isBk(): bool
    {
        if ($this->role !== 'guru') return false;
        if (str_contains(strtolower($this->subject ?? ''), 'bk')) return true;
        try {
            return $this->subjects()->whereRaw('LOWER(name) LIKE ?', ['%bk%'])->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function dashboardRoute(): string
    {
        return match($this->role) {
            'admin',
            'admin_kesiswaan',
            'admin_kurikulum',
            'admin_sarpras',
            'admin_humas',
            'admin_perpustakaan',
            'admin_prestasi',
            'admin_reset_password' => '/admin',
            'piket'            => route('piket.dashboard'),
            'guru',
            'pegawai'          => route('guru.dashboard'),
            'siswa'            => route('siswa.dashboard'),
            'pengelola'        => route('siswa.dashboard'),
            'siswa_demo'       => route('siswa.dashboard'),
            'orangtua'         => route('orangtua.dashboard'),
            default            => '/',
        };
    }

    // ─── Device Lock (multi-device, maks 5) ──────────────────────────────────

    const MAX_DEVICES = 5;

    public function devices(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(UserDevice::class);
    }

    public function libraryVisits(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(LibraryVisit::class, 'student_id');
    }

    public function isDeviceRegistered(string $deviceId): bool
    {
        return $this->devices()->where('device_id', $deviceId)->exists();
    }

    public function deviceCount(): int
    {
        return $this->devices()->count();
    }

    /**
     * Daftarkan device baru (Single Active Device untuk semua role: Siswa, Guru, Pegawai, Orang Tua):
     * - Tidak dibatasi kuota 5 perangkat.
     * - Hanya boleh login di 1 perangkat aktif pada satu waktu.
     * - Jika berganti perangkat, perangkat lama otomatis dihapus & sesi perangkat lama otomatis ter-logout.
     */
    public function registerDevice(string $deviceId): bool
    {
        // Khusus akun demo reviewer Play Store: izinkan multi-device agar reviewer Google tidak saling menendang
        if (str_contains((string) $this->email, 'demo') || $this->role === 'siswa_demo' || $this->nisn === '0000000001') {
            $this->devices()->updateOrCreate(
                ['device_id' => $deviceId],
                ['last_login_at' => now()]
            );
            return true;
        }

        // Single Active Device untuk semua akun (Siswa, Guru, Pegawai, Orang Tua):
        // Hapus perangkat lain dan aktifkan hanya perangkat yang baru login ini.
        $this->devices()->where('device_id', '!=', $deviceId)->delete();
        $this->devices()->updateOrCreate(
            ['device_id' => $deviceId],
            ['last_login_at' => now()]
        );

        return true;
    }

    public function resetDevices(): void
    {
        $this->devices()->delete();
        $this->tokens()->delete();
    }

    public function hasDeviceLocked(): bool
    {
        return $this->devices()->exists();
    }

    // ─── Backward-compat (kolom lama di tabel users, tidak dipakai lagi) ─────

    /** @deprecated Gunakan registerDevice() */
    public function lockToDevice(string $deviceId): void
    {
        $this->registerDevice($deviceId);
    }

    /** @deprecated Gunakan resetDevices() */
    public function resetDevice(): void
    {
        $this->resetDevices();
    }

    // ─── Photo ───────────────────────────────────────────────────────────────
    public function getPhotoUrlAttribute(): ?string
    {
        if ($this->photo && trim($this->photo) !== '') {
            if (str_starts_with($this->photo, 'http://') || str_starts_with($this->photo, 'https://')) {
                return $this->photo;
            }
            return asset('storage/' . $this->photo);
        }
        return null;
    }

    public function getInitialsAttribute(): string
    {
        $words = array_values(array_filter(explode(' ', trim($this->name ?? ''))));
        if (empty($words)) {
            return 'S';
        }
        return strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice($words, 0, 2))));
    }

    public function getAngkatanAttribute(): ?string
    {
        $class = $this->schoolClass;
        if ($class) {
            $grade = (string) ($class->grade ?? '');
            $name  = (string) ($class->name ?? '');

            if ($grade === '10' || str_contains($name, 'X-') || str_starts_with($name, 'X ') || str_starts_with($name, '10') || preg_match('/^X\b/i', $name)) {
                return 'Angkatan 62';
            }

            if ($grade === '11' || str_contains($name, 'XI-') || str_starts_with($name, 'XI ') || str_starts_with($name, '11') || preg_match('/^XI\b/i', $name)) {
                return 'Angkatan 61';
            }

            if ($grade === '12' || str_contains($name, 'XII-') || str_starts_with($name, 'XII ') || str_starts_with($name, '12') || preg_match('/^XII\b/i', $name)) {
                return 'Angkatan 60';
            }
        }

        if ($this->nis && preg_match('/^(\d{2})/', $this->nis, $m)) {
            $yr = (int) $m[1];
            if ($yr === 25) return 'Angkatan 63';
            if ($yr === 24) return 'Angkatan 62';
            if ($yr === 23) return 'Angkatan 61';
            if ($yr === 22) return 'Angkatan 60';
            return 'Angkatan 20' . $yr;
        }

        return 'Angkatan 62';
    }

    // ─── Relations ───────────────────────────────────────────────────────────
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function homeroomClass(): HasOne
    {
        return $this->hasOne(SchoolClass::class, 'homeroom_teacher_id');
    }

    public function subjects(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'teacher_subjects', 'teacher_id', 'subject_id')
                    ->withTimestamps();
    }

    public function attendances(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function todayAttendance(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Attendance::class)->whereDate('date', today());
    }

    public function permits(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Permit::class, 'student_id');
    }

    public function exitPasses(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ExitPass::class, 'student_id');
    }

    public function conductLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ConductLog::class, 'student_id');
    }

    public function bkLogs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BkLog::class, 'student_id');
    }

    // Guru Wali: record penugasan (untuk siswa — mendapatkan guru wali)
    public function homeroomTeacherRecord(): HasOne
    {
        return $this->hasOne(StudentHomeroomTeacher::class, 'student_id');
    }

    // Guru Wali: daftar siswa yang diampu (untuk guru)
    public function waliStudents(): HasMany
    {
        return $this->hasMany(StudentHomeroomTeacher::class, 'teacher_id');
    }

    public function extracurricularsAsTeacher(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Extracurricular::class, 'extracurricular_teachers', 'teacher_id', 'extracurricular_id')
            ->withTimestamps();
    }

    public function extracurricularsAsStudent(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Extracurricular::class, 'extracurricular_students', 'student_id', 'extracurricular_id')
            ->withPivot(['role', 'can_manage_content', 'content_managed_at', 'content_managed_by'])
            ->withTimestamps();
    }

    /** Keanggotaan di ExtracurricularMember (tabel members yg baru) */
    public function memberExtracurriculars(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\ExtracurricularMember::class, 'user_id');
    }

    // Orangtua: daftar anak (untuk akun orangtua)
    public function children(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class, 'parent_students', 'parent_id', 'student_id')
                    ->withTimestamps();
    }

    // Siswa: daftar akun orangtua yang terhubung (untuk siswa)
    public function parentAccounts(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(User::class, 'parent_students', 'student_id', 'parent_id')
                    ->withTimestamps();
    }

    public function getPelanggaranCountAttribute(): int
    {
        return $this->conductLogs()
            ->where(function ($q) {
                $q->where('type', 'pelanggaran')
                  ->orWhereHas('category', fn ($c) => $c->where('type', 'pelanggaran'));
            })
            ->count();
    }
}
