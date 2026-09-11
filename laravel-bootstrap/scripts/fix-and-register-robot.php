<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

/** @var \Illuminate\Contracts\Foundation\Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Portal;
use App\Services\Bitrix24\Bitrix24InstallService;
use App\Services\Bitrix24\Bitrix24RobotService;

$portalId = isset($argv[1]) ? (int) $argv[1] : 1;
$portal = Portal::find($portalId);

if (! $portal instanceof Portal) {
    echo 'ERROR: portal #'.$portalId.' not found.'.PHP_EOL;
    exit(1);
}

echo '== PORTAL BEFORE =='.PHP_EOL;
echo json_encode($portal->only(['id', 'portal_domain', 'member_id', 'client_endpoint', 'server_endpoint', 'application_token']), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;

$installSvc = $app->make(Bitrix24InstallService::class);
$normalized = $installSvc->normalizePayload($portal->installation_payload ?? []);
$auth = (array) ($normalized['auth'] ?? []);

$domain = trim((string) ($portal->portal_domain ?? ''));
$desiredClient = trim((string) ($auth['client_endpoint'] ?? ''));
if ($desiredClient === '' && $domain !== '') {
    $desiredClient = sprintf('https://%s/rest/', rtrim($domain, '/'));
}
$desiredClient = $desiredClient !== '' ? rtrim($desiredClient, '/').'/' : $portal->client_endpoint;

$desiredServer = trim((string) ($auth['server_endpoint'] ?? ''));
if ($desiredServer !== '' && str_contains($desiredServer, 'oauth.bitrix.info/rest/')) {
    $desiredServer = 'https://oauth.bitrix.info/oauth/token/';
}
if ($desiredServer === '' && $domain !== '') {
    $desiredServer = 'https://oauth.bitrix.info/oauth/token/';
}
$desiredServer = $desiredServer !== '' ? rtrim($desiredServer, '/').'/' : $portal->server_endpoint;

$portal->client_endpoint = $desiredClient;
$portal->server_endpoint = $desiredServer;
$portal->application_token = (string) ($auth['application_token'] ?? $portal->application_token);
$portal->save();

echo PHP_EOL.'== PORTAL AFTER =='.PHP_EOL;
echo json_encode($portal->refresh()->only(['id', 'portal_domain', 'member_id', 'client_endpoint', 'server_endpoint', 'application_token']), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;

echo PHP_EOL.'== BITRIX CALL: app.info =='.PHP_EOL;
try {
    $client = $app->make(\App\Services\Bitrix24\Bitrix24Client::class);
    echo json_encode($client->call($portal->refresh(), 'app.info'), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch (Throwable $e) {
    echo 'ERROR ('.get_class($e).'): '.$e->getMessage().PHP_EOL;
}

echo PHP_EOL.'== REGISTER ROBOT =='.PHP_EOL;
try {
    $svc = $app->make(Bitrix24RobotService::class);
    echo json_encode($svc->registerRobot($portal->refresh()), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch (Throwable $e) {
    echo 'ERROR ('.get_class($e).'): '.$e->getMessage().PHP_EOL;
}

echo PHP_EOL.'== REGISTER ACTIVITY (optional, disabled by config) =='.PHP_EOL;
try {
    if ((bool) config('bitrix24.auto_register_activity')) {
        $svc = $app->make(Bitrix24RobotService::class);
        echo json_encode($svc->registerActivity($portal->refresh()), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
    } else {
        echo 'SKIPPED: bitrix24.auto_register_activity=false'.PHP_EOL;
    }
} catch (Throwable $e) {
    echo 'ERROR ('.get_class($e).'): '.$e->getMessage().PHP_EOL;
}
