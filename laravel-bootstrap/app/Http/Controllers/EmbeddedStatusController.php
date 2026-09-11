<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Portal\PortalContextService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class EmbeddedStatusController extends Controller
{
    public function __construct(
        private readonly PortalContextService $portalContextService,
    ) {
    }

    public function __invoke(Request $request): View
    {
        $portal = $this->portalContextService->resolveFromRequest($request);
        $dispatches = $portal?->campaignDispatches()
            ->latest('id')
            ->limit(10)
            ->get([
                'id',
                'campaign_id',
                'phone_number',
                'contact_name',
                'bitrix_entity_type_id',
                'bitrix_entity_id',
                'status',
                'created_at',
                'processed_at',
            ]) ?? collect();

        $receipts = $portal?->webhookReceipts()
            ->latest('id')
            ->limit(10)
            ->get([
                'id',
                'sipcaller_account_id',
                'external_event_id',
                'source',
                'status',
                'created_at',
                'processed_at',
            ]) ?? collect();

        $activeAccount = $portal?->sipCallerAccounts()->where('is_active', true)->first([
            'id',
            'account_id',
            'default_campaign_id',
        ]);

        $context = [
            'member_id' => $request->input('member_id')
                ?? $request->input('MEMBER_ID')
                ?? $request->input('auth.member_id')
                ?? $portal?->member_id,
            'portal_domain' => $request->input('portal_domain')
                ?? $request->input('DOMAIN')
                ?? $request->input('auth.domain')
                ?? $portal?->portal_domain,
            'lang' => $request->input('LANG')
                ?? $request->input('LANGUAGE_ID')
                ?? app()->getLocale(),
            'placement' => $request->input('PLACEMENT'),
        ];

        return view('app.status', [
            'portal' => $portal,
            'activeAccount' => $activeAccount,
            'dispatches' => $dispatches,
            'receipts' => $receipts,
            'bitrixContext' => [
                'domain' => $context['portal_domain'],
                'language' => app()->getLocale(),
                'placement' => $context['placement'],
            ],
            'context' => $context,
        ]);
    }
}
