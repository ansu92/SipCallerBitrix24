<?php

declare(strict_types=1);

namespace App\Http\Controllers\Bitrix24;

use App\Http\Controllers\Controller;
use App\Services\Portal\PortalContextService;
use App\Services\SipCaller\SipCallerClient;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Throwable;

class RobotPlacementController extends Controller
{
    public function __construct(
        private readonly PortalContextService $portalContextService,
        private readonly SipCallerClient $sipCallerClient,
    ) {}

    public function __invoke(Request $request): View
    {
        $placementOptions = (array) $request->input('PLACEMENT_OPTIONS', []);
        $currentValues = (array) data_get($placementOptions, 'current_values', []);

        $account = $this->portalContextService->resolveFromRequest($request)?->activeSipCallerAccount;
        $campaignsMeta = [];
        $loadCampaignsError = null;

        if ($account !== null) {
            try {
                foreach ($this->sipCallerClient->campaignOptions($account) as $campaign) {
                    $campaignsMeta[] = [
                        'id' => $campaign['id'],
                        'name' => $campaign['name'],
                        'state' => $campaign['state'] ?? 'Unknown',
                        'numbers_count' => (int) ($campaign['numbers_count'] ?? 0),
                        'var_names' => $campaign['var_names'],
                    ];
                }
            } catch (Throwable $e) {
                $loadCampaignsError = $e->getMessage();
            }
        }

        $selectedCampaignId = (string) ($currentValues['campaign_id'] ?? '');
        if ($selectedCampaignId === '') {
            $firstActive = collect($campaignsMeta)->firstWhere('state', 'Active');
            $selectedCampaignId = (string) ($firstActive['id'] ?? '');
        }

        // json_decode sin JSON_THROW_ON_ERROR no lanza: el try/catch que había no hacía nada (auditoría U4).
        $decoded = json_decode((string) ($currentValues['additional_variables_json'] ?? ''), true);
        $initialVariables = is_array($decoded) && ! array_is_list($decoded)
            ? array_map('strval', array_filter($decoded, 'is_scalar'))
            : [];

        return view('bitrix24.robot-placement', [
            'placementOptions' => $placementOptions,
            'currentValues' => $currentValues,
            'campaignsMeta' => $campaignsMeta,
            'loadCampaignsError' => $loadCampaignsError,
            'selectedCampaignId' => $selectedCampaignId,
            'initialVariables' => (object) $initialVariables,
        ]);
    }
}
