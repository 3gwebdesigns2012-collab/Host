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
        $compiled = 'compiled:none';
        foreach (glob(storage_path('framework/views/*.php')) ?: [] as $cv) {
            $src = (string) @file_get_contents($cv);
            if (strpos($src, '$section===') !== false && strpos($src, 'Hosting workspace') !== false) {
                $p = strpos($src, '$section===');
                $compiled = 'compiled:'.basename($cv).' :: '.str_replace("\n", ' ', substr($src, max(0, $p - 60), 700));
                break;
            }
        }
        return 'status='.$r->getStatusCode()
            .' title=['.$title.'] h1=['.$h1.']'
            .' viewData='.$viewData
            .' mainlen='.strlen($main).' maintext='.substr($text, 0, 600).' '.$compiled;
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
