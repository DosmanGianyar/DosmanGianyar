<?php

use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Guru\AttendanceController as GuruAttendance;
use App\Http\Controllers\Guru\ConductController as GuruConduct;
use App\Http\Controllers\Guru\DashboardController as GuruDashboard;
use App\Http\Controllers\Guru\DispensationController as GuruDispensation;
use App\Http\Controllers\Guru\ProfileController as GuruProfile;
use App\Http\Controllers\Guru\SarprasController as GuruSarpras;
use App\Http\Controllers\Piket\PiketController;
use App\Http\Controllers\Piket\PiketDutyController;
use App\Http\Controllers\Siswa\AttendanceController as SiswaAttendance;
use App\Http\Controllers\Siswa\ConductController as SiswaConduct;
use App\Http\Controllers\Siswa\DashboardController as SiswaDashboard;
use App\Http\Controllers\Siswa\ExitPassController;
use App\Http\Controllers\Siswa\PermitController;
use App\Http\Controllers\Siswa\ProfileController as SiswaProfile;
use App\Http\Controllers\Siswa\SarprasController as SiswaSarpras;
use App\Http\Controllers\Admin\AttendanceReportController as AdminAttendanceReport;
use App\Http\Controllers\Admin\AchievementExportController as AdminAchievementExport;
use App\Http\Controllers\Admin\ScanEventController;
use App\Http\Controllers\Admin\StudentCardController;
use App\Http\Controllers\Admin\UserImportController;
use App\Http\Controllers\Guru\ExportController as GuruExport;
use App\Http\Controllers\Guru\TeacherAttendanceController as GuruTeacherAttendance;
use App\Http\Controllers\Siswa\TeacherAttendanceController as SiswaTeacherAttendance;
use App\Http\Controllers\Guru\BkController as GuruBk;
use App\Http\Controllers\Guru\GradeController as GuruGrade;
use App\Http\Controllers\Guru\TpController as GuruTp;
use App\Http\Controllers\Guru\JournalController as GuruJournal;
use App\Http\Controllers\Guru\ExtracurricularController as GuruExtracurricular;
use App\Http\Controllers\Guru\LayananController as GuruLayanan;
use App\Http\Controllers\Guru\KopSuratController as GuruKopSurat;
use App\Http\Controllers\Siswa\AnnouncementController as SiswaAnnouncement;
use App\Http\Controllers\Siswa\VotingController as SiswaVoting;
use App\Http\Controllers\Siswa\VotingManageController as SiswaVotingManage;
use App\Http\Controllers\Siswa\AchievementController as SiswaAchievement;
use App\Http\Controllers\Siswa\AchievementVerifyController as SiswaAchievementVerify;
use App\Http\Controllers\Siswa\ExtracurricularController as SiswaExtracurricular;
use App\Http\Controllers\Siswa\KesiswaanController as SiswaKesiswaan;
use App\Http\Controllers\Siswa\KurikulumController as SiswaKurikulum;
use App\Http\Controllers\Siswa\HumasController as SiswaHumas;
use App\Http\Controllers\Siswa\PrasaranaController as SiswaPrasarana;
use App\Http\Controllers\Siswa\NotificationController as SiswaNotification;
use App\Http\Controllers\Siswa\HomeroomConsultationController as SiswaHomeroomConsultation;
use App\Http\Controllers\Guru\HomeroomConsultationController as GuruHomeroomConsultation;
use App\Http\Controllers\Guru\HomeroomLegerController as GuruHomeroomLeger;
use App\Http\Controllers\Siswa\BkConsultationController as SiswaBkConsultation;
use App\Http\Controllers\Guru\BkConsultationController as GuruBkConsultation;
use App\Http\Controllers\Siswa\ForgotAttendanceController as SiswaForgotAttendance;
use App\Http\Controllers\Guru\ForgotAttendanceController as GuruForgotAttendance;
use App\Http\Controllers\Siswa\EarlyCheckoutRequestController as SiswaEarlyCheckout;
use App\Http\Controllers\Guru\EarlyCheckoutRequestController as GuruEarlyCheckout;
use App\Http\Controllers\Admin\GuruWaliController as AdminGuruWali;
use App\Http\Controllers\Admin\ExtracurricularController as AdminExtracurricular;
use App\Http\Controllers\PublicBiodataController;
use App\Http\Controllers\Orangtua\DashboardController as OrangtuaDashboard;
use App\Http\Controllers\Orangtua\AttendanceController as OrangtuaAttendance;
use App\Http\Controllers\Orangtua\ConductController as OrangtuaConduct;
use App\Http\Controllers\Orangtua\AchievementController as OrangtuaAchievement;
use App\Http\Controllers\Orangtua\ProfileController as OrangtuaProfile;
use App\Http\Controllers\StudentCardVerificationController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\GalleryMediaController;
use Illuminate\Support\Facades\Route;

// ─── Halaman Utama ────────────────────────────────────────────────────────────
Route::get('/', fn() => redirect()->route('login'));

// ─── Verifikasi Keabsahan Kartu Pelajar (Public Scan) ───────────────────────
Route::get('/verifikasi/kartu-pelajar/{identifier?}', [StudentCardVerificationController::class, 'verify'])
    ->middleware('throttle:30,1')
    ->name('student-card.verify');

// ─── Media Dokumentasi Kegiatan (Synology Data Sekolah) ──────────────────────
Route::get('/media/gallery-photos/{photo}', [GalleryMediaController::class, 'photo'])
    ->name('media.gallery-photo');
Route::get('/media/gallery-reports/{report}', [GalleryMediaController::class, 'report'])
    ->middleware('auth')
    ->name('media.gallery-report');

// ─── Biodata Siswa (wajib login demi keamanan data) ───────────────────────────
Route::get('/biodata/{identifier}', [PublicBiodataController::class, 'show'])->name('public.biodata')->middleware('auth');

// ─── PWA Offline Fallback ─────────────────────────────────────────────────────
Route::get('/offline', fn() => response(view('offline'))->header('Cache-Control', 'public, max-age=86400'))->name('offline');

