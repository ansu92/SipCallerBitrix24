<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\CampaignDispatch;
use App\Models\Portal;
use App\Models\SipCallerAccount;
use App\Services\Bitrix24\CrmEntityType;
use App\Support\Redactor;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Carbon;

class CampaignDispatchRepository
{
    public function createPending(
        Portal $portal,
        SipCallerAccount $account,
        array $properties,
        array $payload,
    ): CampaignDispatch {
        $documentId = $payload['document_id'] ?? '';
        if (is_array($documentId)) {
            try {
                $documentId = json_encode($documentId, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } catch (\Throwable) {
                $documentId = implode('|', array_values($documentId));
            }
        } elseif ($documentId !== null && ! is_scalar($documentId)) {
            $documentId = '';
        }

        $entityTypeId = $this->positiveInt($properties['bitrix_entity_type_id'] ?? null);
        $entityId = $this->positiveInt($properties['bitrix_entity_id'] ?? null);
        $document = is_array($payload['document_id'] ?? null) ? array_values($payload['document_id']) : [];

        if ($entityTypeId === 0 && isset($document[1])) {
            $entityTypeId = CrmEntityType::fromDocumentType((string) $document[1])?->value ?? 0;
        }

        if ($entityId === 0 && isset($document[2])) {
            $entityId = $this->entityIdFromDocumentId($document[2]);
        }

        if ($entityTypeId === 0 || $entityId === 0) {
            // Sin suponer Lead: el webhook no actualizará el CRM para este envío.
            Log::warning('CampaignDispatch: no se pudo identificar la entidad CRM del documento', [
                'portal_id' => $portal->id,
                'document_id' => $document,
            ]);
        }

        return CampaignDispatch::query()->create([
            'portal_id' => $portal->id,
            'sipcaller_account_id' => $account->id,
            'bitrix_entity_type_id' => $entityTypeId,
            'bitrix_entity_id' => $entityId,
            'bitrix_document_id' => (string) $documentId,
            'campaign_id' => (string) ($properties['campaign_id'] ?? ''),
            'phone_number' => (string) ($properties['phone_number'] ?? ''),
            'contact_name' => (string) ($properties['contact_name'] ?? ''),
            'status' => 'pending',
            // La petición del robot trae auth[access_token|refresh_token|application_token].
            'payload' => Redactor::array($payload),
        ]);
    }

    private function positiveInt(mixed $value): int
    {
        $value = is_string($value) ? trim($value) : $value;

        return is_numeric($value) && (int) $value > 0 ? (int) $value : 0;
    }

    /**
     * Bitrix24 envía el id del documento como "LEAD_42", "DEAL_7"... o solo el número.
     */
    private function entityIdFromDocumentId(mixed $raw): int
    {
        if (is_numeric($raw)) {
            return (int) $raw;
        }

        return is_string($raw) && preg_match('/^[A-Z]+_(\d+)$/', trim($raw), $m) === 1 ? (int) $m[1] : 0;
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

    public function markFailed(CampaignDispatch $dispatch, string $error): CampaignDispatch
    {
        $dispatch->forceFill([
            'status' => 'failed',
            'response_payload' => ['error' => mb_substr($error, 0, 1000)],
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
