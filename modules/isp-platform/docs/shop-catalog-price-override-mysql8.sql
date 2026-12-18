-- Optional manual MySQL 8 upgrade for a shop_products table created by
-- 2026_12_11_000001_create_shop_catalog_orders_and_settings.
-- Prefer `php artisan migrate --force` when the application can run migrations;
-- never run this script against a database with an unknown/partial shop schema.

ALTER TABLE `shop_products`
    MODIFY COLUMN `markup_minor` BIGINT NOT NULL DEFAULT 100000;

-- This assumes Laravel's migrations table exists. It records the manual ALTER so
-- the later application migration runner does not apply the same upgrade again.
SET @shop_price_override_migration_exists = (
    SELECT COUNT(*) FROM `migrations`
    WHERE `migration` = '2026_12_12_000001_allow_shop_price_overrides'
);
SET @shop_price_override_batch = (
    SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`
);
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_12_000001_allow_shop_price_overrides', @shop_price_override_batch
WHERE @shop_price_override_migration_exists = 0;
