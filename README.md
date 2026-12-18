# Remitova

**Innovate. Develop. Dominate.** Remitova is a Laravel platform for digital services and business operations: service discovery, project scoping, client accounts, billing, support, hosting and domain operations, and regional service delivery.

## Stack

- Laravel 12 / PHP 8.3+ and MySQL or MariaDB
- Blade-rendered pages, Tailwind CDN, Alpine.js and vanilla JavaScript
- PHP-first deployment; Node.js is not required by the application

## Current platform

- Remitova brand, service catalogue, packages, regional workspaces and client portal
- Project-brief intake and review, service orders, invoices, payment recording and support tickets
- Hosting/service-instance operations, domain requests, server connectors, tax rules and scoped API credentials
- Email, SMS and WhatsApp templates and event triggers for account, service, project, billing and support workflows
- Legacy automotive routes and public copy are retired or redirected; historical records remain available for migration/audit rather than being presented as Remitova services

### Pricing and regional display

Catalogue and package prices are stored in **USD** as the base currency. The `.co.ke` storefront displays **KES**. Other storefronts use their tenant currency; where available, a trusted edge geolocation country can select the visitor's regional currency. Conversion uses configured tenant/global rates for display, while the accepted proposal or invoice remains authoritative for the payable amount and currency. Rates require administrator review/synchronization and are not guaranteed to be live market quotes.

Payment gateways, registrar connections, hosting control panels and other external providers remain disabled until configured and tested by an administrator. The screens and data model are an integration foundation—not a claim that every external service is already live or production-ready. In particular, automated registrar workflows, hosting provisioning, external SEO/SMM APIs, AI operations and monitoring require provider configuration and end-to-end verification.

## Setup

1. Install PHP 8.3+, Composer, required PHP extensions, and MySQL/MariaDB.
2. Copy `.env.example` to `.env`; configure the database, application URL and a domain you control.
3. Run `composer install` and `php artisan key:generate`.
4. Open `/install` for the web installer, or configure a strong `SUPPORT_ADMIN_PASSWORD` and run `php artisan migrate --force` followed by `php artisan db:seed --force`.
5. Configure mail before enabling customer-facing access. Test migrations and seeders against a disposable database before using production data.

The seeders establish the Remitova regional defaults, USD-base digital services and packages, navigation, and communication templates. Payment and integration providers are disabled pending credentials and verification. `remitova.co.ke` is a proposed default hostname only: set `APP_URL` and `REMITOVA_PRIMARY_DOMAIN` to a domain you control, then configure DNS and SSL. No domain is marked verified merely by seeding.

## API credentials

The Remitova API is under `/api/v1/remitova`. It uses `X-Remitova-Identifier` and `X-Remitova-Secret` headers with explicit scopes such as `clients:read`, `transactions:read`, `orders:write` and `tickets:write`. Store only a hash of generated secrets and configure IP restrictions where appropriate.

## Source foundation

Adapted from `muthomingugi/laravel-car-marketplace-cc8c71` (upstream commit `83e6daac67a4d38180d3c8f6a2945354de0c95b1`). The upstream source is MIT-licensed; see `LICENSE` and `THIRD_PARTY_NOTICES.md` for attribution and dependency notices.
