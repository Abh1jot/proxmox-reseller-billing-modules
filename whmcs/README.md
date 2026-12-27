# WHMCS Reseller Server Module

Automated credit-backed VPS reselling module for **WHMCS** powered by **[PteroVirt (Proxmox Manager)](https://builtbybit.com/resources/pterovirt.146050/)** and its Reseller Addon (`pmr_` API).

## One-Line Clone & Install Command

```bash
git clone --depth 1 https://github.com/Abh1jot/proxmox-reseller-billing-modules.git /tmp/pmr-bm && rm -rf /var/www/whmcs/modules/servers/proxmoxreseller && cp -r /tmp/pmr-bm/whmcs/modules/servers/proxmoxreseller /var/www/whmcs/modules/servers/ && rm -rf /tmp/pmr-bm && chown -R www-data:www-data /var/www/whmcs/modules/servers/proxmoxreseller && find /var/www/whmcs/modules/servers/proxmoxreseller -type d -exec chmod 755 {} + && find /var/www/whmcs/modules/servers/proxmoxreseller -type f -exec chmod 644 {} +
```

## Installation

1. Upload `modules/servers/proxmoxreseller/` into your WHMCS root:
   ```
   <whmcs>/modules/servers/proxmoxreseller/proxmoxreseller.php
   <whmcs>/modules/servers/proxmoxreseller/webhook.php
   <whmcs>/modules/servers/proxmoxreseller/templates/clientarea.tpl
   ```
2. *(Optional — host admins only)* Upload `includes/hooks/proxmox_reseller_sync.php` to `<whmcs>/includes/hooks/` and configure `PM_PANEL_URL` and `PM_WEBHOOK_SECRET` in your environment to forward paid top-up invoices to `/extensions/proxmox-manager-reseller/internal/billing-webhook`.

## Server Configuration

Go to **Setup → Products/Services → Servers → Add New Server**:
- **Module:** `Proxmox Manager Reseller`
- **Hostname:** `panel.example.com` *(domain only, HTTPS is enforced automatically; pasted `https://` prefixes are stripped)*
- **Password:** your scoped **`pmr_...`** API key *(generated in Reseller Hub or your custom-domain portal — **never** use a `ptla_` admin key)*
- Click **Test Connection** to verify (`GET /me`).

## Product Configuration (Approved Plans Only)

Go to **Setup → Products/Services → Products/Services → Create/Edit Product**:
1. **Module Settings → Module Name:** `Proxmox Manager Reseller`
2. **Plan Slug or UUID:** exact `slug` or `uuid` of an **admin-approved** resell plan from your Reseller Hub **Setup & API Docs** tab *(leave blank only if the host admin mapped your WHMCS Product ID directly)*.
3. **Billing Cycle:** `monthly`, `quarterly`, `semiannual`, `annual`, or `biennial`.
4. **Auto Renew:** check to enable automatic credit-backed renewals.
5. **Integration Mode:** choose `api_only` (direct WHMCS IP/root-password reselling — no custom domain or `clients:manage` required), `custom_panel` (auto-create isolated tenant client + SSO link), or `auto` (detect from reseller tier).
6. *(Recommended)* Under **Custom Fields**, add a field named `vm_uuid` (Field Type: `Text Box`, **Admin Only** checked). Even without it, the module automatically falls back to `external_id=whmcs-<serviceid>`.

## Automatic IP Sync Webhook (`vm.ip_assigned`)

Set your WHMCS outbound webhook URL in **Reseller Hub → API & Webhooks** (or your Custom Panel) to:
```
https://<your-whmcs>/modules/servers/proxmoxreseller/webhook.php
```
Configure the matching signing secret as `$pm_reseller_webhook_secret = '...';` in WHMCS `configuration.php` (or env var `PM_RESELLER_WEBHOOK_SECRET`). When a delayed manual IP is assigned, WHMCS verifies the HMAC-SHA256 signature (±300s replay guard) and updates `dedicatedip` automatically.

## What Clients See

- **Normal Reseller Tier:** Displays hostname, **IPv4 / IPv6**, **username**, **masked root password** (with Show/Hide toggle), **SSH command**, specs, and **Start / Reboot / Shutdown / Sync Assigned IP** buttons.
- **Custom Panel Tier:** Shows all of the above **plus** an **Open VPS Control Panel** single-use SSO button (hidden automatically on non-eligible tiers).
- **Delayed IP (24–48h):** If no IP is assigned yet, the service page shows:
  > *IP allocation could take up to 24 to 48 hours. You will be notified once assigned — click Sync Assigned IP below or refresh this page later.*
  Opening the service page (or clicking **Sync Assigned IP**) automatically populates WHMCS `dedicatedip` and encrypted `password` once assigned.

## Supported Lifecycle Hooks

- `TestConnection` (`GET /me`)
- `CreateAccount` (`POST /vms`, saves IP, username, encrypted password, `vm_uuid`)
- `ChangePackage` (`POST /vms/{uuid}/resize` — approved plans only)
- `SuspendAccount` / `UnsuspendAccount` / `TerminateAccount`
- `ClientArea` + `StartVm` / `RebootVm` / `ShutdownVm` / `SyncIp`
- `AdminCustomButtonArray`: **Sync Assigned IP**

## Troubleshooting

- **`HTTP 402` / Insufficient Credit:** Reseller needs to top up credits on the host billing site; the error message includes the direct `add_credit_url`.
- **Plan Not Found:** Only admin-approved resell plans work. Verify the exact slug/UUID in **Reseller Hub → Setup & API Docs**.
