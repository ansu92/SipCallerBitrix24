<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Services\Bitrix24\Bitrix24InstallService;

$svc = $app->make(Bitrix24InstallService::class);

$payloadFlat = [
    'AUTH_ID' => 'test_lang_user_0007',
    'AUTH_EXPIRES' => '3600',
    'REFRESH_ID' => 'refresh_lang_user_0007',
    'SERVER_ENDPOINT' => 'https://oauth.bitrix.info/rest/',
    'APPLICATION_TOKEN' => 'apptoken_0007',
    'member_id' => 'test_member_0007',
    'status' => 'L',
    'DOMAIN' => 'cliente-prueba-7.bitrix24.es',
    'LANG' => 'la',
    'USER_ID' => '7',
    'APP_SID' => 'sidsd7g6s',
];

echo '== PAYLOAD (flat LANG=la, USER_ID=7) =='.PHP_EOL;
$norm = $svc->normalizePayload($payloadFlat);
echo json_encode($norm, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;

echo PHP_EOL.'== STORE Installation -> Portal (portal_domain = cliente-prueba-7.bitrix24.es) =='.PHP_EOL;
try {
    $p = $svc->storeInstallation($payloadFlat);
    echo json_encode($p->only([
        'id', 'member_id', 'portal_domain', 'bitrix_user_id', 'language_code',
        'access_token', 'application_token', 'client_endpoint', 'server_endpoint',
    ]), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch (Throwable $e) {
    echo 'ERROR: ('.get_class($e).') '.$e->getMessage().PHP_EOL;
}
