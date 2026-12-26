# Proxmox Manager — VPS Reseller Integration for Paymenter v1

This package provides both halves of Paymenter v1 integration:
1. **HMAC-SHA256 Signed Credit Bridge API** (`/api/extensions/proxmox-reseller-bridge/v1/credits/{balance,transactions}`) used by Proxmox Manager to check live `credits` balances (currency-scoped) and atomically debit/refund reseller credits before provisioning.
2. **Reseller API Provisioning Client** (`Services/ProxmoxResellerApiClient.php`) calling the scoped `pmr_` Reseller API (`/extensions/proxmox-manager-reseller/api/reseller/v1/*`) — **not** Pterodactyl v2 `/api/application/servers`.

## Part 1: Host Admin Credit Bridge Setup
1. Copy `integrations/paymenter-proxmox-reseller` into `extensions/Others/ProxmoxResellerBridge` inside your Paymenter v1 root.
2. Enable it in **Paymenter Admin → Extensions**.
3. Define `config/proxmox_reseller_bridge.php` (recommended when using `php artisan config:cache`):
   ```php
   <?php
   return [
       'api_key' => env('PM_BRIDGE_API_KEY', ''),
       'hmac_secret' => env('PM_BRIDGE_HMAC_SECRET', ''),
   ];
   ```
   Set matching `PM_BRIDGE_API_KEY` and `PM_BRIDGE_HMAC_SECRET` in Paymenter `.env`, and enter the exact same values in **Pterodactyl Admin → Reseller Addon → Custom Domains & TLS**.
4. Map each Paymenter Product's `paymenter_product_id` to the matching approved plan under **Reseller Addon → Plans & Tiers**.

## Part 2: Reseller Provisioning & Client View
Use `ProxmoxResellerApiClient` inside your Paymenter service actions:
- **Create:** `$client->createVm(['paymenter_product_id' => $productId, 'billing_cycle' => 'monthly', 'name' => $hostname, 'client_email' => $user->email, 'client_name' => $user->name, 'external_id' => 'pay-'.$service->id, 'idempotency_key' => 'pay-create-'.$service->id])`
  - **Only admin-approved resell plans** work.
  - Returns `402` (thrown as `RuntimeException` with the add-funds link) if credit balance is insufficient.
- **Service Details:** `$client->buildServiceView($vmUuid)` returns:
  - `ip_address`, `ipv6_address`, `login_username`, `root_password`, `ssh_command` (for **both** normal and custom-panel tiers).
  - If `ip_pending` is `true`, display `ip_pending_notice`: *"IP allocation could take up to 24 to 48 hours."*
  - `sso_url`: populated **only** when `custom_panel_eligible` is `true` (Custom Panel Tier). On normal tiers it is `null`.
- **Delayed IP Sync:** When the host assigns an IP 24–48 hours later, Proxmox Manager emails the reseller, fires the signed `vm.ip_assigned` webhook (no root password in webhook), and emails the end-client **only** on custom-panel tiers via the reseller's own custom SMTP.
- **Lifecycle:** `$client->power($uuid, 'start'|'reboot'|'shutdown'|'stop')`, `$client->suspend($uuid)`, `$client->unsuspend($uuid)`, `$client->terminate($uuid)`.
