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
        $memberId = $request->input('member_id')
            ?? $request->input('MEMBER_ID')
            ?? $request->input('auth.member_id');
        $domain = $request->input('portal_domain')
            ?? $request->input('DOMAIN')
            ?? $request->input('auth.domain');

        $portal = $this->portalRepository->findByMemberIdOrDomain(
            is_string($memberId) && $memberId !== '' ? $memberId : null,
            is_string($domain) && $domain !== '' ? $domain : null,
        );

        if ($portal !== null) {
            return $portal;
        }

        return $this->resolveSinglePortalFallback();
    }

    private function resolveSinglePortalFallback(): ?Portal
    {
        try {
            $total = (int) Portal::query()->count();
        } catch (\Throwable) {
            return null;
        }

        if ($total === 0) {
            return null;
        }

        if ($total === 1) {
            return Portal::query()->first();
        }

        $prod = Portal::query()
            ->whereNotNull('application_token')
            ->orderBy('id')
            ->first();

        if ($prod !== null) {
            return $prod;
        }

        return Portal::query()
            ->orderBy('id')
            ->first();
    }
}
