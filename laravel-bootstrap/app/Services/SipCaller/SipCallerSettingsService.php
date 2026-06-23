<?php

declare(strict_types=1);

namespace App\Services\SipCaller;

use App\Models\Portal;
use App\Models\SipCallerAccount;
use Illuminate\Support\Carbon;

class SipCallerSettingsService
{
    public function __construct(
        private readonly SipCallerClient $sipCallerClient,
    ) {
    }

    public function verifyCredentials(array $data): array
    {
        $probeAccount = new SipCallerAccount([
            'account_id' => (string) $data['account_id'],
            'api_key_token' => (string) $data['api_key_token'],
        ]);

        return $this->sipCallerClient->listCampaigns($probeAccount);
    }

    public function upsert(Portal $portal, array $data, array $campaignsResponse = []): SipCallerAccount
    {
        $account = $portal->sipCallerAccounts()->updateOrCreate(
            [
                'account_id' => (string) $data['account_id'],
            ],
            [
                'api_key_token' => (string) $data['api_key_token'],
                'default_campaign_id' => $data['default_campaign_id'] !== '' ? (string) $data['default_campaign_id'] : null,
                'webhook_secret' => $data['webhook_secret'] !== '' ? (string) $data['webhook_secret'] : null,
                'is_active' => true,
                'metadata' => [
                    'last_verified_at' => Carbon::now()->toIso8601String(),
                    'campaigns_preview_count' => $this->extractCampaignCount($campaignsResponse),
                ],
            ],
        );

        $portal->sipCallerAccounts()
            ->whereKeyNot($account->id)
            ->update(['is_active' => false]);

        return $account->refresh();
    }

    public function extractCampaignOptions(array $campaignsResponse): array
    {
        $items = $campaignsResponse['items'] ?? $campaignsResponse['result'] ?? $campaignsResponse;

        if (! is_array($items)) {
            return [];
        }

        $options = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $campaignId = $item['id'] ?? null;
            $campaignName = $item['name'] ?? $campaignId;

            if ($campaignId === null) {
                continue;
            }

            $options[] = [
                'id' => (string) $campaignId,
                'name' => (string) $campaignName,
            ];
        }

        return $options;
    }

    private function extractCampaignCount(array $campaignsResponse): int
    {
        return count($this->extractCampaignOptions($campaignsResponse));
    }
}
