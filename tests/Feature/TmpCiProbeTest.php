<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TEMPORARY CI probe v8 — deleted before merge. */
class TmpCiProbeTest extends TestCase
{
    use RefreshDatabase;

    public function test_probe_compile_boundary(): void
    {
        $cf = '';
        foreach (glob(storage_path('framework/views/*.php')) ?: [] as $f) {
            if (str_contains((string) file_get_contents($f), 'BR-DOMAINS-OK')) {
                $cf = $f;
                break;
            }
        }
        $src = (string) file_get_contents($cf);

        $all = static function (string $hay, string $needle): array {
            $out = [];
            $o = 0;
            while (($p = strpos($hay, $needle, $o)) !== false) {
                $out[] = $p;
                $o = $p + 1;
            }
            return $out;
        };

        $phpChain = $all($src, "<?php if(\$section===");
        $litChain = $all($src, "@elseif(\$section===");
        $phpTab = $all($src, "<?php if(\$ispTabNow");
        $litTab = $all($src, '@if($ispTabNow');
        $phpClass = strpos($src, '<?php $attributes');
        $litClass = strpos($src, '@class(');
        $phpVerified = strpos($src, "<?php if(!auth()->user()->email_verified_at)");
        $ctx = '';
        $boundary = $litTab[0] ?? ($litChain[0] ?? 0);
        $ctx = preg_replace('/\s+/', ' ', substr($src, max(0, $boundary - 220), 460));
        $this->fail('phpChain='.json_encode($phpChain).' litChain='.json_encode($litChain)
            .' phpTab='.json_encode($phpTab).' litTab='.json_encode($litTab)
            .' phpClass='.var_export($phpClass, true).' litClass='.var_export($litClass, true)
            .' phpVerif='.var_export($phpVerified, true).' || BND '.$ctx);
    }
}
