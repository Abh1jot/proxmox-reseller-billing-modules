# Changelog

## 1.0.2 — 2026-12-26
- **API-Only Mode & Custom Panel Mode across WHMCS, Paymenter v1, and Blesta:**
  - **WHMCS (`whmcs/`):** Added `Integration Mode` config option (`auto`, `api_only`, `custom_panel`), added `webhook.php` HMAC-SHA256 `vm.ip_assigned` receiver (±300s replay guard) to auto-update `dedicatedip`, and surfaced `ip_allocation_note` (24–48h + support team contact).
  - **Paymenter v1 (`paymenter/`):** Added `mode` parameter + `createVmApiOnly()` helper to `ProxmoxResellerApiClient`, added `WebhookController` (`POST /api/extensions/proxmox-reseller-bridge/v1/webhooks/ip-assigned`) to auto-update `service_properties`, and unified `ip_allocation_note` (24–48h + support team contact).
  - **Blesta (`blesta/`):** Added `Integration Mode` package field (`auto`, `api_only`, `custom_panel`), added `webhook.php` HMAC-SHA256 `vm.ip_assigned` receiver to auto-update `service_fields.pmr_ip`, and unified 24–48h + support team contact notice.

## 1.0.1 — 2026-12-26
- **Paymenter v1 (`paymenter/`):**
  - Added missing `ProxmoxResellerBridge.php` extension class so Paymenter v1 properly boots `routes/api.php`.
  - Updated `CreditBridgeController` to accept `topup` transactions (not just `debit`/`refund`) with case-insensitive `currency_code` matching.
  - Added `resize()` helper, `tier_label`, and `portal_url` fields to `ProxmoxResellerApiClient`, plus graceful fallback to `getVm()` if `/credentials` returns `403`.
  - Documented the new built-in **Paymenter v1.2+ Admin API** mode (no bridge extension needed) alongside optional `ProxmoxResellerBridge` mode.
- **WHMCS (`whmcs/`):**
  - Added **Standard Reseller Tier** vs **Custom Panel Tier** badge in `clientarea.tpl`.
  - Fixed `CreateAccount` to save username and encrypted root password even while IP allocation is still pending (`24 to 48 hours`).
  - Added `send_welcome_email` (safely skipped on non-custom-panel tiers by the host API).
- **Blesta (`blesta/`):**
  - Added **Standard Reseller Tier** vs **Custom Panel Tier** badge in `tab_client_manage.pdt`.
  - Persists newly synced IP, username, password, and `pmr_custom_panel_eligible` on `Sync Assigned IP`.
  - Falls back to `GET /vms/{uuid}` if `/credentials` lacks scope, and sends `send_welcome_email` (safely skipped on non-custom-panel tiers).
- **All Modules:** Full verified support for both **non-custom-panel (Standard)** and **Custom Panel** reseller tiers without `403`/`404` errors on standard-tier API keys.

## 1.0.0 — 2026-12-26
- Initial public release of the **Proxmox Manager Reseller Billing Modules**:
  - **WHMCS Server Module** (`whmcs/`): automated credit-backed provisioning, `TestConnection`, `ChangePackage` (resize), `Suspend`/`Unsuspend`/`Terminate`, `SyncIp`, delayed IP (`24 to 48 hours`) notice, IPv4/IPv6 + username + masked root password + SSH command, power buttons, and Custom Panel Tier SSO button.
  - **Paymenter v1 Extension** (`paymenter/`): currency-scoped HMAC-SHA256 Credit Bridge + `ProxmoxResellerApiClient` service helper with `config:cache`-safe config template.
  - **Blesta Module** (`blesta/`): full Blesta `Module` implementation with row management, approved-plan package fields, provisioning/suspend/unsuspend/cancel/resize, client manage & power tabs, masked root password, delayed IP (`24 to 48 hours`) notice, Sync IP, and Custom Panel Tier SSO gating.
  - Automated GitHub Actions CI (`php -l` + package validation) and auto-release workflow on every push to `main`.
