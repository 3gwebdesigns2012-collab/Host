<?php

namespace App\Services\Orders;

use App\Models\Setting;
use App\Services\NotificationTriggerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;

/**
 * Fires order notifications to BOTH the client and platform admins for every
 * order-creation instance (storefront, API AddOrder, Action API, domain
 * requests, admin on-behalf orders) — "all instances must send notifications".
 */
class OrderNotificationService
{
    public function __construct(private NotificationTriggerService $triggers)
    {
    }

    /**
     * @param  array<string, mixed>  $extra  optional overrides (service_name, invoice_number, url…)
     */
    public function notifyOrderCreated(int $orderId, array $extra = []): void
    {
        try {
            if (! Schema::hasTable('remitova_orders')) {
                return;
            }
            $order = DB::table('remitova_orders')->where('id', $orderId)->first();
            if (! $order) {
                return;
            }

            $client = \App\Models\User::find((int) $order->user_id);
            $invoiceNumber = $extra['invoice_number'] ?? (string) DB::table('remitova_invoices')
                ->where('order_id', $orderId)->orderBy('id')->value('number');
            $itemName = $extra['service_name'] ?? (string) (DB::table('remitova_service_instances')
                ->where('order_id', $orderId)->value('name') ?? 'Digital service');
            $vars = array_merge([
                'order_number' => (string) $order->number,
                'service_name' => $itemName,
                'amount' => number_format((float) $order->total, 2),
                'currency' => strtoupper((string) $order->currency),
                'invoice_number' => $invoiceNumber,
                'url' => url('/invoices'),
                'action_label' => 'View invoice',
            ], $extra);

            // 1) The client on the order account.
            if ($client) {
                $this->triggers->fire('order_created', $client, $vars);
            }

            // 2) Platform admins.
            foreach ($this->adminRecipients() as $adminEmail) {
                $adminVars = $vars;
                $adminVars['name'] = 'Remitova Admin';
                $adminVars['client_name'] = $client?->name ?? 'Unknown client';
                $adminVars['client_email'] = $client?->email ?? '';
                $adminVars['url'] = url('/admin/remitova/orders');
                $adminVars['action_label'] = 'Open order flow';
                $this->triggers->fire('order_created_admin', null, $adminVars, $adminEmail);
            }
        } catch (\Throwable $e) {
            Log::warning('Order notification dispatch failed', ['order_id' => $orderId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * @return list<string>
     */
    private function adminRecipients(): array
    {
        $emails = [];

        $override = trim((string) Setting::getValue('notifications.order_admin_email', ''));
        if ($override !== '' && str_contains($override, '@')) {
            $emails[] = $override;
        }

        try {
            if (Schema::hasTable('users')) {
                $rows = DB::table('users')
                    ->whereIn('role', ['admin', 'super_admin', 'superadmin'])
                    ->whereNotNull('email')
                    ->orderBy('id')
                    ->limit(5)
                    ->get(['email']);
                foreach ($rows as $row) {
                    $emails[] = (string) $row->email;
                }
            }
        } catch (\Throwable) {
        }

        return array_values(array_unique(array_filter($emails, static fn ($e) => str_contains($e, '@'))));
    }
}
