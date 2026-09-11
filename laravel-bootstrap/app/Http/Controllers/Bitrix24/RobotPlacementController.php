<?php

declare(strict_types=1);

namespace App\Http\Controllers\Bitrix24;

use App\Http\Controllers\Controller;
use App\Services\Portal\PortalContextService;
use App\Services\SipCaller\SipCallerSettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Throwable;

class RobotPlacementController extends Controller
{
    public function __construct(
        private readonly PortalContextService $portalContextService,
        private readonly SipCallerSettingsService $settingsService,
    ) {
    }

    public function __invoke(Request $request): View
    {
        $placementOptions = $request->input('PLACEMENT_OPTIONS', []);
        $currentValues = data_get($placementOptions, 'current_values', []);

        $portal = $this->portalContextService->resolveFromRequest($request);
        $campaignsMeta = [];
        $loadCampaignsError = null;
        $activeCampaignIds = [];

        if ($portal !== null) {
            $account = $portal->sipCallerAccounts()->where('is_active', true)->first();

            if ($account !== null) {
                try {
                    $campaignsResponse = $this->settingsService->verifyCredentials([
                        'account_id' => $account->account_id,
                        'api_key_token' => $account->api_key_token,
                    ]);

                    $parsed = $this->settingsService->extractCampaignOptions($campaignsResponse);

                    foreach ($parsed as $c) {
                        $varNames = $c['var_names'] ?? [];
                        if (! is_array($varNames)) {
                            $varNames = [];
                        }

                        $campaignsMeta[] = [
                            'id' => (string) $c['id'],
                            'name' => (string) $c['name'],
                            'state' => isset($c['state']) ? (string) $c['state'] : 'Unknown',
                            'numbers_count' => isset($c['numbers_count']) ? (int) $c['numbers_count'] : 0,
                            'var_names' => array_values(array_filter(array_map('strval', $varNames))),
                        ];

                        if (($c['state'] ?? null) === 'Active') {
                            $activeCampaignIds[] = (string) $c['id'];
                        }
                    }
                } catch (Throwable $e) {
                    $loadCampaignsError = $e->getMessage();
                }
            }
        }

        $selectedCampaignId = (string) ($currentValues['campaign_id'] ?? '');
        if ($selectedCampaignId === '' && $activeCampaignIds !== []) {
            $selectedCampaignId = (string) $activeCampaignIds[0];
        }

        $initialVariables = [];
        $additionalJson = (string) ($currentValues['additional_variables_json'] ?? '');
        if ($additionalJson !== '' && $additionalJson !== '{}' && $additionalJson !== '[]') {
            try {
                $decoded = json_decode($additionalJson, true);
                if (is_array($decoded) && ! array_is_list($decoded)) {
                    foreach ($decoded as $k => $v) {
                        $initialVariables[(string) $k] = (string) $v;
                    }
                }
            } catch (Throwable) {
            }
        }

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
