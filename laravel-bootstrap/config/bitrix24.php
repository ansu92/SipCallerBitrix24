<?php

declare(strict_types=1);

return [
    'client_id' => env('BITRIX24_CLIENT_ID'),
    'client_secret' => env('BITRIX24_CLIENT_SECRET'),
    'default_auth_user_id' => (int) env('BITRIX24_AUTH_USER_ID', 1),
    'scope' => array_filter(array_map('trim', explode(',', (string) env('BITRIX24_SCOPE', 'crm,bizproc')))),
    'auto_register_robot' => filter_var(env('BITRIX24_AUTO_REGISTER_ROBOT', true), FILTER_VALIDATE_BOOL),
    'auto_register_activity' => filter_var(env('BITRIX24_AUTO_REGISTER_ACTIVITY', false), FILTER_VALIDATE_BOOL),
    'default_robot_code' => env('BITRIX24_ROBOT_CODE', 'sipcaller_dispatch'),
    'default_activity_code' => env('BITRIX24_ACTIVITY_CODE', 'sipcaller_activity'),

    // Endpoint OAuth fijo de Bitrix24. Nunca se toma de la petición: ahí se envía el client_secret.
    'oauth_url' => env('BITRIX24_OAUTH_URL', 'https://oauth.bitrix.info/oauth/token/'),

    // Dominios de portal aceptados en la instalación (regex). Por defecto, portales cloud *.bitrix24.<tld> y *.bitrix24.com.<cc>.
    'portal_domain_pattern' => env('BITRIX24_PORTAL_DOMAIN_PATTERN', '/^[a-z0-9-]+(\.[a-z0-9-]+)*\.bitrix24\.([a-z]{2,3}|com\.[a-z]{2})$/'),

    // Verificar el access_token contra el portal (app.info) antes de guardar una instalación.
    // Minutos de validez del contexto firmado (bx_ctx) de la UI embebida.
    'embedded_context_ttl_minutes' => (int) env('BITRIX24_EMBEDDED_CONTEXT_TTL', 480),

    'verify_install_token' => filter_var(env('BITRIX24_VERIFY_INSTALL_TOKEN', true), FILTER_VALIDATE_BOOL),
];
