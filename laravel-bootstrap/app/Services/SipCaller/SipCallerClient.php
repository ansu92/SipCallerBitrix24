<?php

declare(strict_types=1);

namespace App\Services\SipCaller;

use App\Models\SipCallerAccount;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SipCallerClient
{
    public function listCampaigns(SipCallerAccount $account, array $filter = ['state' => 'Active']): array
    {
        $response = $this->client($account)->get('/accounts/'.$account->account_id.'/campaigns', [
            'filter' => json_encode($filter, JSON_THROW_ON_ERROR),
        ]);

        return $this->parseResponse($response->status(), $response->json());
    }

    /**
     * Campañas activas ya normalizadas (id, name, state, numbers_count, var_names).
     *
     * Se cachean por cuenta (sipcaller.campaigns_cache_seconds): antes cada envío del robot
     * y cada pantalla volvían a pedir la lista a SipCaller (auditoría D6).
     *
     * @return array<int, array{id: string, name: string, state: ?string, numbers_count: ?int, var_names: array<int, string>}>
     */
    public function campaignOptions(SipCallerAccount $account, bool $fresh = false): array
    {
        $ttl = (int) config('sipcaller.campaigns_cache_seconds', 300);

        if (! $account->exists || $ttl <= 0) {
            return self::parseCampaignOptions($this->listCampaigns($account));
        }

        $key = self::campaignsCacheKey($account);

        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, $ttl, fn (): array => self::parseCampaignOptions($this->listCampaigns($account)));
    }

    public static function forgetCampaigns(SipCallerAccount $account): void
    {
        Cache::forget(self::campaignsCacheKey($account));
    }

    /**
     * @return array<int, array{id: string, name: string, state: ?string, numbers_count: ?int, var_names: array<int, string>}>
     */
    public static function parseCampaignOptions(array $campaignsResponse): array
    {
        $items = $campaignsResponse['items'] ?? $campaignsResponse['result'] ?? $campaignsResponse;

        if (is_array($items) && ! array_is_list($items) && isset($items['data']) && is_array($items['data'])) {
            $items = $items['data'];
        }

        if (! is_array($items)) {
            return [];
        }

        $options = [];

        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['id'])) {
                continue;
            }

            $varNames = array_values(array_filter(
                is_array($item['varNames'] ?? null) ? $item['varNames'] : [],
                static fn ($vn): bool => is_string($vn) && $vn !== '',
            ));

            $options[] = [
                'id' => (string) $item['id'],
                'name' => (string) ($item['name'] ?? $item['id']),
                'state' => isset($item['state']) ? (string) $item['state'] : null,
                'numbers_count' => isset($item['numbersCount']) ? (int) $item['numbersCount'] : null,
                'var_names' => $varNames,
            ];
        }

        return $options;
    }

    public function addNumbersToCampaign(
        SipCallerAccount $account,
        string $campaignId,
        array $numbers,
        array $varNames = [],
    ): array {
        $query = [];

        if ($varNames !== []) {
            $query['varNames'] = json_encode(array_values($varNames), JSON_THROW_ON_ERROR);
        }

        $response = $this->client($account)
            ->post('/accounts/'.rawurlencode((string) $account->account_id).'/campaigns/'.rawurlencode($campaignId).'/numbers?'.http_build_query($query), $numbers);

        return $this->parseResponse($response->status(), $response->json());
    }

    private static function campaignsCacheKey(SipCallerAccount $account): string
    {
        return 'sipcaller:campaigns:'.$account->getKey();
    }

    private function client(SipCallerAccount $account): PendingRequest
    {
        return Http::baseUrl((string) config('sipcaller.base_url'))
            ->timeout((int) config('sipcaller.timeout', 15))
            ->acceptJson()
            ->withToken((string) $account->api_key_token);
    }

    private function parseResponse(int $status, mixed $body): array
    {
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('SipCaller request failed with HTTP '.$status.'.');
        }

        return is_array($body) ? $body : ['result' => $body];
    }
}
