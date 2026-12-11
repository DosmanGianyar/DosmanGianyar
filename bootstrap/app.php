<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Mengizinkan semua proxy agar header HTTPS dari Nginx utama terbaca dengan benar
        $middleware->trustProxies(at: '*');

        // Pastikan akun siswa hanya aktif di 1 browser/perangkat web pada satu waktu
        $middleware->appendToGroup('web', \App\Http\Middleware\EnforceSingleStudentWebSession::class);

        $middleware->alias([
            'role'                  => \App\Http\Middleware\RoleMiddleware::class,
            'piket.teacher'         => \App\Http\Middleware\EnsurePiketTeacherSelected::class,
            'guest'                 => \App\Http\Middleware\RedirectIfAuthenticated::class,
            'device.lock'           => \App\Http\Middleware\DeviceLock::class,
            'force.password.change' => \App\Http\Middleware\ForcePasswordChange::class,
            'integration.key'       => \App\Http\Middleware\IntegrationApiKey::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
