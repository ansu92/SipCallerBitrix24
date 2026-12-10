<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\CampaignDispatch;
use App\Models\Portal;
use App\Models\SipCallerAccount;
use App\Support\Redactor;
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

        $entityTypeIdRaw = $properties['bitrix_entity_type_id'] ?? null;
        $entityIdRaw = $properties['bitrix_entity_id'] ?? null;

        $entityTypeId = match (true) {
            is_numeric($entityTypeIdRaw) => (int) $entityTypeIdRaw,
            is_string($entityTypeIdRaw) && ctype_digit(trim($entityTypeIdRaw)) => (int) trim($entityTypeIdRaw),
            default => 0,
        };

        $entityId = match (true) {
            is_numeric($entityIdRaw) => (int) $entityIdRaw,
            is_string($entityIdRaw) && ctype_digit(trim($entityIdRaw)) => (int) trim($entityIdRaw),
            default => 0,
        };

        if (isset($payload['document_id']) && is_array($payload['document_id']) && count($payload['document_id']) >= 3) {
            $docType = (string) ($payload['document_id'][1] ?? '');
            $docIdRaw = $payload['document_id'][2] ?? null;

            if ($entityTypeId <= 0) {
                $entityTypeId = match (true) {
                    str_contains($docType, 'Lead') => 1,
                    str_contains($docType, 'Deal') => 2,
                    str_contains($docType, 'Contact') => 3,
                    str_contains($docType, 'Company') => 4,
                    default => (int) ($payload['entity_type_id'] ?? 1),
                };
            }

            if ($entityId <= 0) {
                $entityId = $this->entityIdFromDocumentId($docIdRaw);
            }
        }

        if ($entityTypeId <= 0) {
            $entityTypeId = (int) ($payload['entity_type_id'] ?? 1);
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
