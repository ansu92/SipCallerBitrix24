<?php

declare(strict_types=1);

namespace App\Services\Integration;

use App\Models\CampaignDispatch;
use App\Models\Portal;
use App\Models\SipCallerAccount;
use App\Repositories\CampaignDispatchRepository;
use App\Services\SipCaller\SipCallerClient;
use RuntimeException;

class DispatchContactToCampaignService
{
    public function __construct(
        private readonly CampaignDispatchRepository $dispatchRepository,
        private readonly SipCallerClient $sipCallerClient,
    ) {
    }

    public function dispatch(Portal $portal, array $properties, array $payload): CampaignDispatch
    {
        $account = $portal->sipCallerAccounts()->where('is_active', true)->first();

        if (! $account instanceof SipCallerAccount) {
            throw new RuntimeException('No active SipCaller account configured for this portal.');
        }

        $dispatch = $this->dispatchRepository->createPending($portal, $account, $properties, $payload);
        $variables = $this->extractVariables((string) ($properties['additional_variables_json'] ?? ''));
        $numbersPayload = [[
            'number' => (string) $properties['phone_number'],
            'varValues' => array_values($variables),
        ]];

        $response = $this->sipCallerClient->addNumbersToCampaign(
            $account,
            (string) $properties['campaign_id'],
            $numbersPayload,
            array_keys($variables),
        );

        return $this->dispatchRepository->markSent($dispatch, $response);
    }

    private function extractVariables(string $rawJson): array
    {
        if ($rawJson === '') {
            return [];
        }

        $decoded = json_decode($rawJson, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('additional_variables_json must be a valid JSON object.');
        }

        return $decoded;
    }
}
