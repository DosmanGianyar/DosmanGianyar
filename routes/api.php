<?php

use App\Http\Controllers\Api\AchievementController;
use App\Http\Controllers\Api\AnnouncementController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ConductController;
use App\Http\Controllers\Api\EarlyCheckoutController;
use App\Http\Controllers\Api\CalendarEventController;
use App\Http\Controllers\Api\ExtracurricularController;
use App\Http\Controllers\Api\ForgotAttendanceController;
use App\Http\Controllers\Api\GradeController;
use App\Http\Controllers\Api\GuruExtracurricularController;
use App\Http\Controllers\Api\GuruLegerApiController;
use App\Http\Controllers\Api\GuruHomeroomCompetitionController;
use App\Http\Controllers\Api\GuruHomeroomExtracurricularController;
use App\Http\Controllers\Api\GuruHomeroomParentLoginController;
use App\Http\Controllers\Api\HomeroomConsultationController;
use App\Http\Controllers\Api\KesiswaanController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OrangtuaController;
use App\Http\Controllers\Api\PermitController;
use App\Http\Controllers\Api\SchoolRegulationController;
use App\Http\Controllers\Api\ShiftController;
use App\Http\Controllers\Api\GuruController;
use App\Http\Controllers\Api\GuruBkApiController;
use App\Http\Controllers\Api\GuruConductApiController;
use App\Http\Controllers\Api\GuruGradeApiController;
use App\Http\Controllers\Api\GuruJournalController;
use App\Http\Controllers\Api\GuruTpController;
use App\Http\Controllers\Api\GuruSarprasApiController;
use App\Http\Controllers\Api\GuruHomeroomConsultationApiController;
use App\Http\Controllers\Api\BkConsultationController;
use App\Http\Controllers\Api\GuruBkConsultationApiController;
use App\Http\Controllers\Api\GuruTeachingSessionController;
use App\Http\Controllers\Api\TeacherAttendanceController;
use App\Http\Controllers\Api\SiswaVotingApiController;
use App\Http\Controllers\Api\SiswaSarprasApiController;
use App\Http\Controllers\Api\SiswaLibraryApiController;
use App\Http\Controllers\Api\ChatApiController;
use App\Http\Controllers\Api\GalleryApiController;
use App\Http\Controllers\Api\WebDosmanIntegrationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — SIMS Flutter App
|--------------------------------------------------------------------------
| Prefix otomatis: /api/v1/...
| Auth: Laravel Sanctum (Bearer token)
| Device validation: X-Device-ID header (middleware device.lock)
*/

