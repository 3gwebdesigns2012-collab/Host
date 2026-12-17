<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Platform\AuditHashChain;
use App\Services\Platform\PlatformSettings;
use App\Services\Shop\ShopLocationCatalog;
use App\Services\Shop\ShopOrderService;
use App\Services\Shop\ShopPaymentService;
use App\Services\Shop\ShopSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ShopAdminController extends Controller
{
    private function guard(Request $request): void
    {
        $user = $request->user();
        abort_unless($user?->role === 'main_admin' && PlatformSettings::admin2faSatisfied((bool) $user->two_factor_enabled), 403, 'Main-admin access with two-factor authentication is required.');
    }

    public function dashboard(Request $request)
    {
        $this->guard($request);
        return response()->json([
            'products' => (int) DB::table('shop_products')->whereNull('deleted_at')->count(),
            'published_on_sale' => (int) DB::table('shop_products')->whereNull('deleted_at')->where('is_published', true)->where('is_on_sale', true)->count(),
            'unverified_stock_products' => (int) DB::table('shop_products')->whereNull('deleted_at')->where('stock_on_hand', '>', 0)->where('stock_verified', false)->count(),
            'unverified_stock_units' => (int) DB::table('shop_products')->whereNull('deleted_at')->where('stock_verified', false)->sum('stock_on_hand'),
            'orders' => (int) DB::table('shop_orders')->count(),
            'awaiting_payment' => (int) DB::table('shop_orders')->whereIn('payment_status', ['pending', 'processing', 'cash_on_delivery'])->whereNotIn('order_status', ['cancelled'])->count(),
            'paid_revenue_minor' => (int) DB::table('shop_orders')->where('payment_status', 'paid')->sum('total_minor'),
            'settings' => app(ShopSettingsService::class)->get(),
        ]);
    }

    public function products(Request $request)
    {
        $this->guard($request);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'include_deleted' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = DB::table('shop_products');
        if (! ($filters['include_deleted'] ?? false)) {
            $query->whereNull('deleted_at');
        }
        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $query->where(function ($search) use ($term): void {
                $needle = '%'.$term.'%';
                $search->where('name', 'like', $needle)
                    ->orWhere('sku', 'like', $needle)
                    ->orWhere('category', 'like', $needle)
                    ->orWhere('brand', 'like', $needle);
            });
        }
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 50)));
        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        if ($page > $lastPage) {
            $page = $lastPage;
        }
        $rows = $query->orderBy('category')->orderBy('name')->orderBy('id')
            ->offset(($page - 1) * $perPage)->limit($perPage)->get()->map(static function (object $product): array {
                $images = is_array($product->images) ? $product->images : (json_decode((string) $product->images, true) ?: []);
                return [
                    'id' => (int) $product->id,
                    'sku' => (string) $product->sku,
                    'slug' => (string) $product->slug,
                    'name' => (string) $product->name,
                    'brand' => (string) ($product->brand ?? ''),
                    'category' => (string) $product->category,
                    'summary' => (string) ($product->summary ?? ''),
                    'description' => (string) $product->description,
                    'reference_price_kes' => $product->reference_price_minor === null ? null : (int) intdiv((int) $product->reference_price_minor, 100),
                    'price_kes' => (int) intdiv((int) $product->price_minor, 100),
                    'markup_kes' => $product->markup_minor === null ? null : (int) intdiv((int) $product->markup_minor, 100),
                    'price_source_url' => (string) ($product->price_source_url ?? ''),
                    'price_checked_at' => $product->price_checked_at,
                    'images' => array_values(array_map('strval', $images)),
                    'stock_on_hand' => (int) $product->stock_on_hand,
                    'stock_verified' => (bool) $product->stock_verified,
                    'is_published' => (bool) $product->is_published,
                    'is_on_sale' => (bool) $product->is_on_sale,
                    'deleted_at' => $product->deleted_at,
                ];
            })->values();

        return response()->json([
            'products' => $rows,
            'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => $lastPage],
        ]);
    }

    public function storeProduct(Request $request)
    {
        $this->guard($request);
        $data = $this->validateProduct($request, true);
        $now = now();
        $referenceMinor = (int) $data['reference_price_kes'] * 100;
        $priceMinor = (int) $data['price_kes'] * 100;
        $id = DB::table('shop_products')->insertGetId([
            'sku' => strtoupper(trim($data['sku'])),
            'slug' => Str::slug($data['slug'] ?: $data['name']),
            'name' => trim($data['name']),
            'brand' => trim((string) ($data['brand'] ?? '')) ?: null,
            'category' => trim($data['category']),
            'summary' => trim((string) ($data['summary'] ?? '')) ?: null,
            'description' => trim($data['description']),
            'reference_price_minor' => $referenceMinor,
            'price_minor' => $priceMinor,
            'markup_minor' => $priceMinor - $referenceMinor,
            'price_source_url' => trim($data['price_source_url']),
            'price_checked_at' => $data['price_checked_at'] ?? now(),
            'images' => json_encode(array_values($data['images']), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'stock_on_hand' => (int) $data['stock_on_hand'],
            'stock_verified' => (bool) $data['stock_verified'],
            'is_published' => (bool) $data['is_published'],
            'is_on_sale' => (bool) $data['is_on_sale'],
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->audit($request, 'shop.product_created', $id, ['sku' => strtoupper($data['sku']), 'price_minor' => $priceMinor]);
        return response()->json(['product' => DB::table('shop_products')->where('id', $id)->first()], 201);
    }

    public function updateProduct(Request $request, int $id)
    {
        $this->guard($request);
        $product = DB::table('shop_products')->where('id', $id)->whereNull('deleted_at')->first();
        abort_unless($product, 404, 'Product not found.');
        $data = $this->validateProduct($request, false, $id);
        $referenceMinor = (int) $data['reference_price_kes'] * 100;
        $priceMinor = (int) $data['price_kes'] * 100;
        DB::table('shop_products')->where('id', $id)->update([
            'sku' => strtoupper(trim($data['sku'])),
            'slug' => Str::slug($data['slug'] ?: $data['name']),
            'name' => trim($data['name']),
            'brand' => trim((string) ($data['brand'] ?? '')) ?: null,
            'category' => trim($data['category']),
            'summary' => trim((string) ($data['summary'] ?? '')) ?: null,
            'description' => trim($data['description']),
            'reference_price_minor' => $referenceMinor,
            'price_minor' => $priceMinor,
            'markup_minor' => $priceMinor - $referenceMinor,
            'price_source_url' => trim($data['price_source_url']),
            'price_checked_at' => $data['price_checked_at'] ?? now(),
            'images' => json_encode(array_values($data['images']), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'stock_on_hand' => (int) $data['stock_on_hand'],
            'stock_verified' => (bool) $data['stock_verified'],
            'is_published' => (bool) $data['is_published'],
            'is_on_sale' => (bool) $data['is_on_sale'],
            'updated_at' => now(),
        ]);
        $this->audit($request, 'shop.product_updated', $id, ['fields' => array_keys($data), 'price_minor' => $priceMinor, 'stock_verified' => (bool) $data['stock_verified']]);
        return response()->json(['product' => DB::table('shop_products')->where('id', $id)->first()]);
    }

    public function deleteProduct(Request $request, int $id)
    {
        $this->guard($request);
        $product = DB::table('shop_products')->where('id', $id)->whereNull('deleted_at')->first();
        abort_unless($product, 404, 'Product not found.');
        DB::table('shop_products')->where('id', $id)->update(['deleted_at' => now(), 'is_published' => false, 'is_on_sale' => false, 'updated_at' => now()]);
        $this->audit($request, 'shop.product_removed', $id, ['sku' => (string) $product->sku]);
        return response()->json(['removed' => true, 'id' => $id]);
    }

    public function orders(Request $request)
    {
        $this->guard($request);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'order_status' => ['nullable', 'string', 'max:24'],
            'payment_status' => ['nullable', 'string', 'max:24'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = DB::table('shop_orders');
        if (! empty($filters['order_status'])) { $query->where('order_status', $filters['order_status']); }
        if (! empty($filters['payment_status'])) { $query->where('payment_status', $filters['payment_status']); }
        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $query->where(function ($search) use ($term): void {
                $search->where('reference', 'like', '%'.$term.'%')
                    ->orWhere('customer_name', 'like', '%'.$term.'%')
                    ->orWhere('customer_email', 'like', '%'.$term.'%')
                    ->orWhere('customer_phone', 'like', '%'.$term.'%')
                    ->orWhereExists(function ($items) use ($term): void {
                        $items->selectRaw('1')->from('shop_order_items')->whereColumn('shop_order_items.shop_order_id', 'shop_orders.id')
                            ->where(function ($itemSearch) use ($term): void { $itemSearch->where('shop_order_items.sku', 'like', '%'.$term.'%')->orWhere('shop_order_items.product_name', 'like', '%'.$term.'%'); });
                    });
            });
        }
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 25)));
        $total = (clone $query)->count();
        $rows = $query->orderByDesc('id')->offset(($page - 1) * $perPage)->limit($perPage)->get();
        $ids = $rows->pluck('id')->all();
        $items = $ids === [] ? collect() : DB::table('shop_order_items')->whereIn('shop_order_id', $ids)->orderBy('id')->get()->groupBy('shop_order_id');
        $orders = $rows->map(static function (object $order) use ($items): array {
            $lines = $items->get($order->id, collect())->map(static fn (object $item): array => ['sku' => (string) $item->sku, 'name' => (string) $item->product_name, 'quantity' => (int) $item->quantity])->values()->all();
            return [
                'id' => (int) $order->id,
                'reference' => (string) $order->reference,
                'customer_name' => (string) $order->customer_name,
                'customer_email' => (string) $order->customer_email,
                'customer_phone' => (string) $order->customer_phone,
                'delivery_region' => (string) $order->delivery_region,
                'total_minor' => (int) $order->total_minor,
                'currency' => (string) $order->currency,
                'order_status' => (string) $order->order_status,
                'payment_status' => (string) $order->payment_status,
                'payment_method' => (string) ($order->payment_method ?? ''),
                'created_at' => $order->created_at,
                'paid_at' => $order->paid_at,
                'items' => $lines,
            ];
        })->values();
        return response()->json(['orders' => $orders, 'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => max(1, (int) ceil($total / $perPage))]]);
    }

    public function showOrder(Request $request, int $id)
    {
        $this->guard($request);
        $order = DB::table('shop_orders')->where('id', $id)->first();
        abort_unless($order, 404, 'Order not found.');
        return response()->json([
            'order' => $order,
            'items' => DB::table('shop_order_items')->where('shop_order_id', $id)->orderBy('id')->get(),
            'links' => app(ShopOrderService::class)->links($order),
        ]);
    }

    public function updateOrder(Request $request, int $id, ShopOrderService $orders)
    {
        $this->guard($request);
        $data = $request->validate([
            'order_status' => ['sometimes', 'required', 'in:pending,placed,processing,packed,shipped,delivered,cancelled'],
            'payment_action' => ['sometimes', 'required', 'in:none,mark_paid'],
            'manual_payment_method' => ['required_if:payment_action,mark_paid', 'nullable', 'in:cash,mpesa_paybill,bank_transfer,manual'],
            'payment_reference' => ['nullable', 'string', 'max:140'],
            'admin_note' => ['nullable', 'string', 'max:2000'],
        ]);
        $updated = $orders->updateByAdmin($id, $data, (int) $request->user()->id);
        return response()->json(['order' => $updated]);
    }

    public function settings(Request $request, ShopSettingsService $settings, ShopPaymentService $payments, ShopLocationCatalog $locations)
    {
        $this->guard($request);
        return response()->json([
            'settings' => $settings->get(),
            'providers' => $payments->adminProviders(),
            'location_catalog' => $locations->groups(),
        ]);
    }

    public function saveSettings(Request $request, ShopSettingsService $settings, ShopPaymentService $payments)
    {
        $this->guard($request);
        $data = $request->validate([
            'delivery_fee_kes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'delivery_regions' => ['present', 'array', 'max:1000'],
            'delivery_regions.*' => ['required', 'string', 'min:2', 'max:100', 'distinct'],
            'cash_on_delivery_enabled' => ['required', 'boolean'],
            'enabled_online_methods' => ['present', 'array', 'max:4'],
            'enabled_online_methods.*' => ['required', 'in:mpesa_daraja,paystack,paypal,snapcashpay', 'distinct'],
        ]);
        $configured = collect($payments->adminProviders())->filter(static fn (array $provider): bool => $provider['configured'])->pluck('code')->all();
        abort_if(array_diff($data['enabled_online_methods'], $configured) !== [], 422, 'Only configured payment gateways can be enabled for checkout.');
        $feeMinor = $data['delivery_fee_kes'] === null ? null : (int) $data['delivery_fee_kes'] * 100;
        $saved = $settings->save($feeMinor, $data['delivery_regions'], (bool) $data['cash_on_delivery_enabled'], $data['enabled_online_methods'], (int) $request->user()->id);
        $this->audit($request, 'shop.settings_updated', 1, ['delivery_fee_minor' => $feeMinor, 'regions' => count($data['delivery_regions']), 'online_methods' => $data['enabled_online_methods']]);
        return response()->json(['settings' => $saved, 'providers' => $payments->adminProviders()]);
    }

    /** @return array<string,mixed> */
    private function validateProduct(Request $request, bool $creating, ?int $ignoreId = null): array
    {
        $skuUnique = 'unique:shop_products,sku'.($ignoreId ? ','.$ignoreId : '');
        $slugUnique = 'unique:shop_products,slug'.($ignoreId ? ','.$ignoreId : '');
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9._-]+$/', $skuUnique],
            'slug' => ['nullable', 'string', 'max:180', 'regex:/^[A-Za-z0-9-]+$/', $slugUnique],
            'name' => ['required', 'string', 'min:3', 'max:190'],
            'brand' => ['nullable', 'string', 'max:100'],
            'category' => ['required', 'string', 'max:80'],
            'summary' => ['nullable', 'string', 'max:500'],
            'description' => ['required', 'string', 'min:8', 'max:12000'],
            'reference_price_kes' => ['required', 'integer', 'min:1', 'max:10000000'],
            'price_kes' => ['required', 'integer', 'min:1', 'max:10000000'],
            'price_source_url' => ['required', 'url:https', 'max:1000'],
            'price_checked_at' => ['nullable', 'date'],
            'images' => ['required', 'array', 'min:3', 'max:10'],
            'images.*' => ['required', 'string', 'max:500', 'distinct'],
            'stock_on_hand' => ['required', 'integer', 'min:0', 'max:1000000'],
            'stock_verified' => ['required', 'boolean'],
            'is_published' => ['required', 'boolean'],
            'is_on_sale' => ['required', 'boolean'],
        ]);
        $host = strtolower((string) parse_url((string) $data['price_source_url'], PHP_URL_HOST));
        abort_unless($host === 'jumia.co.ke' || str_ends_with($host, '.jumia.co.ke'), 422, 'Use the Jumia Kenya product listing as the market-price source.');
        foreach ($data['images'] as $image) {
            if (str_starts_with($image, '/')) {
                abort_unless(preg_match('#^/(?:assets/shop/|storage/)[A-Za-z0-9._/-]+$#', $image) === 1, 422, 'Use an application image path for shop images.');
                continue;
            }
            $imageHost = strtolower((string) parse_url($image, PHP_URL_HOST));
            abort_unless(filter_var($image, FILTER_VALIDATE_URL) && str_starts_with($image, 'https://') && $imageHost !== '', 422, 'Shop images must use HTTPS or a same-site image path.');
        }
        return $data;
    }

    private function audit(Request $request, string $event, int $subjectId, array $metadata): void
    {
        AuditHashChain::record([
            'actor_id' => (int) $request->user()->id,
            'event' => $event,
            'subject_type' => 'shop',
            'subject_id' => (string) $subjectId,
            'metadata' => json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
        ]);
    }
}
