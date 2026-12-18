<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TEMPORARY CI probe v7 — deleted before merge. */
class TmpCiProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_probe_literal_positions(): void
    {
        $cf = '';
        foreach (glob(storage_path('framework/views/*.php')) ?: [] as $f) {
            if (str_contains((string) file_get_contents($f), 'BR-DOMAINS-OK')) {
                $cf = $f;
                break;
            }
        }
        $src = (string) file_get_contents($cf);
        $samples = [];
        $offset = 0;
        for ($i = 0; $i < 4; $i++) {
            $pos = strpos($src, '@elseif', $offset);
            if ($pos === false) { break; }
            $samples[] = '#'.$i.'@'.$pos.':'.preg_replace('/\s+/', ' ', substr($src, max(0, $pos - 70), 150));
            $offset = $pos + 7;
        }
        $domPhp = strpos($src, "if(\$section==='domains')");
        $domCtx = $domPhp === false ? 'php-domains-if-NOT-found' : preg_replace('/\s+/', ' ', substr($src, max(0, $domPhp - 70), 170));
        $this->fail('LIT '.implode(' || ', $samples).' || DOM '.$domCtx);
    }

    public function test_probe_orders_literals(): void
    {
        $client = \App\Models\User::query()->where('email', 'probe-client2@example.test')->first();
        if (! $client) {
            $client = \App\Models\User::query()->create([
                'tenant_id' => 1, 'name' => 'Probe Client', 'email' => 'probe-client2@example.test',
                'password' => bcrypt('secret'), 'role' => 'user',
            ]);
        }
        $resp = $this->actingAs($client)->get('/portal/orders');
        $body = (string) $resp->getContent();
        $lit = substr_count($body, '@elseif');
        $litEnd = substr_count($body, '@endif');
        $first = '';
        $p = strpos($body, '@elseif');
        if ($p !== false) { $first = preg_replace('/\s+/', ' ', substr($body, max(0, $p - 60), 140)); }
        $this->fail('ORDLIT elseif='.$lit.' endif='.$litEnd.' first='.$first);
    }
}
