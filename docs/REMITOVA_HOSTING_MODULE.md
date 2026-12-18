# RemitOva hosting module

This guide describes the hosting functionality currently implemented in RemitOva. It is not a claim of compatibility with every hosting company or control panel.

## Supported adapters

| Adapter | Implemented operations | Notes |
| --- | --- | --- |
| `cpanel` | WHM health check, imported WHM packages, account creation, suspend/unsuspend, terminate, password change, package change, usage snapshot, one-time cPanel SSO | WHM API token authentication over HTTPS. cPanel packages are shared hosting accounts; this adapter does not create reseller accounts or VPS/dedicated servers. |
| `custom_api` | RemitOva JSON API contract for health, plans, create, lifecycle actions, usage and one-time SSO | The endpoint must implement the contract below. This is an adapter contract, not a vendor-specific integration or an assumed API for Hostinger, Plesk, DirectAdmin, CyberPanel, DigitalOcean, Vultr or another provider. |
| `manual` | Admin-managed activation and service tracking | No infrastructure is created by RemitOva. Operators must complete and verify the external setup first. |

Packages may be classified as `hosting`, `reseller_hosting`, `vps` or `dedicated`. The package's JSON resource limits are sent to the generic API as product configuration. cPanel automatic provisioning is intentionally limited to `hosting`; unsupported product types must use a compatible custom API or manual fulfillment.

## Portal and admin views

The customer hosting workspace is available at `/portal/hosting` and has Overview, My services, Plans & upgrades, Usage, Renewals & billing, and Support tabs. Plans are filtered to active products whose assigned server is available to the current tenant and supports the product type. Customers can submit a paid order, open eligible panel SSO, reveal initial credentials once, view provider usage snapshots, pay outstanding invoices only through enabled gateways or same-currency account credit, and request a mapped same-cycle upgrade for an active supported-provider service. The upgrade creates a tax-aware, remaining-cycle invoice in the service currency; the current plan remains in place until full payment and successful provider application. When catalog and service currencies differ, a configured exchange rate is required; checkout is blocked rather than guessing if conversion is unavailable. Customers can cancel an unpaid upgrade request (which voids its invoice). Downgrades, billing-cycle changes, refunds and service cancellation remain staff-reviewed support requests.

The Admin → RemitOva Operations workspace has navigation anchors for Servers, Existing accounts, Services, Plan changes, Orders, Invoices, and Support. Failed paid upgrades remain in the tenant-scoped queue with an administrator retry action and a customer-safe status message; administrators can also redispatch queued/processing jobs that have been stale for at least 15 minutes. If the provider confirms an upgrade but RemitOva cannot commit the matching local service update, the request is marked `reconciliation_required` and automatic retry is disabled until staff compare the provider account with the service record. Server configuration can be edited without disclosing stored API secrets; leaving a token blank retains it. Editing provider configuration invalidates the active verification status until the connection is tested again. Existing account inventory imports create a RemitOva service link only and do not provision or bill upstream. Admin-initiated provider plan changes require an active catalog package mapped to the same server and product type, update provider resource limits where the custom API supports them, and update recurring price for later renewals. They do not create a mid-cycle invoice or refund. Customer self-service changes are upgrade-only, same billing-cycle, and prorated against the remaining current period; provider changes are queued only after the generated invoice is fully paid. A failed provider call leaves the existing service package and recurring price unchanged and is surfaced for admin review/retry.

## Admin setup

1. Create a server in **Admin → RemitOva Operations**. Use a WHM hostname and API token for cPanel, or an HTTPS API endpoint and API key for `custom_api`. Credentials are encrypted at rest.
2. Test the connection and confirm the server becomes `active`. Failed daily health checks change API servers to `unverified`, which blocks new automatic provisioning until the server passes a later check or an administrator verifies it.
3. Import provider plans for cPanel or custom API, then assign the selected server and exact plan ID to a catalog product. The custom API server's plan list is imported only if it implements `ListPackages`.
4. Set package limits as JSON scalar values. cPanel resource entitlements come from the WHM package; custom API providers receive the limits in the create request.
5. Enable auto-provision only after credentials, plan mapping and test provisioning are ready. Orders require a fully paid invoice before they can be provisioned. Free/zero-total eligible orders are already paid and may be dispatched immediately.
6. Overdue suspension and termination are separate opt-ins per server. Termination can only follow a suspension recorded by RemitOva. A paid overdue invoice is re-evaluated promptly; daily jobs also reconcile outstanding policies.

