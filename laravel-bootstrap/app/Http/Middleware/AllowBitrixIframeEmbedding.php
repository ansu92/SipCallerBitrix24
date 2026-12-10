<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Portal;
use App\Services\Portal\EmbeddedPortalContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Permite mostrar la app dentro del iframe de Bitrix24 y solo ahí (auditoría S9).
 *
 * Antes frame-ancestors incluía "*", con lo que cualquier web podía incrustarla.
 */
class AllowBitrixIframeEmbedding
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $ancestors = implode(' ', $this->frameAncestors($request));

        $response->headers->remove('X-Frame-Options');
        $response->headers->remove('X-Content-Security-Policy');
        $response->headers->set('Content-Security-Policy', 'frame-ancestors '.$ancestors);
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Permissions-Policy', 'fullscreen=(self), clipboard-read=(self), clipboard-write=(self)');

        // Dentro del iframe de Bitrix24 la cookie de sesión (CSRF) solo viaja con SameSite=None; Secure.
        foreach ($response->headers->getCookies() as $cookie) {
            $patched = $cookie->withSameSite('none')->withSecure(true);
            $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            $response->headers->setCookie($patched);
        }

        return $response;
    }

    /**
     * @return array<int, string>
     */
    private function frameAncestors(Request $request): array
    {
        $sources = ["'self'"];

        foreach ((array) config('bitrix24.frame_ancestor_domains', []) as $domain) {
            $domain = trim((string) $domain);
            if ($domain !== '') {
                $sources[] = 'https://*.'.$domain;
            }
        }

        // Portal verificado de esta petición (también cubre portales con dominio propio).
        $portal = $request->attributes->get(EmbeddedPortalContext::REQUEST_PORTAL);
        if ($portal instanceof Portal && preg_match('/^[a-z0-9.-]+$/', (string) $portal->portal_domain) === 1) {
            $sources[] = 'https://'.$portal->portal_domain;
        }

        return array_values(array_unique($sources));
    }
}
