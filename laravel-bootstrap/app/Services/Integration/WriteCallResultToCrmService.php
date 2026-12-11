<?php

declare(strict_types=1);

namespace App\Services\Integration;

use App\Models\CampaignDispatch;
use App\Models\Portal;
use App\Services\Bitrix24\Bitrix24Client;
use App\Services\Bitrix24\CrmEntityType;
use Illuminate\Support\Facades\Cache;

/**
 * Escribe el resultado de la llamada en el elemento del CRM que el robot envió a la campaña:
 *  - campos propios "SipCaller: ..." (se crean solos la primera vez), para filtrar y usar en automatizaciones;
 *  - un comentario en el historial con el resumen, la interacción y la transcripción.
 *
 * Los campos solo existen en leads, negocios, contactos y empresas; en procesos inteligentes
 * se añade solo el comentario.
 */
class WriteCallResultToCrmService
{
    /**
     * Campos propios. Bitrix24 limita el nombre a 20 caracteres, incluido "UF_CRM_".
     *
     * @var array<string, string> nombre => tipo
     */
    public const FIELDS = [
        'UF_CRM_SC_RESULT' => 'string',
        'UF_CRM_SC_END_TYPE' => 'string',
        'UF_CRM_SC_ANSWERED' => 'boolean',
        'UF_CRM_SC_CALL_DATE' => 'datetime',
        'UF_CRM_SC_DURATION' => 'integer',
        'UF_CRM_SC_ATTEMPT' => 'integer',
        'UF_CRM_SC_CAMPAIGN' => 'string',
        'UF_CRM_SC_INTERACT' => 'string',
        'UF_CRM_SC_TRANSCRIPT' => 'string',
    ];

    public function __construct(private readonly Bitrix24Client $bitrix24Client) {}

