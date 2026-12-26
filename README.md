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
- **Normal Tier vs Custom Panel Tier:**
  - **Normal Reseller Tier:** Clients view their **IPv4/IPv6, username, masked root password, SSH command, and power controls** directly inside their billing service page. Custom panel SSO is hidden/blocked (`403`).
  - **Custom Panel Tier:** Qualifying resellers' clients also get an **Open VPS Control Panel (SSO)** button launching the reseller's white-label custom-domain portal.
- **Delayed IP Allocation (24–48 Hours):** When an IP is not assigned immediately, service pages clearly display: *"IP allocation could take up to 24 to 48 hours."* Once assigned:
  - The host **emails the reseller** and sends a signed `vm.ip_assigned` webhook (no root password inside webhooks).
  - Clients can click **Sync Assigned IP** (or reopen the service page to auto-sync).
  - End-client emails are sent **only on the Custom Panel Tier** via the **reseller's own custom-domain SMTP** — never the host panel's SMTP.

---

## Building Releases Locally

```bash
php scripts/build-releases.php
```

Outputs all ZIP archives and `SHA256SUMS.txt` into `release/`.

## License

MIT — see [`LICENSE`](LICENSE).
