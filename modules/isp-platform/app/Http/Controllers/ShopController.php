<?php

namespace App\Http\Controllers;

use App\Services\Shop\ShopOrderService;
use App\Services\Shop\ShopPaymentService;
use App\Services\Shop\ShopSettingsService;
use App\Support\ShopReceiptPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ShopController extends Controller
{
    public function index(Request $request): View
    {
        $searchValue = $request->query('q', '');
        $categoryValue = $request->query('category', '');
        $search = is_scalar($searchValue) ? mb_substr(trim((string) $searchValue), 0, 120) : '';
        $category = is_scalar($categoryValue) ? mb_substr(trim((string) $categoryValue), 0, 80) : '';

        $query = DB::table('shop_products')->whereNull('deleted_at')->where('is_published', true)->where('is_on_sale', true);
        if ($search !== '') {
            $query->where(static function ($matches) use ($search): void {
                $term = '%'.$search.'%';
                $matches->where('name', 'like', $term)
                    ->orWhere('brand', 'like', $term)
                    ->orWhere('sku', 'like', $term)
                    ->orWhere('category', 'like', $term)
                    ->orWhere('summary', 'like', $term);
            });
        }
        if ($category !== '') {
            $query->where('category', $category);
        }

        $products = $query->orderBy('category')->orderBy('name')->orderBy('id')
            ->paginate(24)->appends(array_filter(['q' => $search, 'category' => $category], static fn (string $value): bool => $value !== ''));
        $products->getCollection()->transform(fn (object $product): object => $this->withImages($product));
        $categories = DB::table('shop_products')->whereNull('deleted_at')->where('is_published', true)->where('is_on_sale', true)
            ->whereNotNull('category')->where('category', '<>', '')->distinct()->orderBy('category')->pluck('category')->all();

        return view('shop.index', [
            'products' => $products,
            'categories' => $categories,
            'search' => $search,
            'selectedCategory' => $category,
            'seoTitle' => 'Routers, Modems & Wi-Fi Accessories',
            'seoDescription' => 'Shop Wi-Fi routers, 4G LTE modems, range extenders and internet accessories from the RemitOva Kenya shop.',
        ]);
    }

    public function product(string $slug): View
    {
        $product = DB::table('shop_products')->where('slug', $slug)->whereNull('deleted_at')->where('is_published', true)->where('is_on_sale', true)->first();
        abort_unless($product, 404);
        $product = $this->withImages($product);
        return view('shop.product', [
            'product' => $product,
            'seoTitle' => (string) $product->name,
            'seoDescription' => (string) ($product->summary ?: Str::limit(strip_tags((string) $product->description), 150)),
            'seoImageUrl' => (string) ($product->images[0] ?? ''),
            'checkoutReady' => app(ShopSettingsService::class)->checkoutReady(),
        ]);
    }

    public function cart(): View
    {
        return view('shop.cart', [
            'seoTitle' => 'Your Shop Cart',
            'seoDescription' => 'Review routers, modems and Wi-Fi accessories in your RemitOva shop cart.',
        ]);
    }

    public function checkout(ShopSettingsService $settings, ShopPaymentService $payments): View
    {
        $configuration = $settings->get();
        return view('shop.checkout', [
            'seoTitle' => 'Guest Checkout',
            'seoDescription' => 'Place a RemitOva shop order without creating an account.',
            'checkoutReady' => $configuration['delivery_fee_minor'] !== null && $configuration['delivery_regions'] !== [],
            'deliveryRegions' => $configuration['delivery_regions'],
            'deliveryFeeMinor' => $configuration['delivery_fee_minor'],
            'paymentMethods' => $payments->availableMethods(),
        ]);
    }

    public function order(string $reference): View
    {
        $order = $this->findOrder($reference);
        return view('shop.order', [
            'order' => $order,
            'items' => app(ShopOrderService::class)->items((int) $order->id),
            'links' => app(ShopOrderService::class)->links($order),
            'paymentMethods' => array_values(array_filter(app(ShopPaymentService::class)->availableMethods(), static fn (array $method): bool => $method['code'] !== 'cash_on_delivery')),
            'seoTitle' => 'Order '.$order->reference,
            'seoDescription' => 'Order status and payment confirmation for your RemitOva shop purchase.',
        ]);
    }

    /** JSON summary polled by the signed guest order page. */
    public function orderStatus(string $reference, ShopOrderService $orders): JsonResponse
    {
        $order = $this->findOrder($reference);
        $links = $orders->links($order);
        return response()->json([
            'reference' => (string) $order->reference,
            'order_status' => (string) $order->order_status,
            'payment_status' => (string) $order->payment_status,
            'payment_method' => (string) ($order->payment_method ?? ''),
            'paid_at' => $order->paid_at,
            'total_minor' => (int) $order->total_minor,
            'currency' => (string) $order->currency,
            'items' => $orders->items((int) $order->id),
            'receipt_url' => $links['receipt_url'],
            'retry_url' => in_array((string) $order->payment_status, ['pending', 'failed'], true) && $order->order_status !== 'cancelled' ? $links['retry_url'] : '',
        ]);
    }

    public function receipt(string $reference, ShopReceiptPdf $receipt): Response
    {
        $order = $this->findOrder($reference);
        abort_unless($order->payment_status === 'paid' && $order->paid_at !== null, 404, 'The Official Receipt is available after payment is confirmed.');
        $safeReference = preg_replace('/[^A-Za-z0-9-]/', '', (string) $order->reference) ?: 'order';
        return response($receipt->render($order), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Official-Receipt-'.$safeReference.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Public product data used to refresh the cart; never returns unpublished or removed products. */
    public function catalog(Request $request): JsonResponse
    {
        $ids = collect(preg_split('/\s*,\s*/', (string) $request->query('ids', ''), -1, PREG_SPLIT_NO_EMPTY) ?: [])
            ->filter(static fn ($id): bool => ctype_digit((string) $id))->map(static fn ($id): int => (int) $id)->unique()->take(20)->all();
        if ($ids === []) {
            return response()->json(['products' => []]);
        }

        $products = DB::table('shop_products')->whereNull('deleted_at')->where('is_published', true)->where('is_on_sale', true)
            ->whereIn('id', $ids)->orderBy('name')->get()->map(function (object $product): array {
            $images = $this->images($product->images ?? null);
            return [
                'id' => (int) $product->id,
                'slug' => (string) $product->slug,
                'sku' => (string) $product->sku,
                'name' => (string) $product->name,
                'category' => (string) $product->category,
                'summary' => (string) ($product->summary ?? ''),
                'price_minor' => (int) $product->price_minor,
                'stock_on_hand' => (int) $product->stock_on_hand,
                'stock_verified' => (bool) $product->stock_verified,
                'orderable' => (bool) $product->stock_verified && (int) $product->stock_on_hand > 0,
                'image' => (string) ($images[0] ?? ''),
                'url' => '/shop/products/'.rawurlencode((string) $product->slug),
            ];
        })->values();
        return response()->json(['products' => $products]);
    }

    public function checkoutOptions(ShopSettingsService $settings, ShopPaymentService $payments): JsonResponse
    {
        $configuration = $settings->get();
        return response()->json([
            'ready' => $configuration['delivery_fee_minor'] !== null && $configuration['delivery_regions'] !== [],
            'delivery_fee_minor' => $configuration['delivery_fee_minor'],
            'delivery_regions' => $configuration['delivery_regions'],
            'payment_methods' => $payments->availableMethods(),
        ]);
    }

    public function createOrder(Request $request, ShopOrderService $orders): JsonResponse
    {
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'min:2', 'max:190'],
            'customer_email' => ['required', 'email', 'max:190'],
            'customer_phone' => ['required', 'string', 'min:7', 'max:40'],
            'payment_phone' => ['nullable', 'string', 'min:7', 'max:40'],
            'delivery_region' => ['required', 'string', 'max:100'],
            'delivery_address' => ['required', 'string', 'min:5', 'max:1500'],
            'payment_method' => ['required', 'string', 'in:cash_on_delivery,mpesa_daraja,paystack,paypal,snapcashpay'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10'],
        ]);
        $result = $orders->place($data);
        return response()->json([
            'order' => [
                'reference' => (string) $result['order']->reference,
                'order_status' => (string) $result['order']->order_status,
                'payment_status' => (string) $result['order']->payment_status,
                'total_minor' => (int) $result['order']->total_minor,
                'currency' => (string) $result['order']->currency,
            ],
            'payment' => $result['payment'],
            'payment_error' => $result['payment_error'],
            'links' => $result['links'],
        ], 201);
    }

    public function retryPayment(Request $request, string $reference, ShopOrderService $orders): JsonResponse
    {
        $data = $request->validate([
            'payment_method' => ['required', 'string', 'in:mpesa_daraja,paystack,paypal,snapcashpay'],
            'payment_phone' => ['nullable', 'string', 'min:7', 'max:40'],
        ]);
        $order = $this->findOrder($reference);
        $result = $orders->retryPayment($order, $data['payment_method'], (string) ($data['payment_phone'] ?? $order->customer_phone));
        return response()->json([
            'order' => ['reference' => (string) $result['order']->reference, 'payment_status' => (string) $result['order']->payment_status],
            'payment' => $result['payment'],
            'links' => $result['links'],
        ]);
    }

    public function paymentReturn(Request $request, string $provider, ShopPaymentService $payments, ShopOrderService $orders)
    {
        $result = $payments->verifyReturn($provider, $request);
        if (! $result['order_id']) {
            return redirect('/shop')->with('shop_payment_notice', 'We could not match that payment return to an order. Contact the shop team if a payment was taken.');
        }
        if ($result['status'] === 'paid') {
            $orders->markPaid((int) $result['order_id'], $provider, (string) ($result['provider_reference'] ?? ''));
        }
        $order = DB::table('shop_orders')->where('id', $result['order_id'])->first();
        return redirect()->to($orders->links($order)['order_url']);
    }

    public function paymentWebhook(Request $request, string $provider, ShopPaymentService $payments, ShopOrderService $orders): JsonResponse
    {
        $result = $payments->webhook($request, $provider);
        if ($result['status'] === 'paid' && ! empty($result['order_id'])) {
            $orders->markPaid((int) $result['order_id'], $provider, (string) ($result['provider_reference'] ?? ''));
        }
        $accepted = ! in_array($result['status'], ['invalid_signature', 'webhook_id_missing'], true);
        return response()->json(['received' => $accepted, 'status' => $result['status']], $accepted ? 200 : 401);
    }

    public function mpesaCallback(Request $request, ShopPaymentService $payments, ShopOrderService $orders): JsonResponse
    {
        $result = $payments->mpesaCallback($request->all());
        if ($result['status'] === 'paid' && ! empty($result['order_id'])) {
            $orders->markPaid((int) $result['order_id'], 'mpesa_daraja', (string) ($result['provider_reference'] ?? ''));
        }
        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }

    private function findOrder(string $reference): object
    {
        $order = DB::table('shop_orders')->where('reference', $reference)->first();
        abort_unless($order, 404);
        return $order;
    }

    private function withImages(object $product): object
    {
        $product->images = $this->images($product->images ?? null);
        return $product;
    }

    /** @return array<int,string> */
    private function images(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map('strval', $value), static fn (string $image): bool => $image !== ''));
        }
        $decoded = is_string($value) ? json_decode($value, true) : null;
        return is_array($decoded) ? array_values(array_filter(array_map('strval', $decoded), static fn (string $image): bool => $image !== '')) : [];
    }
}
