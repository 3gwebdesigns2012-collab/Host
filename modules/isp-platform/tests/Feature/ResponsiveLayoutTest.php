<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Captive-portal screens and phones are 320-430 CSS pixels wide. Every public billing page and the
 * hotspot portal has to fit that width without sideways scrolling: comparison tables collapse into
 * labelled cards whose values wrap, the header collapses into its hamburger, and the portal section
 * bar reflows into a grid instead of a strip that scrolls off the edge. These tests pin the shipped
 * stylesheets and markup so a later edit cannot quietly bring the overflow back.
 */
final class ResponsiveLayoutTest extends TestCase
{
    use RefreshDatabase;

    private const SECTIONS = ['buy', 'voucher', 'guest', 'topup', 'session', 'receipts', 'speed', 'support', 'rewards', 'alerts'];

    public function test_public_stylesheets_turn_tables_into_cards_and_guard_the_page_width(): void
    {
        $pages = (string) file_get_contents(public_path('assets/pages.css'));

        // Narrow and tablet viewports: no fixed 640px table minimum, no scrollable card, nothing may
        // push the page wider than the screen (html, not body, so the sticky header keeps working).
        self::assertMatchesRegularExpression('/@media\(max-width:900px\)\{[^@]*\.table-wrap\{overflow:visible\}/', $pages);
        self::assertStringContainsString('html{overflow-x:hidden;max-width:100%}', $pages);
        self::assertStringContainsString('.table-wrap table,.table-wrap tbody{min-width:0;max-width:100%}', $pages);

        // Phones: a row is a card and a cell is a stacked label above a value that can wrap anywhere.
        self::assertStringContainsString('.table-wrap td,.table-wrap td>*{display:block;min-width:0;max-width:100%;overflow-wrap:anywhere', $pages);
        self::assertStringContainsString('.table-wrap td::before{content:attr(data-label);display:block', $pages);
        self::assertStringNotContainsString('minmax(88px,36%)', $pages, 'the old label column spent a third of a 360px screen on the word "Included"');

        $experience = (string) file_get_contents(public_path('assets/experience.css'));
        // The seven-link row and the contact strip stop fitting near 900px: the hamburger takes over
        // before they can overflow, and the dropdown can never be wider than the screen.
        self::assertMatchesRegularExpression('/@media\(max-width:900px\)\{[^@]*\.site-nav nav\{display:none\}/', $experience);
        self::assertStringContainsString('.mobile-links{position:absolute;right:0;top:40px;width:190px;max-width:calc(100vw - 28px)', $experience);
    }

    public function test_every_public_page_declares_the_phone_viewport_and_offers_the_hamburger_menu(): void
    {
        foreach (['/', '/packages', '/packages/starter', '/pricing', '/billing', '/support', '/status', '/about', '/contact'] as $path) {
            $html = (string) $this->get($path)->assertOk()->getContent();
            self::assertStringContainsString('<meta name="viewport" content="width=device-width,initial-scale=1">', $html, "{$path}: without it Android lays the page out at 980px and clips it");
            self::assertStringContainsString('class="mobile-menu"', $html, "{$path}: the collapsed menu");
            self::assertStringContainsString('class="mobile-links"', $html, "{$path}: the links the hamburger opens");
        }
    }

    public function test_the_package_limits_table_labels_every_value_for_the_phone_cards(): void
    {
        $html = (string) $this->get('/packages/starter')->assertOk()->getContent();
        self::assertStringContainsString('class="table-wrap"', $html);
        // One labelled cell per limit: the label is the column name, so a card reads "INCLUDED / …".
        self::assertGreaterThanOrEqual(7, preg_match_all('/data-label="Included"/', $html));
        self::assertStringContainsString('All eight — hotspot, WLAN/PPPoE', $html);
    }

