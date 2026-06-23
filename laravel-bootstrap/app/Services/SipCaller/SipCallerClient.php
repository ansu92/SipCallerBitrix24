<?php

declare(strict_types=1);

namespace App\Services\SipCaller;

use App\Models\SipCallerAccount;
use Illuminate\Http\Client\PendingRequest;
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
            ->post('/accounts/'.$account->account_id.'/campaigns/'.$campaignId.'/numbers?'.http_build_query($query), $numbers);

        return $this->parseResponse($response->status(), $response->json());
    }

    private function client(SipCallerAccount $account): PendingRequest
    {
        return Http::baseUrl((string) config('sipcaller.base_url'))
            ->timeout((int) config('sipcaller.timeout', 15))
            ->acceptJson()
            ->withToken($account->api_key_token);
    }

    private function parseResponse(int $status, mixed $body): array
    {
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('SipCaller request failed with HTTP '.$status.'.');
        }

        return is_array($body) ? $body : ['result' => $body];
    }
}
