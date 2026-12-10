#!/usr/bin/env php
<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

/** @var Application $app */
$app = require __DIR__.'/../bootstrap/app.php';

/** @var Kernel $kernel */
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$baseUrl = rtrim(config('app.url'), '/');

echo PHP_EOL;
echo '==> URLs de prueba para SipCaller + Bitrix24'.PHP_EOL;
echo 'APP_URL actual: '.$baseUrl.PHP_EOL;
echo PHP_EOL;

$endpoints = [
    'UI Embebida (dashboard)' => '/',
    'Configuración SipCaller' => '/settings/sipcaller',
    'Placement UI del robot en Bitrix24' => '/bitrix24/placement/robot',
    'Instalación app Bitrix24 (POST)' => '/api/bitrix24/install',
    'Desinstalación app Bitrix24 (POST)' => '/api/bitrix24/uninstall',
    'Ejecución robot Bitrix24 (POST)' => '/api/bitrix24/robot/execute',
    'Webhook SipCaller (POST)' => '/api/webhooks/sipcaller',
];

foreach ($endpoints as $label => $path) {
    echo sprintf('%-42s => %s%s', $label, $baseUrl, $path).PHP_EOL;
}

echo PHP_EOL;
echo 'Recuerda que APP_URL debe coincidir EXACTAMENTE con la URL HTTPS pública de ngrok.'.PHP_EOL;
echo 'Si cambias el túnel ngrok, actualiza .env y corre: php artisan config:clear'.PHP_EOL;
