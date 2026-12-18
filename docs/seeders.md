# Database seeders

`DatabaseSeeder` builds the active Remitova profile in dependency order. It seeds tenant/site configuration, the USD-base service catalogue and packages, localization, admin settings, communications, service FAQs, provider profiles, verification requirements, careers, referral-partner operations, security, integrations, and current marketing content. The final retirement pass archives stale marketplace copy and disables legacy surfaces.

## Running seeders

```bash
# Initial bootstrap or an idempotent refresh
php artisan db:seed --force

# Refresh a specific catalogue or communication area
php artisan db:seed --class=RemitovaSeeder --force
php artisan db:seed --class=NotificationTriggersSeeder --force
php artisan db:seed --class=EmailTemplatesSeeder --force
php artisan db:seed --class=SmsTemplatesSeeder --force
php artisan db:seed --class=WhatsappTemplatesSeeder --force
```

Confirm the database backup and application environment before seeding a production tenant. Seeder execution changes tenant settings and stored content as well as adding missing rows.

## Catalogue and currency

`RemitovaSeeder` creates or synchronizes digital-service categories, USD-base service prices and packages, regional tenant currencies and gateway setup records. The Kenya storefront domain displays KES; other tenants/visitors use a supported selected or geolocated currency, with tenant default and USD fallback. Prices are indicative until a written quote or invoice confirms scope and amount.

## Communications and legacy data

Email, SMS and WhatsApp templates are seeded separately from event-trigger copy. Keep all four seeders aligned when adding a notification. Obsolete marketplace communication records are disabled and their old customer-facing copy is replaced with retirement notices. `LegacyAutomotiveRetirementSeeder` safely archives matching old public copy and does not delete financial or audit history.

## Authoring rules

- Seeders must be idempotent; use keyed updates/upserts and avoid duplicate demo records.
- Keep seed data factual; do not invent customer endorsements, provider availability, credentials or integration status.
- Preserve historical transactions and audit references, but do not expose archived vertical records in the current product.
- Keep provider integrations disabled until configuration and end-to-end tests succeed.
- Use runtime configuration rather than `env()` in application services so configuration caching remains reliable.
