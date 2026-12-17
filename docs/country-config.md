# Regional Configuration Reference

`CountriesSeeder` and `CountryContentSeederService` provide regional defaults used by tenant provisioning, including country identifiers, local currency, exchange-rate assumptions, language, timezone, tax metadata, and payment-provider display information. Verify all values against current local requirements before enabling a country or accepting payments; seeded FX values are defaults, not a live exchange-rate feed.

## Currency and pricing rules

- IT services and packages are stored with USD as their base currency.
- Kenya's `.co.ke` storefront displays KES, even if a browser has a stale currency selection or trusted geolocation indicates travel.
- Elsewhere, a supported explicit currency preference takes precedence, followed by trusted edge geolocation, the tenant default, and USD fallback.
- Conversion requires an active configured currency/rate. Confirm tenant currency records and payment-gateway support before launch.
- Administrators may override rates. Re-seeding refreshes only rates explicitly marked as seeded defaults and preserves managed rates/overrides.

## Provisioning cautions

Regional seed data is not proof that a domain, payment provider, tax treatment, or legal requirement is available or configured. Set and verify the tenant's actual domain, DNS/TLS, language, timezone, supported currencies, payment credentials, and reviewed legal content. Do not use sample regional records as customer-facing claims.

See [tenant creation](tenant-creation.md) for the current provisioning checklist and [testing](testing.md) for validation guidance.
