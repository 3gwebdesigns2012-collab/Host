<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TEMPORARY CI probe v5 — deleted before merge. */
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
        $path = $ex ? (string) $ex->getFile() : '';
        $orig = $resp->original;
        $sec = 'notview';
        if (is_object($orig) && method_exists($orig, 'getData')) {
            $d = $orig->getData();
            $sec = isset($d['section']) ? var_export($d['section'], true) : 'nosectionkey';
        }
        $tail = '';
        if ($path !== '' && is_file($path)) {
            $lines = file($path);
            $n = $ex->getLine();
            $tail = ' @'.basename($path).':'.$n.' => '.trim(substr($lines[$n - 1] ?? '', 0, 120));
        }
        $this->fail('ISP ex='.($ex ? get_class($ex).':'.$ex->getMessage() : 'none').' sec='.$sec.$tail);
    }

    public function test_probe_orders_body(): void
    {
        $client = User::query()->create([
            'tenant_id' => 1, 'name' => 'Probe Client', 'email' => 'probe-client@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $resp = $this->actingAs($client)->get('/portal/orders');
        $body = (string) $resp->getContent();
        $b = strpos($body, '[SEC-END=');
        $tail = $b !== false ? substr($body, max(0, $b - 340), 340) : 'no-end';
        $marks = [];
        foreach (['BR-SERVICES-OK' => 'srv', 'BR-ISP-OK' => 'isp', 'BR-DOMAINS-OK' => 'dom', 'BR-SUPPORT-OK' => 'sup', 'BR-SEO-OK' => 'seo', 'BR-BILLING-OK' => 'bil', 'BR-DOWNLOADS-OK' => 'dl', 'BR-DEVELOPERS-OK' => 'dev', 'BR-ADMIN-OK' => 'adm', 'Provider setup is explicit' => 'ELSE', 'Status history' => 'hist', 'Open balance' => 'bal'] as $needle => $flag) {
            if (str_contains($body, $needle)) { $marks[] = $flag; }
        }
        $this->fail('ORD marks=['.implode(',', $marks).'] tail='.preg_replace('/\s+/', ' ', $tail));
    }
}
