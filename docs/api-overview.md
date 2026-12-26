# Proxmox Manager Reseller API Overview

All billing modules in this repository connect to **[PteroVirt (Proxmox Manager)](https://builtbybit.com/resources/pterovirt.146050/)** (with the Reseller & White-Label Addon) using its **scoped `pmr_` Reseller Automation API** (never Pterodactyl v2 `/api/application/servers` or `ptla_` keys).

## Base URLs

| Purpose | URL | Auth |
| --- | --- | --- |
| **Host Reseller API** | `https://<host-panel>/extensions/proxmox-manager-reseller/api/reseller/v1` | `Authorization: Bearer pmr_<prefix>_<secret>` |
| **Dedicated Custom-Domain API** *(Custom Panel Tier)* | `https://<reseller-domain>/portal-api/v1/manage` | Portal cookie or owning reseller's `Bearer pmr_...` |
| **OpenAPI 3.1 Spec** | `GET /extensions/proxmox-manager-reseller/api/reseller/v1/openapi.json` | Public JSON |

## Core Endpoints

| Method | Path | Scope | Purpose |
| --- | --- | --- | --- |
| `GET` | `/me` | `billing:read` | Profile, live credit balance, tier, quotas, custom-panel eligibility |
| `GET` | `/plans` | `vms:read` | Admin-approved resell plans with tier pricing & billing IDs |
| `POST` | `/vms` | `vms:provision` | Check/debit credits, optionally auto-create client, provision VM, return IP & `root_password` |
| `GET` | `/vms` | `vms:read` | List reseller-owned VMs (`?external_id=`, `?client_uuid=`, `?status=`) |
| `GET` | `/vms/{vmUuid}` | `vms:read` | Single VM status + live metrics + `ip_allocation_status` |
| `GET` | `/vms/{vmUuid}/credentials` | `vms:credentials \| vms:provision` | IPv4/IPv6, `login_username`, decrypted `root_password`, `ssh_command`, `ip_allocation_note`, `custom_panel_eligible` |
| `POST` | `/vms/{vmUuid}/power` | `vms:power` | `start`, `stop`, `shutdown`, `reboot`, `reset` |
| `POST` | `/vms/{vmUuid}/resize` | `vms:resize` | Resize to another admin-approved plan (`plan_uuid` or `plan_slug`) |
| `POST` | `/vms/{vmUuid}/suspend` | `vms:suspend` | Suspend VM (emails assigned client via custom SMTP on eligible tiers) |
| `POST` | `/vms/{vmUuid}/unsuspend` | `vms:suspend` | Unsuspend & optionally boot VM |
| `DELETE` | `/vms/{vmUuid}` | `vms:delete` | Destroy VM on Proxmox |
| `POST` | `/vms/{vmUuid}/sso-link` | `console:issue` | Single-use 60s SSO link (`403` on non-custom-panel tiers) |

## HTTP `402 Payment Required`

When reseller credits are insufficient, `POST /vms` cancels provisioning, emails the reseller, and returns:

```json
{
  "error": "insufficient_credit",
  "message": "Insufficient credit balance...",
  "required_cents": 1000,
  "available_cents": 200,
  "shortfall_cents": 800,
  "currency": "USD",
  "add_credit_url": "https://billing.example.com/addfunds"
}
```

## Delayed IP Allocation (`24 to 48 hours`)

When an IP is not yet assigned after creation, `GET /vms/{vmUuid}/credentials` returns:
- `ip_address`: `null`
- `ip_allocation_status`: `"pending_manual"`
- `ip_allocation_wait_hours`: `48` (or host-configured value)
- `ip_allocation_note`: `"IP allocation could take up to 24 to 48 hours."`

When the host later assigns the IP:
1. The **reseller** is emailed by the host panel (no plaintext `root_password`).
2. A signed HMAC-SHA256 webhook event **`vm.ip_assigned`** is dispatched to the reseller's `webhook_url` (no plaintext `root_password`).
3. If the reseller qualifies for the **Custom Panel Tier**, the assigned tenant client receives `vm_ip_assigned` strictly via the **reseller's own custom-domain SMTP**.
