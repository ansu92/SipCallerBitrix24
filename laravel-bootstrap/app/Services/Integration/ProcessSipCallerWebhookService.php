<?php

declare(strict_types=1);

namespace App\Services\Integration;

use App\Jobs\WriteCallResultToCrm;
use App\Models\CampaignDispatch;
use App\Models\SipCallerAccount;
use App\Models\WebhookReceipt;
use App\Repositories\CampaignDispatchRepository;
use App\Services\Bitrix24\Bitrix24Client;
use App\Support\PhoneNumber;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class ProcessSipCallerWebhookService
{
    public function __construct(
        private readonly CampaignDispatchRepository $dispatchRepository,
        private readonly Bitrix24Client $bitrix24Client,
    ) {}

    public function process(array $payload, ?string $signature, ?SipCallerAccount $account = null): WebhookReceipt
    {
        // SipCaller puede reenviar el mismo evento: se procesa una sola vez (sin comentarios repetidos en el CRM).
        $eventId = (string) (Arr::get($payload, 'eventId') ?? Arr::get($payload, 'id') ?? '');
        if ($eventId !== '') {
            $previous = WebhookReceipt::query()
                ->where('source', 'sipcaller')
                ->where('external_event_id', $eventId)
                ->where('status', 'processed')
                ->latest('id')
                ->first();
            if ($previous instanceof WebhookReceipt) {
                return $previous;
            }
        }

        $dispatch = $this->resolveDispatch($payload, $account);
        $receipt = WebhookReceipt::query()->create([
            'portal_id' => $account->portal_id ?? $dispatch->portal_id ?? null,
            'sipcaller_account_id' => $account->id ?? $dispatch->sipcaller_account_id ?? null,
            'source' => 'sipcaller',
            'external_event_id' => $eventId,
            // Con firma "en claro" la cabecera ES el secreto: se guarda solo una huella.
            'signature' => $signature !== null && $signature !== '' ? 'sha256:'.substr(hash('sha256', $signature), 0, 16) : null,
            'status' => 'received',
            'payload' => $payload,
            'processed_at' => Carbon::now(),
        ]);

        if ($dispatch instanceof CampaignDispatch) {
            $status = (string) ($this->first($payload, ['outcome', 'status', 'data.callDetails.outcome', 'data.callDetails.ringResult', 'data.callDetails.status', 'data.outcome']) ?? 'processed');
            $dispatch = $this->dispatchRepository->markCompleted($dispatch, $status, $payload);
            $this->updateBitrixEntity($dispatch, $payload);
            if (config('sipcaller.crm_writeback', true) && CallResult::fromPayload($payload) !== null) {
                WriteCallResultToCrm::dispatch($dispatch, $payload);
            }
            $receipt->forceFill(['status' => 'processed'])->save();
        }

        return $receipt->refresh();
    }

    private function resolveDispatch(array $payload, ?SipCallerAccount $account): ?CampaignDispatch
    {
        // Formato antiguo (plano) y v2 de SipCaller: {type, data: {customer, campaign, callDetails}}.
        $campaignId = (string) ($this->first($payload, ['campaignId', 'campaign.id', 'data.campaign.id', 'data.campaignId']) ?? '');
        $phoneNumber = (string) ($this->first($payload, [
            'number', 'phoneNumber',
            'data.customer.number', 'data.customer.phoneNumber', 'data.customer.phone',
            'data.callDetails.number', 'data.callDetails.to', 'data.number',
        ]) ?? '');

        if ($campaignId === '' || $phoneNumber === '') {
            return null;
        }

        $digits = PhoneNumber::digits($phoneNumber);

        // Se compara por dígitos: "+34 600 00 00 00" y "34600000000" son el mismo número
        // (antes se exigía el mismo texto exacto y el resultado se perdía, auditoría B4).
        return CampaignDispatch::query()
            ->when($account !== null, fn ($query) => $query->where('sipcaller_account_id', $account->id))
            ->where('campaign_id', $campaignId)
            ->latest('id')
            ->limit(500)
            ->get()
            ->first(fn (CampaignDispatch $dispatch): bool => PhoneNumber::same($digits, PhoneNumber::digits((string) $dispatch->phone_number)));
    }

    private function updateBitrixEntity(CampaignDispatch $dispatch, array $payload): void
    {
        $fields = Arr::get($payload, 'crm_fields');

        if (! is_array($fields) || $dispatch->portal === null || $dispatch->bitrix_entity_id <= 0 || $dispatch->bitrix_entity_type_id <= 0) {
            return;
        }

        // Solo los campos permitidos en config: el webhook ya no puede escribir cualquier campo del CRM.
        $allowed = (array) config('sipcaller.webhook_crm_fields', []);
        $rejected = array_diff(array_keys($fields), $allowed);
        $fields = array_intersect_key($fields, array_flip($allowed));

        if ($rejected !== []) {
            Log::warning('SipCaller webhook: crm_fields no permitidos ignorados', [
                'dispatch_id' => $dispatch->id,
                'fields' => array_values($rejected),
            ]);
        }

        if ($fields === []) {
            return;
        }

        $this->bitrix24Client->updateCrmItem(
            $dispatch->portal,
            $dispatch->bitrix_entity_type_id,
            $dispatch->bitrix_entity_id,
            $fields,
        );
    }

    /**
     * Primer valor escalar no vacío entre varias rutas posibles.
     *
     * @param  list<string>  $paths
     */
    private function first(array $payload, array $paths): ?string
    {
        foreach ($paths as $path) {
            $value = Arr::get($payload, $path);
            if (is_scalar($value) && (string) $value !== '') {
                return (string) $value;
            }
        }

        return null;
    }
}
