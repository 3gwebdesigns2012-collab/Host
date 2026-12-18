# USD-base pricing and regional display

## Catalog storage

Services and packages store their base `starting_price`/`price` with `currency = USD`. Seeded amounts are indicative starting prices; the written proposal/order/invoice determines final scope and amount.

## Display selection

`tenant_currency()` applies currency selection in this order:

1. The `.co.ke` host is fixed to KES.
2. A valid supported session/cookie currency selection is honored on other hosts.
3. A trusted `CF-IPCountry` edge header can map the visitor to a currency in the countries registry.
4. The active tenant's configured default currency is used; USD is the fallback when no tenant currency exists.

Tenant USD exchange rates and global `currencies.rate_to_kes` records support price conversion. Rates are administrator-managed/manual unless a verified FX sync is configured. A display conversion is not a promise that a gateway accepts that currency or that the same amount will be invoiced.

## Checkout and invoices

The server reloads catalog data by ID and applies regional pricing before creating an order. It must never trust a client-submitted price or currency. The chosen invoice currency is stored on the order, service instance and invoice. Test `.co.ke` as KES, a global tenant as USD and a configured foreign tenant as its own display currency. Confirm a provider is enabled for the invoice currency before attempting online payment.
