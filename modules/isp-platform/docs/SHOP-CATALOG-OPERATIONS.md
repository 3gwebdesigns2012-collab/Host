# Shop catalogue operations

## High-volume researched imports

The checked-in starter seed is **seven** source-linked listings; it is not a 60,000-product dataset. Do not publish synthetic, guessed, scraped-without-permission, or duplicate rows to make a count target. The bulk importer is ready for a properly licensed Jumia Kenya feed or another reviewed source file:

1. Copy `docs/shop-catalog-import-template.csv` and add one genuinely researched product per row.
2. Keep the column names shown in the template. Required values are SKU, name, category, description, whole-KES reference price, exact HTTPS Jumia Kenya product URL, actual `YYYY-MM-DD` price-observation date, and 3–10 distinct HTTPS/local image paths separated by `|`. Brand, summary and slug are optional.
3. Review product/source matching, price timestamps, image rights, duplicate SKUs/slugs, and the supplier/data-use licence. The importer does not fetch or invent market prices, product details, images, or inventory.
4. Validate without writing rows:

   ```sh
   php artisan shop:catalog-import /path/to/catalog.csv --dry-run
   ```

5. If the report is clean, import in bounded batches:

   ```sh
   php artisan shop:catalog-import /path/to/catalog.csv --batch=200
   ```

Each accepted listing starts at reference price + KES 1,000. Catalogue imports start with zero stock and `stock_verified = false`; staff must physically count inventory before orders are accepted. The Admin price field remains editable and stores the actual signed difference to the reference. Product and order dashboards paginate rather than loading the entire catalogue.

A 60,000-row researched catalogue is **not bundled** because no authorized, source-verified feed with product-level prices and image-use rights was supplied. Jumia's Vendor Center API is a seller integration rather than an open competitor catalogue feed; obtain an authorized supplier/affiliate feed or provide a reviewed CSV before importing at that scale.

## Delivery-location suggestions

The Admin settings page offers selectable sub-counties and postal-service areas for all 47 counties, plus a custom-location field. The bundled reference uses 333 KNBS 2019 census sub-counties and 616 locations from the Postal Corporation of Kenya post-office locator, distributed by `jmsperu/kenya-refdata` v0.1.0 under CC BY 4.0. Attribution: [kenya-refdata](https://github.com/jmsperu/kenya-refdata), datasets `counties`, `sub_counties`, and `post_offices`; underlying sources are the Constitution of Kenya (First Schedule), KNBS 2019 Census Volume I Table 2.5, and the Posta Kenya store locator. See `config/shop_delivery_locations.php` for source notes and the bundled records.

The sub-county data is the 2019 census enumeration and may not include later administrative changes. A post-office point is a suggested delivery destination, not a promise of service. Only locations explicitly selected and saved by the shop administrator become checkout options; use custom entries for new, estate-level, or delivery-partner-specific coverage. A saved checkout location is matched exactly and stored on the order.

## Deployment and database SQL

For a Laravel-managed deployment, use the repository's migrations and starter seeder:

```sh
php artisan migrate --force
php artisan db:seed --class=ShopCatalogSeeder --force
```

The first migration creates the existing shop tables; the follow-up migration changes `shop_products.markup_minor` to signed `BIGINT` so a manual selling-price override below the reference can be represented. `docs/shop-catalog-mysql8-fresh.sql` is the raw-DDL alternative for a genuinely fresh shop schema (none of the four shop tables or their migration records exist); `docs/shop-catalog-price-override-mysql8.sql` is the optional MySQL 8 manual **upgrade** for a complete shop schema created by the base migration and whose Laravel `migrations` table is present. Choose one appropriate path or Laravel migrations—never both. Do not use either SQL script against a partial or unknown schema. Do not run database commands against production until an operator has reviewed a backup and the target database.

The change adds no columns to delivery settings: hierarchical location choices are stored as exact, human-readable strings in the existing `delivery_regions` JSON list, preserving old county-only rows. Price units remain integer minor units (KES × 100).
