<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Portal\PortalContextService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmbeddedAppController extends Controller
{
    public function __construct(
        private readonly PortalContextService $portalContextService,
    ) {
    }

    public function __invoke(Request $request): View|RedirectResponse
    {
        $placement = (string) $request->input('PLACEMENT');
        $robotPlacements = ['ROBOT_ACTIVITY', 'ROBOT', 'CRM_ROBOT_ACTIVITY', 'TASK_ROBOT_ACTIVITY', 'BIZPROC_ROBOT_ACTIVITY'];
        $trimmed = strtoupper(trim($placement));
        if (in_array($trimmed, $robotPlacements, true)) {
            $targetQuery = array_filter([
                'DOMAIN' => $request->input('DOMAIN') ?? $request->input('auth.domain'),
                'MEMBER_ID' => $request->input('MEMBER_ID') ?? $request->input('auth.member_id'),
                'LANG' => $request->input('LANG') ?? $request->input('LANGUAGE_ID'),
                'PLACEMENT' => $placement !== '' ? $placement : 'ROBOT_ACTIVITY',
                'PLACEMENT_OPTIONS' => $request->input('PLACEMENT_OPTIONS'),
                'bx_ctx' => $this->portalContextService->contextToken($request),
            ], static fn ($v): bool => $v !== null && $v !== [] && $v !== '');

            return redirect()->to(route('bitrix24.placement.robot').'?'.http_build_query($targetQuery), 302);
        }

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
