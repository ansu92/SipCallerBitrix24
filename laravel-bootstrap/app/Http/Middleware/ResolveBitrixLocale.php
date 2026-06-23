<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveBitrixLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $language = strtolower((string) ($request->input('LANGUAGE_ID')
            ?? $request->input('lang')
            ?? data_get($request->input('PLACEMENT_OPTIONS'), 'LANGUAGE_ID')
            ?? config('app.locale')));

        app()->setLocale(str_starts_with($language, 'es') ? 'es' : 'en');

        return $next($request);
    }
}