// ─── Kebijakan Privasi (wajib untuk listing Play Store) ──────────────────────
Route::get('/privacy-policy', fn() => view('legal.privacy-policy'))->name('privacy-policy');
Route::get('/delete-account', fn() => view('legal.delete-account'))->name('delete-account');

// ─── Admin & Presensi Exports ────────────────────────────────────────────────
Route::middleware(['auth', 'role:admin,admin_kesiswaan,admin_kurikulum,admin_prestasi,guru,pegawai'])->prefix('admin')->name('admin.')->group(function () {
    // Laporan Presensi
    Route::get('/attendance-report/excel',        [AdminAttendanceReport::class, 'downloadExcel'])->name('attendance-report.excel');
    Route::get('/attendance-report/pdf',          [AdminAttendanceReport::class, 'downloadPdf'])->name('attendance-report.pdf');
    Route::get('/attendance-report/semester-pdf', [AdminAttendanceReport::class, 'downloadSemesterPdf'])->name('attendance-report.semester-pdf');
    Route::get('/attendance-report/grid-preview', [\App\Http\Controllers\Guru\ExportController::class, 'attendanceGridPreview'])->name('attendance-report.grid-preview');
    Route::get('/attendance-report/grid-pdf',     [\App\Http\Controllers\Guru\ExportController::class, 'attendanceGridPdf'])->name('attendance-report.grid-pdf');
    Route::get('/attendance-report/grid-excel',   [\App\Http\Controllers\Guru\ExportController::class, 'attendanceGridExcel'])->name('attendance-report.grid-excel');

    // Laporan Rekap Prestasi
    Route::get('/achievement-report/pdf',   [AdminAchievementExport::class, 'pdf'])->name('achievement-report.pdf');
    Route::get('/achievement-report/excel', [AdminAchievementExport::class, 'excel'])->name('achievement-report.excel');
});

// ─── Leger & Perangkingan e-Rapor (Admin, Kurikulum, Kesiswaan) ─────────────
Route::middleware(['auth', 'role:admin,admin_kesiswaan,admin_kurikulum'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/erapor-leger/{leger}/pdf', [\App\Http\Controllers\Admin\EraporLegerExportController::class, 'pdf'])
        ->name('erapor-leger.pdf');
    Route::get('/erapor-leger/{leger}/csv', [\App\Http\Controllers\Admin\EraporLegerExportController::class, 'csv'])
        ->name('erapor-leger.csv');
});

// ─── Admin (non-Filament) ─────────────────────────────────────────────────────
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/import-users', [UserImportController::class, 'showForm'])->name('users.import.form');
    Route::post('/import-users', [UserImportController::class, 'import'])->name('users.import');
    Route::get('/import-users/template', [UserImportController::class, 'downloadTemplate'])->name('users.import.template');

    // Download Kartu Pelajar
    Route::get('/student-card/{user}/download', [StudentCardController::class, 'download'])->name('student-card.download');

    // Rekap Ekstrakurikuler
    Route::get('/extracurricular/session/{session}/pdf', [\App\Http\Controllers\Admin\ExtracurricularExportController::class, 'pdf'])
        ->name('extracurricular.session.pdf');
    Route::get('/extracurricular/{extracurricular}/members/pdf', [\App\Http\Controllers\Admin\ExtracurricularExportController::class, 'membersPdf'])
        ->name('extracurricular.members.pdf');
    Route::get('/extracurricular/no-ekstra/pdf', [\App\Http\Controllers\Admin\ExtracurricularExportController::class, 'noEkstraPdf'])
        ->name('extracurricular.no-ekstra.pdf');

    // Cetak Data Kelas
    Route::get('/classes/pdf', [\App\Http\Controllers\Admin\SchoolClassExportController::class, 'pdf'])
        ->name('classes.pdf');
});

// Piagam / Sertifikat OSIS & MPK (admin, admin_kesiswaan, admin_prestasi, pembina — cek izin di controller)
Route::middleware(['auth'])->prefix('admin/osis-mpk')->name('admin.osis-mpk.')->group(function () {
    Route::get('/piagam-osis/pdf', [\App\Http\Controllers\Admin\OsisCertificateController::class, 'batchPdf'])
        ->name('piagam-osis.all-pdf');
    Route::get('/piagam-osis/{member}/pdf', [\App\Http\Controllers\Admin\OsisCertificateController::class, 'singlePdf'])
        ->name('piagam-osis.single-pdf');
});

// Penugasan Guru Wali (admin + admin_kurikulum)
Route::middleware(['auth', 'role:admin,admin_kurikulum'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/guru-wali',                                   [AdminGuruWali::class, 'index'])->name('guru-wali.index');
    Route::get('/guru-wali/{teacher}',                         [AdminGuruWali::class, 'show'])->name('guru-wali.show');
    Route::post('/guru-wali/{teacher}/assign',                 [AdminGuruWali::class, 'assign'])->name('guru-wali.assign');
    Route::delete('/guru-wali/{teacher}/remove/{student}',     [AdminGuruWali::class, 'remove'])->name('guru-wali.remove');
});

// ─── Absensi QR Kegiatan (admin + admin_kesiswaan) ────────────────────────────
Route::middleware(['auth', 'role:admin,admin_kesiswaan'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/scan-events/{scanEvent}/scanner', [ScanEventController::class, 'scanner'])->name('scan-events.scanner');
    Route::post('/scan-events/{scanEvent}/scan', [ScanEventController::class, 'scan'])->name('scan-events.scan');
    Route::get('/scan-events/{scanEvent}/list', [ScanEventController::class, 'list'])->name('scan-events.list');
    Route::delete('/scan-events/{scanEvent}/attendances/{attendance}', [ScanEventController::class, 'destroy'])->name('scan-events.attendances.destroy');
});

// ─── Auth ─────────────────────────────────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.submit')->middleware('throttle:login');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'showForm'])->name('forgot-password');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'submit'])->name('forgot-password.submit')->middleware('throttle:6,1');
});

