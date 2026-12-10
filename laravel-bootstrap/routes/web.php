<?php

declare(strict_types=1);

use App\Http\Controllers\Bitrix24\RobotPlacementController;
use App\Http\Controllers\EmbeddedAppController;
use App\Http\Controllers\EmbeddedStatusController;
use App\Http\Controllers\Settings\SipCallerSettingsController;
use Illuminate\Support\Facades\Route;

// Toda la UI embebida exige un portal verificado (AUTH_ID de Bitrix24 o bx_ctx firmado).
Route::middleware(['resolve.bitrix.locale', 'bitrix.portal'])->group(function (): void {
    Route::get('/', EmbeddedAppController::class)->name('dashboard');
    Route::get('/app/status', EmbeddedStatusController::class)->name('app.status');
    Route::get('/bitrix24/placement/robot', RobotPlacementController::class)->name('bitrix24.placement.robot');
    Route::get('/settings/sipcaller', [SipCallerSettingsController::class, 'edit'])->name('settings.sipcaller.edit');
    Route::post('/settings/sipcaller', [SipCallerSettingsController::class, 'update'])->name('settings.sipcaller.update');
    Route::post('/settings/sipcaller/refresh-robot', [SipCallerSettingsController::class, 'refreshRobot'])->name('settings.sipcaller.refresh_robot');
});
