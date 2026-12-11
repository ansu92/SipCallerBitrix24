<?php

declare(strict_types=1);

return [
    'base_url' => env('SIPCALLER_BASE_URL', 'https://api.sipcaller.com/v1'),
    'timeout' => (int) env('SIPCALLER_TIMEOUT', 15),
    'webhook_signature_header' => env('SIPCALLER_WEBHOOK_SIGNATURE_HEADER', 'Sip-Caller-Signature'),
    'webhook_secret' => env('SIPCALLER_WEBHOOK_SECRET'),

    // Segundos que se cachea la lista de campañas por cuenta (0 = sin caché).
    'campaigns_cache_seconds' => (int) env('SIPCALLER_CAMPAIGNS_CACHE_SECONDS', 300),

    // Al terminar una llamada (webhook CallEnded), escribir el resultado en el lead/negocio enviado:
    // campos "SipCaller: ..." (se crean solos) y un comentario con el resumen y la transcripción.
    'crm_writeback' => (bool) env('SIPCALLER_CRM_WRITEBACK', true),

    // Campos del CRM que el webhook puede actualizar (crm_fields), separados por comas.
    // Vacío = el webhook no modifica el CRM. Ej: SIPCALLER_WEBHOOK_CRM_FIELDS=UF_CRM_RESULTADO_LLAMADA
    'webhook_crm_fields' => array_values(array_filter(array_map('trim', explode(',', (string) env('SIPCALLER_WEBHOOK_CRM_FIELDS', ''))))),
];
