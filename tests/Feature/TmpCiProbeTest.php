<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TEMPORARY CI probe v2 — deleted before merge. */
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
        foreach ([['admin', '/portal/isp'], ['client', '/portal/orders'], ['client', '/portal/quotes'], ['admin', '/portal/services'], ['admin', '/portal/domains']] as [$who, $url]) {
            $actor = $who === 'admin' ? $admin : $client;
            $resp = $this->actingAs($actor)->get($url);
            $body = (string) $resp->getContent();
            preg_match('/\[SEC=[^\]]*\]/', $body, $m1);
            preg_match('/\[SEC-END=[^\]]*\]/', $body, $m2);
            $flags = [];
            if (str_contains($body, 'Provider setup is explicit')) { $flags[] = 'ELSE'; }
            if (str_contains($body, 'BR-SERVICES-OK')) { $flags[] = 'srv'; }
            if (str_contains($body, 'BR-ISP-OK')) { $flags[] = 'isp'; }
            if (str_contains($body, 'BR-DOMAINS-OK')) { $flags[] = 'dom'; }
            if (str_contains($body, 'BR-BILLING-OK')) { $flags[] = 'bil'; }
            if (str_contains($body, 'BR-DOWNLOADS-OK')) { $flags[] = 'dl'; }
            if (str_contains($body, 'Status history')) { $flags[] = 'hist'; }
            $err = '';
            if ($resp->status() >= 500) {
                if (preg_match('/Undefined variable[^<]{0,90}/', $body, $e)) {
                    $err = ' E:'.$e[0];
                } else {
                    $plain = trim(preg_replace('/\s+/', ' ', strip_tags($body)));
                    $err = ' E:'.substr($plain, 0, 130);
                }
            }
            $parts[] = $who.$url.'=>'.$resp->status().' '.($m1[0] ?? '-').' '.($m2[0] ?? '-').' ['.implode(',', $flags).']'.$err;
        }

        $this->fail('PROBES '.implode(' || ', $parts));
    }
}
