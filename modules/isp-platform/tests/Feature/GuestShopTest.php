<?php

namespace Tests\Feature;

use App\Services\Shop\ShopOrderService;
use App\Services\Shop\ShopSettingsService;
use App\Support\ShopReceiptPdf;
use Database\Seeders\ShopCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

final class GuestShopTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function product(bool $verified = false, string $sku = 'TEST-ROUTER-01'): int
    {
        return DB::table('shop_products')->insertGetId([
            'sku' => $sku,
            'slug' => strtolower($sku),
            'name' => $sku === 'TEST-ROUTER-01' ? 'Test AC Router' : 'Test AC Router '.$sku,
            'brand' => 'TP-Link',
            'category' => 'Routers',
            'summary' => 'A test listing with multiple images.',
            'description' => 'A test router used to exercise the guest shop flow.',
            'reference_price_minor' => 650000,
            'price_minor' => 750000,
            'markup_minor' => 100000,
            'price_source_url' => 'https://www.jumia.co.ke/example-router.html',
            'price_checked_at' => now(),
            'images' => json_encode([
                '/assets/shop/products/test-router-1.jpg',
                '/assets/shop/products/test-router-2.jpg',
                '/assets/shop/products/test-router-3.jpg',
            ], JSON_UNESCAPED_SLASHES),
            'stock_on_hand' => 100,
            'stock_verified' => $verified,
            'is_published' => true,
            'is_on_sale' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function orderPayload(int $productId): array
    {
        return [
            'customer_name' => 'Alice Kato',
            'customer_email' => 'alice@example.test',
            'customer_phone' => '0712345678',
            'delivery_region' => 'Nairobi',
            'delivery_address' => 'Apartment 2, Example Road, Nairobi',
            'payment_method' => 'cash_on_delivery',
            'items' => [['product_id' => $productId, 'quantity' => 2]],
        ];
    }

    private function adminToken(): string
    {
        DB::table('users')->insert([
            'name' => 'Shop Administrator',
            'email' => 'shop-admin@example.test',
            'role' => 'main_admin',
            'password' => Hash::make('correct-horse-battery'),
            'verified_at' => now(),
            'email_verified_at' => now(),
            'two_factor_enabled' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (string) $this->postJson('/api/admin/login', [
            'email' => 'shop-admin@example.test',
            'password' => 'correct-horse-battery',
        ])->assertOk()->json('token');
    }

    public function test_public_shop_is_linked_from_the_site_and_shows_product_gallery_and_jumia_reference(): void
    {
        $this->product();

        $this->get('/')->assertOk()->assertSee('href="/shop"', false)->assertSee('Shop');
        $this->get('/shop')->assertOk()
            ->assertSee('Routers, modems & accessories', false)
            ->assertSee('KES 7,500')
            ->assertSee('Jumia reference: KES 6,500')
            ->assertSee('/assets/shop/products/test-router-1.jpg')
            ->assertSee('/assets/shop/products/test-router-2.jpg')
            ->assertSee('/assets/shop/products/test-router-3.jpg')
            ->assertSee('Starter inventory is unverified');

        $this->get('/shop/products/test-router-01')->assertOk()
            ->assertSee('KES 7,500')
            ->assertSee('KES 6,500')
            ->assertSee('+ KES 1,000')
            ->assertSee('Inventory confirmation pending')
            ->assertSee('Add to cart')
            ->assertSee('/assets/shop/products/test-router-3.jpg');
    }

    public function test_storefront_search_and_pagination_work_across_the_full_catalogue(): void
    {
        for ($index = 1; $index <= 25; $index++) {
            $this->product(false, 'BATCH-ROUTER-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT));
        }

        $firstPage = $this->get('/shop?q=BATCH-ROUTER')->assertOk();
        $firstHtml = preg_replace('/\\s+/', ' ', (string) $firstPage->getContent()) ?? '';
        self::assertTrue(str_contains($firstHtml, 'Search products'), 'Storefront search controls should render.');
        self::assertTrue(str_contains($firstHtml, 'Showing 1–24 of 25 products'), 'First page should report its 24 results and total.');
        self::assertTrue(str_contains($firstHtml, 'BATCH-ROUTER-01'), 'First page should include the first matching product.');
        self::assertTrue(str_contains($firstHtml, 'page=2'), 'First page should link to page two.');

        $secondPage = $this->get('/shop?q=BATCH-ROUTER&page=2')->assertOk();
        $secondHtml = preg_replace('/\\s+/', ' ', (string) $secondPage->getContent()) ?? '';
        self::assertTrue(str_contains($secondHtml, 'Showing 25–25 of 25 products'), 'Second page should report the final matching result.');
        self::assertTrue(str_contains($secondHtml, 'BATCH-ROUTER-25'), 'Second page should include the final matching product.');

        $emptyResults = $this->get('/shop?q=missing-item')->assertOk();
        self::assertTrue(str_contains((string) $emptyResults->getContent(), 'No matching products'), 'Empty search should explain that no products matched.');
        self::assertTrue(str_contains((string) $emptyResults->getContent(), 'Clear search'), 'Empty search should offer a reset link.');
    }

    public function test_public_cart_catalog_requires_explicit_product_ids(): void
    {
        $firstId = $this->product(false, 'CART-ROUTER-01');
        $secondId = $this->product(false, 'CART-ROUTER-02');

        $this->getJson('/api/shop/catalog')->assertOk()->assertJsonCount(0, 'products');
        $this->getJson('/api/shop/catalog?ids=not-a-product-id')->assertOk()->assertJsonCount(0, 'products');
        $this->getJson('/api/shop/catalog?ids='.$firstId.','.$secondId)
            ->assertOk()
            ->assertJsonCount(2, 'products')
            ->assertJsonPath('products.0.id', $firstId)
            ->assertJsonPath('products.1.id', $secondId);
    }

    public function test_admin_product_search_and_pagination_browse_the_full_catalogue(): void
    {
        $token = $this->adminToken();
        for ($index = 1; $index <= 51; $index++) {
            $this->product(false, 'ADMIN-ROUTER-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT));
        }

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/admin/shop/products?per_page=50')
            ->assertOk()
            ->assertJsonCount(50, 'products')
            ->assertJsonPath('pagination.page', 1)
            ->assertJsonPath('pagination.per_page', 50)
            ->assertJsonPath('pagination.total', 51)
            ->assertJsonPath('pagination.last_page', 2);

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/admin/shop/products?per_page=50&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.sku', 'ADMIN-ROUTER-51')
            ->assertJsonPath('pagination.page', 2);

        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/admin/shop/products?q=ADMIN-ROUTER-03')
            ->assertOk()
            ->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.sku', 'ADMIN-ROUTER-03')
            ->assertJsonPath('pagination.total', 1);
    }

    public function test_product_sitemaps_split_and_cover_a_catalogue_larger_than_sixty_thousand(): void
    {
        $timestamp = now()->toDateTimeString();
        for ($start = 1; $start <= 60001; $start += 500) {
            $batch = [];
            for ($number = $start; $number <= min(60001, $start + 499); $number++) {
                $batch[] = [
                    'sku' => sprintf('SITEMAP-%05d', $number),
                    'slug' => sprintf('sitemap-product-%05d', $number),
                    'name' => 'Sitemap product '.$number,
                    'brand' => null,
                    'category' => 'Network equipment',
                    'summary' => null,
                    'description' => 'A sitemap pagination fixture.',
                    'reference_price_minor' => 100000,
                    'price_minor' => 200000,
                    'markup_minor' => 100000,
                    'price_source_url' => null,
                    'price_checked_at' => null,
                    'images' => '[]',
                    'stock_on_hand' => 0,
                    'stock_verified' => false,
                    'is_published' => true,
                    'is_on_sale' => true,
                    'deleted_at' => null,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            }
            DB::table('shop_products')->insert($batch);
        }

        $this->get('/sitemap.xml')->assertOk()
            ->assertSee('/sitemap/products/1.xml')
            ->assertSee('/sitemap/products/2.xml');
        $this->get('/sitemap/products/1.xml')->assertOk()
            ->assertSee('/shop/products/sitemap-product-00001')
            ->assertSee('/shop/products/sitemap-product-50000')
            ->assertDontSee('sitemap-product-50001');
        $this->get('/sitemap/products/2.xml')->assertOk()
            ->assertSee('/shop/products/sitemap-product-50001')
            ->assertSee('/shop/products/sitemap-product-60001');
        $this->get('/sitemap/products/3.xml')->assertNotFound();
    }

    public function test_cart_checkout_and_shop_admin_pages_are_not_indexable(): void
    {
        $robots = '<meta name="robots" content="noindex,nofollow,noarchive">';
        $this->get('/shop/cart')->assertOk()->assertSee($robots, false);
        $this->get('/shop/checkout')->assertOk()->assertSee($robots, false);
        $this->get('/admin/shop')->assertOk()->assertSee($robots, false);
    }

    public function test_checkout_options_and_order_creation_remain_blocked_until_delivery_is_configured(): void
    {
        $productId = $this->product(true);

        $this->getJson('/api/shop/checkout-options')->assertOk()
            ->assertJsonPath('ready', false)
            ->assertJsonPath('delivery_fee_minor', null)
            ->assertJsonPath('delivery_regions', []);
        $this->postJson('/api/shop/orders', $this->orderPayload($productId))
            ->assertStatus(503)
            ->assertJsonPath('message', 'Delivery is not set up yet. Please try again later or contact the business.');
        $this->assertSame(0, DB::table('shop_orders')->count());
    }

    public function test_unverified_starter_stock_cannot_be_ordered_but_confirmed_stock_supports_guest_cash_on_delivery(): void
    {
        $productId = $this->product(false);
        app(ShopSettingsService::class)->save(25000, ['Nairobi'], true, []);
        $payload = $this->orderPayload($productId);

        $this->postJson('/api/shop/orders', $payload)->assertStatus(409)->assertJsonPath('message', 'Stock for Test AC Router still needs administrator confirmation before checkout.');
        $this->assertSame(0, DB::table('shop_orders')->count());

        DB::table('shop_products')->where('id', $productId)->update(['stock_verified' => true, 'updated_at' => now()]);
        $response = $this->postJson('/api/shop/orders', $payload)->assertCreated()
            ->assertJsonPath('order.payment_status', 'cash_on_delivery')
            ->assertJsonPath('order.order_status', 'placed')
            ->assertJsonPath('order.total_minor', 1525000)
            ->assertJsonPath('payment', null);

        $orderId = (int) DB::table('shop_orders')->where('reference', $response->json('order.reference'))->value('id');
        $this->assertSame('Alice Kato', DB::table('shop_orders')->where('id', $orderId)->value('customer_name'));
        $this->assertSame(2, (int) DB::table('shop_order_items')->where('shop_order_id', $orderId)->value('quantity'));
        $this->assertSame(98, (int) DB::table('shop_products')->where('id', $productId)->value('stock_on_hand'));
        $this->assertFalse(Schema::hasColumn('shop_orders', 'user_id'), 'Guest orders do not require a customer account.');
    }

    public function test_checkout_can_offer_pay_now_and_payment_on_delivery_together(): void
    {
        app(ShopSettingsService::class)->save(0, ['Nairobi | Sub-county | Westlands'], true, ['paystack']);
        DB::table('platform_payment_credentials')->insert([
            'scope_key' => 'platform',
            'provider' => 'paystack',
            'credentials_encrypted' => Crypt::encryptString(json_encode([
                'secret_key' => 'sk_test_shop_checkout',
                'environment' => 'sandbox',
            ], JSON_THROW_ON_ERROR)),
            'enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get('/shop/checkout')->assertOk()
            ->assertSee('Pay now with an enabled secure online gateway')
            ->assertSee('Paystack (cards and mobile money)')
            ->assertSee('Payment on delivery');
        $this->getJson('/api/shop/checkout-options')->assertOk()
            ->assertJsonPath('payment_methods.0.code', 'paystack')
            ->assertJsonPath('payment_methods.1.code', 'cash_on_delivery');
    }

    public function test_catalog_seeder_defines_700_unverified_units_at_reference_plus_exact_markup(): void
    {
        (new ShopCatalogSeeder())->run();
        $products = DB::table('shop_products')->orderBy('sku')->get();

        $this->assertCount(7, $products);
        $this->assertSame(700, (int) $products->sum('stock_on_hand'));
        foreach ($products as $product) {
            $this->assertSame(ShopCatalogSeeder::MARKUP_MINOR, (int) $product->markup_minor);
            $this->assertSame((int) $product->reference_price_minor + 100000, (int) $product->price_minor);
            $this->assertSame(100, (int) $product->stock_on_hand);
            $this->assertFalse((bool) $product->stock_verified);
            $this->assertTrue((bool) $product->is_published);
            $this->assertTrue((bool) $product->is_on_sale);
            $this->assertGreaterThanOrEqual(3, count(json_decode((string) $product->images, true) ?: []));
            if ($product->sku === 'TPL-TL-WA820RE') {
                $this->assertStringStartsWith('2026-06-03', (string) $product->price_checked_at, 'Jumia search still returns only the older exact-product price; the direct listing currently redirects to an out-of-stock category.');
            } else {
                $this->assertStringStartsWith(ShopCatalogSeeder::PRICE_SNAPSHOT_DATE, (string) $product->price_checked_at);
            }
        }
    }

    public function test_bulk_catalog_import_sets_the_initial_markup_and_never_invents_stock(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'shop-catalog-');
        self::assertIsString($path);
        $csv = "\xEF\xBB\xBF".implode("\n", [
            'sku,name,brand,category,summary,description,slug,reference_price_kes,price_source_url,price_checked_at,images',
            'CSV-ROUTER-01,CSV Import Router,TP-Link,Routers,A researched router.,Source-linked import fixture.,csv-import-router,6500,https://www.jumia.co.ke/csv-import-router.html,2026-12-07,/assets/shop/products/test-router-1.jpg|/assets/shop/products/test-router-2.jpg|/assets/shop/products/test-router-3.jpg',
        ])."\n";
        file_put_contents($path, $csv);

        try {
            $this->artisan('shop:catalog-import', ['file' => $path, '--dry-run' => true])
                ->expectsOutputToContain('Dry run complete: 1 valid row(s), 0 imported')
                ->assertExitCode(0);
            $this->assertSame(0, DB::table('shop_products')->count());

            $this->artisan('shop:catalog-import', ['file' => $path, '--batch' => 1])
                ->expectsOutputToContain('Import complete: 1 valid row(s), 1 imported')
                ->assertExitCode(0);
            $product = DB::table('shop_products')->where('sku', 'CSV-ROUTER-01')->first();
            $this->assertNotNull($product);
            $this->assertSame(650000, (int) $product->reference_price_minor);
            $this->assertSame(750000, (int) $product->price_minor);
            $this->assertSame(100000, (int) $product->markup_minor);
            $this->assertSame(0, (int) $product->stock_on_hand);
            $this->assertFalse((bool) $product->stock_verified);

            $this->artisan('shop:catalog-import', ['file' => $path])
                ->expectsOutputToContain('1 duplicate(s) skipped')
                ->assertExitCode(0);
            $this->assertSame(1, DB::table('shop_products')->count());
        } finally {
            @unlink($path);
        }
    }

    public function test_paid_guest_order_can_download_a_prominently_marked_official_receipt_pdf(): void
    {
        $productId = $this->product(true);
        app(ShopSettingsService::class)->save(25000, ['Nairobi'], true, []);
        $response = $this->postJson('/api/shop/orders', $this->orderPayload($productId))->assertCreated();
        $reference = (string) $response->json('order.reference');
        $order = DB::table('shop_orders')->where('reference', $reference)->first();
        DB::table('shop_orders')->where('id', $order->id)->update(['payment_status' => 'paid', 'paid_at' => now(), 'payment_method' => 'cash', 'updated_at' => now()]);
        $order = DB::table('shop_orders')->where('id', $order->id)->first();
        $pdf = app(ShopReceiptPdf::class)->render($order);

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('OFFICIAL RECEIPT', $pdf);
        $this->assertStringContainsString($reference, $pdf);
        $this->assertStringContainsString('Alice Kato', $pdf);
        $this->assertStringContainsString('alice@example.test', $pdf);
        $this->assertStringContainsString('0712345678', $pdf);
        $this->assertStringContainsString('AMOUNT PAID', $pdf);

        $signed = URL::temporarySignedRoute('shop.order.receipt', now()->addHour(), ['reference' => $reference]);
        $download = $this->get($signed)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $cacheControl = (string) $download->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
    }

    public function test_main_admin_can_open_checkout_only_after_saving_delivery_fee_and_coverage(): void
    {
        $this->getJson('/api/shop/checkout-options')->assertOk()->assertJsonPath('ready', false);
        $this->getJson('/api/admin/shop/settings')->assertUnauthorized();

        $token = $this->adminToken();
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/admin/shop/settings')
            ->assertOk()
            ->assertJsonCount(47, 'location_catalog')
            ->assertJsonPath('location_catalog.0.county', 'Mombasa')
            ->assertJsonPath('location_catalog.0.sub_counties.0.value', 'Mombasa | Sub-county | Changamwe');
        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/api/admin/shop/settings', [
            'delivery_fee_kes' => 0,
            'delivery_regions' => ['Nairobi | Sub-county | Westlands', 'Nairobi | Town / postal area | Nairobi GPO'],
            'cash_on_delivery_enabled' => true,
            'enabled_online_methods' => [],
        ])->assertOk()
            ->assertJsonPath('settings.delivery_fee_minor', 0)
            ->assertJsonPath('settings.delivery_regions.0', 'Nairobi | Sub-county | Westlands');

        $this->getJson('/api/shop/checkout-options')->assertOk()
            ->assertJsonPath('ready', true)
            ->assertJsonPath('delivery_fee_minor', 0)
            ->assertJsonPath('delivery_regions.0', 'Nairobi | Sub-county | Westlands')
            ->assertJsonPath('payment_methods.0.code', 'cash_on_delivery');
    }

    public function test_admin_can_override_product_selling_prices_above_or_below_the_reference(): void
    {
        $token = $this->adminToken();
        $product = [
            'sku' => 'TEST-ADMIN-01',
            'slug' => 'test-admin-router',
            'name' => 'Admin Test Router',
            'brand' => 'TP-Link',
            'category' => 'Routers',
            'summary' => 'An admin-managed router listing.',
            'description' => 'A test router used to verify admin pricing controls.',
            'reference_price_kes' => 6500,
            'price_kes' => 7500,
            'price_source_url' => 'https://www.jumia.co.ke/test-admin-router.html',
            'price_checked_at' => '2026-12-07',
            'images' => [
                '/assets/shop/products/test-router-1.jpg',
                '/assets/shop/products/test-router-2.jpg',
                '/assets/shop/products/test-router-3.jpg',
            ],
            'stock_on_hand' => 100,
            'stock_verified' => false,
            'is_published' => true,
            'is_on_sale' => true,
        ];

        $created = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/admin/shop/products', $product)->assertCreated();
        $productId = (int) $created->json('product.id');
        $this->assertSame(650000, (int) $created->json('product.reference_price_minor'));
        $this->assertSame(750000, (int) $created->json('product.price_minor'));
        $this->assertSame(100000, (int) $created->json('product.markup_minor'));
        $this->assertFalse((bool) $created->json('product.stock_verified'));

        $product['price_kes'] = 6200;
        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/api/admin/shop/products/'.$productId, $product)
            ->assertOk()
            ->assertJsonPath('product.price_minor', 620000)
            ->assertJsonPath('product.markup_minor', -30000);
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/admin/shop/products?per_page=10')
            ->assertOk()
            ->assertJsonPath('products.0.price_kes', 6200)
            ->assertJsonPath('products.0.markup_kes', -300)
            ->assertJsonPath('pagination.total', 1);
    }

    public function test_admin_cannot_reopen_a_cancelled_order_without_a_new_stock_reservation(): void
    {
        $productId = $this->product(true);
        app(ShopSettingsService::class)->save(25000, ['Nairobi'], true, []);
        $response = $this->postJson('/api/shop/orders', $this->orderPayload($productId))->assertCreated();
        $orderId = (int) DB::table('shop_orders')->where('reference', $response->json('order.reference'))->value('id');
        $this->assertSame(98, (int) DB::table('shop_products')->where('id', $productId)->value('stock_on_hand'));

        $token = $this->adminToken();
        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/api/admin/shop/orders/'.$orderId, [
            'order_status' => 'cancelled',
            'payment_action' => 'none',
        ])->assertOk()->assertJsonPath('order.order_status', 'cancelled');
        $this->assertSame(100, (int) DB::table('shop_products')->where('id', $productId)->value('stock_on_hand'));

        $this->withHeader('Authorization', 'Bearer '.$token)->putJson('/api/admin/shop/orders/'.$orderId, [
            'order_status' => 'placed',
            'payment_action' => 'none',
        ])->assertStatus(409)->assertJsonPath('message', 'A cancelled order cannot be reopened. Place a new order to reserve stock again.');
        $this->assertSame(100, (int) DB::table('shop_products')->where('id', $productId)->value('stock_on_hand'));
    }
}
