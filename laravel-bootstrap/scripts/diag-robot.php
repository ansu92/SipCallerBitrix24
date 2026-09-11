<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Portal;
use App\Services\Bitrix24\Bitrix24Client;
use App\Services\Bitrix24\Bitrix24RobotService;

$portal = Portal::findOrFail(1);

echo '== PORTAL 1 =='.PHP_EOL;
echo json_encode($portal->only([
    'id', 'portal_domain', 'member_id', 'bitrix_user_id', 'language_code',
    'application_token', 'client_endpoint', 'server_endpoint', 'app_status',
]), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;

echo PHP_EOL.'== config(bitrix24.*) =='.PHP_EOL;
echo json_encode([
    'default_robot_code' => config('bitrix24.default_robot_code'),
    'default_activity_code' => config('bitrix24.default_activity_code'),
    'default_auth_user_id' => config('bitrix24.default_auth_user_id'),
    'auto_register_robot' => config('bitrix24.auto_register_robot'),
    'auto_register_activity' => config('bitrix24.auto_register_activity'),
    'scope' => config('bitrix24.scope'),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;

echo PHP_EOL.'== CALL bizproc.robot.list (via client) =='.PHP_EOL;
try {
    $client = $app->make(Bitrix24Client::class);
    echo json_encode($client->call($portal, 'bizproc.robot.list'), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch (Throwable $e) {
    echo 'ERROR: ('.get_class($e).') '.$e->getMessage().PHP_EOL;
}

echo PHP_EOL.'== CALL bizproc.robot.list GET raw =='.PHP_EOL;
$url = rtrim((string) $portal->client_endpoint, '/').'/bizproc.robot.list.json?auth='.urlencode((string) $portal->access_token);
$resp = Illuminate\Support\Facades\Http::acceptJson()->timeout(20)->get($url);
echo 'HTTP_STATUS='.$resp->status().PHP_EOL;
echo 'BODY='.$resp->body().PHP_EOL;

echo PHP_EOL.'== TRY REGISTER ROBOT NOW (with current AUTH_USER_ID in config) =='.PHP_EOL;
try {
    $svc = $app->make(Bitrix24RobotService::class);
    echo json_encode($svc->registerRobot($portal), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch (Throwable $e) {
    echo 'EXPECTED_OR_ERROR: ('.get_class($e).') '.$e->getMessage().PHP_EOL;
}

echo PHP_EOL.'== ROUTE(bitrix24.robot.execute) and placement handlers used for robot =='.PHP_EOL;
echo 'robot.execute='.route('bitrix24.robot.execute').PHP_EOL;
echo 'placement.robot='.route('bitrix24.placement.robot').PHP_EOL;