Laravel's scheduler must run, and a queue worker must process scheduled health, usage, provisioning and overdue-policy jobs. The scheduled commands are registered in `routes/console.php`.

## Custom API contract (RemitOva-defined)

All requests use HTTPS POST to the configured API URL. RemitOva sends a JSON object:

```json
{
  "api_key": "<server credential>",
  "action": "CreateAccount",
  "params": {
    "product_type": "vps",
    "domain": null,
    "plan": "vps-2vcpu-4gb",
    "limits": {"cpu_cores": 2, "ram_mb": 4096, "disk_gb": 80},
    "client_email": "client@example.test",
    "order_id": 1042,
    "service_id": 2201,
    "idempotency_key": "<stable RemitOva service key>"
  }
}
```

A successful response has `status: "success"`. For `CreateAccount`, the `data` object may return `site_id` or `service_id`, `username` or `panel_username`, `password`, `panel_url` or a one-time `sso_url`, `server_ip`, and a short `message`. Returned secrets are encrypted before storage. A provider should enforce the idempotency key so retried requests do not create duplicate infrastructure.

Supported actions are `TestConnection`, `ListPackages`, `ListAccounts`, `CreateAccount`, `SuspendAccount`, `UnsuspendAccount`, `TerminateAccount`, `ChangePassword`, `ChangePackage`, `UsageUpdate`, and `GetSSOUrl`. The adapter sends `service_id`, the stored `upstream_id` (from `site_id`), domain, requested action values and idempotency information where relevant. Paid plan-change jobs reuse a stable idempotency key for retries; custom API providers should enforce it for `ChangePackage` as well as `CreateAccount`. `ChangePackage` receives the mapped provider plan identifier and the target catalog package's scalar `limits` so a provider can update resource entitlements. `ListPackages` returns `data.packages` or `data.plans`; each package should include a stable `id`/`package_id`, display `name`, and optional scalar `limits`. `ListAccounts` returns `data.accounts` as a list of accounts with a stable `id`/`account_id`/`site_id` (or username), username, domain, plan, status and optional safe scalar usage metadata. Admin account sync stores a sanitized inventory snapshot only. An explicit import action links an existing account to a selected RemitOva client and package without provisioning or billing it again. `UsageUpdate` returns `data.metrics` or `data` as scalar metrics. SSO returns a short-lived URL on the configured server/API host. RemitOva rejects unsafe SSO hosts and does not redirect to an arbitrary provider-returned domain.

Errors should return `status: "error"` and a safe, concise `message`. Never include API keys or customer passwords in messages. This contract is not evidence that any named reseller currently implements these actions; verify a provider's documented API and credentials before enabling the adapter.

## Current limitations

- No named Hostinger hPanel, Plesk, DirectAdmin, CyberPanel, VPS-cloud or dedicated-server adapter is included. Those require verified provider APIs and dedicated tests.
- Reseller-created sub-packages and white-label reseller portals are not implemented. Account inventory sync/import is a manual admin reconciliation workflow, not automatic client matching. Imported services do not create invoices and require an administrator to set the next billing date before recurring billing begins.
- Usage is stored as sanitized snapshots; metric-based overage invoicing is not implemented.
- Customer online plan changes are limited to positive-price upgrades on active cPanel shared-hosting or compatible custom-API services. The target must be an active same-server, same-product-type catalog mapping and retain the billing cycle. Tax-aware proration covers the remaining cycle only; the target recurring amount takes effect for subsequent renewals after a fully paid invoice and successful provider action. Downgrades, billing-cycle changes, refunds and service cancellation are staff-reviewed; no automated cancellation quote is generated. Admin-initiated plan changes continue to update future renewals without proration.
- No provider sandbox tests have been run in this workspace. Feature tests use HTTP fakes, but PHP/Composer are not available locally; run migrations, lint and PHPUnit in CI before deployment.
