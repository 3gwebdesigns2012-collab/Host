-- Fresh MySQL 8 shop-schema alternative for operators who are deliberately
-- applying SQL rather than running Laravel migrations. Take a database backup.
-- Use this ONLY when none of the four shop tables or their two migration records
-- exists. Do not run it together with `php artisan migrate --force` or against a
-- partial/unknown schema. Laravel's `migrations` table must already exist.

CREATE TABLE `shop_products` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sku` VARCHAR(80) NOT NULL,
    `slug` VARCHAR(180) NOT NULL,
    `name` VARCHAR(190) NOT NULL,
    `brand` VARCHAR(100) NULL,
    `category` VARCHAR(80) NOT NULL,
    `summary` VARCHAR(500) NULL,
    `description` LONGTEXT NOT NULL,
    `reference_price_minor` BIGINT UNSIGNED NULL,
    `price_minor` BIGINT UNSIGNED NOT NULL,
    `markup_minor` BIGINT NOT NULL DEFAULT 100000,
    `price_source_url` TEXT NULL,
    `price_checked_at` TIMESTAMP NULL,
    `images` JSON NOT NULL,
    `stock_on_hand` INT UNSIGNED NOT NULL DEFAULT 0,
    `stock_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `is_published` TINYINT(1) NOT NULL DEFAULT 0,
    `is_on_sale` TINYINT(1) NOT NULL DEFAULT 0,
    `deleted_at` TIMESTAMP NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `shop_products_sku_unique` (`sku`),
    UNIQUE KEY `shop_products_slug_unique` (`slug`),
    KEY `shop_products_public_idx` (`is_published`, `is_on_sale`, `deleted_at`),
    KEY `shop_products_category_idx` (`category`, `deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `shop_orders` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `reference` VARCHAR(48) NOT NULL,
    `customer_name` VARCHAR(190) NOT NULL,
    `customer_email` VARCHAR(190) NOT NULL,
    `customer_phone` VARCHAR(40) NOT NULL,
    `delivery_region` VARCHAR(100) NOT NULL,
    `delivery_address` TEXT NOT NULL,
    `subtotal_minor` BIGINT UNSIGNED NOT NULL,
    `delivery_fee_minor` BIGINT UNSIGNED NOT NULL,
    `total_minor` BIGINT UNSIGNED NOT NULL,
    `currency` VARCHAR(3) NOT NULL DEFAULT 'KES',
    `order_status` VARCHAR(24) NOT NULL DEFAULT 'pending',
    `payment_status` VARCHAR(24) NOT NULL DEFAULT 'pending',
    `payment_method` VARCHAR(40) NULL,
    `gateway` VARCHAR(32) NULL,
    `payment_reference` VARCHAR(120) NULL,
    `gateway_reference` VARCHAR(140) NULL,
    `checkout_request_id` VARCHAR(96) NULL,
    `payment_phone` VARCHAR(40) NULL,
    `payment_metadata` JSON NULL,
    `paid_at` TIMESTAMP NULL,
    `stock_released_at` TIMESTAMP NULL,
    `confirmation_email_sent_at` TIMESTAMP NULL,
    `payment_email_sent_at` TIMESTAMP NULL,
    `admin_note` TEXT NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `shop_orders_reference_unique` (`reference`),
    KEY `shop_orders_status_created_idx` (`order_status`, `created_at`),
    KEY `shop_orders_payment_created_idx` (`payment_status`, `created_at`),
    KEY `shop_orders_checkout_idx` (`checkout_request_id`),
    KEY `shop_orders_payment_ref_idx` (`payment_reference`),
    KEY `shop_orders_gateway_ref_idx` (`gateway_reference`),
    KEY `shop_orders_customer_idx` (`customer_email`, `customer_phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `shop_order_items` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `shop_order_id` BIGINT UNSIGNED NOT NULL,
    `shop_product_id` BIGINT UNSIGNED NULL,
    `sku` VARCHAR(80) NOT NULL,
    `product_name` VARCHAR(190) NOT NULL,
    `image_url` VARCHAR(500) NULL,
    `quantity` INT UNSIGNED NOT NULL,
    `unit_price_minor` BIGINT UNSIGNED NOT NULL,
    `line_total_minor` BIGINT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    KEY `shop_order_items_product_idx` (`shop_order_id`, `shop_product_id`),
    CONSTRAINT `shop_order_items_shop_order_id_foreign`
        FOREIGN KEY (`shop_order_id`) REFERENCES `shop_orders` (`id`) ON DELETE CASCADE,
    CONSTRAINT `shop_order_items_shop_product_id_foreign`
        FOREIGN KEY (`shop_product_id`) REFERENCES `shop_products` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `shop_settings` (
    `id` TINYINT UNSIGNED NOT NULL,
    `delivery_fee_minor` BIGINT UNSIGNED NULL,
    `delivery_regions` JSON NULL,
    `cash_on_delivery_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `enabled_online_methods` JSON NULL,
    `updated_by` BIGINT UNSIGNED NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `shop_settings` (`id`, `delivery_fee_minor`, `delivery_regions`, `cash_on_delivery_enabled`, `enabled_online_methods`, `updated_by`, `created_at`, `updated_at`)
VALUES (1, NULL, JSON_ARRAY(), 1, JSON_ARRAY(), NULL, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP);

-- Record the base and signed-price follow-up migrations in one new batch. The
-- shop tables above already use the final signed BIGINT markup schema.
SET @shop_migration_batch = (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);
INSERT INTO `migrations` (`migration`, `batch`)
VALUES
    ('2026_12_11_000001_create_shop_catalog_orders_and_settings', @shop_migration_batch),
    ('2026_12_12_000001_allow_shop_price_overrides', @shop_migration_batch);

-- Seed the seven reviewed starter rows separately using:
-- php artisan db:seed --class=ShopCatalogSeeder --force
-- The seeder is insert-only by SKU and keeps starter stock unverified.
