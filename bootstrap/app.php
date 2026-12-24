<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetPublicLocale;
use App\Http\Middleware\TranslatePublicResponse;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('clientes', 'clientes/*')
            ? route('home', ['acceso' => 'clientes'])
            : route('login'));
        $middleware->alias([
            'admin' => \App\Http\Middleware\EnsureAdminUser::class,
            'client' => \App\Http\Middleware\EnsureClientUser::class,
            'admin.level' => \App\Http\Middleware\EnsureAdminLevel::class,
            'integration.token' => \App\Http\Middleware\EnsureIntegrationToken::class,
        ]);
        $middleware->web(append: [
            SecurityHeaders::class,
            SetPublicLocale::class,
            HandleInertiaRequests::class,
            TranslatePublicResponse::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->is('analytics/events'),
        );
    })->create();
