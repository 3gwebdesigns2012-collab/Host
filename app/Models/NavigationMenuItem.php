<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Throwable;

class NavigationMenuItem extends Model
{
    public const CACHE_KEY = 'kad_navigation_menu_items_v1';

    public const KNOWN_KEYS_CACHE = 'kad_navigation_menu_known_v1';

    protected static ?Collection $requestCache = null;

    protected static ?array $knownKeysCache = null;

    protected static ?int $requestAppId = null;

    protected $fillable = [
        'location',
        'group_label',
        'label',
        'icon',
        'url',
        'route_name',
        'badge',
        'badge_color',
        'sort_order',
        'is_active',
        'open_in_new_tab',
        'visibility',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'open_in_new_tab' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(static fn () => self::clearCache());
        static::deleted(static fn () => self::clearCache());
    }

    public static function clearCache(): void
    {
        self::$requestCache = null;
        self::$knownKeysCache = null;
        self::$requestAppId = null;
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::KNOWN_KEYS_CACHE);
    }

    /**
     * Load all active menu items once per request (backed by 5-min Cache).
     */
    public static function allActiveCached(): Collection
    {
        $appId = spl_object_id(app());
        if (self::$requestCache !== null && self::$requestAppId === $appId) {
            return self::$requestCache;
        }

        try {
            $rows = Cache::remember(self::CACHE_KEY, 300, static function (): array {
                return self::query()
                    ->where('is_active', true)
                    ->orderBy('location')
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
                    ->toArray();
            });

            self::$requestCache = self::hydrate($rows);
            self::$requestAppId = $appId;
        } catch (Throwable) {
            self::$requestCache = collect();
            self::$requestAppId = $appId;
        }

        return self::$requestCache;
    }

    public static function forLocation(string $location, ?User $user = null): Collection
    {
        $items = self::allActiveCached()
            ->where('location', $location)
            ->filter(static function (self $item) use ($user): bool {
                if (self::isLegacyAutomotiveLink($item)) {
                    return false;
                }

                return match ($item->visibility) {
                    'guest' => $user === null,
                    'auth' => $user !== null,
                    'organization', 'dealer' => $user !== null && ($user->isOrganization() || in_array($user->role, ['agent', 'admin'], true)), // `dealer` remains a storage alias for old menus
                    'admin' => $user !== null && $user->isAdmin(),
                    default => true,
                };
            })
            ->values();

        // If the site already has legacy seeded navigation_menu_items rows from an earlier release
        // (before Careers, Trust Center, Verify Document, Offices were added), automatically surface
        // never-seeded essential public tabs unless an admin explicitly created & disabled them.
        $known = self::knownLocationKeys($location);
        foreach (self::essentialPublicDefaults($location) as $def) {
            $rKey = 'r:'.strtolower((string) $def['route_name']);
            $uKey = 'u:'.strtolower(rtrim((string) $def['url'], '/') ?: '/');
            if (isset($known[$rKey]) || isset($known[$uKey])) {
                continue;
            }
            if (! empty($def['route_name']) && ! Route::has($def['route_name'])) {
                continue;
            }
            $virtual = new self($def);
            $virtual->is_active = true;
            $items->push($virtual);
        }

        return $items->values();
    }

    /**
     * Track all configured route names & URLs (both active and admin-disabled) per location
     * so admin-disabled tabs stay hidden while newly introduced features appear immediately.
     *
     * @return array<string, true>
     */
    protected static function knownLocationKeys(string $location): array
    {
        $appId = spl_object_id(app());
        if (self::$knownKeysCache === null || self::$requestAppId !== $appId) {
            try {
                self::$knownKeysCache = Cache::remember(self::KNOWN_KEYS_CACHE, 300, static function (): array {
                    $map = [];
                    $rows = self::query()->get(['location', 'route_name', 'url']);
                    foreach ($rows as $row) {
                        $loc = (string) $row->location;
                        if (! empty($row->route_name)) {
                            $map[$loc]['r:'.strtolower((string) $row->route_name)] = true;
                        }
                        if (! empty($row->url)) {
                            $map[$loc]['u:'.strtolower(rtrim((string) $row->url, '/') ?: '/')] = true;
                        }
                    }

                    return $map;
                });
            } catch (Throwable) {
                self::$knownKeysCache = [];
            }
        }

        return self::$knownKeysCache[$location] ?? [];
    }

    /**
     * Essential public guest/user menu items ensured when legacy DB tables haven't re-run NavigationMenuSeeder.
     *
     * @return list<array<string, mixed>>
     */
    protected static function essentialPublicDefaults(string $location): array
    {
        if ($location === 'header') {
            return [
                ['location' => 'header', 'group_label' => null, 'label' => 'Careers', 'icon' => '💼', 'url' => '/careers', 'route_name' => 'careers', 'badge' => 'Hiring', 'badge_color' => 'emerald', 'sort_order' => 95, 'visibility' => 'all', 'open_in_new_tab' => false],
                ['location' => 'header', 'group_label' => null, 'label' => 'Trust', 'icon' => '🛡️', 'url' => '/trust-center', 'route_name' => 'trust.center', 'badge' => null, 'badge_color' => 'emerald', 'sort_order' => 96, 'visibility' => 'all', 'open_in_new_tab' => false],
            ];
        }

        if ($location === 'drawer') {
            return [
                ['location' => 'drawer', 'group_label' => 'Careers & Sales Agents', 'label' => 'Open Positions & Jobs', 'icon' => '💼', 'url' => '/careers', 'route_name' => 'careers', 'badge' => 'Hiring', 'badge_color' => 'emerald', 'sort_order' => 65, 'visibility' => 'all', 'open_in_new_tab' => false],
                ['location' => 'drawer', 'group_label' => 'Careers & Sales Agents', 'label' => 'Track Job Application', 'icon' => '🔎', 'url' => '/careers/track', 'route_name' => 'careers.track', 'badge' => null, 'badge_color' => 'sky', 'sort_order' => 66, 'visibility' => 'all', 'open_in_new_tab' => false],
                ['location' => 'drawer', 'group_label' => 'Careers & Sales Agents', 'label' => 'Hiring Application Policy', 'icon' => '📄', 'url' => '/careers/fee-policy', 'route_name' => 'careers.fee-policy', 'badge' => null, 'badge_color' => 'slate', 'sort_order' => 67, 'visibility' => 'all', 'open_in_new_tab' => false],
                ['location' => 'drawer', 'group_label' => 'Careers & Sales Agents', 'label' => 'Agent Wallet Terms & FAQ', 'icon' => '💳', 'url' => '/sales-agent/wallet-faq', 'route_name' => 'wallet.faq', 'badge' => null, 'badge_color' => 'amber', 'sort_order' => 69, 'visibility' => 'all', 'open_in_new_tab' => false],
                ['location' => 'drawer', 'group_label' => 'Company & Resources', 'label' => 'Trust & Security Center', 'icon' => '🛡️', 'url' => '/trust-center', 'route_name' => 'trust.center', 'badge' => 'NEW', 'badge_color' => 'emerald', 'sort_order' => 82, 'visibility' => 'all', 'open_in_new_tab' => false],
                ['location' => 'drawer', 'group_label' => 'Company & Resources', 'label' => 'Verify Document / QR', 'icon' => '✅', 'url' => '/verify-document', 'route_name' => 'documents.verify.index', 'badge' => null, 'badge_color' => 'sky', 'sort_order' => 83, 'visibility' => 'all', 'open_in_new_tab' => false],
                ['location' => 'drawer', 'group_label' => 'Company & Resources', 'label' => 'Our Offices', 'icon' => '📍', 'url' => '/contact/offices', 'route_name' => 'contact.offices', 'badge' => null, 'badge_color' => 'slate', 'sort_order' => 85, 'visibility' => 'all', 'open_in_new_tab' => false],
            ];
        }

        return [];
    }

    /** Keep stale automotive navigation rows out of the Remitova public interface. */
    private static function isLegacyAutomotiveLink(self $item): bool
    {
        $path = strtolower('/'.ltrim((string) parse_url((string) $item->url, PHP_URL_PATH), '/'));
        $route = strtolower((string) $item->route_name);
        $legacyPrefixes = [
            '/cars', '/car', '/vehicles', '/vehicle', '/dealers', '/dealer', '/import', '/auctions', '/auction',
            '/rentals', '/rental', '/parts', '/mechanics', '/salvages', '/insurance', '/financing', '/sell',
            '/trade-in', '/valuation', '/world-first', '/calculator/import-duty', '/safety-tips',
        ];
        foreach ($legacyPrefixes as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        foreach (['cars.', 'dealer.', 'dealers.', 'buyer.', 'import.', 'live-auctions.', 'parts.', 'mechanics.', 'salvages.', 'insurance.', 'financing.', 'sell.'] as $prefix) {
            if (str_starts_with($route, $prefix)) {
                return true;
            }
        }

        return in_array($route, ['valuation', 'trade-in', 'calculator.duty', 'how-it-works', 'why-choose-us', 'testimonials', 'safety-tips'], true);
    }

    public function resolvedUrl(): string
    {
        if ($this->route_name && Route::has($this->route_name)) {
            try {
                return route($this->route_name);
            } catch (Throwable) {
                // Fall back to explicit URL
            }
        }

        return $this->url ?: '/';
    }

    public function isCurrent(): bool
    {
        if ($this->route_name && request()->routeIs($this->route_name)) {
            return true;
        }
        $target = '/'.ltrim((string) parse_url($this->resolvedUrl(), PHP_URL_PATH), '/');
        $current = '/'.ltrim(request()->path(), '/');
        if ($target === '/') {
            return $current === '/';
        }

        return $current === $target || str_starts_with($current, $target.'/');
    }
}
