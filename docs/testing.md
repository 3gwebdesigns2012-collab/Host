# Testing & Verification Guide

## Running the application checks

Install the PHP version and Composer dependencies required by `composer.json`, configure an isolated test database, then run:

```bash
composer install
php artisan config:clear
php artisan test
```

To run a focused feature test:

```bash
php artisan test --filter=RemitovaLegacyRetirementTest
php artisan test --filter=PlatformBasicsTest
```

The feature suite uses Laravel's database testing facilities. Review `phpunit.xml` and the test environment configuration before running tests; never point destructive tests at a production database.

## Recommended transformation regression checks

- Public automotive URLs are redirected or retired; unsafe legacy writes do not mutate marketplace records.
- IT service catalogue, project brief, customer portal, admin catalog and support workflows remain available.
- Seeded service and package records use USD base prices. `.co.ke` price display resolves to KES; supported international display currencies use configured rates.
- Order creation and invoices preserve a coherent amount/currency, with payment gateways limited to enabled methods that support the invoice currency.
- Automotive notifications, templates, blog content and social-autopost candidates are retired or excluded from current customer communications.
- Tenant isolation, permissions, security controls, migrations and seeder idempotence remain intact.

## What static checks do not prove

A PHP syntax scan and `git diff --check` do not replace Laravel tests, migrations, database-backed seeder runs, or browser/runtime verification. Test payment callbacks only with configured sandbox credentials. Before production changes, use a staging database and review data-mutating seeders with a restorable backup.
