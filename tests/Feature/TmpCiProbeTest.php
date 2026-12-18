<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TEMPORARY CI probe — deleted before merge. Surfaces exact status/flags for failing pages. */
class TmpCiProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_probe_failing_pages(): void
    {
        $admin = User::query()->create([
            'tenant_id' => 1, 'name' => 'Probe Admin', 'email' => 'probe-admin@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
        $client = User::query()->create([
            'tenant_id' => 1, 'name' => 'Probe Client', 'email' => 'probe-client@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);

        $parts = [];
        foreach ([['admin', '/portal/isp'], ['admin', '/portals/admin'], ['client', '/portal/orders'], ['client', '/portal/quotes'], ['client', '/portal/downloads']] as [$who, $url]) {
            $actor = $who === 'admin' ? $admin : $client;
            $resp = $this->actingAs($actor)->get($url);
            $body = (string) $resp->getContent();
            $flags = [];
            foreach (['[SEC=', 'BR-BILLING-OK', 'BR-ISP-OK', 'BR-DOWNLOADS-OK', 'Status history', 'Build the agreed', 'data-admin-tab'] as $needle) {
                if (str_contains($body, $needle)) {
                    $flags[] = substr($needle, 0, 10);
                }
            }
            $snippet = '';
            if ($resp->status() >= 500) {
                $plain = trim(preg_replace('/\s+/', ' ', strip_tags($body)));
                $snippet = ' :: '.substr($plain, 0, 180);
            }
            $parts[] = $who.$url.'=>'.$resp->status().'['.implode(',', $flags).']'.$snippet;
        }

        $this->fail('PROBES '.implode(' || ', $parts));
    }
}
