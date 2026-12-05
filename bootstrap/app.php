<?php

use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Responses\CsrfTokenMismatchResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\TokenMismatchException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'tenant' => IdentifyTenant::class,
            'superadmin' => EnsureSuperAdmin::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);

        // Konteks tenant dipasang pada semua request web maupun API.
        $middleware->web(append: [IdentifyTenant::class]);
        $middleware->api(append: [IdentifyTenant::class]);
        $middleware->throttleApi();

        // WAJIB: jalankan IdentifyTenant sebelum route model binding sehingga
        // model yang di-bind otomatis tersaring oleh global scope tenant.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: IdentifyTenant::class,
        );

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        /*
        |----------------------------------------------------------------------
        | Penanganan 419 "Page Expired" (CSRF / sesi kedaluwarsa)
        |----------------------------------------------------------------------
        | Ditangani terpusat agar pengguna tidak pernah melihat halaman error
        | mentah: form dikembalikan dengan pesan ramah, sedangkan permintaan
        | JSON/AJAX menerima 419 + flag "refresh" untuk memperbarui token.
        */
        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            return app(CsrfTokenMismatchResponse::class)($request);
        });

        // Menangkap juga abort(419) yang dipicu manual di luar middleware CSRF.
        $exceptions->render(function (HttpException $e, Request $request) {
            return $e->getStatusCode() === CsrfTokenMismatchResponse::STATUS
                ? app(CsrfTokenMismatchResponse::class)($request)
                : null;
        });
    })->create();
