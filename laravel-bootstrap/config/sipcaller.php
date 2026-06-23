<?php

declare(strict_types=1);

return [
    'base_url' => env('SIPCALLER_BASE_URL', 'https://api.sipcaller.com/v1'),
    'timeout' => (int) env('SIPCALLER_TIMEOUT', 15),
    'webhook_signature_header' => env('SIPCALLER_WEBHOOK_SIGNATURE_HEADER', 'X-SipCaller-Signature'),
    'webhook_secret' => env('SIPCALLER_WEBHOOK_SECRET'),
];
