<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * Role-based portal hub: portal selector + per-portal dashboards for the
 * Technician, Reseller, Affiliate and Vendor portals (spec Parts 5, 6, 8, 9).
 * Each portal is gated server-side by {portal}.dashboard.view and renders
 * real platform data with honest empty states where a module has no records.
 */
class PortalHubController extends Controller
{
    private const HUB_PORTALS = ['technician', 'reseller', 'affiliate', 'vendor'];

    public function index(Request $request): View
    {
        $user = $request->user();
        $portals = $user->accessiblePortals();

        return view('portals.hub', [
            'portalDefs' => config('permissions.portals', []),
            'portals' => $portals,
        ]);
    }

    public function show(Request $request, string $portal)
    {
        $user = $request->user();
        $defs = config('permissions.portals', []);
        abort_unless(in_array($portal, array_keys($defs), true), 404);

        // Portals with dedicated homes redirect there instead of the generic dashboard.
        $home = $defs[$portal]['route'] ?? null;
        if (in_array($portal, ['admin', 'client', 'sales', 'isp'], true) && $home && \Illuminate\Support\Facades\Route::has($home)) {
            return redirect()->route($home);
        }

        $probe = $portal === 'admin' ? 'admin.orders.view'
            : ($portal === 'client' ? 'client.orders.view' : $portal.'.dashboard.view');
        if (! $user->hasPermission($probe) && ! $user->hasPermission($portal.'.*')) {
            try {
                AuditLog::record('access.denied', 'Denied portal access: '.$portal, null, null, [
                    'required_permission' => $probe,
                    'path' => $request->path(),
                ]);
            } catch (\Throwable) {
            }
            abort(403, 'You do not have access to the '.$portal.' portal.');
        }

        $request->session()->put('active_portal', $portal);

        return view('portals.dashboard', [
            'portal' => $portal,
            'portalLabel' => $defs[$portal]['label'] ?? ucfirst($portal),
            'tabs' => $this->tabs($portal),
            'activeTab' => $this->activeTab($portal, $request),
            'stats' => $this->stats($portal, (int) $user->id),
            'lists' => $this->lists($portal, (int) $user->id),
        ]);
    }

    /** @return list<array{key: string, label: string}> */
    private function tabs(string $portal): array
    {
        return match ($portal) {
            'technician' => [
                ['key' => 'dashboard', 'label' => '🏠 Dashboard'],
                ['key' => 'tickets', 'label' => '🎧 Tickets'],
                ['key' => 'fulfillments', 'label' => '⚙️ Fulfillment queue'],
                ['key' => 'servers', 'label' => '🖥️ Servers'],
                ['key' => 'services', 'label' => '🛠️ Services'],
                ['key' => 'knowledgebase', 'label' => '📚 Knowledgebase'],
                ['key' => 'activity', 'label' => '📜 Activity'],
            ],
            'reseller' => [
                ['key' => 'dashboard', 'label' => '🏠 Dashboard'],
                ['key' => 'balance', 'label' => '💰 Balance & ledger'],
                ['key' => 'clients', 'label' => '👥 Clients'],
                ['key' => 'orders', 'label' => '📦 Orders'],
                ['key' => 'invoices', 'label' => '🧾 Invoices'],
                ['key' => 'storefront', 'label' => '🏪 Storefront'],
                ['key' => 'reports', 'label' => '📈 Reports'],
            ],
            'affiliate' => [
                ['key' => 'dashboard', 'label' => '🏠 Dashboard'],
                ['key' => 'referrals', 'label' => '🤝 Referrals'],
                ['key' => 'commissions', 'label' => '💵 Commissions'],
                ['key' => 'payouts', 'label' => '🏧 Payouts'],
                ['key' => 'marketing', 'label' => '📣 Marketing materials'],
                ['key' => 'reports', 'label' => '📈 Reports'],
            ],
            'vendor' => [
                ['key' => 'dashboard', 'label' => '🏠 Dashboard'],
                ['key' => 'products', 'label' => '📦 Products'],
                ['key' => 'orders', 'label' => '🧾 Orders'],
                ['key' => 'payouts', 'label' => '🏧 Payouts'],
                ['key' => 'reviews', 'label' => '⭐ Reviews'],
                ['key' => 'reports', 'label' => '📈 Reports'],
            ],
            default => [['key' => 'dashboard', 'label' => '🏠 Dashboard']],
        };
    }

    private function activeTab(string $portal, Request $request): string
    {
        $tab = (string) $request->query('tab', 'dashboard');
        $keys = array_column($this->tabs($portal), 'key');

        return in_array($tab, $keys, true) ? $tab : 'dashboard';
    }