Route::post('/logout', [LoginController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// Signed download PDF daftar peserta & nilai ekstra (untuk akses dari aplikasi mobile)
Route::get('/signed/extracurricular/{extracurricular}/members/pdf', [\App\Http\Controllers\Guru\ExtracurricularExportController::class, 'membersPdfSigned'])
    ->middleware('signed:relative')
    ->name('extracurricular.members.pdf.signed');
Route::get('/signed/extracurricular/{extracurricular}/grades/pdf', [\App\Http\Controllers\Guru\ExtracurricularExportController::class, 'gradesPdfSigned'])
    ->middleware('signed:relative')
    ->name('extracurricular.grades.pdf.signed');

// Signed download PDF ranking leger wali kelas (untuk akses dari aplikasi mobile)
Route::get('/signed/homeroom-leger/{leger}/pdf', [GuruHomeroomLeger::class, 'exportPdfSigned'])
    ->middleware('signed:relative')
    ->name('homeroom.leger.pdf.signed');
Route::middleware(['auth', 'role:admin,admin_kesiswaan,guru'])->get('/extracurricular/{extracurricular}/grades/pdf', [\App\Http\Controllers\Guru\ExtracurricularExportController::class, 'gradesPdf'])
    ->name('extracurricular.grades.pdf');

// ─── Meja Piket (1 Akun Bersama + Wajib Pilih Guru Bertugas) ──────────────────
Route::middleware(['auth', 'role:piket,admin'])->prefix('piket')->name('piket.')->group(function () {
    Route::get('/pilih-guru',  [PiketDutyController::class, 'selectForm'])->name('select-teacher');
    Route::post('/pilih-guru', [PiketDutyController::class, 'selectStore'])->name('select-teacher.store');

    Route::middleware('piket.teacher')->group(function () {
        Route::get('/dashboard', [PiketController::class, 'dashboard'])->name('dashboard');

        Route::get('/permits', [PiketController::class, 'permits'])->name('permits.index');
        Route::patch('/permits/{permit}/approve', [PiketController::class, 'approvePermit'])->name('permits.approve');
        Route::patch('/permits/{permit}/reject', [PiketController::class, 'rejectPermit'])->name('permits.reject');

        Route::get('/early-checkouts', [PiketController::class, 'earlyCheckouts'])->name('early-checkouts.index');
        Route::patch('/early-checkouts/{earlyCheckout}/approve', [PiketController::class, 'approveEarlyCheckout'])->name('early-checkouts.approve');
        Route::patch('/early-checkouts/{earlyCheckout}/reject', [PiketController::class, 'rejectEarlyCheckout'])->name('early-checkouts.reject');

        Route::get('/forgot-attendance', [PiketController::class, 'forgotAttendance'])->name('forgot-attendance.index');
        Route::patch('/forgot-attendance/{forgotAttendance}/approve', [PiketController::class, 'approveForgotAttendance'])->name('forgot-attendance.approve');
        Route::patch('/forgot-attendance/{forgotAttendance}/reject', [PiketController::class, 'rejectForgotAttendance'])->name('forgot-attendance.reject');

        Route::get('/late-verification', [PiketController::class, 'lateVerification'])->name('late-verification.index');
        Route::post('/late-verification/{log}/verify', [PiketController::class, 'verifyLate'])->name('late-verification.verify');
        Route::post('/late-verification/{log}/reject', [PiketController::class, 'rejectLate'])->name('late-verification.reject');

        Route::get('/dispensation', [PiketController::class, 'dispensationForm'])->name('dispensation.create');
        Route::post('/dispensation', [PiketController::class, 'storeDispensation'])->name('dispensation.store');

        Route::get('/exit-passes', [PiketController::class, 'exitPasses'])->name('exit-passes.index');
        Route::patch('/exit-passes/{exitPass}/return', [PiketController::class, 'markExitPassReturned'])->name('exit-passes.return');

        Route::get('/logs', [PiketController::class, 'logs'])->name('logs.index');
    });
});

// ─── Guru & Pegawai ───────────────────────────────────────────────────────────
Route::middleware(['auth', 'role:guru,admin,pegawai'])->prefix('guru')->name('guru.')->group(function () {
    Route::get('/dashboard', [GuruDashboard::class, 'index'])->name('dashboard');
    Route::get('/layanan', [GuruLayanan::class, 'index'])->name('layanan.index');
    Route::get('/profile', [GuruProfile::class, 'show'])->name('profile');
    Route::put('/profile', [GuruProfile::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [GuruProfile::class, 'updatePassword'])->name('profile.password');
    Route::post('/profile/photo', [GuruProfile::class, 'updatePhoto'])->name('profile.photo');

    // Attendance
    Route::prefix('attendance')->name('attendance.')->group(function () {
        Route::get('/', [GuruAttendance::class, 'index'])->name('index');
        Route::get('/rekap', [GuruAttendance::class, 'rekap'])->name('rekap');
        Route::get('/student-detail/{student}', [GuruAttendance::class, 'studentDetailJson'])->name('student-detail');
        Route::post('/manual', [GuruAttendance::class, 'manual'])->name('manual');
        Route::get('/permits', [GuruAttendance::class, 'permits'])->name('permits');
        Route::patch('/permits/{permit}/approve', [GuruAttendance::class, 'approvePermit'])->name('permits.approve');
        Route::patch('/permits/{permit}/reject', [GuruAttendance::class, 'rejectPermit'])->name('permits.reject');
        Route::get('/dispensation/create', [GuruDispensation::class, 'create'])->name('dispensation.create');
        Route::post('/dispensation', [GuruDispensation::class, 'store'])->name('dispensation.store');
        // TESTING ONLY — hapus route ini setelah tahap uji coba selesai.
        Route::delete('/{attendance}', [GuruAttendance::class, 'destroy'])->name('destroy');
    });

    // Kesiswaan & Prestasi Siswa Binaan
    Route::get('/achievements', [\App\Http\Controllers\Guru\AchievementController::class, 'index'])->name('achievements.index');
    Route::get('/extracurricular/{extracurricular}/members/pdf', [\App\Http\Controllers\Guru\ExtracurricularExportController::class, 'membersPdf'])->name('extracurricular.members.pdf');

    Route::prefix('conduct')->name('conduct.')->group(function () {
        Route::get('/', [GuruConduct::class, 'index'])->name('index');
        Route::get('/today', [GuruConduct::class, 'todayIndex'])->name('today');
        Route::get('/pilih', [GuruConduct::class, 'choose'])->name('choose');
        Route::get('/create', [GuruConduct::class, 'create'])->name('create');
        Route::post('/', [GuruConduct::class, 'store'])->name('store');
        Route::post('/scan-lookup', [GuruConduct::class, 'scanLookup'])->name('scan-lookup');
        Route::get('/verification', [GuruConduct::class, 'verificationIndex'])->name('verification');
        Route::post('/verify/{log}', [GuruConduct::class, 'verifyLog'])->name('verify');
        Route::post('/reject/{log}', [GuruConduct::class, 'rejectLog'])->name('reject');
        Route::delete('/{log}', [GuruConduct::class, 'destroy'])->name('destroy');
        Route::get('/student/{student}', [GuruConduct::class, 'studentDetail'])->name('student');
    });

    // Absensi Mengajar Guru
    Route::prefix('teacher-attendance')->name('teacher-attendance.')->group(function () {
        Route::get('/', [GuruTeacherAttendance::class, 'index'])->name('index');
        Route::post('/', [GuruTeacherAttendance::class, 'store'])->name('store');
        Route::post('/manual', [GuruTeacherAttendance::class, 'storeManual'])->name('manual');
        Route::delete('/{teacherAttendance}', [GuruTeacherAttendance::class, 'destroy'])->name('destroy');
        Route::get('/api/students', [GuruTeacherAttendance::class, 'studentsByClass'])->name('api.students');
    });

    // Input Nilai (non-Filament)
    Route::prefix('grades')->name('grades.')->group(function () {
        Route::get('/', [GuruGrade::class, 'index'])->name('index');
        Route::post('/', [GuruGrade::class, 'store'])->name('store');
        Route::delete('/{grade}', [GuruGrade::class, 'destroy'])->name('destroy');
    });

    // BK (Bimbingan Konseling)
    Route::prefix('bk')->name('bk.')->group(function () {
        Route::get('/', [GuruBk::class, 'index'])->name('index');
        Route::post('/log', [GuruBk::class, 'storeLog'])->name('log.store');
        Route::get('/consultations', [GuruBkConsultation::class, 'index'])->name('consultations');
        Route::patch('/consultation/{consultation}/schedule', [GuruBkConsultation::class, 'schedule'])->name('consultation.schedule');
        Route::patch('/consultation/{consultation}/complete', [GuruBkConsultation::class, 'complete'])->name('consultation.complete');
        Route::patch('/consultation/{consultation}/cancel',   [GuruBkConsultation::class, 'cancel'])->name('consultation.cancel');
    });

    // Sarpras
    Route::prefix('sarpras')->name('sarpras.')->group(function () {
        Route::get('/', [GuruSarpras::class, 'index'])->name('index');
        Route::get('/kop-surat', [GuruKopSurat::class, 'index'])->name('kop-surat');
        Route::get('/kop-surat/download/{type}', [GuruKopSurat::class, 'download'])->name('kop-surat.download');
        Route::get('/damage', [GuruSarpras::class, 'damage'])->name('damage');
        Route::patch('/damage/{report}/progress', [GuruSarpras::class, 'progressDamage'])->name('damage.progress');
        Route::patch('/damage/{report}/resolve', [GuruSarpras::class, 'resolveDamage'])->name('damage.resolve');
        Route::get('/loans', [GuruSarpras::class, 'loans'])->name('loans');
        Route::patch('/loans/{loan}/approve', [GuruSarpras::class, 'approveLoan'])->name('loans.approve');
        Route::patch('/loans/{loan}/reject', [GuruSarpras::class, 'rejectLoan'])->name('loans.reject');
        Route::patch('/loans/{loan}/return', [GuruSarpras::class, 'returnLoan'])->name('loans.return');
        Route::post('/assets/{asset}/maintenance', [GuruSarpras::class, 'storeMaintenance'])->name('maintenance.store');
    });

    // KOP Surat Alias Route
    Route::get('/kop-surat', [GuruKopSurat::class, 'index'])->name('kop-surat.index');
    Route::get('/kop-surat/download/{type}', [GuruKopSurat::class, 'download'])->name('kop-surat.download');

    // Izin Pulang Lebih Awal (review oleh guru/piket/admin)
    Route::prefix('early-checkout')->name('early-checkout.')->group(function () {
        Route::get('/', [GuruEarlyCheckout::class, 'index'])->name('index');
        Route::patch('/{earlyCheckout}/approve', [GuruEarlyCheckout::class, 'approve'])->name('approve');
        Route::patch('/{earlyCheckout}/reject', [GuruEarlyCheckout::class, 'reject'])->name('reject');
    });

    // Lupa Absen (review oleh wali kelas)
    Route::prefix('forgot-attendance')->name('forgot-attendance.')->group(function () {
        Route::get('/', [GuruForgotAttendance::class, 'index'])->name('index');
        Route::patch('/{forgotAttendance}/approve', [GuruForgotAttendance::class, 'approve'])->name('approve');
        Route::patch('/{forgotAttendance}/reject', [GuruForgotAttendance::class, 'reject'])->name('reject');
    });

    // Tujuan Pembelajaran (TP)
    Route::prefix('tp')->name('tp.')->group(function () {
        Route::get('/', [GuruTp::class, 'index'])->name('index');
        Route::post('/', [GuruTp::class, 'store'])->name('store');
        Route::put('/{tp}', [GuruTp::class, 'update'])->name('update');
        Route::patch('/{tp}/toggle', [GuruTp::class, 'toggle'])->name('toggle');
        Route::delete('/{tp}', [GuruTp::class, 'destroy'])->name('destroy');
    });

    // Jurnal Mengajar
    Route::prefix('journal')->name('journal.')->group(function () {
        Route::get('/', [GuruJournal::class, 'index'])->name('index');
        Route::get('/create', [GuruJournal::class, 'create'])->name('create');
        Route::post('/', [GuruJournal::class, 'store'])->name('store');
        Route::get('/{journal}/edit', [GuruJournal::class, 'edit'])->name('edit');
        Route::put('/{journal}', [GuruJournal::class, 'update'])->name('update');
        Route::get('/print', [GuruJournal::class, 'print'])->name('print');
        Route::get('/print-weekly', [GuruJournal::class, 'printWeekly'])->name('print-weekly');
        Route::get('/print-weekly-attendance', [GuruJournal::class, 'printWeeklyAttendance'])->name('print-weekly-attendance');
        Route::delete('/{journal}', [GuruJournal::class, 'destroy'])->name('destroy');
        Route::get('/api/students', [GuruJournal::class, 'studentsByClass'])->name('api.students');
    });

    // Ekstrakurikuler Pembina: Jurnal, Absen Kegiatan & Download Daftar Siswa
    Route::prefix('ekstrakurikuler')->name('extracurricular.')->group(function () {
        Route::get('/', [GuruExtracurricular::class, 'index'])->name('index');

        // Route jurnal per sesi (didefinisikan di atas /{extracurricular} agar tidak bentrok)
        Route::get('/jurnal/{session}/edit', [GuruExtracurricular::class, 'editJournal'])->whereNumber('session')->name('journals.edit');
        Route::put('/jurnal/{session}', [GuruExtracurricular::class, 'updateJournal'])->whereNumber('session')->name('journals.update');
        Route::delete('/jurnal/{session}', [GuruExtracurricular::class, 'destroyJournal'])->whereNumber('session')->name('journals.destroy');
        Route::get('/jurnal/{session}/pdf', [GuruExtracurricular::class, 'sessionPdf'])->whereNumber('session')->name('journals.pdf');

        Route::get('/{extracurricular}', [GuruExtracurricular::class, 'show'])->whereNumber('extracurricular')->name('show');
        Route::get('/{extracurricular}/jurnal/create', [GuruExtracurricular::class, 'createJournal'])->whereNumber('extracurricular')->name('journals.create');
        Route::post('/{extracurricular}/jurnal', [GuruExtracurricular::class, 'storeJournal'])->whereNumber('extracurricular')->name('journals.store');
        Route::get('/{extracurricular}/members/csv', [GuruExtracurricular::class, 'exportMembersCsv'])->whereNumber('extracurricular')->name('members.csv');
    });

    // Jurnal Bimbingan Wali Kelas
    Route::prefix('homeroom-consultation')->name('homeroom-consultation.')->group(function () {
        Route::get('/', [GuruHomeroomConsultation::class, 'index'])->name('index');
        Route::patch('/{consultation}/schedule', [GuruHomeroomConsultation::class, 'schedule'])->name('schedule');
        Route::patch('/{consultation}/complete', [GuruHomeroomConsultation::class, 'complete'])->name('complete');
        Route::patch('/{consultation}/cancel', [GuruHomeroomConsultation::class, 'cancel'])->name('cancel');
        Route::get('/export/pdf', [GuruHomeroomConsultation::class, 'exportPdf'])->name('export-pdf');
        Route::get('/export/excel', [GuruHomeroomConsultation::class, 'exportExcel'])->name('export-excel');
    });

    // Laporan Wali Kelas: Upload Leger e-Rapor, Perangkingan Otomatis & Export PDF
    Route::prefix('laporan-wali-kelas')->name('homeroom-leger.')->group(function () {
        Route::get('/', [GuruHomeroomLeger::class, 'index'])->name('index');
        Route::post('/upload', [GuruHomeroomLeger::class, 'upload'])->name('upload');
        Route::get('/{leger}/pdf', [GuruHomeroomLeger::class, 'exportPdf'])->name('pdf');
        Route::delete('/{leger}', [GuruHomeroomLeger::class, 'destroy'])->name('destroy');
    });

    // Export Laporan
    Route::prefix('export')->name('export.')->group(function () {
        Route::get('/attendance', [GuruExport::class, 'attendanceForm'])->name('attendance.form');
        Route::get('/attendance/excel', [GuruExport::class, 'attendanceExcel'])->name('attendance.excel');
        Route::get('/attendance/pdf', [GuruExport::class, 'attendancePdf'])->name('attendance.pdf');
        Route::get('/attendance/grid-preview', [GuruExport::class, 'attendanceGridPreview'])->name('attendance.grid-preview');
        Route::get('/attendance/grid-pdf', [GuruExport::class, 'attendanceGridPdf'])->name('attendance.grid-pdf');
        Route::get('/attendance/grid-excel', [GuruExport::class, 'attendanceGridExcel'])->name('attendance.grid-excel');
        Route::get('/conduct', [GuruExport::class, 'conductForm'])->name('conduct.form');
        Route::get('/conduct/excel', [GuruExport::class, 'conductExcel'])->name('conduct.excel');
        Route::get('/conduct/pdf', [GuruExport::class, 'conductPdf'])->name('conduct.pdf');
        Route::get('/sarpras', [GuruExport::class, 'sarprasForm'])->name('sarpras.form');
        Route::get('/sarpras/assets/pdf', [GuruExport::class, 'assetsPdf'])->name('sarpras.assets.pdf');
        Route::get('/sarpras/damage/pdf', [GuruExport::class, 'damagePdf'])->name('sarpras.damage.pdf');
        Route::get('/teacher-attendance/pdf',   [GuruExport::class, 'teacherAttendancePdf'])->name('teacher-attendance.pdf');
        Route::get('/teacher-attendance/excel', [GuruExport::class, 'teacherAttendanceExcel'])->name('teacher-attendance.excel');
        Route::get('/grades', [GuruExport::class, 'gradesForm'])->name('grades.form');
        Route::get('/grades/pdf', [GuruExport::class, 'gradesPdf'])->name('grades.pdf');
        Route::get('/grades/excel', [GuruExport::class, 'gradesExcel'])->name('grades.excel');
    });

    // Chat Konsultasi Wali Kelas (Siswa - Ortu - Wali Kelas)
    Route::prefix('chat')->name('chat.')->group(function () {
        Route::get('/', [ChatController::class, 'index'])->name('index');
        Route::get('/{room}', [ChatController::class, 'show'])->name('show');
        Route::get('/{room}/messages', [ChatController::class, 'getMessages'])->name('messages');
        Route::post('/{room}/send', [ChatController::class, 'send'])->name('send');
        Route::delete('/messages/{message}', [ChatController::class, 'deleteMessage'])->name('messages.delete');
        Route::get('/messages/{message}/reads', [ChatController::class, 'getReadDetails'])->name('messages.reads');
    });
});

// ─── Siswa ────────────────────────────────────────────────────────────────────
Route::middleware(['auth', 'role:siswa,pengelola,siswa_demo', 'force.password.change'])->prefix('siswa')->name('siswa.')->group(function () {
    Route::get('/dashboard', [SiswaDashboard::class, 'index'])->name('dashboard');
    Route::get('/kesiswaan', [SiswaKesiswaan::class, 'index'])->name('kesiswaan');
    Route::get('/tata-tertib', [\App\Http\Controllers\Siswa\RegulationController::class, 'index'])->name('tata-tertib');
    Route::get('/kurikulum', [SiswaKurikulum::class, 'index'])->name('kurikulum');
    Route::get('/kurikulum/rapor', [SiswaKurikulum::class, 'rapor'])->name('kurikulum.rapor');
    Route::get('/kurikulum/absensi-guru', [SiswaTeacherAttendance::class, 'index'])->name('teacher-attendance.index');

    // Bimbingan Wali Kelas
    Route::prefix('bimbingan-wali')->name('homeroom-consultation.')->group(function () {
        Route::get('/', [SiswaHomeroomConsultation::class, 'index'])->name('index');
        Route::post('/', [SiswaHomeroomConsultation::class, 'store'])->name('store');
        Route::patch('/{consultation}/cancel', [SiswaHomeroomConsultation::class, 'cancel'])->name('cancel');
    });

    // Bimbingan BK
    Route::prefix('bimbingan-bk')->name('bk-consultation.')->group(function () {
        Route::get('/', [SiswaBkConsultation::class, 'index'])->name('index');
        Route::post('/', [SiswaBkConsultation::class, 'store'])->name('store');
        Route::patch('/{consultation}/cancel', [SiswaBkConsultation::class, 'cancel'])->name('cancel');
        Route::patch('/{consultation}/change-teacher', [SiswaBkConsultation::class, 'changeTeacher'])->name('change-teacher');
    });
    Route::get('/humas', [SiswaHumas::class, 'index'])->name('humas');
    Route::get('/humas/events/{event}', [SiswaHumas::class, 'eventShow'])->name('humas.event.show');
    Route::get('/humas/gallery', [SiswaHumas::class, 'galleryIndex'])->name('humas.gallery.index');
    Route::get('/humas/gallery/{gallery}', [SiswaHumas::class, 'galleryShow'])->name('humas.gallery.show');
    Route::get('/humas/pengumuman', [SiswaHumas::class, 'announcementsIndex'])->name('humas.announcements.index');
    Route::get('/humas/pengumuman/{announcement}', [SiswaHumas::class, 'announcementShow'])->name('humas.announcements.show');
    Route::get('/prasarana', [SiswaPrasarana::class, 'index'])->name('prasarana');
    Route::get('/profile', [SiswaProfile::class, 'show'])->name('profile');
    Route::put('/profile', [SiswaProfile::class, 'update'])->name('profile.update');
    Route::put('/profile/email', [SiswaProfile::class, 'updateEmail'])->name('profile.email');
    Route::put('/profile/password', [SiswaProfile::class, 'updatePassword'])->name('profile.password')->middleware('throttle:10,1');
    Route::post('/profile/photo', [SiswaProfile::class, 'updatePhoto'])->name('profile.photo');

    // Attendance (selfie + history)
    Route::get('/attendance/location', [SiswaAttendance::class, 'locationCheck'])->name('attendance.location');
    Route::get('/attendance', [SiswaAttendance::class, 'show'])->name('attendance.show');
    Route::post('/attendance', [SiswaAttendance::class, 'store'])->name('attendance.store');
    Route::post('/attendance/checkout', [SiswaAttendance::class, 'storeCheckOut'])->name('attendance.checkout');
    Route::get('/attendance/history', [SiswaAttendance::class, 'history'])->name('attendance.history');

    // Permits (Izin, Sakit & Dispensasi)
    Route::get('/permits', [PermitController::class, 'index'])->name('permit.index');
    Route::get('/permits/create', [PermitController::class, 'create'])->name('permit.create');
    Route::post('/permits', [PermitController::class, 'store'])->name('permit.store');
    Route::get('/permits/{permit}/edit', [PermitController::class, 'edit'])->name('permit.edit');
    Route::put('/permits/{permit}', [PermitController::class, 'update'])->name('permit.update');
    Route::delete('/permits/{permit}', [PermitController::class, 'destroy'])->name('permit.destroy');

    // Exit Pass
    Route::get('/exit-pass', [ExitPassController::class, 'show'])->name('exit-pass.show');
    Route::post('/exit-pass', [ExitPassController::class, 'store'])->name('exit-pass.store');
    Route::patch('/exit-pass/checkin', [ExitPassController::class, 'checkin'])->name('exit-pass.checkin');

    // Poin & Pembinaan Mandiri
    Route::get('/conduct', [SiswaConduct::class, 'index'])->name('conduct.index');
    Route::post('/conduct/self-report', [SiswaConduct::class, 'storeSelfReport'])->name('conduct.self-report');
    Route::put('/conduct/self-report/{log}', [SiswaConduct::class, 'updateSelfReport'])->name('conduct.self-report.update');
    Route::delete('/conduct/self-report/{log}', [SiswaConduct::class, 'destroySelfReport'])->name('conduct.self-report.destroy');

    // Sarpras
    Route::prefix('sarpras')->name('sarpras.')->group(function () {
        Route::get('/catalog', [SiswaSarpras::class, 'catalog'])->name('catalog');
        Route::get('/scan', [SiswaSarpras::class, 'scan'])->name('scan');
        Route::get('/asset/{qrCode}', [SiswaSarpras::class, 'show'])->name('asset.show');
        Route::get('/damage/create/{asset}', [SiswaSarpras::class, 'createDamage'])->name('damage.create');
        Route::post('/damage', [SiswaSarpras::class, 'storeDamage'])->name('damage.store');
        Route::get('/loan/create/{asset}', [SiswaSarpras::class, 'createLoan'])->name('loan.create');
        Route::post('/loan', [SiswaSarpras::class, 'storeLoan'])->name('loan.store');
        Route::get('/loans', [SiswaSarpras::class, 'myLoans'])->name('loans');
    });

    // E-Voting (semua siswa)
    Route::prefix('voting')->name('voting.')->group(function () {
        Route::get('/', [SiswaVoting::class, 'index'])->name('index');
        Route::get('/manage', [SiswaVotingManage::class, 'index'])->name('manage.index');
        Route::get('/manage/create', [SiswaVotingManage::class, 'create'])->name('manage.create');
        Route::post('/manage', [SiswaVotingManage::class, 'store'])->name('manage.store');
        Route::get('/manage/{session}/edit', [SiswaVotingManage::class, 'edit'])->name('manage.edit');
        Route::put('/manage/{session}', [SiswaVotingManage::class, 'update'])->name('manage.update');
        Route::get('/manage/{session}', [SiswaVotingManage::class, 'show'])->name('manage.show');
        Route::post('/manage/{session}/candidate', [SiswaVotingManage::class, 'storeCandidate'])->name('manage.candidate.store');
        Route::delete('/manage/{session}/candidate/{candidate}', [SiswaVotingManage::class, 'removeCandidate'])->name('manage.candidate.remove');
        Route::patch('/manage/{session}/activate', [SiswaVotingManage::class, 'activate'])->name('manage.activate');
        Route::patch('/manage/{session}/close', [SiswaVotingManage::class, 'close'])->name('manage.close');
        Route::get('/{session}', [SiswaVoting::class, 'show'])->name('show');
        Route::post('/{session}/vote', [SiswaVoting::class, 'vote'])->name('vote');
    });

    // Prestasi
    Route::prefix('achievements')->name('achievements.')->group(function () {
        Route::get('/', [SiswaAchievement::class, 'index'])->name('index');
        Route::get('/report', [SiswaAchievement::class, 'report'])->name('report');
        Route::get('/create', [SiswaAchievement::class, 'create'])->name('create');
        Route::post('/', [SiswaAchievement::class, 'store'])->name('store');
        Route::get('/download-example/{key}', [SiswaAchievement::class, 'downloadExample'])->name('download-example');
        Route::get('/verify', [SiswaAchievementVerify::class, 'index'])->name('verify');
        Route::patch('/{achievement}/approve', [SiswaAchievementVerify::class, 'approve'])->name('approve');
        Route::patch('/{achievement}/reject', [SiswaAchievementVerify::class, 'reject'])->name('reject');
        Route::get('/{achievement}', [SiswaAchievement::class, 'show'])->name('show');
    });

    // Notifikasi
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [SiswaNotification::class, 'index'])->name('index');
        Route::patch('/read-all', [SiswaNotification::class, 'markAllRead'])->name('read-all');
        Route::patch('/{notification}/read', [SiswaNotification::class, 'markRead'])->name('read');
    });

    // Izin Pulang Lebih Awal (ajuan siswa)
    Route::prefix('early-checkout')->name('early-checkout.')->group(function () {
        Route::get('/', [SiswaEarlyCheckout::class, 'index'])->name('index');
        Route::get('/create', [SiswaEarlyCheckout::class, 'create'])->name('create');
        Route::post('/', [SiswaEarlyCheckout::class, 'store'])->name('store');
        Route::delete('/{earlyCheckout}', [SiswaEarlyCheckout::class, 'destroy'])->name('destroy');
    });

    // Lupa Absen (ajuan siswa)
    Route::prefix('forgot-attendance')->name('forgot-attendance.')->group(function () {
        Route::get('/', [SiswaForgotAttendance::class, 'index'])->name('index');
        Route::get('/create', [SiswaForgotAttendance::class, 'create'])->name('create');
        Route::post('/', [SiswaForgotAttendance::class, 'store'])->name('store');
        Route::delete('/{forgotAttendance}', [SiswaForgotAttendance::class, 'destroy'])->name('destroy');
    });

    // Pengumuman
    Route::prefix('announcements')->name('announcements.')->group(function () {
        Route::get('/', [SiswaAnnouncement::class, 'index'])->name('index');
        Route::get('/manage', [SiswaAnnouncement::class, 'manageIndex'])->name('manage');
        Route::get('/create', [SiswaAnnouncement::class, 'create'])->name('create');
        Route::post('/', [SiswaAnnouncement::class, 'store'])->name('store');
        Route::get('/{announcement}/edit', [SiswaAnnouncement::class, 'edit'])->name('edit');
        Route::put('/{announcement}', [SiswaAnnouncement::class, 'update'])->name('update');
        Route::delete('/{announcement}', [SiswaAnnouncement::class, 'destroy'])->name('destroy');
        Route::get('/{announcement}', [SiswaAnnouncement::class, 'show'])->name('show');
    });

    // Perpustakaan & Kartu Bebas Perpustakaan
    Route::prefix('library')->name('library.')->group(function () {
        Route::get('/', [App\Http\Controllers\Siswa\LibraryController::class, 'index'])->name('index');
        Route::get('/catalog', [App\Http\Controllers\Siswa\LibraryController::class, 'catalog'])->name('catalog');
        Route::post('/', [App\Http\Controllers\Siswa\LibraryController::class, 'store'])->name('store');
        Route::get('/visit', [App\Http\Controllers\Siswa\LibraryController::class, 'visitIndex'])->name('visit');
        Route::post('/visit', [App\Http\Controllers\Siswa\LibraryController::class, 'storeVisit'])->name('visit.store');
        Route::get('/clearance-card', [App\Http\Controllers\Siswa\LibraryController::class, 'clearanceCard'])->name('clearance-card');
    });

    // Ekstrakurikuler
    Route::prefix('extracurricular')->name('extracurricular.')->group(function () {
        Route::get('/', [SiswaExtracurricular::class, 'index'])->name('index');
        Route::post('/{extracurricular}/join', [SiswaExtracurricular::class, 'join'])->name('join');
        Route::delete('/{extracurricular}/leave', [SiswaExtracurricular::class, 'leave'])->name('leave');
        Route::delete('/{extracurricular}/cancel-join', [SiswaExtracurricular::class, 'cancelJoin'])->name('cancel-join');
    });

    // Chat Konsultasi Siswa (Siswa - Ortu - Wali Kelas)
    Route::prefix('chat')->name('chat.')->group(function () {
        Route::get('/', [ChatController::class, 'index'])->name('index');
        Route::get('/{room}', [ChatController::class, 'show'])->name('show');
        Route::get('/{room}/messages', [ChatController::class, 'getMessages'])->name('messages');
        Route::post('/{room}/send', [ChatController::class, 'send'])->name('send');
        Route::delete('/messages/{message}', [ChatController::class, 'deleteMessage'])->name('messages.delete');
        Route::get('/messages/{message}/reads', [ChatController::class, 'getReadDetails'])->name('messages.reads');
    });
});

