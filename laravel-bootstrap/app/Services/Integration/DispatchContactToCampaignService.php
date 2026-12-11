<?php

declare(strict_types=1);

namespace App\Services\Integration;

use App\Models\CampaignDispatch;
use App\Models\Portal;
use App\Models\SipCallerAccount;
use App\Repositories\CampaignDispatchRepository;
use App\Services\SipCaller\SipCallerClient;
use RuntimeException;
use Throwable;

class DispatchContactToCampaignService
{
    public function __construct(
        private readonly CampaignDispatchRepository $dispatchRepository,
        private readonly SipCallerClient $sipCallerClient,
    ) {}

    /**
     * Crea el registro del envío en estado "pending" sin llamar a SipCaller.
     */
    public function createPending(Portal $portal, array $properties, array $payload): CampaignDispatch
    {
        $account = $portal->activeSipCallerAccount;

        if (! $account instanceof SipCallerAccount) {
            throw new RuntimeException('No active SipCaller account configured for this portal.');
        }

        return $this->dispatchRepository->createPending($portal, $account, $properties, $payload);
    }

    /**
     * Añade el número a la campaña. Si SipCaller falla, el envío queda en "failed"
     * (antes se quedaba en "pending" para siempre, auditoría B3) y se relanza la excepción.
     */
    public function fail(CampaignDispatch $dispatch, string $reason): CampaignDispatch
    {
        return $this->dispatchRepository->markFailed($dispatch, $reason);
    }

    public function send(CampaignDispatch $dispatch): CampaignDispatch
    {
        $account = $dispatch->sipCallerAccount;

        if (! $account instanceof SipCallerAccount) {
            return $this->dispatchRepository->markFailed($dispatch, 'SipCaller account no longer exists.');
        }

        $properties = (array) data_get($dispatch->payload, 'properties', []);

        $rawValues = trim((string) ($properties['campaign_var_values_ordered'] ?? ''));

        try {
            // Sin valores en el robot no se envían variables (mismo comportamiento que antes).
            $varNames = $rawValues === '' ? [] : $this->campaignVarNames($account, (string) $dispatch->campaign_id);
            $varValues = $this->orderedValues($varNames, $rawValues);

            $response = $this->sipCallerClient->addNumbersToCampaign(
                $account,
                (string) $dispatch->campaign_id,
                [['number' => (string) $dispatch->phone_number, 'varValues' => $varValues]],
                $varNames,
            );
        } catch (Throwable $e) {
            $this->dispatchRepository->markFailed($dispatch, $e->getMessage());

            throw $e;
        }

        return $this->dispatchRepository->markSent($dispatch, $response);
    }

    /**
     * Nombres de variables de la campaña en el orden que espera SipCaller.
     *
     * @return array<int, string>
     */
    private function campaignVarNames(SipCallerAccount $account, string $campaignId): array
    {
        if ($campaignId === '') {
            return [];
        }

        foreach ($this->sipCallerClient->campaignOptions($account) as $campaign) {
            if ($campaign['id'] === $campaignId) {
                return array_values(array_filter(array_map('trim', $campaign['var_names'])));
            }
        }

        return [];
    }

    /**
     * Valores "v1, v2, ..." del robot, ajustados al número de variables de la campaña.
     *
     * @param  array<int, string>  $varNames
     * @return array<int, string>
     */
    private function orderedValues(array $varNames, string $raw): array
    {
        if ($varNames === []) {
            return [];
        }

        $values = $raw === '' ? [] : array_map('trim', explode(',', $raw));

        return array_slice(array_pad($values, count($varNames), ''), 0, count($varNames));
    }
}
