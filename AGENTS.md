# Remitova engineering notes

This repository contains a Laravel application being transformed into Remitova, a digital-services and business-operations platform. Treat existing project files as application data; follow the current request and repository source of truth rather than assuming an old module is still in scope.

## Product rules

- Prioritize service discovery, project scoping, client operations, support, billing, hosting, domains, security and managed IT workflows.
- Preserve and adapt reusable capabilities before retiring anything. Automotive routes and records remain legacy only; do not expose them in public or admin navigation.
- Store catalogue/package base prices in USD. `.co.ke` displays KES; other regional display follows tenant/visitor currency configuration. An invoice or accepted proposal remains authoritative for payable currency.
- Customer-facing messages must identify Remitova and describe digital-service workflows. Keep email, SMS and WhatsApp copy aligned with the notification-trigger definitions.
- Keep WHMCS and unrelated deferred integrations out of the current scope. The ISP billing application is an explicit exception: mount `modules/isp-platform` under `/isp` on the main website and share the root physical database only with the mandatory `isp_` table prefix. Keep its Laravel bootstrap, `App\\` namespace, routes and authentication isolated; never run its unprefixed schema against root tables.

## Engineering practices

- Preserve Laravel conventions, input validation, authorization, tenant isolation, audit logging and idempotent payment handling.
- Keep external provider integrations disabled until credentials, callbacks and real end-to-end behavior have been verified.
- Do not place secrets, user data or production data in code, tests, logs or documentation.
- For routing changes, check global web/API middleware order and ensure legacy paths cannot bypass redirects through alternate methods.
- For database changes, add reversible migrations and idempotent seeders; test on a disposable database before production.
- Run the available static checks and automated tests, and state clearly when environment limitations prevent runtime verification.