    /**
     * Real platform counters, each guarded so a missing table/column degrades
     * to null (rendered as "—" rather than a fabricated number).
     *
     * @return array<string, int|null>
     */
    private function stats(string $portal, int $userId): array
    {
        $safe = static function (callable $fn): ?int {
            try {
                return (int) $fn();
            } catch (\Throwable) {
                return null;
            }
        };

        $openStatuses = ['open', 'in_progress', 'customer_reply'];

        return match ($portal) {
            'technician' => [
                'open_tickets' => $safe(fn () => DB::table('remitova_tickets')->whereIn('status', $openStatuses)->count()),
                'unassigned_tickets' => $safe(fn () => DB::table('remitova_tickets')->whereIn('status', $openStatuses)->whereNull('assigned_to')->count()),
                'failed_fulfillments' => $safe(fn () => DB::table('remitova_order_fulfillments')->whereIn('status', ['failed', 'dead_letter'])->count()),
                'pending_fulfillments' => $safe(fn () => DB::table('remitova_order_fulfillments')->whereIn('status', ['pending', 'retrying', 'processing'])->count()),
                'servers' => $safe(fn () => DB::table('remitova_servers')->count()),
                'active_servers' => $safe(fn () => DB::table('remitova_servers')->where('status', 'active')->count()),
            ],
            'reseller' => [
                'own_orders' => $safe(fn () => DB::table('remitova_orders')->where('user_id', $userId)->count()),
                'own_invoices' => $safe(fn () => DB::table('remitova_invoices')->where('user_id', $userId)->count()),
                'own_services' => $safe(fn () => DB::table('remitova_service_instances')->where('user_id', $userId)->count()),
                'open_tickets' => $safe(fn () => DB::table('remitova_tickets')->where('user_id', $userId)->whereIn('status', $openStatuses)->count()),
                'balance_minor' => null, // Ledger integration surfaces with reseller assignments.
            ],
            'affiliate' => [
                'referral_payouts' => $safe(fn () => Schema::hasTable('referral_payouts') ? DB::table('referral_payouts')->where('user_id', $userId)->count() : null),
                'payouts' => $safe(fn () => Schema::hasTable('payouts') ? DB::table('payouts')->where('user_id', $userId)->count() : null),
                'referrals' => $safe(fn () => Schema::hasTable('referral_tiers') ? DB::table('referral_tiers')->where('user_id', $userId)->count() : null),
                'own_orders' => $safe(fn () => DB::table('remitova_orders')->where('user_id', $userId)->count()),
            ],
            'vendor' => [
                'marketplace_auctions' => $safe(fn () => Schema::hasTable('marketplace_auctions') ? DB::table('marketplace_auctions')->count() : null),
                'own_orders' => $safe(fn () => DB::table('remitova_orders')->where('user_id', $userId)->count()),
                'products' => null, // Vendor product catalog is enabled with marketplace moderation.
            ],
            default => [],
        };
    }

    /**
     * Real record lists for the active tab (latest rows, scoped to the user
     * where the data model supports it).
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function lists(string $portal, int $userId): array
    {
        $safeRows = static function (callable $fn): array {
            try {
                return $fn();
            } catch (\Throwable) {
                return [];
            }
        };

        return match ($portal) {
            'technician' => [
                'tickets' => $safeRows(fn () => DB::table('remitova_tickets')->orderByDesc('id')->limit(15)
                    ->get(['id', 'number', 'subject', 'status', 'priority', 'updated_at'])->toArray()),
                'fulfillments' => $safeRows(fn () => DB::table('remitova_order_fulfillments')->orderByDesc('id')->limit(15)
                    ->get(['id', 'type', 'status', 'attempts', 'last_error', 'updated_at'])->toArray()),
                'servers' => $safeRows(fn () => DB::table('remitova_servers')->orderBy('name')->limit(15)
                    ->get(['id', 'name', 'module', 'status', 'ip_address'])->toArray()),
                'services' => $safeRows(fn () => DB::table('remitova_service_instances')->orderByDesc('id')->limit(15)
                    ->get(['id', 'name', 'domain', 'status', 'billing_cycle', 'next_due_at'])->toArray()),
                'knowledgebase' => $safeRows(fn () => DB::table('remitova_knowledge_articles')->orderByDesc('id')->limit(10)
                    ->get(['id', 'title', 'slug', 'category', 'updated_at'])->toArray()),
            ],
            'reseller' => [
                'orders' => $safeRows(fn () => DB::table('remitova_orders')->where('user_id', $userId)->orderByDesc('id')->limit(15)
                    ->get(['id', 'number', 'status', 'total', 'currency', 'created_at'])->toArray()),
                'invoices' => $safeRows(fn () => DB::table('remitova_invoices')->where('user_id', $userId)->orderByDesc('id')->limit(15
                )->get(['id', 'number', 'status', 'total', 'currency', 'due_at'])->toArray()),
                'clients' => $safeRows(fn () => Schema::hasTable('reseller_clients') ? DB::table('reseller_clients')->where('reseller_id', $userId)->limit(15)->get()->toArray() : []),
            ],
            'affiliate' => [
                'payouts' => $safeRows(fn () => Schema::hasTable('referral_payouts') ? DB::table('referral_payouts')->where('user_id', $userId)->orderByDesc('id')->limit(15)->get()->toArray() : []),
                'orders' => $safeRows(fn () => DB::table('remitova_orders')->where('user_id', $userId)->orderByDesc('id')->limit(10)
                    ->get(['id', 'number', 'status', 'total', 'currency', 'created_at'])->toArray()),
            ],
            'vendor' => [
                'auctions' => $safeRows(fn () => Schema::hasTable('marketplace_auctions') ? DB::table('marketplace_auctions')->orderByDesc('id')->limit(10)->get(['id', 'title', 'status', 'created_at'])->toArray() : []),
            ],
            default => [],
        };
    }
}
