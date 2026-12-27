# Blesta Reseller Module

Automated credit-backed VPS reselling module for **Blesta** powered by **[PteroVirt (Proxmox Manager)](https://builtbybit.com/resources/pterovirt.146050/)** and its Reseller Addon (`pmr_` API).

## One-Line Clone & Install Command

```bash
git clone --depth 1 https://github.com/Abh1jot/proxmox-reseller-billing-modules.git /tmp/pmr-bm && rm -rf /var/www/blesta/components/modules/proxmox_reseller && cp -r /tmp/pmr-bm/blesta/components/modules/proxmox_reseller /var/www/blesta/components/modules/ && rm -rf /tmp/pmr-bm && chown -R www-data:www-data /var/www/blesta/components/modules/proxmox_reseller && find /var/www/blesta/components/modules/proxmox_reseller -type d -exec chmod 755 {} + && find /var/www/blesta/components/modules/proxmox_reseller -type f -exec chmod 644 {} +
```

## Installation

1. Upload `components/modules/proxmox_reseller/` into your Blesta installation:
   ```
   <blesta>/components/modules/proxmox_reseller/
   ```
2. Log in to **Blesta Admin → Settings → Company → Modules → Available** and click **Install** on **Proxmox Manager Reseller**.

## Panel Server Setup

Click **Manage → Add Panel Server**:
- **Label:** any display name (e.g. `Main Proxmox Reseller`)
- **Panel Hostname:** `panel.example.com` *(domain only; HTTPS is enforced automatically)*
- **Reseller API Key:** your scoped **`pmr_...`** API key *(generated in Reseller Hub or your custom-domain portal — **never** use a `ptla_` admin key)*
- **Verify TLS Certificate:** keep checked in production.

Saving validates connectivity against `GET /extensions/proxmox-manager-reseller/api/reseller/v1/me`.

## Package Configuration (Approved Plans Only)

Create a package using module **Proxmox Manager Reseller**:
- **Approved Plan Slug or UUID:** exact `slug` or `uuid` of an admin-approved resell plan from **Reseller Hub → Setup & API Docs**.
- **Billing Cycle:** `monthly`, `quarterly`, `semiannual`, `annual`, or `biennial`.
- **Integration Mode:** `api_only` (direct Blesta IP/root-password reselling without custom panel/SSO), `custom_panel` (auto-create tenant client + SSO button), or `auto` (detect from reseller tier).

## Automatic IP Sync Webhook (`vm.ip_assigned`)

Point your outbound webhook URL in **Reseller Hub → API & Webhooks** to:
```
https://<your-blesta>/components/modules/proxmox_reseller/webhook.php
```
Set `PM_RESELLER_WEBHOOK_SECRET` on your Blesta web server. Incoming HMAC-SHA256 signed `vm.ip_assigned` events automatically update `service_fields.pmr_ip` on the matching Blesta service.

## Client Tabs

- **VPS Credentials (`tabClientManage`):** Shows status, hostname, **IPv4/IPv6**, **username**, **masked root password** (with Show/Hide toggle), and **SSH command**.
  - If no IP is assigned yet, shows: *"IP allocation could take up to 24 to 48 hours."*
  - If the reseller qualifies for the **Custom Panel Tier**, also shows the **Open VPS Control Panel (SSO)** button (hidden automatically on normal tiers).
- **Power & Sync IP (`tabClientActions`):** **Start**, **Reboot**, **Shutdown**, **Stop**, and **Sync Assigned IP** buttons.

## Supported Lifecycle Hooks

- `addService` (`POST /vms`, checks credits, returns `402` error with add-funds URL if insufficient)
- `changeServicePackage` (`POST /vms/{uuid}/resize` — approved plans only)
- `suspendService` / `unsuspendService` / `cancelService`
