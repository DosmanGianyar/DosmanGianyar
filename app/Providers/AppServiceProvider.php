<?php

namespace App\Providers;

use App\Http\Middleware\EnforceSingleStudentWebSession;
use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Models\ConductLog;
use App\Observers\AnnouncementObserver;
use App\Observers\ConductLogObserver;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // Set seluruh penanggalan & Carbon ke bahasa Indonesia
        \Illuminate\Support\Carbon::setLocale('id');
        @setlocale(LC_TIME, 'id_ID.utf8', 'id_ID', 'indonesia', 'id');

        // Paksa HTTPS jika di environment produksi atau dibalik SSL reverse proxy
        if ($this->app->environment('production') || request()->header('x-forwarded-proto') === 'https') {
            URL::forceScheme('https');
        }

        Announcement::observe(AnnouncementObserver::class);
        ConductLog::observe(ConductLogObserver::class);

        // Satu sesi web aktif untuk SEMUA peran (Siswa, Guru, Pegawai, Orangtua, Admin/Filament)
        Event::listen(Login::class, function (Login $event): void {
            if ($event->guard === 'web' && request()->hasSession()) {
                request()->session()->put(EnforceSingleStudentWebSession::JUST_LOGGED_IN_KEY, true);
            }
        });
        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->guard === 'web' && $event->user && request()->hasSession()) {
                if (! request()->routeIs('logout')) {
                    ActivityLog::record('logout', null, [
                        'channel' => 'admin',
                        'summary' => 'Logout dari Panel Admin (' . ($event->user->role ?? 'admin') . ')',
                    ], (int) $event->user->getAuthIdentifier());
                }

                $cacheKey = EnforceSingleStudentWebSession::CACHE_PREFIX . $event->user->getAuthIdentifier();
                if (Cache::get($cacheKey) === request()->session()->getId()) {
                    Cache::forget($cacheKey);
                }
            }
        });

        // Max 5 login attempts per minute per login+IP
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)
                ->by(strtolower((string) $request->input('login')) . '|' . $request->ip())
                ->response(function () {
                    if (request()->expectsJson()) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Terlalu banyak percobaan login gagal. Coba lagi dalam 1 menit.',
                        ], 429);
                    }

                    return back()
                        ->withErrors(['login' => 'Terlalu banyak percobaan login. Coba lagi dalam 1 menit.'])
                        ->onlyInput('login');
                });
        });
    }
}
