# Paymenter v1 Server Extension & Credit Bridge

Includes **all three** components for Paymenter v1 VPS reselling with **[PteroVirt (Proxmox Manager)](https://builtbybit.com/resources/pterovirt.146050/)** and its Reseller Addon:

1. **Standalone Server Extension (`extensions/Servers/ProxmoxReseller/`)** — full Paymenter v1 `App\Classes\Extension\Server` extension for resellers! On every Paymenter product, the **Reseller VPS Plan** field is a **live dropdown menu (`select`)** populated exclusively from `GET /extensions/proxmox-manager-reseller/api/reseller/v1/plans` using that reseller account's scoped `pmr_` API key (showing only plans available on their account with specs & converted tier pricing).
2. **Host Credit Bridge (`extensions/Others/ProxmoxResellerBridge/Http/Controllers/CreditBridgeController.php`)** — optional HMAC-SHA256 signed API (`/api/extensions/proxmox-reseller-bridge/v1/credits/{balance,transactions}`) used by Proxmox Manager to verify currency-scoped balances and atomically debit/refund reseller credits (Paymenter v1.2+ Admin API works without this!).
3. **Reusable API Client (`extensions/Others/ProxmoxResellerBridge/Services/ProxmoxResellerApiClient.php`)** — optional PHP client for custom Paymenter automations.

## One-Line Clone & Enable Commands

**Install Server Extension (`extensions/Servers/ProxmoxReseller/`):**
```bash
git clone --depth 1 https://github.com/Abh1jot/proxmox-reseller-billing-modules.git /tmp/pmr-bm && rm -rf /var/www/paymenter/extensions/Servers/ProxmoxReseller && cp -r /tmp/pmr-bm/paymenter/extensions/Servers/ProxmoxReseller /var/www/paymenter/extensions/Servers/ && rm -rf /tmp/pmr-bm && chown -R www-data:www-data /var/www/paymenter/extensions/Servers/ProxmoxReseller && find /var/www/paymenter/extensions/Servers/ProxmoxReseller -type d -exec chmod 755 {} + && find /var/www/paymenter/extensions/Servers/ProxmoxReseller -type f -exec chmod 644 {} + && cd /var/www/paymenter && php artisan optimize:clear
```

*(Optional — host admin only)* **Install Credit Bridge (`extensions/Others/ProxmoxResellerBridge/`):**
```bash
git clone --depth 1 https://github.com/Abh1jot/proxmox-reseller-billing-modules.git /tmp/pmr-bm && rm -rf /var/www/paymenter/extensions/Others/ProxmoxResellerBridge && cp -r /tmp/pmr-bm/paymenter/extensions/Others/ProxmoxResellerBridge /var/www/paymenter/extensions/Others/ && cp /tmp/pmr-bm/paymenter/extensions/Others/ProxmoxResellerBridge/config/proxmox_reseller_bridge.php /var/www/paymenter/config/ && rm -rf /tmp/pmr-bm && chown -R www-data:www-data /var/www/paymenter/extensions/Others/ProxmoxResellerBridge && find /var/www/paymenter/extensions/Others/ProxmoxResellerBridge -type d -exec chmod 755 {} + && find /var/www/paymenter/extensions/Others/ProxmoxResellerBridge -type f -exec chmod 644 {} + && cd /var/www/paymenter && php artisan optimize:clear
```

**Fix permissions if already unzipped as `root` (and not showing under Servers):**
```bash
chown -R www-data:www-data /var/www/paymenter/extensions/Servers/ProxmoxReseller && find /var/www/paymenter/extensions/Servers/ProxmoxReseller -type d -exec chmod 755 {} + && find /var/www/paymenter/extensions/Servers/ProxmoxReseller -type f -exec chmod 644 {} + && cd /var/www/paymenter && php artisan optimize:clear
```

## Quick Setup — Paymenter v1 Server Extension (`extensions/Servers/ProxmoxReseller/`)

1. Copy `extensions/Servers/ProxmoxReseller/` into `<paymenter>/extensions/Servers/ProxmoxReseller/`.
2. Run `php artisan view:clear && php artisan route:clear && php artisan config:clear`.
3. Go to **Paymenter Admin → Extensions → Servers → Proxmox Manager Reseller** and enable it.
4. Enter:
   - **Proxmox Manager Panel Hostname:** e.g. `panel.example.com`
   - **Reseller API Key (`pmr_...`):** generated inside your **Reseller Hub → API & Webhooks** (never a `ptla_` admin key).
   - **Webhook Signing Secret (optional):** matches your Reseller Hub outbound webhook secret (or set `PM_RESELLER_WEBHOOK_SECRET` in `.env`).
5. Click **Save** — Paymenter validates connectivity against `GET /me`.
6. Create or edit a Product in **Paymenter Admin → Products**, pick **Proxmox Manager Reseller** as the Server, and choose from the live dropdowns:
   - **Reseller VPS Plan:** live dropdown loaded strictly from `/api/reseller/v1/plans` on your reseller account.
   - **Billing Cycle:** `monthly`, `quarterly`, `semiannual`, `annual`, or `biennial`.
   - **Integration Mode:** `auto` (detect from tier), `api_only` (direct IP & root password, no custom panel/SSO), or `custom_panel` (auto-create isolated tenant client + SSO button).
   - **Enable Auto-Renew on Host Panel.**
7. Point your **Reseller Hub → API & Webhooks** URL to:
   ```
   https://<your-paymenter>/api/extensions/proxmox-reseller/v1/webhooks/ip-assigned
   ```
   Signed HMAC-SHA256 `vm.ip_assigned` webhooks automatically update `pmr_ip` on the matching Paymenter service (supports both `properties` and legacy `service_properties` tables).

## Credit Sync Modes (Host Admin)

1. **Built-in Paymenter v1.2+ Admin API (Recommended — No Bridge Needed):**
   Create a Paymenter **Admin API Key** (`admin.credits` view/create/update + `admin.users` view) and enter it in **Pterodactyl Admin → Reseller Addon → Custom Domains, TLS & Billing Setup → Billing Providers → Paymenter v1 Live Credits**. Leave **Bridge HMAC Secret** blank.
2. **Optional `ProxmoxResellerBridge` Extension (Atomic DB Lock + HMAC-SHA256):**
   Copy `extensions/Others/ProxmoxResellerBridge/` (including `ProxmoxResellerBridge.php`, which boots `routes/api.php`) into `<paymenter>/extensions/Others/ProxmoxResellerBridge/`, configure `PM_BRIDGE_API_KEY` and `PM_BRIDGE_HMAC_SECRET`, run `php artisan route:clear && php artisan config:clear`, and enable **Proxmox Reseller Bridge** in **Paymenter Admin → Extensions**.

## Tier Support (API-Only vs Custom Panel)

- **API-Only Mode (`$client->createVmApiOnly(...)` or `'mode' => 'api_only'`):** Direct billing-module reselling without a custom domain or `clients:manage` scope. Skips tenant client auto-creation, returns IPv4/IPv6 + root password + SSH command directly, shows the 24–48h + support team notice when IP is manual, and auto-updates `service_properties` via `POST /api/extensions/proxmox-reseller-bridge/v1/webhooks/ip-assigned` when assigned.
- **Custom Panel Tier (`'mode' => 'custom_panel'` or `'auto'`):** Automatically creates/assigns the isolated end-client in the reseller's tenant DB, sends welcome/delayed-IP emails via the reseller's own SMTP, and populates `sso_url` with a single-use `https://` login link to their branded control panel.

## Automatic IP Sync Webhook (`vm.ip_assigned`)

Point your outbound webhook URL in **Reseller Hub → API & Webhooks** (or your Custom Panel) to:
```
https://<your-paymenter>/api/extensions/proxmox-reseller-bridge/v1/webhooks/ip-assigned
```
Set `PM_RESELLER_WEBHOOK_SECRET` (or reuse `PM_BRIDGE_HMAC_SECRET`) in Paymenter `.env`. Signature validation checks `X-PM-Timestamp` (±300s) and `X-PM-Signature` (`hmac_sha256(timestamp . "." . rawBody)`).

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
