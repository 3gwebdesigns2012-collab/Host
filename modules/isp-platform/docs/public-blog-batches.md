# Public blog catalogue: generation and publication

The public blog target is **1,000,000 posts**. At the operator’s request, generated articles are now published immediately rather than left as drafts. The CMS keeps `editorial_reviewed` false until a person actually verifies the article; publication does not claim a human review has occurred. Publishing a large catalogue increases public-page and sitemap load, and generated technical guidance should be checked before it is relied on in production.

## Generate and publish in Admin

Open **Admin → Public pages & blog** and select **Generate & publish 2,000 blog posts**. One click inserts and publishes exactly 2,000 posts in a transaction, subject to the configured catalogue and database safety limits. The control is exclusive while a batch is running, and the API prevents a partial batch from being kept. Each post gets a unique, topic-related Open Graph card branded with the RemitOva mark and `RemitOva.co.ke` name.

For older generated drafts, select **Publish all generated drafts**. It publishes generated blog rows only (not ordinary CMS drafts), updates their publication dates, and leaves their human-review status unchanged. It processes up to 10,100 rows per click; if more remain, the Admin panel reports that and the button can be run again. The confirmation dialog warns that the posts become public immediately.

The generator compares normalized 64-bit SimHash fingerprints over three-word shingles. Eight indexed 8-bit bands guarantee that every fingerprint meeting the **0.90 Hamming-similarity** threshold is checked; a match at or above the threshold is skipped, both within the batch and against the newest 10,100 existing blog rows, before the batch is filled. The generation sequence advances past skipped candidates, so a click still creates 2,000 posts unless the distinct-brief catalogue or configured target has been exhausted. The Admin panel reports how many near-duplicates were skipped.

Each generated post combines a router, troubleshooting, routing, Wi-Fi, or ISP-operations topic with an operating scenario, Kenyan service-area label, specific symptom, and diagnostic method. The location is contextual wording only; it is not a claim about local coverage, ISP quality, or measured network conditions. Technical instructions should be checked against the actual topology and vendor documentation before use.

## Editorial review and later edits

The Admin CMS provides a clear **Publish**/**Unpublish** action per row and a bulk button for existing generated drafts. Generated articles are public immediately, but still show **Reviewed for publication: no** until a person verifies them. The bulk publish action does not set a false review record. Editing a generated article’s title, summary, body, keywords, category, or image clears any saved review and unpublishes it; mark it reviewed and publish it again after checking the changes. Existing non-generated CMS drafts are not included in the bulk action. Public rendering replaces the obsolete “draft is prepared for technical review” closing note on older generated posts without editing their stored content or review metadata.

## Generated Open Graph artwork

`/og/cms/{slug}.svg` renders a unique vector card for each post. Its category and title select a matching router, Wi-Fi, routing, fibre, payment, troubleshooting, operations, or internet motif; the title and slug seed the card's visual variation. Every card contains the RemitOva logo mark and `RemitOva.co.ke` name without storing a separate image file per article. The individual article page reuses that card in a centered figure midway through the article. Uploaded cover images continue to work where present. CMS-authored inline images without alternative text receive a safe fallback `alt` value; decorative brand marks use an empty `alt` attribute.

## CMS list performance and schema recovery

The Admin list fetches only visible columns, uses indexed ID ordering, and uses bounded simple pagination without a full-catalogue count. Full article bodies are fetched only when an editor opens a post. This keeps the list usable when the draft catalogue is large.

If an operator creates the final `site_pages` schema manually as a recovery step, the deploy preflight accepts it before Laravel records the base migration only when all base `site_pages` columns are present; it rejects a partial table. The base migration creates any missing base indexes and `email_unsubscribes`, while the expansion migrations add only missing CMS columns, indexes, and review foreign key. Run the ordinary incremental deployment afterward so Laravel records pending migrations; leave the one-shot `cms_seed` mode off when only the Admin 2,000-post generation action is wanted. The SQL DDL does not itself update Laravel's `migrations` history.

## Sitemap layout

`/sitemap.xml` is a sitemap index. It links to `/sitemap/core.xml`, `/sitemap/pages/{page}.xml`, and `/sitemap/kb/{page}.xml`; each child file is bounded to at most 50,000 URLs. The human-readable `/sitemap` page shows a bounded recent selection, while the XML index covers all published CMS pages and help articles.
