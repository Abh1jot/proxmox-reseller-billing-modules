# Proxmox Manager — Reseller Billing Modules

Official public billing panel modules for **[PteroVirt (Proxmox Manager)](https://builtbybit.com/resources/pterovirt.146050/)** and its **Reseller & White-Label Addon**.

> **Main Extension:** [PteroVirt on BuiltByBit](https://builtbybit.com/resources/pterovirt.146050/) — these billing modules require PteroVirt (Proxmox Manager) with the Reseller & White-Label Addon installed and enabled.

| Billing Panel | Folder | Release Archive |
| --- | --- | --- |
| **WHMCS** | [`whmcs/`](whmcs/README.md) | `proxmox-reseller-whmcs-<version>.zip` |
| **Paymenter v1** | [`paymenter/`](paymenter/README.md) | `proxmox-reseller-paymenter-<version>.zip` |
| **Blesta** | [`blesta/`](blesta/README.md) | `proxmox-reseller-blesta-<version>.zip` |
| **All Modules Bundle** | — | `proxmox-reseller-billing-modules-all-<version>.zip` |

Download the latest ready-to-upload `.zip` archives from the **Releases** tab on GitHub (automatically built and updated on every push to `main`).

---

## Important: Not Pterodactyl v2 Application API

VPS reselling does **not** use Pterodactyl v2's standard `/api/application/servers` or `/api/client/servers` routes, and standard Pterodactyl v2 game-server billing modules **cannot** be used.

All modules in this repository communicate exclusively with the scoped **`pmr_`** Reseller API:

```
https://<your-host-panel>/extensions/proxmox-manager-reseller/api/reseller/v1
Authorization: Bearer pmr_<prefix>_<secret>
```

- **OpenAPI 3.1 Spec:** `https://<your-host-panel>/extensions/proxmox-manager-reseller/api/reseller/v1/openapi.json`
- **Full API Reference:** [`docs/api-overview.md`](docs/api-overview.md)

Never share or configure Pterodactyl `ptla_` admin keys inside any billing module.

---

## Key Features Across All Modules

- **Approved Plans Only:** Resellers can only provision the exact plans selected and configured by the host administrator (matched via `plan_slug`, `plan_uuid`, `whmcs_product_id`, or `paymenter_product_id`).
- **Credit Protection (`HTTP 402`):** Orders check live reseller credit balance before provisioning. Insufficient credit cancels the order and displays a direct add-funds link; failed Proxmox provisions auto-refund credits.
- **Two Supported Modes Across All Modules (API-Only & Custom Panel Tier):**
  - **API-Only Mode (`mode: api_only`, No Custom Panel):** Resell VPS directly inside WHMCS, Paymenter, Blesta, or a custom site without a custom white-label domain or `clients:manage` scope. Provisioning returns IPv4/IPv6, `login_username`, `root_password`, and `ssh_command` straight to the billing service page. Custom panel SSO is hidden.
  - **Custom Panel Tier (`mode: custom_panel` or `auto`):** Auto-creates isolated end-client accounts in the reseller's tenant DB, sends welcome/reset/IP/suspension emails via the reseller's own custom SMTP, and adds an **Open VPS Control Panel (SSO)** button launching their branded custom-domain portal.
- **Delayed IP Allocation (24–48 Hours) & Automatic Webhook IP Sync (`v1.0.2`):** When an IP is on manual assignment, the first API response sets `ip_allocation_status: "pending_manual"` and `ip_allocation_note` stating: *"IP address is pending manual assignment and will be assigned within 24–48 hours. If it is not assigned after 48 hours, please contact the support team."* Once assigned:
  - The host **emails the reseller** and sends a signed HMAC-SHA256 `vm.ip_assigned` webhook (no root password inside webhooks).
  - Bundled receivers automatically update the billing module service IP:
    - WHMCS: `modules/servers/proxmoxreseller/webhook.php`
    - Paymenter v1 Server Extension: `POST /api/extensions/proxmox-reseller/v1/webhooks/ip-assigned` (or Bridge: `POST /api/extensions/proxmox-reseller-bridge/v1/webhooks/ip-assigned`)
    - Blesta: `components/modules/proxmox_reseller/webhook.php`
  - Clients can also click **Sync Assigned IP** (or reopen the service page to auto-sync).
  - End-client emails are sent **only on the Custom Panel Tier** via the **reseller's own custom-domain SMTP** — never the host panel's SMTP.

---

## Building Releases Locally

```bash
php scripts/build-releases.php
```

Outputs all ZIP archives and `SHA256SUMS.txt` into `release/`.

## License

MIT — see [`LICENSE`](LICENSE).
