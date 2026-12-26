<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Others\ProxmoxResellerBridge\Http\Controllers\CreditBridgeController;
use Paymenter\Extensions\Others\ProxmoxResellerBridge\Http\Controllers\WebhookController;

Route::prefix('api/extensions/proxmox-reseller-bridge/v1')->group(function (): void {
    Route::get('/credits/balance', [CreditBridgeController::class, 'balance']);
    Route::post('/credits/transactions', [CreditBridgeController::class, 'transaction']);
    Route::post('/webhooks/ip-assigned', [WebhookController::class, 'ipAssigned']);
});
