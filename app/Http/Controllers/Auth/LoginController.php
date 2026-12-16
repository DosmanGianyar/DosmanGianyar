<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnforceSingleStudentWebSession;
use App\Models\ActivityLog;
use App\Models\PiketSession;
use App\Models\User;
use App\Services\OrangtuaSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function showForm(): View|RedirectResponse
    {
        if (Auth::check()) {
            /** @var User $user */
            $user = Auth::user();
            return redirect($user->dashboardRoute());
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $request->validate([
            'login'    => ['required', 'string'],
            'password' => ['required', 'string', 'regex:/^\S+$/'],
        ], [
            'password.regex' => 'Password tidak boleh mengandung spasi.',
        ]);

        $loginInput = trim($request->input('login'));
        if (! str_contains($loginInput, '@')) {
            $loginInput = preg_replace('/\s+/', '', $loginInput);
        }

        $isEmailInput = str_contains($loginInput, '@');

        // Siswa/pengelola: hanya boleh login pakai NISN. Guru: NIP atau email. Admin: email.
        $user = $isEmailInput
            ? User::where('email', $loginInput)->first()
            : $this->findByUsername($loginInput);

        // Siswa/pengelola tidak boleh login pakai email — hanya NISN (kecuali akun siswa_demo/demo).
        if ($isEmailInput && $user && $user->isSiswa() && ! $user->isSiswaDemo() && ! str_contains((string) $user->email, 'demo')) {
            return back()
                ->withErrors(['login' => 'Siswa wajib menggunakan NISN untuk login, bukan Alamat Email.'])
                ->onlyInput('login');
        }

        if (! $user || ! Auth::attempt(
            ['email' => $user->email, 'password' => $request->input('password')],
            $request->boolean('remember')
        )) {
            return back()
                ->withErrors(['login' => 'NISN (siswa) / NIP atau Email (guru) / No. HP (orangtua) / password salah.'])
                ->onlyInput('login');
        }

        $request->session()->regenerate();

        /** @var User $user */
        $user = Auth::user();
        EnforceSingleStudentWebSession::registerActiveSession((int) $user->id, $request->session()->getId());
        $request->session()->forget(EnforceSingleStudentWebSession::JUST_LOGGED_IN_KEY);
        ActivityLog::record('login', null, [
            'channel' => 'web',
            'summary' => 'Login ke Portal Web (' . $user->role . ')',
        ], $user->id);

        if ($user->isPiket()) {
            $request->session()->forget(['piket_teacher_id', 'piket_teacher_name', 'piket_session_id']);
            return redirect()->route('piket.select-teacher');
        }

        return redirect($user->dashboardRoute());
    }

    private function findByUsername(string $input): ?User
    {
        // Siswa login dengan NISN, guru login dengan NIP, orangtua login dengan No. HP. NIS tidak lagi dipakai untuk login.
        $query = User::where('nisn', $input)->orWhere('nip', $input);

        $normalizedPhone = OrangtuaSyncService::normalizePhone($input);
        if ($normalizedPhone) {
            $query->orWhere(function ($q) use ($normalizedPhone) {
                $q->where('role', 'orangtua')->where('phone', $normalizedPhone);
            });
        }

        return $query->first();
    }

    public function logout(Request $request): RedirectResponse
    {
        $piketSessionId = $request->session()->get('piket_session_id');
        if ($piketSessionId) {
            $piketSession = PiketSession::where('id', $piketSessionId)
                ->whereNull('ended_at')
                ->first();
            if ($piketSession) {
                $piketSession->update(['ended_at' => now()]);
                ActivityLog::record('piket_duty_end', $piketSession, [
                    'teacher_id'   => $piketSession->teacher_id,
                    'teacher_name' => $request->session()->get('piket_teacher_name'),
                ]);
            }
        }

        $logoutUser = Auth::user();
        ActivityLog::record('logout', null, [
            'channel' => 'web',
            'summary' => 'Logout dari Portal Web' . ($logoutUser ? " ({$logoutUser->role})" : ''),
        ], $logoutUser?->id);
        if ($logoutUser instanceof User) {
            $cacheKey = EnforceSingleStudentWebSession::CACHE_PREFIX . $logoutUser->id;
            if (Cache::get($cacheKey) === $request->session()->getId()) {
                Cache::forget($cacheKey);
            }
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
