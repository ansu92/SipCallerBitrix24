<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AllowBitrixIframeEmbedding
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->remove('X-Frame-Options');
        $response->headers->set('Content-Security-Policy', "frame-ancestors * 'self' https://*.bitrix24.com https://bitrix24.com", false);
        $response->headers->set('X-Content-Security-Policy', "frame-ancestors * 'self' https://*.bitrix24.com https://bitrix24.com", false);
        $response->headers->set('Referrer-Policy', 'no-referrer-when-downgrade');
        $response->headers->set('Permissions-Policy', 'fullscreen=(self "https://*.bitrix24.com"), clipboard-read=(self), clipboard-write=(self)');
        $cookies = $response->headers->getCookies();
        foreach ($cookies as $cookie) {
            if (method_exists($cookie, 'withSameSite')) {
                $patched = $cookie->withSameSite('none')->withSecure(true);
                $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
                $response->headers->setCookie($patched);
            }
        }

        return $response;
    }
}
