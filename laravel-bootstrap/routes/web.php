<?php

declare(strict_types=1);

use App\Http\Controllers\Bitrix24\RobotPlacementController;
use App\Http\Controllers\EmbeddedAppController;
use App\Http\Controllers\EmbeddedStatusController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('resolve.bitrix.locale')->group(function (): void {
    Route::get('/', EmbeddedAppController::class)->name('dashboard');
    Route::get('/app/status', EmbeddedStatusController::class)->name('app.status');
    Route::get('/bitrix24/placement/robot', RobotPlacementController::class)->name('bitrix24.placement.robot');
    Route::get('/settings/sipcaller', function (Request $request) {
        return app(\App\Http\Controllers\Settings\SipCallerSettingsController::class)->edit($request);
    })->name('settings.sipcaller.edit');
    Route::post('/settings/sipcaller', function (Request $request) {
        return app(\App\Http\Controllers\Settings\SipCallerSettingsController::class)->update($request);
    })->name('settings.sipcaller.update');
    Route::post('/settings/sipcaller/refresh-robot', function (Request $request) {
        return app(\App\Http\Controllers\Settings\SipCallerSettingsController::class)->refreshRobot($request);
    })->name('settings.sipcaller.refresh_robot');
});
