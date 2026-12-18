<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * TEMPORARY diagnostic for section-page rendering triage.
 * Delete once /portal/hosting and /projects content rendering is confirmed fixed.
 */
class TempSectionRenderDiagnosticTest extends TestCase
{
    use RefreshDatabase;

    private function describe(TestResponse $r): string
    {
        $content = (string) $r->getContent();
        $title = preg_match('/<title>(.*?)<\/title>/s', $content, $m) ? trim($m[1]) : 'NO-TITLE';
        $h1 = preg_match('/<h1[^>]*>(.*?)<\/h1>/s', $content, $m) ? trim(preg_replace('/\s+/', ' ', strip_tags($m[1]))) : 'NO-H1';
        $main = preg_match('/<main[^>]*>(.*)<\/main>/s', $content, $m) ? $m[1] : 'NO-MAIN';
        $viewData = 'n/a';
        try {
            $picked = array_intersect_key($r->viewData(), array_flip([
                'section', 'title', 'active', 'hostingTab', 'ispIntegrationUnavailable', 'seoProviderEnabled',
                'projectMilestones', 'briefs', 'projectPackages', 'hostingPackages',
            ]));
            $encoded = [];
            foreach ($picked as $k => $v) {
                $encoded[$k] = is_object($v) && method_exists($v, 'count')
                    ? 'obj:'.get_class($v).':count='.$v->count()
                    : (is_scalar($v) || is_null($v) ? var_export($v, true) : gettype($v));
            }
            $viewData = json_encode($encoded);
        } catch (\Throwable $e) {
            $viewData = 'ERR:'.get_class($e).':'.$e->getMessage();
        }
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($main)));
        $orig = $r->original;
        $viewPath = is_object($orig) && method_exists($orig, 'getPath')
            ? $orig->getPath()
            : (is_object($orig) ? get_class($orig) : gettype($orig));
        $compiled = 'compiled:none';
        $want = array(md5($viewPath), sha1($viewPath), md5(str_replace(base_path().'/', '', $viewPath)));
        $fileList = [];
        $identity = [];
        foreach (glob(storage_path('framework/views/*.php')) ?: [] as $cv) {
            $src = (string) @file_get_contents($cv);
            $bn = basename($cv, '.php');
            if (in_array($bn, $want, true)) {
                $identity[] = $bn.'=SIZE:'.strlen($src).':env'.substr_count($src, '$__env').':atif'.substr_count($src, '@if(').':phpif'.substr_count($src, '<?php if($section').':elseifphp'.substr_count($src, 'elseif($section').':rawelseif'.substr_count($src, '@elseif($section').':head='.json_encode(substr($src, 0, 220));
            }
            $fileList[] = $bn.':'.strlen($src).':'.(strpos($src, '<?php') !== false ? 'p' : 'R').':'.substr_count($src, '$section===');
            if (strpos($src, '<?php') !== false && strpos($src, "\$section==='hosting'") !== false && $compiled === 'compiled:none') {
                $hp = strpos($src, "\$section==='hosting'");
                $etcs = [];
                $off = 0;
                while (($q = strpos($src, 'elseif($section', $off)) !== false && count($etcs) < 10) {
                    $etcs[] = json_encode(substr($src, max(0, $q - 22), 60));
                    $off = $q + 5;
                }
                $firstRawIf = strpos($src, '@if(');
                $transition = $firstRawIf === false ? 'none' : json_encode(substr($src, max(0, $firstRawIf - 130), 240));
                $bp = strpos($src, '<?php($contactBrand');
                if ($bp === false) { $bp = strpos($src, '@php($contactBrand'); $tag = 'RAW'; } else { $tag = 'RESTORED'; }
                $around = $bp === false ? 'NO-BLOCK-ANCHOR' : $tag.' '.json_encode(substr($src, max(0, $bp - 150), 400));
                $cpath = app('blade.compiler')->getCompiledPath($viewPath);
                $cpmeta = basename($cpath).(file_exists($cpath) ? ':exists' : ':MISSING')
                    .':mtime'.(@filemtime($cpath) ?: 0).':srcmtime'.(@filemtime($viewPath) ?: 0);
                $tail = json_encode(substr($src, -160));
                $residue = 'rawblock'.substr_count($src, 'raw_block').' atsignphp'.substr_count($src, '@php(')
                    .' atsignendif'.substr_count($src, '@endif').' endifphp'.substr_count($src, 'endif');
                $pageRaw = 'pageElse'.substr_count($content, '@elseif($section')
                    .' pagePhpOpen'.substr_count($content, '<?php(')
                    .' pageHost'.substr_count($content, "\$section==='hosting'")
                    .' pageRawBlock'.substr_count($content, '@__raw_block');
                $re = strpos($src, '@endif');
                $reCtx = $re === false ? 'NO-RAW-ENDIF' : json_encode(substr($src, max(0, $re - 200), 420));
                $lns = preg_split('/\r\n|\n|\r/', $src);
                $l295 = json_encode(array_slice($lns, 288, 14));
                $rawIfPos = strpos($src, '@if(');
                $rawIfCtx = $rawIfPos === false ? 'NO-RAW-IF' : json_encode(substr($src, max(0, $rawIfPos - 120), 300));
                $compiled = 'MATCH='.$bn.' '.$cpmeta.' '.$residue.' '.$pageRaw.' around='.$around.' tail='.$tail
                    .' reRaw='.$reCtx.' rawIf='.$rawIfCtx.' lines289_302='.$l295
                    .' env'.substr_count($src, '$__env').' phpif'.substr_count($src, '<?php if($section')
                    .' atif'.substr_count($src, '@if(').' elseifphp'.substr_count($src, 'elseif($section')
                    .' rawelseif'.substr_count($src, '@elseif($section')
                    .' nphp='.substr_count($src, '<?php').' nphpend='.substr_count($src, '?>')
                    .' etcs='.implode(' ~ ', $etcs)
                    .' firstRawIfCtx='.$transition;
            }
        }
        $compiled .= ' || identity='.json_encode($identity).' want='.json_encode($want)
            .' compiled_cfg='.config('view.compiled').' nfiles='.count($fileList);
        if ($compiled === 'compiled:none') {
            $compiled = 'NO-PHP-MATCH files='.json_encode($fileList);
        } else {
            $compiled .= ' || files='.json_encode($fileList);
        }
        $probes = [];
        foreach (['BR-SERVICES-OK','BR-PACKAGES-OK','BR-CONTACT-OK','PROJECTS-OK','HOSTING-OK','BR-ISP-OK','BR-DOMAINS-OK','BR-SUPPORT-OK','BR-SEO-OK','BR-BILLING-OK','BR-DEVELOPERS-OK','BR-ADMIN-OK','SEC-END=','Hosting workspace','Start a project brief'] as $p) {
            $probes[] = $p.(strpos($content, $p) !== false ? ':Y' : ':n');
        }
        $ex = 'none';
        try {
            $e = $r->baseResponse->exception ?? null;
            if ($e) {
                $ex = get_class($e).': '.substr((string) $e->getMessage(), 0, 500).' @ '.basename((string) $e->getFile()).':'.$e->getLine();
            }
        } catch (\Throwable $ee) {
            $ex = 'exprobe:'.get_class($ee);
        }
        return 'EX='.$ex.' status='.$r->getStatusCode()
            .' title=['.$title.'] h1=['.$h1.']'
            .' view='.$viewPath
            .' viewData='.$viewData
            .' fulllen='.strlen($content).' mainlen='.strlen($main)
            .' probes='.implode(',', $probes)
            .' maintext='.substr($text, 0, 350).' || '.$compiled;
    }

    public function test_diag_portal_hosting(): void
    {
        $client = User::query()->create([
            'tenant_id' => 1,
            'name' => 'Diag Hosting Client',
            'email' => 'diag-hosting@example.test',
            'password' => bcrypt('secret'),
            'role' => 'user',
        ]);
        $r = $this->actingAs($client)->get('/portal/hosting?tab=plans');
        $desc = $this->describe($r);
        $this->assertStringContainsString('HOSTING-OK:Y', $desc, $desc);
    }

    public function test_diag_projects(): void
    {
        $r = $this->get('/projects');
        $desc = $this->describe($r);
        $this->assertStringContainsString('PROJECTS-OK:Y', $desc, $desc);
    }
}
