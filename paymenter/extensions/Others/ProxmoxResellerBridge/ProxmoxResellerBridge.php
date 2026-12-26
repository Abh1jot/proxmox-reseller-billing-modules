<?php

declare(strict_types=1);

namespace Paymenter\Extensions\Others\ProxmoxResellerBridge;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use Illuminate\Support\Facades\Route;

#[ExtensionMeta(
    name: 'Proxmox Reseller Bridge',
    description: 'HMAC-SHA256 signed atomic credit bridge between Paymenter v1 and Proxmox Manager Reseller Addon.',
    version: '1.0.0',
    author: 'PteroVirt',
    url: 'https://builtbybit.com/resources/pterovirt.146050/',
)]
class ProxmoxResellerBridge extends Extension
{
    public function boot(): void
    {
        $routesFile = __DIR__.'/routes/api.php';
        if (is_file($routesFile)) {
            Route::middleware(['api'])->group($routesFile);
        }
    }
}
