<?php

declare(strict_types=1);

return [
    /*
    | Proxies de confianza para X-Forwarded-For/Proto/Host. Vacío por defecto
    | (cPanel sin proxy delante). En Railway u otro PaaS detrás de un balanceador
    | se pone TRUSTED_PROXIES=* para que Laravel genere URLs https y vea la IP real
    | del cliente (lo necesitan route() para registrar handlers en Bitrix24 y el
    | rate limiting). Acepta una lista separada por comas de IPs o rangos CIDR.
    */
    'proxies' => env('TRUSTED_PROXIES'),
];
