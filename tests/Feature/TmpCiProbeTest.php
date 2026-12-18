<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TEMPORARY CI probe v9 — deleted before merge. Raw dump around the compile break. */
class TmpCiProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_probe_raw_dump(): void
    {
        $cf = '';
        foreach (glob(storage_path('framework/views/*.php')) ?: [] as $f) {
            if (str_contains((string) file_get_contents($f), 'BR-DOMAINS-OK')) {
                $cf = $f;
                break;
            }
        }
        $src = (string) file_get_contents($cf);
        $litClass = strpos($src, '@class(');
        $start = max(0, ($litClass ?: 104907) - 380);
        $dump = preg_replace('/\s+/', ' ', substr($src, $start, 780));
        $phpElif = [];
        $o = 0;
        while (($p = strpos($src, "<?php elseif(\$section===", $o)) !== false) {
            $phpElif[] = $p;
            $o = $p + 1;
        }
        $this->fail('ELIF='.json_encode($phpElif).' DUMP '.$dump);
    }
}
