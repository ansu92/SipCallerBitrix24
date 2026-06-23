<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Portal;

class PortalRepository
{
    public function findByMemberIdOrDomain(?string $memberId, ?string $domain): ?Portal
    {
        if (($memberId === null || $memberId === '') && ($domain === null || $domain === '')) {
            return null;
        }

        return Portal::query()
            ->when($memberId !== null && $memberId !== '', fn ($query) => $query->where('member_id', $memberId))
            ->when($domain !== null && $domain !== '', function ($query) use ($memberId, $domain) {
                if ($memberId !== null && $memberId !== '') {
                    $query->orWhere('portal_domain', $domain);

                    return;
                }

                $query->where('portal_domain', $domain);
            })
            ->first();
    }
}
