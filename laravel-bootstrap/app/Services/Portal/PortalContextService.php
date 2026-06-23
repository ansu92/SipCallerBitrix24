<?php

declare(strict_types=1);

namespace App\Services\Portal;

use App\Models\Portal;
use App\Repositories\PortalRepository;
use Illuminate\Http\Request;

class PortalContextService
{
    public function __construct(
        private readonly PortalRepository $portalRepository,
    ) {
    }

    public function resolveFromRequest(Request $request): ?Portal
    {
        return $this->portalRepository->findByMemberIdOrDomain(
            $request->input('member_id')
                ?? $request->input('MEMBER_ID')
                ?? $request->input('auth.member_id'),
            $request->input('portal_domain')
                ?? $request->input('DOMAIN')
                ?? $request->input('auth.domain'),
        );
    }
}
