<?php

declare(strict_types=1);

namespace App\Services\Integration;

use App\Models\CampaignDispatch;
use App\Models\Portal;
use App\Models\SipCallerAccount;
use App\Repositories\CampaignDispatchRepository;
use App\Services\SipCaller\SipCallerClient;
use App\Services\SipCaller\SipCallerSettingsService;
use RuntimeException;
use Throwable;

class DispatchContactToCampaignService
{
    public function __construct(
        private readonly CampaignDispatchRepository $dispatchRepository,
        private readonly SipCallerClient $sipCallerClient,
        private readonly SipCallerSettingsService $sipCallerSettingsService,
    ) {
    }

    public function dispatch(Portal $portal, array $properties, array $payload): CampaignDispatch
    {
        $account = $portal->sipCallerAccounts()->where('is_active', true)->first();

        if (! $account instanceof SipCallerAccount) {
            throw new RuntimeException('No active SipCaller account configured for this portal.');
        }

        $campaignId = (string) ($properties['campaign_id'] ?? '');
        $dispatch = $this->dispatchRepository->createPending($portal, $account, $properties, $payload);
        [$varNames, $varValues] = $this->resolveCampaignVariablesOrder($portal, $account, $campaignId, $properties);

        $numbersPayload = [[
            'number' => (string) ($properties['phone_number'] ?? ''),
            'varValues' => $varValues,
        ]];

        try {
            $response = $this->sipCallerClient->addNumbersToCampaign(
                $account,
                $campaignId,
                $numbersPayload,
                $varNames,
            );
        } catch (Throwable $e) {
            // Antes el registro se quedaba en "pending" para siempre (auditoría B3).
            $this->dispatchRepository->markFailed($dispatch, $e->getMessage());

            throw $e;
        }

        return $this->dispatchRepository->markSent($dispatch, $response);
    }

    /**
     * @return array{0: array<int, string>, 1: array<int, string>}
     */
    private function resolveCampaignVariablesOrder(Portal $portal, SipCallerAccount $account, string $campaignId, array $properties): array
    {
        $legacyVariables = $this->extractVariables((string) ($properties['additional_variables_json'] ?? ''));
        if (! is_array($legacyVariables)) {
            $legacyVariables = [];
        }

        $selectedVarNames = $this->fetchVarNamesForCampaign($portal, $account, $campaignId);
        $orderedValuesRaw = (string) ($properties['campaign_var_values_ordered'] ?? '');

        if ($orderedValuesRaw === '' && $legacyVariables === []) {
            return [[], []];
        }

        if ($orderedValuesRaw !== '' && $selectedVarNames !== []) {
            $values = array_map(
                static fn ($v): string => trim((string) $v),
                explode(',', $orderedValuesRaw),
            );
            $valuesCount = count($values);
            $namesCount = count($selectedVarNames);

            if ($valuesCount < $namesCount) {
                $values = array_merge($values, array_fill(0, $namesCount - $valuesCount, ''));
            } elseif ($valuesCount > $namesCount) {
                $values = array_slice($values, 0, $namesCount);
            }

            $orderedPairs = [];
            foreach ($selectedVarNames as $idx => $name) {
                $val = isset($values[$idx]) ? trim((string) $values[$idx]) : '';
                if ($val === '' && ! empty($properties['contact_name']) && $name === 'Name') {
                    $val = (string) $properties['contact_name'];
                }

                $orderedPairs[(string) $name] = $val;
            }

            if ($legacyVariables !== []) {
                foreach ($legacyVariables as $k => $v) {
                    if (! array_key_exists((string) $k, $orderedPairs)) {
                        $orderedPairs[(string) $k] = (string) $v;
                    }
                }
            }

            return [
                array_values(array_keys($orderedPairs)),
                array_values(array_map('strval', $orderedPairs)),
            ];
        }

        return [
            array_values(array_keys($legacyVariables)),
            array_values(array_map('strval', $legacyVariables)),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function fetchVarNamesForCampaign(Portal $portal, SipCallerAccount $account, string $campaignId): array
    {
        if ($campaignId === '') {
            return [];
        }

        try {
            $response = $this->sipCallerClient->listCampaigns($account);
            $items = $this->sipCallerSettingsService->extractCampaignOptions($response);

            foreach ($items as $item) {
                $id = (string) ($item['id'] ?? '');
                if ($id !== $campaignId) {
                    continue;
                }

                $varNames = $item['var_names'] ?? [];
                if (! is_array($varNames) || $varNames === []) {
                    return [];
                }

                return array_values(array_filter(array_map(
                    static fn ($v): string => trim((string) $v),
                    $varNames,
                )));
            }
        } catch (Throwable) {
            return [];
        }

        return [];
    }

    private function extractVariables(string $rawJson): array
    {
        $trimmed = trim($rawJson);

        if ($trimmed === '' || $trimmed === '{}' || $trimmed === '[]') {
            return [];
        }

        try {
            $decoded = json_decode($trimmed, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return [];
        }

        if (! is_array($decoded) || array_is_list($decoded)) {
            return [];
        }

        return $decoded;
    }
}
