# RemitOva knowledge base

The public `/knowledgebase` index lists only published articles that have reached `published_at` and are either global (`tenant_id` null) or owned by the active tenant. Search is rate-limited, length-capped, parameterized, and searches title, summary, and body. Article pages use plain text; Blade escapes article content rather than interpreting administrator input as HTML/Markdown.

Tenant administrators manage their tenant's articles at `/admin/remitova/knowledge`. They can create, edit, publish/unpublish, preview, and delete articles. Slugs are normalized and made unique within the tenant; editing or deleting an article from another tenant returns 404. Changes are audit logged. The public index has a bounded page size and article body length is capped at 100 KB. `/portal/knowledgebase` redirects to the public help center.

## Rollout

1. Apply migrations, including `2026_12_16_000027_create_remitova_knowledge_articles.php`.
2. Create and review tenant-specific articles from the admin page. Publishing is immediate; do not place secrets or customer-specific account data in public article bodies.
3. Test public tenant domains and slug collision behavior after deployment.

The current implementation is a text-based help center, not a download/file manager, versioned editorial CMS, full-text search engine, or AI support copilot. Feature coverage is `tests/Feature/RemitovaKnowledgeBaseTest.php`; run it in PHP CI before release because PHP/Composer are unavailable in this environment.