Route::middleware(['auth', 'role:admin,superadmin,admin_kesiswaan'])->post('/admin/students/{user}/delete-photo', function (\App\Models\User $user) {
    if ($user->photo && \Illuminate\Support\Facades\Storage::disk('public')->exists($user->photo)) {
        \Illuminate\Support\Facades\Storage::disk('public')->delete($user->photo);
    }
    $user->update(['photo' => null]);
    return back()->with('success', 'Foto profil ' . $user->name . ' berhasil dihapus.');
})->name('admin.students.delete-photo');

Route::middleware(['auth', 'role:admin,superadmin,admin_kesiswaan,admin_kurikulum,admin_prestasi,guru,pegawai'])->group(function () {
    Route::get('/admin/library/clearance-card/{user}', [App\Http\Controllers\Siswa\LibraryController::class, 'adminClearanceCard'])->name('admin.library.clearance-card');
    Route::get('/admin/library/visit-qr-card', fn () => view('exports.library-visit-qr-pdf'))->name('admin.library.visit-qr-card');
    Route::get('/admin/library/monthly-loan-report', [App\Http\Controllers\Siswa\LibraryController::class, 'adminMonthlyLoanReport'])->name('admin.library.monthly-loan-report');
    Route::get('/admin/library/visit-report', [App\Http\Controllers\Siswa\LibraryController::class, 'adminVisitReport'])->name('admin.library.visit-report');
});

