<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Portal;
use App\Services\Bitrix24\Bitrix24Client;
use App\Services\Bitrix24\Bitrix24InstallService;
use App\Services\Portal\EmbeddedPortalContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige que la UI embebida se abra desde Bitrix24 (auditoría S3).
 *
 * Acepta la petición si trae:
 *  - un bx_ctx válido (navegación dentro de la app), o
 *  - AUTH_ID + DOMAIN de Bitrix24 cuyo token confirma app.info (entrada desde el portal).
 *
 * El portal resuelto queda en $request->attributes; member_id / portal_domain de la query
 * ya no sirven para elegir portal.
 */
class AuthenticateBitrixPortal
{
    public function __construct(
        private readonly EmbeddedPortalContext $context,
        private readonly Bitrix24InstallService $installService,
        private readonly Bitrix24Client $bitrix24Client,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->input(EmbeddedPortalContext::PARAM, '');
        $portal = $this->context->resolve($token);

        if ($portal === null) {
            $portal = $this->fromBitrixAuth($request);
            $token = $portal !== null ? $this->context->issue($portal) : '';
        }

        if ($portal === null) {
            return response()->view('errors.bitrix-context', [], Response::HTTP_FORBIDDEN);
        }

        $request->attributes->set(EmbeddedPortalContext::REQUEST_PORTAL, $portal);
        $request->attributes->set(EmbeddedPortalContext::REQUEST_TOKEN, $token);

        return $next($request);
    }

    private function fromBitrixAuth(Request $request): ?Portal
    {
        $accessToken = (string) ($request->input('AUTH_ID') ?? $request->input('auth.access_token') ?? '');
        $domain = mb_strtolower(trim((string) ($request->input('DOMAIN') ?? $request->input('auth.domain') ?? ''), " \t\n\r\0\x0B,./"));
        $memberId = (string) ($request->input('member_id') ?? $request->input('MEMBER_ID') ?? $request->input('auth.member_id') ?? '');

        if ($accessToken === '' || ! $this->installService->isAllowedPortalDomain($domain)) {
            return null;
        }

        $portal = Portal::query()->where('portal_domain', $domain)->whereNull('uninstalled_at')->first();

        if ($portal === null || ($memberId !== '' && $portal->member_id !== $memberId)) {
            return null;
        }

        return $this->bitrix24Client->isValidAccessToken($domain, $accessToken) ? $portal : null;
    }
}
