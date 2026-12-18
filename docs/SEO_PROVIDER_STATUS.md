# SEO provider and fulfillment status

## Operational provider-backed products

DataForSEO is the only verified SEO research/report adapter. An administrator saves the API login and password in encrypted integration settings and enables the connection after the provider's user-data API responds successfully. Provider credentials are never sent to the customer portal.

From **Admin → Remitova operations → Manage SEO resale services**, administrators can publish a live Google organic SERP report or live backlink summary offer. The administrator enters a cost estimate and markup percentage; Remitova calculates and stores the retail amount. The estimate is not a live DataForSEO quote. Provider-backed products require an enabled DataForSEO connection and a payment method enabled for the product currency.

A signed-in customer with an SEO workspace project can order one SERP report for one keyword and search location, or a backlink summary for the selected project domain. Remitova creates an invoice and dispatches DataForSEO fulfillment only after full payment. Reports are stored against the customer order and shown in the SEO workspace. Failed paid jobs are visible to the customer and administrator; an administrator can retry after addressing the provider issue. Provider usage may incur charges.

The SERP report covers up to the first 100 Google organic results and identifies the target project domain's position when present. The backlink summary displays only fields returned by the provider; it is not a backlink URL index or quality endorsement. Neither report is paid link placement, a guaranteed ranking improvement, traffic analytics, keyword-volume reporting, a technical crawl, or competitor backlink analysis.

## Paid manual link campaign with automatic indexing submission

`manual_link_campaign` remains a human-fulfilled product. An administrator publishes the package, sets a retail price that accounts for link-placement and optional indexer expenses, and can attach one verified indexing API: **SpeedyIndex** or **SEO Link Indexer**. The selected provider is snapshotted onto each order. Customers submit an HTTP(S) target page on their SEO project domain, 1–20 keywords and 1–20 preferred anchor texts. A paid campaign enters the manual operations queue; it does not create backlinks through MoneyRobot.

An administrator records the placement URLs and marks the campaign complete. Completion requires at least one valid HTTP(S) URL. If the package includes an enabled indexer, Remitova then queues a background job that submits those recorded URLs automatically to the selected provider. The indexer API credentials are encrypted. Provider API charges/credits are separate from Remitova's customer invoice unless the administrator has included a suitable estimate in the package price. Before resale, administrators must confirm the provider's account terms permit the intended customer/agency workflow. Configure the worker/queue normally so these jobs are processed.

The UI records `queued`, `submitting`, `submitted`, `checking`, `completed`, or `failed`. `submitted` means the indexer accepted/acknowledged an API request, **not** that Google indexed the URL. The scheduler refreshes submitted task status periodically and admins can request a manual refresh. SpeedyIndex reports provide per-URL indexed/unindexed results; SEO Link Indexer reports expose its own per-link statuses. These are explicitly labeled provider-reported and are not independently verified by Remitota. Configure Laravel's scheduler and queue worker to keep submission and report-refresh jobs running. API timeouts can leave ambiguous provider-side acceptance; automatic URL resubmission is deliberately disabled to avoid duplicate paid submissions. The admin interface does not offer retry for ambiguous initial submissions; check the provider account before taking action outside Remitota.

The delivery URLs are operator-entered and not independently checked for a live backlink, link attributes, placement quality, crawlability, or index status. Campaign completion and indexer acceptance are operational states only. Neither implies a ranking improvement or guarantee.

## MoneyRobot status

Money Robot publishes an API page at <https://api.moneyrobot.com/>. It documents a `POST https://api.moneyrobot.com/2.6/create-campaign/` example with email/password fields and campaign inputs such as money-site URLs, keywords, campaign name, article content, diagram ID, and account-category ID. However, the page's API Response section is empty. The reviewed public materials do not document response fields, campaign status/progress lookup, placement URL retrieval, callback/webhook behavior, rate/credit limits, or retry/idempotency semantics. The endpoint is a verified starting point for campaign creation, but not a sufficiently complete contract for safe end-to-end paid fulfillment or for automatically delivering and indexing returned placements. Vendor support can be contacted via <https://web.moneyrobot.com/contact-us>.

Accordingly, Remitova does not call the Money Robot endpoint, store/use Money Robot login credentials, or claim an automated Money Robot integration. For now, the client can submit a paid campaign order in Remitova; an administrator manually sets up/runs it in Money Robot or another fulfillment workflow, then records the campaign reference and HTTP(S) placement URLs and marks the order complete. The recorded URLs are shared in the customer portal and, if configured, submitted to the selected verified indexer API. Delivery URLs remain operator-entered and are not independently verified. The official desktop tutorial also describes exporting/copying URLs from its URLs tab to CSV/TXT/clipboard (<https://moneyrobotsoftware.com/index.php/en/creating-task.html>), but does not specify a machine-readable API/export contract for automatic ingestion.

Before implementing API submission and automated completion, obtain official details and authorized test access for response/campaign identifiers, progress/status lookup, placement URL retrieval, required campaign fields/defaults, account and credit behavior, terms, rate limits, retry/idempotency guarantees, and sandbox behavior. Until that is complete, do not market Money Robot as an automated integration or say Money Robot itself fulfilled a particular order.

## Verified indexing API contracts used

- SpeedyIndex public API documentation: <https://en.speedyindex.com/api.php> and its OpenAPI specification: <https://en.speedyindex.com/openapi.json>. The implementation verifies account access through `GET /v2/account` and submits Google indexing tasks with `POST /v2/task/google/indexer/create`, sending the API key in the `Authorization` header and using pay-per-indexed mode.
- SEO Link Indexer public API documentation: <https://seolinkindexer.com/api>. The implementation verifies the balance action and submits newline-separated placement URLs with the documented `url-submit` action. The provider's acknowledgement is recorded as submission only.

These integrations are enabled only after an administrator supplies a provider API key and the account verification request succeeds. No public/sample API key is embedded in the application.

## Not implemented

No automated backlink generation/placement is implemented. MoneyRobot, Ahrefs, Semrush and other credential placeholders do not become operational adapters merely by saving credentials. Automated paid backlink acquisition, indexing guarantees, independently verified indexation claims, technical SEO audits/crawls, rank history automation, competitor analysis, keyword-volume reports, and broad multi-provider SEO catalogs remain out of scope until their APIs, quotas, billing, lifecycle handling, and actual output are implemented and tested. The public free SEO utilities remain independent.
