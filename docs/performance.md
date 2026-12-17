# Part 11 Sub-1-Second Performance Architecture

## Target Core Web Vitals Budgets (`tenant_performance_budgets`)
Configurable per tenant at `/admin/settings/performance-budgets`:
- **TTFB:** ≤ 200 ms
- **FCP:** ≤ 800 ms
- **LCP:** ≤ 1,000 ms (Sub-1-Second target)
- **CLS:** ≤ 0.050
- **INP / TBT:** ≤ 100 ms
- **Page Weight Budgets:** Total ≤ 800 KB, HTML ≤ 50 KB, CSS ≤ 30 KB, JS ≤ 100 KB, Hero Images ≤ 200 KB (all 7 video studio backdrop JPEGs are compressed to 84–172 KB each).
- **Requests / Queries:** ≤ 30 HTTP requests, ≤ 25 DB queries per public view.

## Pure PHP Stack Advantages
- Zero Node.js runtime or webpack bloat; deferred vanilla JS scripts (`defer`) and cached tenant configurations (`Cache::remember` per `tenant_id`).
- Composite MariaDB indexes on `(tenant_id, status, created_at)` and idempotent chunked batch seeding (`insertOrIgnore` in chunks of 200).
- Apache/LiteSpeed Brotli/Deflate compression + immutable static cache headers in `.htaccess` and `public/.htaccess`.

## Real User Monitoring (RUM)
- Lightweight beacon endpoint: `POST /api/v1/rum` records `path`, `connection_type`, `device_class`, `ttfb_ms`, `fcp_ms`, `lcp_ms`, `cls_score`, and `inp_ms` into `performance_rum_samples`.
- Live averages & sample counts display per tenant inside `/admin/settings/performance-budgets`.
- **Seeder:** `PerformanceBudgetsSeeder` (112).
