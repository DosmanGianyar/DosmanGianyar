<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class EnforceSingleStudentWebSession
{
    public const CACHE_PREFIX = 'student_active_web_session:';

    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            /** @var \App\Models\User $user */
            $user = Auth::user();
            if ($user->isSiswa()) {
                $cacheKey = self::CACHE_PREFIX . $user->id;
                $currentSessionId = $request->session()->getId();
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

                    return redirect()->route('login')->withErrors([
                        'login' => 'Akun Anda telah login di perangkat lain. Sesi di perangkat ini otomatis diakhiri.',
                    ]);
                }

                if (! $activeSessionId && $currentSessionId !== '') {
                    Cache::put($cacheKey, $currentSessionId, now()->addDays(30));
                }
            }
        }

        return $next($request);
    }
}
