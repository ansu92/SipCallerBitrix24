<?php

declare(strict_types=1);

use App\Http\Middleware\AllowBitrixIframeEmbedding;
use App\Http\Middleware\AuthenticateBitrixPortal;
use App\Http\Middleware\ResolveBitrixLocale;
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
        // append (no use): use() reemplaza toda la pila global de Laravel (proxies,
        // mantenimiento, tamaño de POST, TrimStrings...).
        $middleware->append([
            AllowBitrixIframeEmbedding::class,
        ]);
        $middleware->alias([
            'resolve.bitrix.locale' => ResolveBitrixLocale::class,
            'bitrix.portal' => AuthenticateBitrixPortal::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
