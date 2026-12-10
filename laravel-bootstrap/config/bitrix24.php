<?php

declare(strict_types=1);

return [
    'client_id' => env('BITRIX24_CLIENT_ID'),
    'client_secret' => env('BITRIX24_CLIENT_SECRET'),
    'default_auth_user_id' => (int) env('BITRIX24_AUTH_USER_ID', 1),
    'auto_register_robot' => filter_var(env('BITRIX24_AUTO_REGISTER_ROBOT', true), FILTER_VALIDATE_BOOL),
    'auto_register_activity' => filter_var(env('BITRIX24_AUTO_REGISTER_ACTIVITY', false), FILTER_VALIDATE_BOOL),
    'default_robot_code' => env('BITRIX24_ROBOT_CODE', 'sipcaller_dispatch'),
    'default_activity_code' => env('BITRIX24_ACTIVITY_CODE', 'sipcaller_activity'),

    // Segundos de espera máxima por llamada REST a Bitrix24.
    'timeout' => (int) env('BITRIX24_TIMEOUT', 20),

    // Endpoint OAuth fijo de Bitrix24. Nunca se toma de la petición: ahí se envía el client_secret.
    'oauth_url' => env('BITRIX24_OAUTH_URL', 'https://oauth.bitrix.info/oauth/token/'),

    // Dominios de portal aceptados en la instalación (regex). Por defecto, portales cloud *.bitrix24.<tld> y *.bitrix24.com.<cc>.
    'portal_domain_pattern' => env('BITRIX24_PORTAL_DOMAIN_PATTERN', '/^[a-z0-9-]+(\.[a-z0-9-]+)*\.bitrix24\.([a-z]{2,3}|com\.[a-z]{2})$/'),

    // Verificar el access_token contra el portal (app.info) antes de guardar una instalación.
    // Dominios de Bitrix24 cloud que pueden mostrar la app en un iframe (CSP frame-ancestors,
    // se añade "https://*." delante). El dominio del portal verificado se añade siempre.
    'frame_ancestor_domains' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'BITRIX24_FRAME_ANCESTOR_DOMAINS',
        'bitrix24.com,bitrix24.es,bitrix24.de,bitrix24.eu,bitrix24.fr,bitrix24.it,bitrix24.pl,bitrix24.uk,bitrix24.in,bitrix24.ru,bitrix24.ua,bitrix24.by,bitrix24.kz,bitrix24.com.br,bitrix24.com.tr,bitrix24.mx,bitrix24.co,bitrix24.jp,bitrix24.cn,bitrix24.id,bitrix24.vn',
    ))))),

    // Peticiones por minuto (auditoría S12): robot por portal, install/uninstall por IP, webhook por cuenta.
    'rate_limits' => [
        'robot' => (int) env('BITRIX24_RATE_LIMIT_ROBOT', 600),
        'lifecycle' => (int) env('BITRIX24_RATE_LIMIT_LIFECYCLE', 60),
        'webhook' => (int) env('SIPCALLER_RATE_LIMIT_WEBHOOK', 600),
    ],

    // Minutos de validez del contexto firmado (bx_ctx) de la UI embebida.
    'embedded_context_ttl_minutes' => (int) env('BITRIX24_EMBEDDED_CONTEXT_TTL', 480),

    'verify_install_token' => filter_var(env('BITRIX24_VERIFY_INSTALL_TOKEN', true), FILTER_VALIDATE_BOOL),
];
