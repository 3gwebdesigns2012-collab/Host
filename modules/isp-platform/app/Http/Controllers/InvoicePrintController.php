<?php
namespace App\Http\Controllers;

use App\Services\Billing\InvoiceService;
use Illuminate\Support\Facades\DB;

/** Printable tax invoice reached through a signed link (invoice.print) so it opens in a browser tab without API headers. */
final class InvoicePrintController extends Controller
{
    public function show(InvoiceService $invoices, int $invoice)
    {
        $row = DB::table('billing_invoices')->where('id', $invoice)->first();
        abort_unless($row, 404);
        $model = $invoices->present($row, false);
        $settings = $invoices->settings((int)$row->reseller_id);
        $money = static fn($minor) => number_format(((int)$minor) / 100, 2);
        $lines = [];
        foreach ((array)($model['lines'] ?? []) as $line) {
            $lines[] = [
                'description' => (string)($line['description'] ?? ''),
                'quantity' => (int)($line['quantity'] ?? 1),
                'unit' => $money($line['unit_minor'] ?? 0),
                'vat' => $money($line['vat_minor'] ?? 0),
                'total' => $money($line['total_minor'] ?? 0),
            ];
        }
        $date = static fn($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('j M Y') : '—';
        return view('invoice.print', [
            'invoice' => $model,
            'settings' => $settings,
            'lines' => $lines,
            'totals' => ['subtotal' => $money($model['subtotal_minor']), 'vat' => $money($model['vat_minor']), 'total' => $money($model['total_minor'])],
            'dates' => ['issued' => $date($model['issued_at'] ?? null), 'due' => $date($model['due_at'] ?? null), 'paid' => $date($model['paid_at'] ?? null)],
            'buyer' => (array)($model['buyer'] ?? []),
            'seller' => (array)($model['seller'] ?? []),
            'vatLabel' => ((int)$model['vat_rate_bp'] > 0 ? 'VAT '.rtrim(rtrim(number_format(((int)$model['vat_rate_bp']) / 100, 2, '.', ''), '0'), '.').'%' : 'VAT (not registered)'),
            'bank' => \App\Services\Billing\BankCatalog::forSettings($settings),
        ]);
    }
}
