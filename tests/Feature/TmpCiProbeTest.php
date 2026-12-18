<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TEMPORARY CI probe v4 — deleted before merge. */
class TmpCiProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_probe_compiled_view_line(): void
    {
        $admin = User::query()->create([
            'tenant_id' => 1, 'name' => 'Probe Admin', 'email' => 'probe-admin@example.test',
            'password' => bcrypt('secret'), 'role' => 'admin',
        ]);
        $resp = $this->actingAs($admin)->get('/portal/isp');
        $ex = $resp->exception;
        $file = $ex ? (string) $ex->getFile() : '';
        $line = $ex ? $ex->getLine() : 0;
        $ctx = 'nofile:'.$file;
        if ($file !== '' && is_file($file)) {
            $lines = file($file);
            $slice = [];
            for ($i = max(0, $line - 4); $i < min(count($lines), $line + 3); $i++) {
                $slice[] = ($i + 1).':'.trim(substr($lines[$i], 0, 150));
            }
            $ctx = implode(' || ', $slice);
        }
        $this->fail('CMP L'.$line.' '.$ctx);
    }

    public function test_probe_orders_body(): void
    {
        $client = User::query()->create([
            'tenant_id' => 1, 'name' => 'Probe Client', 'email' => 'probe-client@example.test',
            'password' => bcrypt('secret'), 'role' => 'user',
        ]);
        $resp = $this->actingAs($client)->get('/portal/orders');
        $body = (string) $resp->getContent();
        $a = strpos($body, '[SEC=');
        $b = strpos($body, '[SEC-END=');
        $mid = $a !== false && $b !== false && $b > $a ? substr($body, $a, min(430, $b - $a)) : 'no-mid a='.var_export($a, true).' b='.var_export($b, true);
        $this->fail('MID '.preg_replace('/\s+/', ' ', $mid));
    }
}
