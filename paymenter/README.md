# Paymenter v1 Reseller Extension & Credit Bridge

Includes **both** halves needed for Paymenter v1 VPS reselling with **[PteroVirt (Proxmox Manager)](https://builtbybit.com/resources/pterovirt.146050/)** and its Reseller Addon:

1. **Host Credit Bridge (`CreditBridgeController.php`)** — HMAC-SHA256 signed API (`/api/extensions/proxmox-reseller-bridge/v1/credits/{balance,transactions}`) used by Proxmox Manager to verify currency-scoped balances and atomically debit/refund reseller credits.
2. **Reseller Provisioning Client (`Services/ProxmoxResellerApiClient.php`)** — scoped `pmr_` API client for provisioning approved plans, syncing delayed IPs (`24 to 48 hours`), returning root credentials, and issuing SSO links strictly on the Custom Panel Tier.

## Installation

1. Copy `extensions/Others/ProxmoxResellerBridge/` into your Paymenter v1 root:
   ```
   <paymenter>/extensions/Others/ProxmoxResellerBridge/
   ```
2. Copy `config/proxmox_reseller_bridge.php` into `<paymenter>/config/proxmox_reseller_bridge.php` (ensures compatibility with `php artisan config:cache`).
3. Add matching secrets to `<paymenter>/.env`:
   ```env
   PM_BRIDGE_API_KEY=your_long_random_bearer_key
   PM_BRIDGE_HMAC_SECRET=your_long_random_hmac_secret
   ```
   Enter the exact same values in **Pterodactyl Admin → Reseller Addon → Custom Domains & TLS**.
4. Enable **ProxmoxResellerBridge** in **Paymenter Admin → Extensions**.
5. Map each approved plan's `paymenter_product_id` in **Pterodactyl Admin → Reseller Addon → Plans & Tiers**.

## Using `ProxmoxResellerApiClient` (Reseller Provisioning)

```php
use Paymenter\Extensions\Others\ProxmoxResellerBridge\Services\ProxmoxResellerApiClient;

$client = new ProxmoxResellerApiClient('panel.example.com', 'pmr_your_key_here');

// Only admin-approved plans work
$vm = $client->createVm([
    'paymenter_product_id' => (string) $product->id, // or 'plan_slug' / 'plan_uuid'
    'billing_cycle' => 'monthly',
    'name' => $service->hostname ?? 'vps-'.$service->id,
    'client_email' => $user->email,
    'client_name' => $user->name,
    'external_id' => 'pay-'.$service->id,
    'idempotency_key' => 'pay-create-'.$service->id,
]);

// Service view data for client area (both normal & custom-panel tiers)
$view = $client->buildServiceView($vm['data']['uuid']);
// $view['ip_address']             -> IPv4 or null
// $view['ip_pending_notice']      -> "IP allocation could take up to 24 to 48 hours." when pending
// $view['login_username']         -> "root"
// $view['root_password']          -> decrypted root password
// $view['ssh_command']            -> "ssh root@203.0.113.10" or null
// $view['custom_panel_eligible']  -> true only on Custom Panel Tier
// $view['sso_url']                -> single-use https:// SSO link, or null on normal tier
```

### Lifecycle methods
- `$client->me()` — account, balance, tier, quotas, custom-panel status
- `$client->listPlans()` — approved resell plans & tier pricing
- `$client->getVm($uuid)` / `$client->getCredentials($uuid)`
- `$client->power($uuid, 'start'|'reboot'|'shutdown'|'stop'|'reset')`
- `$client->suspend($uuid, $reason)` / `$client->unsuspend($uuid)` / `$client->terminate($uuid)`

## Delayed IP & Email Rules

- When IP is pending, display `$view['ip_pending_notice']`: *"IP allocation could take up to 24 to 48 hours."*
- When assigned, the host **emails the reseller** and sends the signed `vm.ip_assigned` webhook (no root password inside webhooks).
- End-client emails are sent **only** on the Custom Panel Tier via the **reseller's own custom-domain SMTP**.