Route::middleware(['auth', 'role:admin,superadmin,admin_kesiswaan,admin_kurikulum,admin_prestasi'])->group(function () {
    Route::get('/admin/buku-induk/print/{siswa}', [App\Http\Controllers\Admin\BukuIndukController::class, 'printSingle'])->name('admin.buku-induk.print');
    Route::get('/admin/buku-induk/print-class/{class}', [App\Http\Controllers\Admin\BukuIndukController::class, 'printClass'])->name('admin.buku-induk.print-class');
});

// ─── Orangtua ─────────────────────────────────────────────────────────────────
Route::middleware(['auth', 'role:orangtua'])->prefix('orangtua')->name('orangtua.')->group(function () {
    Route::get('/dashboard', [OrangtuaDashboard::class, 'index'])->name('dashboard');
    Route::get('/attendance', function () {
        $parent = auth()->user();
        $child  = $parent?->children()->first();
        return $child
            ? redirect()->route('orangtua.attendance.history', $child->id)
            : redirect()->route('orangtua.dashboard');
    })->name('attendance.index');
    Route::get('/children/{studentId}/attendance', [OrangtuaAttendance::class, 'history'])->name('attendance.history');
    Route::get('/children/{studentId}/conduct', [OrangtuaConduct::class, 'index'])->name('conduct.index');
    Route::get('/children/{studentId}/achievements', [OrangtuaAchievement::class, 'index'])->name('achievements.index');

    // Profil Orang Tua
    Route::get('/profile', [OrangtuaProfile::class, 'show'])->name('profile');
    Route::put('/profile', [OrangtuaProfile::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [OrangtuaProfile::class, 'updatePassword'])->name('profile.password');
    Route::post('/profile/photo', [OrangtuaProfile::class, 'updatePhoto'])->name('profile.photo');

    // Chat Konsultasi Orang Tua (Siswa - Ortu - Wali Kelas)
    Route::prefix('chat')->name('chat.')->group(function () {
        Route::get('/', [ChatController::class, 'index'])->name('index');
        Route::get('/{room}', [ChatController::class, 'show'])->name('show');
        Route::get('/{room}/messages', [ChatController::class, 'getMessages'])->name('messages');
        Route::post('/{room}/send', [ChatController::class, 'send'])->name('send');
        Route::delete('/messages/{message}', [ChatController::class, 'deleteMessage'])->name('messages.delete');
        Route::get('/messages/{message}/reads', [ChatController::class, 'getReadDetails'])->name('messages.reads');
    });
});

Route::middleware(['auth'])->get('/chat-unread-count', [ChatController::class, 'unreadCount'])->name('chat.unread-count');

// ─── Admin Extracurricular Management ───────────────────────────────────────
Route::middleware(['auth', 'role:admin,superadmin,pengelola'])->prefix('admin/extracurriculars')->name('admin.extracurriculars.')->group(function () {
    Route::get('/approvals', [AdminExtracurricular::class, 'approvals'])->name('approvals');
    Route::post('/members/{id}/approve', [AdminExtracurricular::class, 'approveMember'])->name('members.approve');
    Route::post('/members/{id}/reject', [AdminExtracurricular::class, 'rejectMember'])->name('members.reject');
    Route::post('/members/bulk-approve', [AdminExtracurricular::class, 'bulkApproveMember'])->name('members.bulk-approve');
    Route::post('/members/bulk-reject', [AdminExtracurricular::class, 'bulkRejectMember'])->name('members.bulk-reject');
    Route::delete('/members/{id}/cancel', [AdminExtracurricular::class, 'cancelMember'])->name('members.cancel');
});

Route::middleware(['auth', 'role:admin,superadmin'])->prefix('admin/extracurricular-import')->name('admin.extracurriculars.')->group(function () {
    Route::get('/', [AdminExtracurricular::class, 'importForm'])->name('import');
    Route::post('/preview', [AdminExtracurricular::class, 'preview'])->name('preview');
    Route::post('/store', [AdminExtracurricular::class, 'store'])->name('store');
});
