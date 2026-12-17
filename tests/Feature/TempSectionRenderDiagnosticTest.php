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
        foreach (glob(storage_path('framework/views/*.php')) ?: [] as $cv) {
            $src = (string) @file_get_contents($cv);
            if (strpos($src, '$section===') !== false && strpos($src, 'Hosting workspace') !== false) {
                $conds = [];
                if (preg_match_all('/(?:el)?if\s*\(\$section\s*===\s*[^)]*\)/', $src, $cm)) {
                    $conds = $cm[0];
                }
                $hp = strpos($src, "\$section==='hosting'");
                $before = $hp !== false ? substr($src, max(0, $hp - 700), 700) : 'HOSTING-COND-NOT-FOUND';
                $compiled = 'before-hosting: '.str_replace("\n", ' ', $before)
                    .' || conds('.count($conds).')='.json_encode(array_slice($conds, 0, 24));
                break;
            }
        }
        $probes = [];
        foreach (['BR-SERVICES-OK','BR-PACKAGES-OK','BR-CONTACT-OK','PROJECTS-OK','HOSTING-OK','BR-ISP-OK','BR-DOMAINS-OK','BR-SUPPORT-OK','BR-SEO-OK','BR-BILLING-OK','BR-DEVELOPERS-OK','BR-ADMIN-OK','SEC-END=','Hosting workspace','Start a project brief'] as $p) {
            $probes[] = $p.(strpos($content, $p) !== false ? ':Y' : ':n');
        }
        return 'status='.$r->getStatusCode()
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
        $this->fail('DIAG-HOSTING '.$this->describe($r));
    }

    public function test_diag_projects(): void
    {
        $r = $this->get('/projects');
        $this->fail('DIAG-PROJECTS '.$this->describe($r));
    }
}
