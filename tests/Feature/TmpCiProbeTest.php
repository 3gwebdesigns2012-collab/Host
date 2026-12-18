<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TEMPORARY CI probe v6 — deleted before merge. Dumps the compiled section view structure. */
class TmpCiProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_probe_compiled_structure(): void
    {
        $cf = '';
        foreach (glob(storage_path('framework/views/*.php')) ?: [] as $f) {
            if (str_contains((string) file_get_contents($f), 'BR-DOMAINS-OK')) {
                $cf = $f;
                break;
            }
        }
        if ($cf === '') {
            $this->fail('NO compiled view found; count='.count(glob(storage_path('framework/views/*.php')) ?: []));
        }
        $src = (string) file_get_contents($cf);
        $summary = 'file='.basename($cf).' len='.strlen($src)
            .' elseifLit='.substr_count($src, '@elseif').' phpElseif='.substr_count($src, 'elseif(')
            .' endifLit='.substr_count($src, '@endif').' phpEndif='.substr_count($src, 'endif;');
        $pos = strpos($src, "\$section==='services'");
        $ctx = $pos === false ? 'services-not-found' : preg_replace('/\s+/', ' ', substr($src, max(0, $pos - 60), 360));
        $this->fail('SUM '.$summary.' || CTX '.$ctx);
    }

    public function test_probe_compiled_tail(): void
    {
        $cf = '';
        foreach (glob(storage_path('framework/views/*.php')) ?: [] as $f) {
            if (str_contains((string) file_get_contents($f), 'BR-DOMAINS-OK')) {
                $cf = $f;
                break;
            }
        }
        $src = (string) file_get_contents($cf);
        $pos = strpos($src, '[SEC-END');
        $ctx = $pos === false ? 'sec-end-not-found' : preg_replace('/\s+/', ' ', substr($src, max(0, $pos - 300), 380));
        $this->fail('ENDCTX '.$ctx);
    }
}
