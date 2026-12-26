# Changelog

## 1.0.0 — 2026-12-26
- Initial public release of the **Proxmox Manager Reseller Billing Modules**:
  - **WHMCS Server Module** (`whmcs/`): automated credit-backed provisioning, `TestConnection`, `ChangePackage` (resize), `Suspend`/`Unsuspend`/`Terminate`, `SyncIp`, delayed IP (`24 to 48 hours`) notice, IPv4/IPv6 + username + masked root password + SSH command, power buttons, and Custom Panel Tier SSO button.
  - **Paymenter v1 Extension** (`paymenter/`): currency-scoped HMAC-SHA256 Credit Bridge + `ProxmoxResellerApiClient` service helper with `config:cache`-safe config template.
  - **Blesta Module** (`blesta/`): full Blesta `Module` implementation with row management, approved-plan package fields, provisioning/suspend/unsuspend/cancel/resize, client manage & power tabs, masked root password, delayed IP (`24 to 48 hours`) notice, Sync IP, and Custom Panel Tier SSO gating.
  - Automated GitHub Actions CI (`php -l` + package validation) and auto-release workflow on every push to `main`.
