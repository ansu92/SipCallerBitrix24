<?php

declare(strict_types=1);

namespace App\Services\Portal;

use App\Models\Portal;
use Illuminate\Http\Request;

class PortalContextService
{
    /**
     * Portal verificado por el middleware AuthenticateBitrixPortal.
     *
     * Antes se buscaba por member_id / portal_domain de la query y, si no había ninguno,
     * se devolvía el primer portal de la base de datos (auditoría S3).
     */
    public function resolveFromRequest(Request $request): ?Portal
    {
        $portal = $request->attributes->get(EmbeddedPortalContext::REQUEST_PORTAL);

        return $portal instanceof Portal ? $portal : null;
    }

    public function contextToken(Request $request): ?string
    {
        $token = $request->attributes->get(EmbeddedPortalContext::REQUEST_TOKEN);

        return is_string($token) && $token !== '' ? $token : null;
    }
}
