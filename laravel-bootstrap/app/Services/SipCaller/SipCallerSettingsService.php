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
    ) {}

    /**
     * Comprueba unas credenciales nuevas pidiendo las campañas con ellas (no se guarda nada).
     */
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
                'webhook_secret' => ($data['webhook_secret'] ?? '') !== '' ? (string) $data['webhook_secret'] : null,
                'is_active' => true,
                'metadata' => [
                    'last_verified_at' => Carbon::now()->toIso8601String(),
                    'campaigns_preview_count' => count(SipCallerClient::parseCampaignOptions($campaignsResponse)),
                ],
            ],
        );

        $portal->sipCallerAccounts()
            ->whereKeyNot($account->id)
            ->update(['is_active' => false]);

        // Credenciales nuevas: la lista cacheada puede ser de la clave anterior.
        SipCallerClient::forgetCampaigns($account);

        return $account->refresh();
    }
}
