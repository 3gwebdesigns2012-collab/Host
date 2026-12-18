# Frequently Asked Questions (FAQ)

## Platform & Architecture
**Q: Why is there no `package.json`, Node.js, or Vite build step?**
A: The platform is engineered for zero-Node pure PHP 8.3 + MariaDB 10.11 shared hosting (e.g., Hostinger `public_html`) as well as VPS Nginx+PHP-FPM deployments. All UI templates compile directly through Laravel Blade with modular vanilla JavaScript in `public/js/`.

**Q: How many countries can run on one deployment?**
A: Out of the box, 22 African country tenants are pre-configured (7 EAC + 10 SADC + 5 Others), each with isolated branding, currency, language, legal pages, payment gateways, SEO sitemaps, and tenant-scoped caches. Additional tenants can be created or cloned from `/admin/tenants`.

## Security & Compliance
**Q: Is the platform GDPR / Kenya DPA (2019) compliant?**
A: It provides technical compliance controls — encrypted DB secrets, encrypted sessions by default (`SESSION_ENCRYPT=true`), tenant legal pages, cookie/consent records, SHA-256 hash-chained `SecurityAuditLog`, and self-service DSAR requests (`/account/compliance-dsar` & legacy `/account/privacy-dsar`). Full legal compliance also requires organizational DPO sign-off, published privacy notices, and verified live breach-notification procedures.

**Q: How are uploaded files protected against code execution?**
A: `EditorUploadController` intersects configured extensions with a strict safe allowlist (blocking `.php`, `.phtml`, `.phar`, `.svg`, `.html`, `.js`), generates randomized filenames, and `public/.htaccess` + `deploy/nginx-hardened.conf.example` disable PHP execution inside `/uploads/`. Private resumes and authorized project documents are stored under `storage/app/private/`.

## Payments, Agents & Escrow
**Q: Is the Sales Agent verification fee refunded or lost?**
A: The verification deposit is **100% credited immediately** to the agent's platform wallet upon confirmed payment (`sales_agent_wallets`).

**Q: How does the Smart WhatsApp/SMS Router pick a provider?**
A: `SmartMessagingRouterService::evaluateRouting()` normalizes the phone number, identifies country and telco, filters active providers with sufficient balance (`hasUsableBalance()`), prioritizes lowest cost/highest priority matching route, and safely falls back on error.

## Operations
**Q: Does merging a PR automatically run database migrations on Hostinger?**
A: No. GitHub Actions FTPS deployment uploads repository files only. Always run `php artisan migrate --force` and `php artisan optimize:clear && php artisan optimize` via SSH after a deployment containing new migrations.
