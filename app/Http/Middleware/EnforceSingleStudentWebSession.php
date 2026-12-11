<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnforceSingleStudentWebSession
{
    public const CACHE_PREFIX = 'user_active_web_session:';
    public const JUST_LOGGED_IN_KEY = '_single_session_just_logged_in';

    public static function registerActiveSession(int $userId, string $sessionId): void
    {
        if ($sessionId === '') {
            return;
        }

        Cache::put(self::CACHE_PREFIX . $userId, $sessionId, now()->addDays(30));

        if (config('session.driver') === 'database') {
            try {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $userId)
                    ->where('id', '!=', $sessionId)
                    ->delete();
            } catch (\Throwable) {
                // abaikan jika tabel sessions belum tersedia
            }
        }
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $userId = (int) Auth::id();
            $currentSessionId = $request->session()->getId();

            // Jika sesi ini baru saja selesai login (termasuk Filament /admin/login setelah regenerate),
            // daftarkan sesi ini sebagai satu-satunya sesi aktif sehingga perangkat lama ter-logout.
            if ($request->session()->pull(self::JUST_LOGGED_IN_KEY) === true) {
                self::registerActiveSession($userId, $currentSessionId);
                return $next($request);
            }

            $cacheKey = self::CACHE_PREFIX . $userId;
            $activeSessionId = Cache::get($cacheKey);

            if (is_string($activeSessionId) && $activeSessionId !== '' && $activeSessionId !== $currentSessionId) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => 'Akun Anda telah login di perangkat lain. Sesi di perangkat ini otomatis diakhiri.',
                        'code'    => 'SESSION_REPLACED',
                    ], 401);
                }

                $target = $request->is('admin*') ? url('/admin/login') : route('login');
                return redirect($target)->withErrors([
                    'login' => 'Akun Anda telah login di perangkat lain. Sesi di perangkat ini otomatis diakhiri.',
                ]);
            }

            if (! $activeSessionId && $currentSessionId !== '') {
                Cache::put($cacheKey, $currentSessionId, now()->addDays(30));
            }
        }

        return $next($request);
    }
}
