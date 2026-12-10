<?php

declare(strict_types=1);

use App\Http\Controllers\Bitrix24\AppLifecycleController;
use App\Http\Controllers\Bitrix24\RobotExecutionController;
use App\Http\Controllers\Webhook\SipCallerWebhookController;
use Illuminate\Support\Facades\Route;

// Límites definidos en AppServiceProvider (auditoría S12).
Route::prefix('bitrix24')->middleware('resolve.bitrix.locale')->group(function (): void {
    Route::match(['GET', 'POST'], '/install', [AppLifecycleController::class, 'install'])
        ->middleware('throttle:bitrix-lifecycle')->name('bitrix24.install');
    Route::post('/uninstall', [AppLifecycleController::class, 'uninstall'])
        ->middleware('throttle:bitrix-lifecycle')->name('bitrix24.uninstall');
    Route::post('/robot/execute', [RobotExecutionController::class, 'handle'])
        ->middleware('throttle:bitrix-robot')->name('bitrix24.robot.execute');
});

Route::middleware('throttle:sipcaller-webhook')->group(function (): void {
    Route::post('/webhooks/sipcaller', [SipCallerWebhookController::class, 'handle'])->name('webhooks.sipcaller');
    Route::post('/bitrix24/webhooks/sipcaller', [SipCallerWebhookController::class, 'handle'])->name('bitrix24.webhooks.sipcaller');
});