    public function test_the_status_page_maintenance_rows_are_labelled_too(): void
    {
        $now = now();
        DB::table('maintenance_windows')->insert([
            'title' => 'Router firmware upgrades', 'description' => 'Kahawa and Runda sites are offline for ten minutes.',
            'starts_at' => $now->copy()->addDay(), 'ends_at' => $now->copy()->addDay()->addHours(2),
            'status' => 'planned', 'portal_banner' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $html = (string) $this->get('/status')->assertOk()->getContent();
        self::assertStringContainsString('<td data-label="Window">', $html);
        self::assertStringContainsString('<td data-label="What">', $html);
        self::assertStringContainsString('<td data-label="Status">', $html);
    }

    public function test_the_portal_section_bar_reflows_into_a_grid_instead_of_scrolling_sideways(): void
    {
        $css = (string) file_get_contents(public_path('assets/portal/hotspot.css'));
        self::assertStringContainsString('.hs .hs-tabs,.hs #hsTabBar{display:grid;grid-template-columns:repeat(auto-fit,minmax(64px,1fr))', $css);
        self::assertStringContainsString('white-space:normal;text-align:center;min-width:0;overflow-wrap:anywhere', $css);
        self::assertStringContainsString('html,body{overflow-x:hidden;max-width:100%}', $css);

        // The bar stays a real tab list and keeps every section: nothing is hidden to make it fit.
        $tabs = (string) file_get_contents(resource_path('views/hotspot/partials/tabs.blade.php'));
        self::assertStringContainsString('role="tablist"', $tabs);
        foreach (self::SECTIONS as $section) {
            self::assertStringContainsString('data-hs-tab="'.$section.'"', $tabs, $section);
        }
        self::assertSame(count(self::SECTIONS), preg_match_all('/data-hs-tab="/', $tabs), 'no section is dropped from the bar');
    }

    public function test_the_portal_service_worker_shows_a_release_on_the_first_visit_and_keeps_the_walled_garden_copy(): void
    {
        // The portal registers a service worker so the captive screen still renders inside the walled garden.
        // Answering the shell from the cache first made a phone show the previous release until a second visit,
        // so the shell is now asked for network first (and cached under its versioned URL); the cached copy
        // answers only when the network is blocked or silent.
        $worker = (string) file_get_contents(public_path('hotspot-sw.js'));
        self::assertStringContainsString("'/assets/portal/hotspot.css'", $worker);
        self::assertStringContainsString("'/assets/portal/hotspot.js'", $worker);
        self::assertMatchesRegularExpression("/const CACHE = 'remitova-portal-v\\d+';/", $worker, 'bump the version whenever the shell changes: activate() drops every other cache');
        self::assertStringContainsString('networkFirst(req, url.pathname + url.search', $worker, 'the shell is cached under its versioned URL');
        self::assertStringContainsString('c.put(key, copy)', $worker, 'and stored under the key it was asked for');
        self::assertStringContainsString('Promise.race([net, timer])', $worker, 'network first, but a silent gateway never holds the page hostage');
        self::assertStringContainsString('fromCache(key)', $worker, 'the cached copy answers when the network does not');

        $portal = (string) file_get_contents(public_path('assets/portal/hotspot.js'));
        self::assertStringContainsString("navigator.serviceWorker.register('/hotspot-sw.js'", $portal);
        self::assertStringContainsString("updateViaCache: 'none'", $portal);
        self::assertStringContainsString('reg.update()', $portal, 'the worker script is re-checked on every visit, not once a day');

        // Every page view asks for the shell with the file's content hash, so a changed file is a new URL.
        self::assertSame(substr((string) hash_file('crc32b', public_path('assets/portal/hotspot.js')), 0, 8), \App\Support\PortalAssets::version('portal/hotspot.js'));
        self::assertSame('/assets/portal/hotspot.css?v='.\App\Support\PortalAssets::version('portal/hotspot.css'), \App\Support\PortalAssets::url('portal/hotspot.css'));
        self::assertSame('dev', \App\Support\PortalAssets::version('no-such-file.js'));
    }

    public function test_the_live_captive_portal_ships_the_full_section_bar_and_the_phone_viewport(): void
    {
        $now = now();
        $reseller = DB::table('resellers')->insertGetId(['name' => 'Kahawa Mtaani', 'slug' => 'kahawa-mtaani', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('sales_points')->insert(['reseller_id' => $reseller, 'name' => 'Kahawa Stage', 'slug' => 'kahawa-stage', 'address' => 'Kahawa, Nairobi', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);

        $html = (string) $this->get('/connect/kahawa-stage')->assertOk()->getContent();
        self::assertStringContainsString('<meta name="viewport" content="width=device-width,initial-scale=1">', $html);
        self::assertStringContainsString('/assets/portal/hotspot.css', $html);
        self::assertMatchesRegularExpression('#/assets/portal/hotspot\.css\?v=[0-9a-f]{8}#', $html, 'the stylesheet is requested with its content hash');
        self::assertMatchesRegularExpression('#/assets/portal/hotspot\.js\?v=[0-9a-f]{8}#', $html, 'so is the script');
        self::assertStringContainsString('class="hs-tabs" role="tablist"', $html);
        self::assertSame(count(self::SECTIONS), preg_match_all('/data-hs-tab="/', $html), 'every section is reachable on a phone');
        self::assertStringContainsString('id="tabBuy"', $html);
        self::assertStringContainsString('id="tabVoucher"', $html);
    }
}
