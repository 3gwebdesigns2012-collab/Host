<?php

namespace App\Services\Shop;

use App\Services\Platform\AuditHashChain;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ShopOrderService
{
    public function __construct(
        private readonly ShopSettingsService $settings,
        private readonly ShopPaymentService $payments,
    ) {}

    /**
     * Reserve verified stock and persist the guest order before contacting a payment provider.
     * @param array<int,array{product_id:int,quantity:int}> $items
     * @return array{order:object,payment:?array,payment_error:?string,links:array<string,string>}
     */
    public function place(array $input): array
    {
        $settings = $this->settings->get();
        abort_if($settings['delivery_fee_minor'] === null || $settings['delivery_regions'] === [], 503, 'Delivery is not set up yet. Please try again later or contact the business.');
        $region = $this->settings->coveredRegion((string) $input['delivery_region']);
        abort_unless($region !== null, 422, 'Delivery is not available in that area. Choose one of the covered locations.');
        $method = (string) $input['payment_method'];
        $available = collect($this->payments->availableMethods())->firstWhere('code', $method);
        abort_unless($available, 422, 'That payment method is not currently enabled for the shop.');

        $itemQuantities = [];
        foreach ($input['items'] as $item) {
            $productId = (int) $item['product_id'];
            $itemQuantities[$productId] = ($itemQuantities[$productId] ?? 0) + (int) $item['quantity'];
        }
        abort_if($itemQuantities === [] || count($itemQuantities) > 20, 422, 'Choose at least one product (up to 20 different products per order).');
        foreach ($itemQuantities as $quantity) {
            abort_if($quantity < 1 || $quantity > 10, 422, 'Each product quantity must be from 1 to 10.');
        }
        ksort($itemQuantities);

        $accessoryPhone = trim((string) ($input['payment_phone'] ?? $input['customer_phone']));
        $orderId = DB::transaction(function () use ($input, $settings, $region, $method, $itemQuantities): int {
            $products = DB::table('shop_products')->whereIn('id', array_keys($itemQuantities))->whereNull('deleted_at')->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_if($products->count() !== count($itemQuantities), 422, 'One or more products are no longer available. Refresh your cart.');

            $subtotal = 0;
            $items = [];
            foreach ($itemQuantities as $productId => $quantity) {
                $product = $products->get($productId);
                abort_unless($product && (bool) $product->is_published && (bool) $product->is_on_sale, 422, 'One or more products are no longer on sale. Refresh your cart.');
                abort_unless((bool) $product->stock_verified, 409, 'Stock for '.(string) $product->name.' still needs administrator confirmation before checkout.');
                abort_if((int) $product->stock_on_hand < $quantity, 409, 'Not enough stock is available for '.(string) $product->name.'.');
                $unitPrice = (int) $product->price_minor;
                abort_if($unitPrice < 100, 422, 'A product has an invalid price and cannot be ordered.');
                $lineTotal = $unitPrice * $quantity;
                $subtotal += $lineTotal;
                $images = is_array($product->images) ? $product->images : (json_decode((string) $product->images, true) ?: []);
                $items[] = [
                    'shop_product_id' => (int) $product->id,
                    'sku' => (string) $product->sku,
                    'product_name' => (string) $product->name,
                    'image_url' => (string) ($images[0] ?? ''),
                    'quantity' => $quantity,
                    'unit_price_minor' => $unitPrice,
                    'line_total_minor' => $lineTotal,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                DB::table('shop_products')->where('id', $productId)->decrement('stock_on_hand', $quantity, ['updated_at' => now()]);
            }

            $deliveryFee = (int) $settings['delivery_fee_minor'];
            $total = $subtotal + $deliveryFee;
            abort_if($total < 100, 422, 'The order total is invalid.');
            $reference = $this->newReference();
            $now = now();
            $orderId = DB::table('shop_orders')->insertGetId([
                'reference' => $reference,
                'customer_name' => trim((string) $input['customer_name']),
                'customer_email' => mb_strtolower(trim((string) $input['customer_email'])),
                'customer_phone' => trim((string) $input['customer_phone']),
                'delivery_region' => $region,
                'delivery_address' => trim((string) $input['delivery_address']),
                'subtotal_minor' => $subtotal,
                'delivery_fee_minor' => $deliveryFee,
                'total_minor' => $total,
                'currency' => 'KES',
                'order_status' => $method === 'cash_on_delivery' ? 'placed' : 'pending',
                'payment_status' => $method === 'cash_on_delivery' ? 'cash_on_delivery' : 'pending',
                'payment_method' => $method,
                'payment_phone' => trim((string) ($input['payment_phone'] ?? $input['customer_phone'])),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach ($items as &$item) {
                $item['shop_order_id'] = $orderId;
            }
            unset($item);
            DB::table('shop_order_items')->insert($items);
            AuditHashChain::record([
                'event' => 'shop.order_placed',
                'subject_type' => 'shop_order',
                'subject_id' => (string) $orderId,
                'metadata' => json_encode(['reference' => $reference, 'item_count' => count($items), 'total_minor' => $total, 'payment_method' => $method]),
            ]);
            return $orderId;
        });

        $payment = null;
        $paymentError = null;
        $order = DB::table('shop_orders')->where('id', $orderId)->first();
        if ($method !== 'cash_on_delivery') {
            try {
                $payment = $this->payments->start($order, $method, $accessoryPhone);
            } catch (Throwable $e) {
                $paymentError = $this->plainPaymentError($e);
                // A provider timeout can mean a prompt/checkout was created. Keep the stock reservation and
                // processing state until a signed callback or an administrator resolves the attempt.
                if ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500) {
                    DB::table('shop_orders')->where('id', $orderId)->update(['payment_status' => 'failed', 'updated_at' => now()]);
                }
                Log::warning('Shop payment could not be started', ['order_id' => $orderId, 'gateway' => $method, 'message' => $e->getMessage()]);
            }
        }

        $order = DB::table('shop_orders')->where('id', $orderId)->first();
        $this->sendOrderConfirmation($order);
        return ['order' => $order, 'payment' => $payment, 'payment_error' => $paymentError, 'links' => $this->links($order)];
    }

    /** Retry is available only for an unpaid order reached through its signed guest link. */
    public function retryPayment(object $order, string $provider, string $phone): array
    {
        abort_unless(in_array((string) $order->payment_status, ['pending', 'failed'], true), 409, 'This order is already being processed or has been paid.');
        abort_unless((string) $order->order_status !== 'cancelled', 409, 'This order has been cancelled.');
        $payment = $this->payments->start($order, $provider, $phone);
        $order = DB::table('shop_orders')->where('id', $order->id)->first();
        return ['order' => $order, 'payment' => $payment, 'links' => $this->links($order)];
    }

    /** Settle a provider-confirmed payment. Idempotent: a repeated callback cannot send another receipt. */
    public function markPaid(int $orderId, string $method, ?string $providerReference = null, ?array $metadata = null): bool
    {
        $settled = DB::transaction(function () use ($orderId, $method, $providerReference, $metadata): bool {
            $order = DB::table('shop_orders')->where('id', $orderId)->lockForUpdate()->first();
            if (! $order || $order->payment_status === 'paid' || $order->order_status === 'cancelled') {
                return false;
            }
            $update = [
                'payment_status' => 'paid',
                'payment_method' => $method,
                'gateway' => in_array($method, ['cash', 'bank_transfer', 'manual'], true) ? 'manual' : $method,
                'paid_at' => now(),
                'updated_at' => now(),
            ];
            if ($providerReference !== null && trim($providerReference) !== '') {
                $update['gateway_reference'] = trim($providerReference);
            }
            if ($metadata !== null) {
                $update['payment_metadata'] = json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            }
            if (in_array((string) $order->order_status, ['pending', 'placed'], true)) {
                $update['order_status'] = 'processing';
            }
            DB::table('shop_orders')->where('id', $orderId)->update($update);
            AuditHashChain::record([
                'event' => 'shop.order_paid',
                'subject_type' => 'shop_order',
                'subject_id' => (string) $orderId,
                'metadata' => json_encode(['reference' => (string) $order->reference, 'method' => $method, 'amount_minor' => (int) $order->total_minor]),
            ]);
            return true;
        });

        if ($settled) {
            $order = DB::table('shop_orders')->where('id', $orderId)->first();
            $this->sendPaymentConfirmation($order);
        }
        return $settled;
    }

    /** Main-admin order edits, manual payment confirmation, and safe cancellation/restocking. */
    public function updateByAdmin(int $orderId, array $input, int $actorId): object
    {
        $sendReceipt = false;
        DB::transaction(function () use ($orderId, $input, $actorId, &$sendReceipt): void {
            $order = DB::table('shop_orders')->where('id', $orderId)->lockForUpdate()->first();
            abort_unless($order, 404, 'Order not found.');
            $nextStatus = (string) ($input['order_status'] ?? $order->order_status);
            $note = array_key_exists('admin_note', $input) ? trim((string) ($input['admin_note'] ?? '')) : (string) ($order->admin_note ?? '');
            abort_unless($order->order_status !== 'cancelled' || $nextStatus === 'cancelled', 409, 'A cancelled order cannot be reopened. Place a new order to reserve stock again.');

            if ($nextStatus === 'cancelled') {
                abort_if($order->payment_status === 'paid', 409, 'A paid order cannot be cancelled here. Record a refund through the normal finance process first.');
                if ($order->stock_released_at === null) {
                    $items = DB::table('shop_order_items')->where('shop_order_id', $orderId)->get(['shop_product_id', 'quantity']);
                    foreach ($items as $item) {
                        if ($item->shop_product_id !== null) {
                            DB::table('shop_products')->where('id', $item->shop_product_id)->increment('stock_on_hand', (int) $item->quantity, ['updated_at' => now()]);
                        }
                    }
                }
                DB::table('shop_orders')->where('id', $orderId)->update([
                    'order_status' => 'cancelled',
                    'payment_status' => $order->payment_status === 'paid' ? 'paid' : 'cancelled',
                    'stock_released_at' => $order->stock_released_at ?? now(),
                    'admin_note' => $note !== '' ? $note : null,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('shop_orders')->where('id', $orderId)->update([
                    'order_status' => $nextStatus,
                    'admin_note' => $note !== '' ? $note : null,
                    'updated_at' => now(),
                ]);
            }

            if (($input['payment_action'] ?? '') === 'mark_paid' && $order->payment_status !== 'paid') {
                abort_unless(in_array($nextStatus, ['placed', 'processing', 'packed', 'shipped', 'delivered'], true), 409, 'A cancelled or unfulfilled order cannot be recorded as paid.');
                $manualMethod = (string) ($input['manual_payment_method'] ?? 'cash');
                abort_unless(in_array($manualMethod, ['cash', 'mpesa_paybill', 'bank_transfer', 'manual'], true), 422, 'Choose a supported manual payment method.');
                DB::table('shop_orders')->where('id', $orderId)->update([
                    'payment_status' => 'paid',
                    'payment_method' => $manualMethod,
                    'gateway' => 'manual',
                    'gateway_reference' => trim((string) ($input['payment_reference'] ?? '')) ?: null,
                    'paid_at' => now(),
                    'updated_at' => now(),
                ]);
                AuditHashChain::record([
                    'actor_id' => $actorId,
                    'event' => 'shop.order_paid_manually',
                    'subject_type' => 'shop_order',
                    'subject_id' => (string) $orderId,
                    'metadata' => json_encode(['reference' => (string) $order->reference, 'method' => $manualMethod, 'amount_minor' => (int) $order->total_minor]),
                ]);
                $sendReceipt = true;
            }

            AuditHashChain::record([
                'actor_id' => $actorId,
                'event' => 'shop.order_updated',
                'subject_type' => 'shop_order',
                'subject_id' => (string) $orderId,
                'metadata' => json_encode(['order_status' => $nextStatus, 'payment_action' => (string) ($input['payment_action'] ?? '')]),
            ]);
        });

        $order = DB::table('shop_orders')->where('id', $orderId)->first();
        if ($sendReceipt) {
            $this->sendPaymentConfirmation($order);
        }
        return $order;
    }

    /** Cancel an unpaid order and return its reserved stock exactly once. */
    public function cancelUnpaid(int $orderId, ?int $actorId = null): bool
    {
        return DB::transaction(function () use ($orderId, $actorId): bool {
            $order = DB::table('shop_orders')->where('id', $orderId)->lockForUpdate()->first();
            if (! $order || $order->payment_status === 'paid' || $order->order_status === 'cancelled') {
                return false;
            }
            if ($order->stock_released_at === null) {
                foreach (DB::table('shop_order_items')->where('shop_order_id', $orderId)->get(['shop_product_id', 'quantity']) as $item) {
                    if ($item->shop_product_id !== null) {
                        DB::table('shop_products')->where('id', $item->shop_product_id)->increment('stock_on_hand', (int) $item->quantity, ['updated_at' => now()]);
                    }
                }
            }
            DB::table('shop_orders')->where('id', $orderId)->update(['order_status' => 'cancelled', 'payment_status' => 'cancelled', 'stock_released_at' => $order->stock_released_at ?? now(), 'updated_at' => now()]);
            AuditHashChain::record(['actor_id' => $actorId, 'event' => 'shop.order_cancelled', 'subject_type' => 'shop_order', 'subject_id' => (string) $orderId, 'metadata' => json_encode(['reference' => (string) $order->reference])]);
            return true;
        });
    }

    public function byReference(string $reference): ?object
    {
        return DB::table('shop_orders')->where('reference', $reference)->first();
    }

    /** @return array<int,object> */
    public function items(int $orderId): array
    {
        return DB::table('shop_order_items')->where('shop_order_id', $orderId)->orderBy('id')->get()->all();
    }

    /** @return array<string,string> */
    public function links(object $order): array
    {
        $expires = now()->addDays(45);
        return [
            'order_url' => URL::temporarySignedRoute('shop.order.show', $expires, ['reference' => (string) $order->reference]),
            'status_url' => URL::temporarySignedRoute('shop.order.status', $expires, ['reference' => (string) $order->reference]),
            'retry_url' => URL::temporarySignedRoute('shop.order.retry', now()->addDay(), ['reference' => (string) $order->reference]),
            'receipt_url' => $order->payment_status === 'paid' ? URL::temporarySignedRoute('shop.order.receipt', $expires, ['reference' => (string) $order->reference]) : '',
        ];
    }

    private function sendOrderConfirmation(object $order): void
    {
        if (! filter_var((string) $order->customer_email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $lines = $this->items((int) $order->id);
        $body = [
            'Hello '.(string) $order->customer_name.',',
            '',
            'Thank you for your RemitOva shop order.',
            'Order: '.(string) $order->reference,
            'Order status: '.strtoupper(str_replace('_', ' ', (string) $order->order_status)),
            'Payment status: '.strtoupper(str_replace('_', ' ', (string) $order->payment_status)),
            'Delivery area: '.(string) $order->delivery_region,
            '',
            'Items:',
        ];
        foreach ($lines as $item) {
            $body[] = '  '.(int) $item->quantity.' x '.(string) $item->product_name.' — KES '.number_format((int) $item->line_total_minor / 100, 2);
        }
        $body[] = 'Delivery: KES '.number_format((int) $order->delivery_fee_minor / 100, 2);
        $body[] = 'Order total: KES '.number_format((int) $order->total_minor / 100, 2);
        $body[] = '';
        $body[] = $order->payment_status === 'cash_on_delivery'
            ? 'Payment is due when the order is delivered. An Official Receipt will be available after payment is recorded.'
            : 'If payment is still pending, use the payment link on your order page. We will send a separate confirmation and Official Receipt once payment is verified.';
        $body[] = '';
        $body[] = 'View order and payment status: '.$this->links($order)['order_url'];
        $this->sendEmail((string) $order->customer_email, 'Order confirmation '.$order->reference, implode("\n", $body), 'confirmation_email_sent_at', (int) $order->id);
    }

    private function sendPaymentConfirmation(object $order): void
    {
        if (! filter_var((string) $order->customer_email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $links = $this->links($order);
        $body = implode("\n", [
            'Hello '.(string) $order->customer_name.',',
            '',
            'We have confirmed payment for your RemitOva shop order.',
            'Order: '.(string) $order->reference,
            'Amount paid: KES '.number_format((int) $order->total_minor / 100, 2),
            'Payment method: '.strtoupper(str_replace('_', ' ', (string) $order->payment_method)),
            'Payment date: '.(string) ($order->paid_at ?? now()),
            '',
            'Download your OFFICIAL RECEIPT (PDF): '.$links['receipt_url'],
            'View order: '.$links['order_url'],
            '',
            'Thank you,',
            (string) (\App\Services\Platform\PlatformSettings::value('brand', 'name', 'RemitOva')).' shop',
        ]);
        $this->sendEmail((string) $order->customer_email, 'Payment confirmed — Official Receipt '.$order->reference, $body, 'payment_email_sent_at', (int) $order->id);
    }

    private function sendEmail(string $email, string $subject, string $body, string $sentColumn, int $orderId): void
    {
        try {
            Mail::raw($body, static fn ($message) => $message->to($email)->subject($subject));
            DB::table('shop_orders')->where('id', $orderId)->update([$sentColumn => now(), 'updated_at' => now()]);
        } catch (Throwable $e) {
            Log::warning('Shop order email could not be sent', ['order_id' => $orderId, 'subject' => $subject, 'message' => $e->getMessage()]);
        }
    }

    private function plainPaymentError(Throwable $e): string
    {
        $message = trim(preg_replace('/\s+/', ' ', strip_tags($e->getMessage())) ?? '');
        if ($message === '') {
            return 'The payment provider did not confirm the request. Keep your order reference and check its status before trying again.';
        }
        return mb_substr($message, 0, 240);
    }

    private function newReference(): string
    {
        do {
            $reference = 'RO-'.now()->format('ymd').'-'.Str::upper(Str::random(10));
        } while (DB::table('shop_orders')->where('reference', $reference)->exists());
        return $reference;
    }
}
