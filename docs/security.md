# Part 11 Security Architecture & Hardening Guide

## Overview
All 22 country tenants operate with strict domain-scoped tenant isolation (`BelongsToTenant`, `TenantScope`, `IdentifyTenantMiddleware`) and database-configured per-tenant security policies (`tenant_security_policies`).

## Key Controls
- **Authentication & Hashing:** Configurable `bcrypt` (cost 10–15) or `argon2id`, password peppering, admin 2FA enforcement, account lockout thresholds, encrypted cookies, and `SameSite` flags.
- **Immutable Audit Chain (`security_audit_logs`):** Append-only Eloquent model blocking `updating`/`deleting` with cryptographic SHA-256 `prev_hash` → `entry_hash` chaining and live integrity verification (`SecurityAuditLog::verifyChain()`). Blocked from edits in the Admin Database Explorer.
- **OWASP WAF Rules (`waf_custom_rules`):** Pre-seeded rules covering SQLi, XSS, LFI/path traversal, SSRF metadata probes, `.env`/`.git` probing, and aggressive scanners; editable per tenant at `/admin/settings/security-fortress`.
- **RBAC Isolation:** `SupportStaffAccessMiddleware` enforces a strict route allowlist. Support Staff receive HTTP `403` on `/admin/system/files`, `/admin/system/database`, `/admin/settings/*`, `/admin/settings/escrow`, and `/admin/video-studio`, while having authorized access to `/admin/accompaniment` to quote, invoice, and assign agents for buyer "Get an Agent" requests.
- **CSV Formula Injection Guard:** `SecurityAuditLog::csvSafe()` neutralizes leading `=`, `+`, `-`, `@`, tab, and CR characters on every CSV export.
- **Regional Privacy Compliance (`tenant_compliance_profiles` & `dsar_requests`):** Covers KDPA (KE), UG DPPA, TZ PDPA, RW DPL, POPIA (ZA), NDPA/NDPR (NG), GH DPA, Law 09-08 (MA), EG PDPL, GDPR, and CCPA. Self-service DSAR portal at `/account/compliance-dsar` and public Trust Center at `/trust-center`.
- **RFC 9116 Vulnerability Disclosure:** Dynamic per-tenant `/.well-known/security.txt` (whitelisted in `.htaccess` and `public/.htaccess`).
- **Nginx Reference:** See `deploy/nginx-hardened.conf.example`.
- **Seeders:** `SecuritySettingsSeeder` (111), `ComplianceSettingsSeeder` (114), `RateLimitSettingsSeeder` (115), `WafRulesSeeder` (116), `AuditLogSettingsSeeder` (117).
