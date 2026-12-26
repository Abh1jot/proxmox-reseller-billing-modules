<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Servers\ProxmoxReseller\Http\Controllers\WebhookController;

Route::prefix('api/extensions/proxmox-reseller/v1')->group(function (): void {
    Route::post('/webhooks/ip-assigned', [WebhookController::class, 'ipAssigned']);
});