    public function write(CampaignDispatch $dispatch, CallResult $result): void
    {
        $portal = $dispatch->portal;
        if ($portal === null || $dispatch->bitrix_entity_id <= 0 || $dispatch->bitrix_entity_type_id <= 0) {
            return;
        }

        $locale = $portal->language_code === 'es' ? 'es' : 'en';
        $type = CrmEntityType::tryFrom($dispatch->bitrix_entity_type_id);

        // Primero los campos (repetirlos no duplica nada) y al final el comentario,
        // para que un reintento del job no deje comentarios repetidos.
        if ($type !== null) {
            $this->ensureFields($portal, $type, $locale);
            try {
                $this->bitrix24Client->call($portal, 'crm.'.$type->apiName().'.update', [
                    'id' => $dispatch->bitrix_entity_id,
                    'fields' => $this->fieldValues($result),
                    'params' => ['REGISTER_SONET_EVENT' => 'N'],
                ]);
            } catch (\Throwable $e) {
                // Quizá alguien borró un campo: en el reintento se vuelven a comprobar.
                Cache::forget($this->fieldsCacheKey($portal, $type));
                throw $e;
            }
        }

        $this->bitrix24Client->call($portal, 'crm.timeline.comment.add', [
            'fields' => [
                'ENTITY_ID' => $dispatch->bitrix_entity_id,
                'ENTITY_TYPE' => $type?->apiName() ?? 'dynamic_'.$dispatch->bitrix_entity_type_id,
                'COMMENT' => $this->comment($result, $locale),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    public function fieldValues(CallResult $result): array
    {
        return [
            'UF_CRM_SC_RESULT' => $result->ringResult ?? '',
            'UF_CRM_SC_END_TYPE' => $result->endType ?? '',
            'UF_CRM_SC_ANSWERED' => $result->answered ? 1 : 0,
            'UF_CRM_SC_CALL_DATE' => $result->callDate()?->toAtomString() ?? '',
            'UF_CRM_SC_DURATION' => $result->durationSeconds ?? '',
            'UF_CRM_SC_ATTEMPT' => $result->attempt ?? '',
            'UF_CRM_SC_CAMPAIGN' => $result->campaignName ?? '',
            'UF_CRM_SC_INTERACT' => $result->interactionResults ?? '',
            'UF_CRM_SC_TRANSCRIPT' => $result->transcription ?? '',
        ];
    }

    public function comment(CallResult $result, string $locale): string
    {
        $none = __('app.call_result_none', [], $locale);
        $lines = [__('app.call_result_title', [], $locale)];

        $rows = [
            'call_result_campaign' => $result->campaignName,
            'call_result_result' => $result->ringResult,
            'call_result_answered' => __($result->answered ? 'app.call_result_yes' : 'app.call_result_no', [], $locale)
                .($result->answerType !== null ? ' ('.$result->answerType.')' : ''),
            'call_result_end_type' => $result->endType,
            'call_result_date' => $result->callDate() !== null ? $result->callDate()->format('Y-m-d H:i').' UTC' : null,
            'call_result_duration' => $result->durationSeconds !== null ? gmdate($result->durationSeconds >= 3600 ? 'H:i:s' : 'i:s', $result->durationSeconds) : null,
            'call_result_attempt' => $result->attempt !== null ? (string) $result->attempt : null,
            'call_result_number' => $result->calledNumber,
            'call_result_sip' => $result->sipResponse,
            'call_result_voicemail' => $result->voicemailLeft === null ? null
                : __($result->voicemailLeft ? 'app.call_result_yes' : 'app.call_result_no', [], $locale),
        ];

        foreach ($rows as $key => $value) {
            if ($value !== null) {
                $lines[] = __('app.'.$key, [], $locale).': '.$value;
            }
        }

        $lines[] = '';
        $lines[] = __('app.call_result_interaction', [], $locale).":\n".($result->interactionResults ?? $none);
        $lines[] = '';
        $lines[] = __('app.call_result_transcription', [], $locale).":\n".($result->transcription ?? $none);

        return implode("\n", $lines);
    }

    /**
     * Crea los campos "SipCaller: ..." que falten en ese tipo de entidad. Se comprueba una vez
     * cada 30 días por portal y tipo (o al fallar una escritura, que borra la marca).
     */
    private function ensureFields(Portal $portal, CrmEntityType $type, string $locale): void
    {
        $key = $this->fieldsCacheKey($portal, $type);
        if (Cache::get($key) === true) {
            return;
        }

        $method = 'crm.'.$type->apiName().'.userfield';
        foreach (self::FIELDS as $name => $userType) {
            $existing = $this->bitrix24Client->call($portal, $method.'.list', ['filter' => ['FIELD_NAME' => $name]]);
            // Se comprueba el nombre por si el portal ignorara el filtro y devolviera todos los campos.
            $found = collect(is_array($existing['result'] ?? null) ? $existing['result'] : [])
                ->contains(fn (mixed $field): bool => is_array($field) && ($field['FIELD_NAME'] ?? null) === $name);
            if ($found) {
                continue;
            }

            $label = __('app.call_field_'.strtolower(substr($name, strlen('UF_CRM_SC_'))), [], $locale);
            $this->bitrix24Client->call($portal, $method.'.add', [
                'fields' => [
                    'FIELD_NAME' => substr($name, strlen('UF_CRM_')),
                    'USER_TYPE_ID' => $userType,
                    'XML_ID' => $name,
                    'LABEL' => $label,
                    'EDIT_FORM_LABEL' => $label,
                    'LIST_COLUMN_LABEL' => $label,
                    'LIST_FILTER_LABEL' => $label,
                    'SHOW_FILTER' => 'Y',
                    'EDIT_IN_LIST' => 'N',
                ],
            ]);
        }

        Cache::put($key, true, now()->addDays(30));
    }

    private function fieldsCacheKey(Portal $portal, CrmEntityType $type): string
    {
        return 'sipcaller:crm-fields:'.$portal->id.':'.$type->value;
    }
}
