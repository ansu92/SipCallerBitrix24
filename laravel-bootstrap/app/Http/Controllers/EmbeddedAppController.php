<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Portal\PortalContextService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class EmbeddedAppController extends Controller
{
    public function __construct(
        private readonly PortalContextService $portalContextService,
    ) {
    }

    public function __invoke(Request $request): View
    {
        $portal = $this->portalContextService->resolveFromRequest($request);
        $activeAccount = $portal?->sipCallerAccounts()->where('is_active', true)->first();

        return view('welcome', [
            'bitrixContext' => [
                'domain' => $request->input('DOMAIN') ?? $request->input('auth.domain'),
                'language' => app()->getLocale(),
                'placement' => $request->input('PLACEMENT'),
            ],
            'portalSummary' => [
                'installed' => $portal !== null,
                'member_id' => $portal?->member_id,
                'active_account_id' => $activeAccount?->account_id,
            ],
            'endpoints' => [
                'install' => route('bitrix24.install'),
                'robotExecute' => route('bitrix24.robot.execute'),
                'sipCallerWebhook' => route('webhooks.sipcaller'),
                'robotPlacement' => route('bitrix24.placement.robot'),
                'settings' => route('settings.sipcaller.edit', [
                    'portal_domain' => $portal?->portal_domain ?? $request->input('DOMAIN') ?? $request->input('auth.domain'),
                    'member_id' => $portal?->member_id ?? $request->input('MEMBER_ID') ?? $request->input('auth.member_id'),
                ]),
            ],
        ]);
    }
}
