<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Portal;
use App\Services\Bitrix24\Bitrix24Client;
use App\Services\Bitrix24\Bitrix24RobotService;

$portal = Portal::query()
    ->whereNotNull('application_token')
    ->orderBy('id')
    ->first();

if (! $portal) {
    echo 'ERROR: no hay portales instalados.'.PHP_EOL;
    exit(1);
}

echo '== Portal detectado para reinstall robot =='.PHP_EOL;
echo json_encode($portal->only(['id', 'member_id', 'portal_domain', 'bitrix_user_id', 'language_code']), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
echo PHP_EOL;

$client = $app->make(Bitrix24Client::class);
$robotCode = (string) config('bitrix24.default_robot_code');
echo "== PASO 1: bizproc.robot.list (antes de borrar) para código={$robotCode} ==".PHP_EOL;
try {
    $list = $client->call($portal, 'bizproc.robot.list', []);
    echo json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
} catch (Throwable $e) {
    echo 'WARN: robot.list falló: '.get_class($e).' - '.$e->getMessage().PHP_EOL;
}
echo PHP_EOL;

echo "== PASO 2: bizproc.robot.delete CODE={$robotCode} (idempotente) ==".PHP_EOL;
try {
    $del = $client->call($portal, 'bizproc.robot.delete', ['CODE' => $robotCode]);
    echo json_encode($del, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
} catch (Throwable $e) {
    echo 'NOTA: robot.delete devolvió error (normal si no existía): '.get_class($e).' - '.$e->getMessage().PHP_EOL;
}
echo PHP_EOL;

echo "== PASO 3: bizproc.activity.delete CODE=".(string) config('bitrix24.default_activity_code')." (limpieza cache, opcional) ==".PHP_EOL;
try {
    $del2 = $client->call($portal, 'bizproc.activity.delete', ['CODE' => (string) config('bitrix24.default_activity_code')]);
    echo json_encode($del2, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
} catch (Throwable $e) {
    echo 'NOTA: activity.delete devolvió error (normal si no existía): '.get_class($e).' - '.$e->getMessage().PHP_EOL;
}
echo PHP_EOL;

echo '== PASO 4: registerRobot (bizproc.robot.add) desde Laravel (propiedades actualizadas) =='.PHP_EOL;
$robotSvc = $app->make(Bitrix24RobotService::class);
try {
    $reg = $robotSvc->registerRobot($portal);
    echo json_encode($reg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
} catch (Throwable $e) {
    echo 'ERROR registerRobot: '.get_class($e).' - '.$e->getMessage().PHP_EOL;
}
echo PHP_EOL;

echo '== PASO 5: registerActivity (bizproc.activity.add) =='.PHP_EOL;
try {
    $reg2 = $robotSvc->registerActivity($portal);
    echo json_encode($reg2, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
} catch (Throwable $e) {
    echo 'WARN registerActivity: '.get_class($e).' - '.$e->getMessage().PHP_EOL;
}
echo PHP_EOL;

echo '== PASO 6: bizproc.robot.list FINAL =='.PHP_EOL;
try {
    $final = $client->call($portal, 'bizproc.robot.list', []);
    echo json_encode($final, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
} catch (Throwable $e) {
    echo 'ERROR robot.list final: '.get_class($e).' - '.$e->getMessage().PHP_EOL;
}
echo PHP_EOL;
