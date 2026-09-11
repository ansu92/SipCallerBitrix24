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

$installationPayload = is_array($portal->installation_payload) ? $portal->installation_payload : [];
$raw = $installationPayload['raw'] ?? [];

if ($raw === []) {
    echo "WARNING: no raw payload cached in installation_payload['raw']. Using current access_token.".PHP_EOL;
}

$installSvc = $app->make(Bitrix24InstallService::class);
$normPayload = $installSvc->normalizePayload($raw === [] ? $installationPayload : $raw);
$auth = (array) ($normPayload['auth'] ?? []);

$newAccessToken = (string) ($auth['access_token'] ?? '');
$newRefreshToken = (string) ($auth['refresh_token'] ?? '');
$newAppToken = (string) ($auth['application_token'] ?? $normPayload['application_token'] ?? '');
$newClientEndpoint = (string) ($auth['client_endpoint'] ?? ($portal->portal_domain ? 'https://'.$portal->portal_domain.'/rest/' : ''));
$newServerEndpoint = (string) ($auth['server_endpoint'] ?? 'https://oauth.bitrix.info/oauth/token/');

$portal->forceFill([
    'access_token' => $newAccessToken !== '' ? $newAccessToken : $portal->access_token,
    'refresh_token' => $newRefreshToken !== '' ? $newRefreshToken : $portal->refresh_token,
    'application_token' => $newAppToken !== '' ? $newAppToken : $portal->application_token,
    'client_endpoint' => $newClientEndpoint !== '' ? rtrim($newClientEndpoint, '/').'/' : $portal->client_endpoint,
    'server_endpoint' => $newServerEndpoint !== '' ? rtrim($newServerEndpoint, '/').'/' : $portal->server_endpoint,
    'app_status' => (string) ($auth['status'] ?? $portal->app_status),
])->save();

$portal = $portal->refresh();

echo '== PORTAL AFTER RESTORE =='.PHP_EOL;
echo json_encode($portal->only([
    'id', 'member_id', 'portal_domain', 'application_token', 'client_endpoint', 'server_endpoint', 'app_status', 'access_token',
]), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;

echo PHP_EOL.'== CALL: app.info against restored token =='.PHP_EOL;
try {
    $client = $app->make(\App\Services\Bitrix24\Bitrix24Client::class);
    echo json_encode($client->call($portal, 'app.info'), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch (Throwable $e) {
    echo 'ERROR ('.get_class($e).'): '.$e->getMessage().PHP_EOL;
}

echo PHP_EOL.'== CALL: bizproc.robot.list (to see if sipcaller_dispatch already exists) =='.PHP_EOL;
try {
    $client = $app->make(\App\Services\Bitrix24\Bitrix24Client::class);
    echo json_encode($client->call($portal, 'bizproc.robot.list'), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch (Throwable $e) {
    echo 'ERROR ('.get_class($e).'): '.$e->getMessage().PHP_EOL;
}

echo PHP_EOL.'== CALL: registerRobot (idempotent) =='.PHP_EOL;
try {
    $svc = $app->make(Bitrix24RobotService::class);
    echo json_encode($svc->registerRobot($portal), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch (Throwable $e) {
    echo 'ERROR ('.get_class($e).'): '.$e->getMessage().PHP_EOL;
}