Route::prefix('v1')->group(function () {

    // ── Public ────────────────────────────────────────────────────────────
    Route::get('/app/version',           [AuthController::class, 'appVersion']);
    Route::post('/auth/login',           [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:6,1');
    Route::get('/guru/homeroom/extracurriculars/{class}/pdf', [GuruHomeroomExtracurricularController::class, 'pdf'])
        ->name('api.guru.homeroom-extracurriculars.pdf')
        ->middleware('signed');
    Route::get('/guru/homeroom/parent-logins/{class}/pdf', [GuruHomeroomParentLoginController::class, 'pdf'])
        ->name('api.guru.homeroom-parent-logins.pdf')
        ->middleware('signed');
    Route::get('/guru/teaching-sessions/activity-recap/pdf', [GuruTeachingSessionController::class, 'activityRecapPdf'])
        ->name('api.guru.teaching-sessions.activity-recap.pdf')
        ->middleware('signed');

    // ── Protected ─────────────────────────────────────────────────────────
    Route::middleware('auth:sanctum')->group(function () {

        Route::post('/auth/logout',             [AuthController::class, 'logout']);
        Route::get('/auth/me',                  [AuthController::class, 'me']);
        Route::put('/auth/profile',             [AuthController::class, 'updateProfile']);
        Route::put('/auth/email',               [AuthController::class, 'updateEmail']);
        Route::post('/auth/profile/photo',      [AuthController::class, 'updatePhoto']);
        Route::put('/auth/change-password',     [AuthController::class, 'changePassword'])->middleware('throttle:10,1');

        // Semua route di bawah ini wajib menyertakan X-Device-ID yang cocok
        Route::middleware('device.lock')->group(function () {

            // Shift & lokasi aktif (geofence data + server time)
            Route::get('/shifts/active', [ShiftController::class, 'active']);

            // Presensi
            Route::get('/attendance/status',   [AttendanceController::class, 'status']);
            Route::post('/attendance/checkin',  [AttendanceController::class, 'checkIn']);
            Route::post('/attendance/checkout', [AttendanceController::class, 'checkOut']);
            Route::get('/attendance/history',   [AttendanceController::class, 'history']);

            // Notifikasi
            Route::get('/notifications',              [NotificationController::class, 'index']);
            Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
            Route::post('/notifications/{id}/read',   [NotificationController::class, 'markRead']);
            Route::post('/notifications/read-all',    [NotificationController::class, 'markAllRead']);
            Route::post('/fcm-token',                 [\App\Http\Controllers\Api\FcmTokenController::class, 'store']);
            Route::delete('/fcm-token',               [\App\Http\Controllers\Api\FcmTokenController::class, 'destroy']);
            Route::post('/fcm-token/test',            [\App\Http\Controllers\Api\FcmTokenController::class, 'test']);

            // Pengumuman
            Route::get('/announcements/popup',  [AnnouncementController::class, 'popup']);
            Route::get('/announcements',        [AnnouncementController::class, 'index']);
            Route::get('/announcements/all',    [AnnouncementController::class, 'all']);
            Route::get('/announcements/{id}',   [AnnouncementController::class, 'show']);

            // Tata Tertib Sekolah
            Route::get('/school-regulations', [SchoolRegulationController::class, 'index']);

            // Ekstrakurikuler
            Route::get('/extracurriculars',         [ExtracurricularController::class, 'index']);
            Route::get('/extracurriculars/my',      [ExtracurricularController::class, 'myExtras']);
            Route::post('/extracurriculars/{extracurricular}/join',  [ExtracurricularController::class, 'join']);
            Route::post('/extracurriculars/{extracurricular}/leave', [ExtracurricularController::class, 'leave']);

            // Izin / Sakit / Dispensasi
            Route::get('/permits',        [PermitController::class, 'index']);
            Route::post('/permits',       [PermitController::class, 'store']);
            Route::delete('/permits/{id}',[PermitController::class, 'destroy']);

            // Lupa Absen
            Route::get('/forgot-attendance',         [ForgotAttendanceController::class, 'index']);
            Route::post('/forgot-attendance',        [ForgotAttendanceController::class, 'store']);
            Route::delete('/forgot-attendance/{id}', [ForgotAttendanceController::class, 'destroy']);

            // Izin Pulang Lebih Awal
            Route::get('/early-checkout',         [EarlyCheckoutController::class, 'index']);
            Route::post('/early-checkout',        [EarlyCheckoutController::class, 'store']);
            Route::delete('/early-checkout/{id}', [EarlyCheckoutController::class, 'destroy']);

            // Pelanggaran & Poin
            Route::get('/conduct', [ConductController::class, 'index']);
            Route::post('/conduct/self-report', [ConductController::class, 'storeSelfReport']);
            Route::put('/conduct/self-report/{id}', [ConductController::class, 'updateSelfReport']);
            Route::delete('/conduct/self-report/{id}', [ConductController::class, 'destroySelfReport']);

            // Prestasi
            Route::get('/achievement-categories', [AchievementController::class, 'categories']);
            Route::get('/achievements/categories', [AchievementController::class, 'categories']);
            Route::get('/achievements',                          [AchievementController::class, 'index']);
            Route::post('/achievements',                         [AchievementController::class, 'store']);
            Route::post('/achievements/{achievement}/supplement', [AchievementController::class, 'supplement']);
            Route::get('/students/search',         [AchievementController::class, 'searchStudents'])->middleware('throttle:60,1');

            // Nilai / Rapor
            Route::get('/grades',         [GradeController::class, 'index']);
            Route::get('/grades/summary', [GradeController::class, 'summary']);

            // Absensi Guru Mengajar (untuk siswa)
            Route::get('/teacher-attendance', [TeacherAttendanceController::class, 'index']);

            // E-Voting Siswa
            Route::get('/siswa/voting',             [SiswaVotingApiController::class, 'index']);
            Route::get('/siswa/voting/{id}',        [SiswaVotingApiController::class, 'show']);
            Route::post('/siswa/voting/{id}/vote',  [SiswaVotingApiController::class, 'vote']);

            // Sarpras Siswa
            Route::get('/siswa/sarpras/summary',        [SiswaSarprasApiController::class, 'summary']);
            Route::get('/siswa/sarpras/catalog',        [SiswaSarprasApiController::class, 'catalog']);
            Route::get('/siswa/sarpras/loans',              [SiswaSarprasApiController::class, 'myLoans']);
            Route::post('/siswa/sarpras/loans',             [SiswaSarprasApiController::class, 'storeLoan']);
            Route::post('/siswa/sarpras/loans/{id}/return', [SiswaSarprasApiController::class, 'returnLoan']);
            Route::get('/siswa/sarpras/damage-reports', [SiswaSarprasApiController::class, 'myDamageReports']);
            Route::post('/siswa/sarpras/damage-reports',[SiswaSarprasApiController::class, 'storeDamageReport']);

            // Perpustakaan Siswa
            Route::get('/siswa/library/summary',        [SiswaLibraryApiController::class, 'summary']);
            Route::get('/siswa/library/catalog',        [SiswaLibraryApiController::class, 'catalog']);
            Route::get('/siswa/library/loans',          [SiswaLibraryApiController::class, 'loans']);
            Route::post('/siswa/library/loans',         [SiswaLibraryApiController::class, 'storeLoan']);
            Route::get('/siswa/library/visits',         [SiswaLibraryApiController::class, 'visits']);
            Route::post('/siswa/library/visits',        [SiswaLibraryApiController::class, 'storeVisit']);
            Route::get('/siswa/library/clearance',      [SiswaLibraryApiController::class, 'clearanceCard']);

            // Guru (wajib role guru/staff/admin/piket)
            Route::middleware('role:guru,admin,superadmin,admin_kesiswaan,admin_kurikulum,admin_prestasi,pegawai,piket')->group(function () {
                Route::get('/guru/dashboard',                                 [GuruController::class, 'dashboard']);
                Route::get('/guru/layanan',                                   [GuruController::class, 'layanan']);
                Route::get('/guru/achievements',                              [GuruController::class, 'binaanAchievements']);
                Route::get('/guru/classes',                                   [GuruController::class, 'classes']);
                Route::get('/guru/attendance/daily',                          [GuruController::class, 'attendanceDaily']);
                Route::get('/guru/attendance/rekap',                          [GuruController::class, 'attendanceRekap']);
                Route::get('/guru/permits',                                   [GuruController::class, 'permits']);
                Route::post('/guru/permits/{permit}/approve',                 [GuruController::class, 'approvePermit']);
                Route::post('/guru/permits/{permit}/reject',                  [GuruController::class, 'rejectPermit']);
                Route::get('/guru/forgot-attendance',                         [GuruController::class, 'forgotAttendance']);
                Route::post('/guru/forgot-attendance/{forgotAttendance}/approve', [GuruController::class, 'approveForgotAttendance']);
                Route::post('/guru/forgot-attendance/{forgotAttendance}/reject',  [GuruController::class, 'rejectForgotAttendance']);
                Route::get('/guru/early-checkouts',                           [GuruController::class, 'earlyCheckouts']);
                Route::post('/guru/early-checkouts/{earlyCheckout}/approve',  [GuruController::class, 'approveEarlyCheckout']);
                Route::post('/guru/early-checkouts/{earlyCheckout}/reject',   [GuruController::class, 'rejectEarlyCheckout']);
                
                // Ekstrakurikuler Pembina
                Route::get('/guru/extracurriculars',                                     [GuruExtracurricularController::class, 'index']);
                Route::get('/guru/extracurriculars/pending-members',                     [GuruController::class, 'pendingExtracurricularMembers']);
                Route::post('/guru/extracurriculars/members/{id}/approve',               [GuruController::class, 'approveExtracurricularMember']);
                Route::post('/guru/extracurriculars/members/{id}/reject',                [GuruController::class, 'rejectExtracurricularMember']);
                Route::get('/guru/extracurriculars/{extracurricular}/members',           [GuruExtracurricularController::class, 'members']);
                Route::get('/guru/extracurriculars/{extracurricular}/members-pdf-url',   [GuruExtracurricularController::class, 'membersPdfUrl']);
                Route::get('/guru/extracurriculars/{extracurricular}/grades',            [GuruExtracurricularController::class, 'grades']);
                Route::post('/guru/extracurriculars/{extracurricular}/grades/batch',     [GuruExtracurricularController::class, 'saveGradesBatch']);
                Route::get('/guru/extracurriculars/{extracurricular}/grades-pdf-url',    [GuruExtracurricularController::class, 'gradesPdfUrl']);
                Route::get('/guru/extracurriculars/{extracurricular}/journals',          [GuruExtracurricularController::class, 'journals']);
                Route::post('/guru/extracurriculars/{extracurricular}/journals',         [GuruExtracurricularController::class, 'storeJournal']);
                Route::get('/guru/extracurricular-journals/{session}',                   [GuruExtracurricularController::class, 'showJournal']);
                Route::put('/guru/extracurricular-journals/{session}',                   [GuruExtracurricularController::class, 'updateJournal']);
                Route::post('/guru/extracurricular-journals/{session}/update',           [GuruExtracurricularController::class, 'updateJournal']);
                Route::post('/guru/extracurricular-journals/{session}/attendance',       [GuruExtracurricularController::class, 'saveAttendance']);
                Route::match(['delete', 'post'], '/guru/extracurricular-journals/{session}/delete', [GuruExtracurricularController::class, 'destroyJournal']);
                Route::delete('/guru/extracurricular-journals/{session}',                [GuruExtracurricularController::class, 'destroyJournal']);
                Route::get('/guru/conduct',                                   [GuruController::class, 'conduct']);

                // Guru Conduct API (catat pelanggaran & prestasi)
                Route::get('/guru/conduct-categories',                        [GuruConductApiController::class, 'categories']);
                Route::get('/guru/conduct-classes',                           [GuruConductApiController::class, 'classes']);
                Route::get('/guru/conduct-students',                          [GuruConductApiController::class, 'students']);
                Route::post('/guru/conduct-scan-lookup',                      [GuruConductApiController::class, 'scanLookup']);
                Route::post('/guru/conduct-logs',                             [GuruConductApiController::class, 'store']);
                Route::get('/guru/conduct-history',                           [GuruConductApiController::class, 'history']);
                Route::get('/guru/conduct-self-reports',                      [GuruConductApiController::class, 'selfReports']);
                Route::post('/guru/conduct-self-reports/{id}/verify',         [GuruConductApiController::class, 'verifySelfReport']);
                Route::post('/guru/conduct-self-reports/{id}/reject',         [GuruConductApiController::class, 'rejectSelfReport']);
                Route::delete('/guru/conduct-self-reports/{id}',              [GuruConductApiController::class, 'destroySelfReport']);

                // Guru Teaching Session (absensi mengajar per sesi)
                Route::get('/guru/teaching-classes',                          [GuruTeachingSessionController::class, 'classes']);
                Route::get('/guru/teaching-sessions',                         [GuruTeachingSessionController::class, 'index']);
                Route::get('/guru/teaching-sessions/occupied-periods',       [GuruTeachingSessionController::class, 'occupiedPeriods']);
                Route::post('/guru/teaching-sessions',                        [GuruTeachingSessionController::class, 'store']);
                Route::get('/guru/teaching-sessions/export',                  [GuruTeachingSessionController::class, 'export']);
                Route::get('/guru/teaching-sessions/activity-recap',          [GuruTeachingSessionController::class, 'activityRecap']);
                Route::get('/guru/teaching-sessions/class-students/{classId}',[GuruTeachingSessionController::class, 'classStudents']);
                Route::post('/guru/teaching-sessions/delete-session',         [GuruTeachingSessionController::class, 'destroyPost']);
                Route::get('/guru/teaching-sessions/{id}',                    [GuruTeachingSessionController::class, 'show'])->where('id', '[0-9]+');
                Route::post('/guru/teaching-sessions/{id}/update',            [GuruTeachingSessionController::class, 'update'])->where('id', '[0-9]+');
                Route::put('/guru/teaching-sessions/{id}',                    [GuruTeachingSessionController::class, 'update'])->where('id', '[0-9]+');
                Route::post('/guru/teaching-sessions/{id}/photos',            [GuruTeachingSessionController::class, 'uploadPhotos'])->where('id', '[0-9]+');
                Route::match(['delete', 'post'], '/guru/teaching-sessions/{id}/photos/delete', [GuruTeachingSessionController::class, 'deletePhoto'])->where('id', '[0-9]+');
                Route::delete('/guru/teaching-sessions/{id}/photos',          [GuruTeachingSessionController::class, 'deletePhoto'])->where('id', '[0-9]+');
                Route::match(['delete', 'post'], '/guru/teaching-sessions/{id}/delete', [GuruTeachingSessionController::class, 'destroy'])->where('id', '[0-9]+');
                Route::match(['delete', 'post'], '/guru/teaching-sessions/{id}',        [GuruTeachingSessionController::class, 'destroy'])->where('id', '[0-9]+');

                // Tujuan Pembelajaran (TP) — master data per guru
                Route::get('/guru/tp',                                        [GuruTpController::class, 'index']);
                Route::post('/guru/tp',                                       [GuruTpController::class, 'store']);
                Route::put('/guru/tp/{id}',                                   [GuruTpController::class, 'update'])->where('id', '[0-9]+');
                Route::patch('/guru/tp/{id}/toggle',                          [GuruTpController::class, 'toggle'])->where('id', '[0-9]+');
                Route::delete('/guru/tp/{id}',                                [GuruTpController::class, 'destroy'])->where('id', '[0-9]+');

                // Jurnal Guru
                Route::get('/guru/journals',                                  [GuruJournalController::class, 'index']);
                Route::post('/guru/journals',                                 [GuruJournalController::class, 'store']);
                Route::post('/guru/journals/delete-journal',                 [GuruJournalController::class, 'destroyPost']);
                Route::get('/guru/journals/class-students/{classId}',         [GuruJournalController::class, 'classStudents'])->where('classId', '[0-9]+');
                Route::get('/guru/journals/{id}',                             [GuruJournalController::class, 'show'])->where('id', '[0-9]+');
                Route::put('/guru/journals/{id}',                             [GuruJournalController::class, 'update'])->where('id', '[0-9]+');
                Route::post('/guru/journals/{id}/update',                     [GuruJournalController::class, 'update'])->where('id', '[0-9]+');
                Route::post('/guru/journals/{id}/photos',                     [GuruJournalController::class, 'uploadPhotos'])->where('id', '[0-9]+');
                Route::match(['delete', 'post'], '/guru/journals/{id}/photos/delete', [GuruJournalController::class, 'deletePhoto'])->where('id', '[0-9]+');
                Route::delete('/guru/journals/{id}/photos',                   [GuruJournalController::class, 'deletePhoto'])->where('id', '[0-9]+');
                Route::match(['delete', 'post'], '/guru/journals/{id}/delete',[GuruJournalController::class, 'destroy'])->where('id', '[0-9]+');
                Route::match(['delete', 'post'], '/guru/journals/{id}',       [GuruJournalController::class, 'destroy'])->where('id', '[0-9]+');

                // Input Nilai Guru
                Route::get('/guru/grades/classes',                    [GuruGradeApiController::class, 'classes']);
                Route::get('/guru/grades/subjects',                   [GuruGradeApiController::class, 'subjects']);
                Route::get('/guru/grades/export',                     [GuruGradeApiController::class, 'export']);
                Route::get('/guru/grades',                            [GuruGradeApiController::class, 'index']);
                Route::post('/guru/grades/batch',                     [GuruGradeApiController::class, 'storeBatch']);
                Route::post('/guru/grades',                           [GuruGradeApiController::class, 'store']);
                Route::delete('/guru/grades/{id}',                    [GuruGradeApiController::class, 'destroy']);

                // Jurnal Bimbingan Guru Wali (Homeroom Consultation — sisi guru)
                Route::get('/guru/homeroom-consultations',                        [GuruHomeroomConsultationApiController::class, 'index']);
                Route::patch('/guru/homeroom-consultations/{id}/schedule',        [GuruHomeroomConsultationApiController::class, 'schedule']);
                Route::patch('/guru/homeroom-consultations/{id}/complete',        [GuruHomeroomConsultationApiController::class, 'complete']);
                Route::patch('/guru/homeroom-consultations/{id}/cancel',          [GuruHomeroomConsultationApiController::class, 'cancel']);

                // BK (Bimbingan Konseling) Guru
                Route::get('/guru/bk/classes',                        [GuruBkApiController::class, 'classes']);
                Route::get('/guru/bk/students',                       [GuruBkApiController::class, 'students']);
                Route::get('/guru/bk',                                [GuruBkApiController::class, 'index']);
                Route::post('/guru/bk',                               [GuruBkApiController::class, 'store']);

                // Sarpras Guru
                Route::get('/guru/sarpras/stats',                     [GuruSarprasApiController::class, 'stats']);
                Route::get('/guru/sarpras/categories',                [GuruSarprasApiController::class, 'categories']);
                Route::get('/guru/sarpras/assets',                    [GuruSarprasApiController::class, 'assets']);
                Route::get('/guru/sarpras/damage',                    [GuruSarprasApiController::class, 'damage']);
                Route::post('/guru/sarpras/damage',                   [GuruSarprasApiController::class, 'storeDamage']);
                Route::get('/guru/sarpras/loans',                     [GuruSarprasApiController::class, 'loans']);
                Route::post('/guru/sarpras/loans',                    [GuruSarprasApiController::class, 'storeLoan']);
                Route::patch('/guru/sarpras/loans/{id}/return',       [GuruSarprasApiController::class, 'returnLoan']);
                Route::post('/guru/sarpras/loans/{id}/return',        [GuruSarprasApiController::class, 'returnLoan']);

                // Laporan Wali Kelas — Upload Leger e-Rapor & Ranking Otomatis
                Route::get('/guru/leger',                             [GuruLegerApiController::class, 'index']);
                Route::post('/guru/leger/upload',                     [GuruLegerApiController::class, 'upload']);
                Route::get('/guru/leger/{leger}',                     [GuruLegerApiController::class, 'show']);
                Route::delete('/guru/leger/{leger}',                  [GuruLegerApiController::class, 'destroy']);

                // Daftar Ekstrakurikuler Siswa Kelas Wali
                Route::get('/guru/homeroom/extracurriculars',         [GuruHomeroomExtracurricularController::class, 'index']);
                // Status Login Akun Orang Tua Kelas Wali
                Route::get('/guru/homeroom/parent-logins',            [GuruHomeroomParentLoginController::class, 'index']);
                // Pantauan Program 1 Siswa 1 Kompetisi Kelas Wali
                Route::get('/guru/homeroom/competitions',             [GuruHomeroomCompetitionController::class, 'index']);
            });

            // Kesiswaan Summary
            Route::get('/kesiswaan/summary', [KesiswaanController::class, 'summary']);

            // Bimbingan Guru Wali (siswa)
            Route::get('/homeroom-consultations',               [HomeroomConsultationController::class, 'index']);
            Route::post('/homeroom-consultations',              [HomeroomConsultationController::class, 'store']);
            Route::patch('/homeroom-consultations/{id}/cancel', [HomeroomConsultationController::class, 'cancel']);
            Route::get('/siswa/guru-wali',                      [HomeroomConsultationController::class, 'guruWali']);

            // Bimbingan BK (siswa)
            Route::get('/bk-consultations',                          [BkConsultationController::class, 'index']);
            Route::post('/bk-consultations',                         [BkConsultationController::class, 'store']);
            Route::patch('/bk-consultations/{id}/cancel',            [BkConsultationController::class, 'cancel']);
            Route::patch('/bk-consultations/{id}/change-teacher',    [BkConsultationController::class, 'changeTeacher']);

            // Bimbingan BK (guru BK)
            Route::middleware('role:guru,admin,superadmin,admin_kesiswaan,admin_kurikulum,admin_prestasi,pegawai,piket')->group(function () {
                Route::get('/guru/bk-consultations',                          [GuruBkConsultationApiController::class, 'index']);
                Route::patch('/guru/bk-consultations/{id}/schedule',          [GuruBkConsultationApiController::class, 'schedule']);
                Route::patch('/guru/bk-consultations/{id}/complete',          [GuruBkConsultationApiController::class, 'complete']);
                Route::patch('/guru/bk-consultations/{id}/cancel',            [GuruBkConsultationApiController::class, 'cancel']);
            });

            // Orangtua (read-only: data anak sendiri)
            Route::prefix('orangtua')->middleware('role:orangtua')->group(function () {
                Route::get('/children',     [OrangtuaController::class, 'children']);
                Route::get('/attendance',   [OrangtuaController::class, 'attendance']);
                Route::get('/conduct',      [OrangtuaController::class, 'conduct']);
                Route::get('/achievements', [OrangtuaController::class, 'achievements']);
                Route::post('/mark-seen',   [OrangtuaController::class, 'markSeen']);
            });

            // Sesi Ekstrakurikuler
            Route::get('/extracurricular-sessions',                          [ExtracurricularController::class, 'sessions']);
            Route::post('/extracurricular-sessions',                         [ExtracurricularController::class, 'createSession']);
            Route::get('/extracurricular-sessions/{session}',                [ExtracurricularController::class, 'sessionDetail']);
            Route::post('/extracurricular-sessions/{session}/toggle-open',   [ExtracurricularController::class, 'toggleOpen']);
            Route::post('/extracurricular-sessions/{session}/mark',          [ExtracurricularController::class, 'markAttendance']);

            // Perijinan & Jadwal Kegiatan Ekstra (Kemah, Lomba, dll.)
            Route::get('/extracurricular-activities',                        [ExtracurricularController::class, 'activities']);
            Route::post('/extracurricular-activities',                       [ExtracurricularController::class, 'storeActivity']);
            Route::delete('/extracurricular-activities/{activity}',          [ExtracurricularController::class, 'deleteActivity']);

            // Kalender Kegiatan Sekolah & Ekstrakurikuler (+ Auto Notifikasi)
            Route::get('/calendar-events',                                   [CalendarEventController::class, 'index']);
            Route::post('/calendar-events',                                  [CalendarEventController::class, 'store']);
            Route::delete('/calendar-events/{event}',                        [CalendarEventController::class, 'destroy']);

            // Chat Konsultasi Segitiga (Siswa, Orang Tua, Wali Kelas)
            Route::prefix('chat')->group(function () {
                Route::get('/rooms',                     [ChatApiController::class, 'rooms']);
                Route::get('/rooms/{room}',              [ChatApiController::class, 'show']);
                Route::get('/rooms/{room}/messages',     [ChatApiController::class, 'messages']);
                Route::post('/rooms/{room}/send',        [ChatApiController::class, 'send']);
                Route::delete('/messages/{message}',     [ChatApiController::class, 'deleteMessage']);
                Route::get('/unread-count',              [ChatApiController::class, 'unreadCount']);
            });

            // Dokumentasi & Galeri Kegiatan (Synology Data Sekolah)
            Route::get('/galleries',                             [GalleryApiController::class, 'index']);
            Route::get('/galleries/{gallery}',                   [GalleryApiController::class, 'show']);
            Route::post('/galleries/{gallery}/photos',           [GalleryApiController::class, 'storePhotos'])->middleware('throttle:20,1');
            Route::delete('/galleries/{gallery}/photos/{photo}', [GalleryApiController::class, 'destroyPhoto']);
        });
    });

    Route::prefix('integration/web-dosman')->middleware(['integration.key', 'throttle:60,1'])->group(function () {
        Route::post('/auth/verify', [WebDosmanIntegrationController::class, 'verifyLogin']);
        Route::get('/extracurricular-managers', [WebDosmanIntegrationController::class, 'extracurricularManagers']);
        Route::get('/extracurriculars', [WebDosmanIntegrationController::class, 'extracurriculars']);
        Route::get('/student-org/{type}', [WebDosmanIntegrationController::class, 'studentOrganization'])
            ->whereIn('type', ['osis', 'mpk']);
        Route::get('/staff', [WebDosmanIntegrationController::class, 'staffDirectory']);
        Route::get('/achievements', [WebDosmanIntegrationController::class, 'achievements']);
    });
});
