<?php

use App\Http\Middleware\ActiveUser;
use App\Http\Middleware\SecureResponse;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(SecureResponse::class);
        $middleware->alias(['active' => ActiveUser::class]);
        $middleware->redirectUsersTo('/beranda');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['password', 'password_confirmation', 'current_password', 'token', 'code', 'answer', 'bek', 'ck', 'signature', 'proof', 'certificate_chain']);
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->expectsJson());
        $exceptions->report(function (QueryException $e) {
            Log::error('Kesalahan basis data', ['state' => $e->getCode()]);
        })->stop();
    })->create();
