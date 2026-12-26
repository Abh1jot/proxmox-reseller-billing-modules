# Proxmox Manager — VPS Reseller Integration for Paymenter v1

> **Easiest Credit Sync Option (No Bridge Required):**
> On Paymenter **v1.2+**, you do **not** need to install `ProxmoxResellerBridge` just to sync credits! Simply create a Paymenter **Admin API Key** (`admin.credits` view/create/update + `admin.users` view) and paste it into **Pterodactyl Admin → Reseller Addon → Custom Domains, TLS & Billing Setup → Billing Providers → Paymenter v1 Live Credits** (leave **Bridge HMAC Secret** blank).

This package provides both halves for advanced Paymenter v1 setups:
1. **HMAC-SHA256 Signed Credit Bridge Extension** (`ProxmoxResellerBridge.php` + `/api/extensions/proxmox-reseller-bridge/v1/credits/{balance,transactions}`) using atomic DB row locking (`debit`, `refund`, `topup`).
2. **Reseller API Provisioning Client** (`Services/ProxmoxResellerApiClient.php`) calling the scoped `pmr_` Reseller API (`/extensions/proxmox-manager-reseller/api/reseller/v1/*`) — **not** Pterodactyl v2 `/api/application/servers`.

## Part 1: Host Admin Credit Bridge Setup (Optional — Atomic HMAC Mode)
1. Copy `integrations/paymenter-proxmox-reseller` into `extensions/Others/ProxmoxResellerBridge` inside your Paymenter v1 root (make sure `ProxmoxResellerBridge.php` is present so Paymenter boots `routes/api.php`).
2. Enable **Proxmox Reseller Bridge** in **Paymenter Admin → Extensions** and run `php artisan route:clear && php artisan config:clear`.
3. Define `config/proxmox_reseller_bridge.php` (recommended when using `php artisan config:cache`):
   ```php
   <?php
   return [
       'api_key' => env('PM_BRIDGE_API_KEY', ''),
       'hmac_secret' => env('PM_BRIDGE_HMAC_SECRET', ''),
   ];
   ```
   Set matching `PM_BRIDGE_API_KEY` and `PM_BRIDGE_HMAC_SECRET` in Paymenter `.env`, switch **Paymenter Integration Mode** to **ProxmoxResellerBridge Extension** in Pterodactyl Admin, and click **Test Paymenter Connection**.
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
