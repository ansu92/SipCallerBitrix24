<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\CampaignDispatch;
use App\Models\Portal;
use App\Models\SipCallerAccount;
use Illuminate\Support\Carbon;

class CampaignDispatchRepository
{
    public function createPending(
        Portal $portal,
        SipCallerAccount $account,
        array $properties,
        array $payload,
    ): CampaignDispatch {
        return CampaignDispatch::query()->create([
            'portal_id' => $portal->id,
            'sipcaller_account_id' => $account->id,
            'bitrix_entity_type_id' => (int) $properties['bitrix_entity_type_id'],
            'bitrix_entity_id' => (int) $properties['bitrix_entity_id'],
            'bitrix_document_id' => (string) ($payload['document_id'] ?? ''),
            'campaign_id' => (string) $properties['campaign_id'],
            'phone_number' => (string) $properties['phone_number'],
            'contact_name' => (string) ($properties['contact_name'] ?? ''),
            'status' => 'pending',
            'payload' => $payload,
        ]);
    }

    public function markSent(CampaignDispatch $dispatch, array $response): CampaignDispatch
    {
        $dispatch->forceFill([
            'status' => 'sent',
            'response_payload' => $response,
            'processed_at' => Carbon::now(),
        ])->save();

        return $dispatch->refresh();
    }

    public function markCompleted(CampaignDispatch $dispatch, string $status, array $payload): CampaignDispatch
    {
        $dispatch->forceFill([
            'status' => $status,
            'response_payload' => array_merge($dispatch->response_payload ?? [], ['webhook' => $payload]),
            'processed_at' => Carbon::now(),
        ])->save();

        return $dispatch->refresh();
    }
}
