# RemitOva domain expiry notices and opted-in renewal

`remitova:domain-expiry-notices` is scheduled daily at 09:20 in the application timezone. For active domains with `expires_at`, it records and issues at most one in-app notice per stage: 30-day window, 7-day window, 1-day window (including expiry day), and expired. If cron misses an earlier window, the next applicable stage is delivered; stages are never backfilled repeatedly. Notice records are unique per domain/stage and record `sent` or `suppressed` according to the owner's in-app notification preference.

## Opt-in automatic renewal

`remitova:domain-renewals` runs daily at 01:35. Only active domains with an active service, an explicit `auto_renew` choice, a matching active custom-registrar TLD price, same-currency service pricing, and an enabled `custom_registrar` integration are eligible. Legacy `auto_renew` values are reset to off by migration `2026_12_16_000046_add_domain_renewal_dispatch_state.php`; renewal is opt-in, not inherited silently.

The scheduler issues one tax-aware, immutable renewal invoice up to 30 days before expiry, protected by a unique `(domain_id, for_expiry)` key. **It never charges a saved card or other payment method automatically.** The customer must settle the invoice through the currently enabled RemitOva payment method. Only then does a queued job call the generic registrar action `RenewDomain`, using a stable renewal-run idempotency key, and update the domain expiry/service due date from the provider response. This is a generic custom API contract, not a certified integration for any named registrar.

Customers can disable auto-renew from their domain portal. Any unpaid renewal invoice for that expiry is voided. Disabling is blocked while a renewal is paid or processing so it cannot strand a paid request. Registrar failures are recorded on the renewal run and are **not automatically retried** after ambiguous provider errors; the tenant administrator must inspect the upstream registrar before using the explicit retry action. A provider must honor the documented idempotency key to make retries safe. Failed provider requests do not reverse the captured payment; support must reconcile the provider and invoice outcome.

The workflow does not query registry status independently, guarantee provider renewal acceptance, auto-charge payment methods, renew domains handled manually or by unconfigured providers, or replace registrar expiry/transfer synchronization. The stored expiry date may differ from the live registry until a sync module is added.

## Rollout and operator use

1. Back up the database and apply the domain renewal migration after existing domain/service lifecycle migrations.
2. Configure and sandbox-test an HTTPS `custom_registrar` implementation that supports `GetTldPricing`, `RegisterDomain`, and `RenewDomain` plus idempotency keys; route only TLDs whose provider behavior has been verified.
3. Configure active TLD renewal price and currency, and confirm the domain service instance uses the same currency.
4. Ensure Laravel's scheduler and queue worker are running. To issue eligible invoices and dispatch already-paid renewal runs manually, use `php artisan remitova:domain-renewals`.
5. Review failed renewal runs in Admin → Catalog → Automatic domain renewals. Confirm upstream state before retrying a paid provider action.
6. To run expiry notices manually, use `php artisan remitova:domain-expiry-notices`.

Feature coverage: `tests/Feature/RemitovaDomainExpiryNoticeTest.php` and `tests/Feature/RemitovaDomainAutoRenewTest.php`. PHP/Composer are unavailable in the current environment, so run both feature tests and the migration in PHP-enabled CI before release.
