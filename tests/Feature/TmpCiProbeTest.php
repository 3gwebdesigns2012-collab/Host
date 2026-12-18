<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TEMPORARY CI probe v3 — deleted before merge. */
class TmpCiProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_probe_isp_exception(): void
    {
        $admin = User::query()->create([
            'tenant_id' => 1, 'name' => 'Probe Admin', 'email' => 'probe-admin@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
        $resp = $this->actingAs($admin)->get('/portal/isp');
        $ex = $resp->exception;
        $this->fail('ISP '.$resp->status().' '.($ex ? get_class($ex).':'.$ex->getMessage().' @'.basename((string) $ex->getFile()).':'.$ex->getLine() : 'no-exception'));
    }

    public function test_probe_client_sections(): void
    {
        $client = User::query()->create([
            'tenant_id' => 1, 'name' => 'Probe Client', 'email' => 'probe-client@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $parts = [];
        foreach (['/portal/orders', '/portal/quotes', '/portal/downloads'] as $url) {
            $resp = $this->actingAs($client)->get($url);
            $body = (string) $resp->getContent();
            preg_match('/\[SEC=[^\]]*\]/', $body, $m1);
            preg_match('/\[SEC-END=[^\]]*\]/', $body, $m2);
            $flags = [];
            foreach (['Provider setup is explicit' => 'ELSE', 'BR-BILLING-OK' => 'bil', 'BR-DOWNLOADS-OK' => 'dl', 'Status history' => 'hist', 'Build the agreed' => 'quo'] as $needle => $flag) {
                if (str_contains($body, $needle)) { $flags[] = $flag; }
            }
            $ex = $resp->exception;
            $parts[] = $url.'=>'.$resp->status().' '.($m1[0] ?? '-').' '.($m2[0] ?? '-').' ['.implode(',', $flags).']'.($ex ? ' EX:'.get_class($ex).':'.$ex->getMessage() : '');
        }
        $this->fail('CLI '.implode(' | ', $parts));
    }
}
