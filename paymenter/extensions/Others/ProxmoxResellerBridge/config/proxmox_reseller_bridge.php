<?php

declare(strict_types=1);

/**
 * Copy to `<paymenter-root>/config/proxmox_reseller_bridge.php` so HMAC verification
 * continues to work when Laravel configuration caching (`php artisan config:cache`) is enabled.
 */
return [
    'api_key' => env('PM_BRIDGE_API_KEY', ''),
    'hmac_secret' => env('PM_BRIDGE_HMAC_SECRET', ''),
];
