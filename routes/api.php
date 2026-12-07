<?php

use App\Http\Controllers\Api\CbtWebhookController;
use App\Http\Middleware\VerifyCbtApiKey;
use Illuminate\Support\Facades\Route;

Route::prefix('cbt')
    ->middleware([VerifyCbtApiKey::class])
    ->group(function (): void {
        Route::post('/reset-device', [CbtWebhookController::class, 'resetDevice']);
        Route::get('/schedule-packages', [CbtWebhookController::class, 'schedulePackages']);
        Route::post('/sync-settings', [CbtWebhookController::class, 'syncSettings']);
    });
