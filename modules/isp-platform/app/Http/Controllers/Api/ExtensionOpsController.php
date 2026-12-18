<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Extension\AiGateway;
use App\Services\Extension\InsightService;
use App\Services\Extension\ProductEvents;
use App\Services\Extension\SessionLifecycleService;
use App\Services\Extension\WebPush;
use App\Services\Notifications\Notifier;
use App\Services\Platform\AuditHashChain;
use App\Services\Platform\FeatureService;
use App\Services\Tenancy\ResellerTenantResolver;
use App\Support\MiniPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Console actions of the extended feature specification (sections AK-AM admin, AN-AQ reseller): every button on the
 * generated pages posts to /api/{admin|reseller}/ext/{action}. The action name selects a method; nothing is
 * dispatched by reflection. AI-backed actions (copy, translate, extract) ask App\Services\Extension\AiGateway and
 * fall back to a local generator that always answers - the page never blocks on a provider. High-impact actions
 * (macros, outages, threat imports, bulk disconnects, emergency stop) require a typed reason, refuse to run inside an
 * enforced change freeze (admin) and are written to the hash-chained audit log.
 */
final class ExtensionOpsController extends Controller
{
    private const ADMIN = ['ai/copy' => 'aiCopy', 'ai/translate' => 'aiTranslate', 'ai/extract' => 'aiExtract', 'insights/briefing' => 'narrate', 'compliance-packs/apply' => 'complianceApply', 'regional-outages/notify' => 'outageNotify',
        'leak-cases/resolve' => 'leakResolve', 'ai/feedback' => 'aiFeedback', 'macros/run' => 'runMacro', 'incidents/status' => 'incidentUpdate', 'bulk-imports/preview' => 'bulkImport', 'bulk-imports/commit' => 'bulkImportCommit', 'exports' => 'exportRun',
        'query' => 'query', 'threat-feeds/import' => 'threatImport', 'compliance-reports/run' => 'complianceReport', 'scim/token' => 'scimToken', 'changelog/generate' => 'changelogGenerate', 'board-pack' => 'boardPack', 'board-pack/pdf' => 'boardPackPdf'];
    private const ADMIN_GET = ['insights/briefing' => 1, 'board-pack' => 1, 'board-pack/pdf' => 1, 'exports/download' => 1];
    private const RESELLER = ['ai/copy' => 'resCopy', 'ai/translate' => 'resTranslate', 'promo-images/render' => 'promoImage', 'voice-messages/render' => 'voiceRender', 'ai/extract' => 'receiptExtract', 'winback-sequences/run' => 'winbackRun', 'push/send' => 'pushSend',
        'qr/poster' => 'qrPoster', 'qr/portal.svg' => 'qrSvg', 'bulk/run' => 'bulkRun', 'bulk/disconnect' => 'bulkDisconnect', 'digests/send' => 'digestSend', 'reports/run' => 'reportRun', 'trash/restore' => 'trashRestore', 'import/preview' => 'importPreview', 'import/commit' => 'importCommit',
        'emergency-stop' => 'emergencyToggle', 'investor-links' => 'investorCreate', 'day-snapshots/close' => 'snapshotClose', 'agent-sales' => 'agentSale', 'investor-packs' => 'packGenerate', 'business-plans' => 'planGenerate', 'lender-statements' => 'statementGenerate', 'tax-schedule' => 'taxSchedule', 'search' => 'search', 'files' => 'fileDownload', 'undo' => 'undoLast', 'qr/router.svg' => 'qrRouterSvg'];
    private const RESELLER_GET = ['qr/portal.svg' => 1, 'qr/router.svg' => 1, 'search' => 1, 'files' => 1, 'undo' => 1];
    private const ALLOWED_TABLES = ['resellers', 'isp_clients', 'internet_packages', 'isp_routers', 'billing_payments', 'client_sessions', 'audit_events', 'refunds', 'platform_invoices', 'support_tickets', 'sms_logs', 'coupon_codes', 'vouchers', 'ip_bans', 'webhook_events', 'notifications', 'reseller_members', 'users', 'sales_points', 'maintenance_windows', 'speed_tests', 'portal_page_views', 'ab_tests', 'tax_rules', 'currency_rates', 'mac_allowlist', 'privacy_requests', 'failed_jobs', 'jobs'];
    private const REPORTS = ['resellers' => ['resellers', ['id', 'name', 'email', 'phone', 'status', 'created_at'], 'reseller_id', null], 'payments' => ['billing_payments', ['id', 'reseller_id', 'reference', 'provider', 'amount_minor', 'currency', 'status', 'created_at'], 'reseller_id', 'created_at'],
        'sessions' => ['client_sessions', ['id', 'reseller_id', 'isp_client_id', 'status', 'paid_until', 'bytes_in', 'bytes_out', 'ended_reason', 'created_at'], 'reseller_id', 'created_at'], 'clients' => ['isp_clients', ['id', 'reseller_id', 'name', 'phone', 'email', 'status', 'created_at'], 'reseller_id', 'created_at'],
        'audit' => ['audit_events', ['id', 'reseller_id', 'actor_id', 'event', 'subject_type', 'subject_id', 'ip_address', 'created_at'], 'reseller_id', 'created_at'], 'tax' => ['billing_payments', ['id', 'reseller_id', 'reference', 'amount_minor', 'currency', 'status', 'created_at'], 'reseller_id', 'created_at']];
    private const ENTITY_TABLES = ['clients' => 'isp_clients', 'packages' => 'internet_packages', 'routers' => 'isp_routers', 'sessions' => 'client_sessions'];

    // ---------------------------------------------------------------------------------------------- dispatch
    public function adminGet(Request $request, string $action) { return $this->dispatch($request, $action, self::ADMIN, self::ADMIN_GET, 'admin'); }
    public function adminPost(Request $request, string $action) { return $this->dispatch($request, $action, self::ADMIN, [], 'admin'); }
    public function resellerGet(Request $request, string $action) { return $this->dispatch($request, $action, self::RESELLER, self::RESELLER_GET, 'reseller'); }
    public function resellerPost(Request $request, string $action) { return $this->dispatch($request, $action, self::RESELLER, [], 'reseller'); }
    public function resellerPut(Request $request, string $action) { return $this->dispatch($request, $action, self::RESELLER, [], 'reseller'); }
    public function resellerDelete(Request $request, string $action) { return $this->dispatch($request, $action, self::RESELLER, [], 'reseller'); }

    private function dispatch(Request $request, string $action, array $map, array $gets, string $portal)
    {
        $action = trim($action, '/');
        if ($action === 'exports/download' || str_starts_with($action, 'exports/download/')) { return $this->exportDownload($request, substr($action, strlen('exports/download/')) ?: (string) $request->query('token', '')); }
        if (str_starts_with($action, 'files/')) { return $this->fileDownload($request, $action); }
        abort_unless(isset($map[$action]), 404, 'Unknown action.');
        abort_if($request->method() === 'GET' && ! isset($gets[$action]), 405, 'Use POST for this action.');
        if ($portal === 'reseller') { $request->attributes->set('tenant', app(ResellerTenantResolver::class)->resolve($request)); }
        try { return $this->{$map[$action]}($request); }
        catch (\Illuminate\Validation\ValidationException | \Illuminate\Http\Exceptions\HttpResponseException | \Symfony\Component\HttpKernel\Exception\HttpException $e) { throw $e; }   // deliberate aborts (404/409/422) keep their status
        catch (\Throwable $e) { \Illuminate\Support\Facades\Log::warning('ext action failed: '.$portal.'/'.$action.' '.$e->getMessage()); return response()->json(['message' => 'The action did not complete: '.$e->getMessage()], 500); }
    }

    // ---------------------------------------------------------------------------------------------- helpers
    private function admin(Request $request): object { $u = $request->user(); abort_unless($u && in_array($u->role, ['main_admin', 'admin'], true), 403); return $u; }
    private function tenant(Request $request): int { return (int) $request->attributes->get('tenant'); }
    private function actor(Request $request): string { $u = $request->user(); return (string) ($u?->name ?? $u?->email ?? 'system'); }

    private function audit(Request $request, int $resellerId, string $event, string $subjectType, int|string $subjectId, array $meta = []): void
    {
        try { AuditHashChain::record(['reseller_id' => $resellerId ?: null, 'actor_id' => $request->user()?->id, 'event' => $event, 'subject_type' => $subjectType, 'subject_id' => (string) $subjectId, 'metadata' => json_encode($meta)]); } catch (\Throwable) {}
    }

    private function rule(string $table, int $resellerId): ?object { try { return DB::table($table)->where('reseller_id', $resellerId)->whereNull('deleted_at')->orderByDesc('id')->first(); } catch (\Throwable) { return null; } }

    private static function digits(string $phone): string { return preg_replace('/\D/', '', $phone) ?: ''; }

    /** Change freeze (AM.126): enforced freezes stop high-impact admin actions with the reason and window. */
    private function assertNotFrozen(Request $request, string $scope = 'all'): void
    {
        $freeze = DB::table('change_freezes')->whereNull('deleted_at')->where('enforced', true)->where('starts_at', '<=', now())->where(static fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->where(static fn ($q) => $q->whereNull('scope')->orWhere('scope', '')->orWhere('scope', 'all')->orWhere('scope', $scope))->orderByDesc('id')->first();
        if ($freeze) { abort(409, 'Change freeze in force: '.$freeze->title.($freeze->reason ? ' ('.$freeze->reason.')' : '').' until '.($freeze->ends_at ?? 'released').'. Release it on the Change freeze page first.'); }
    }

    private static function reason(Request $request, string $key = 'reason', int $min = 5): string
    {
        $reason = trim((string) $request->input($key, ''));
        abort_if(mb_strlen($reason) < $min, 422, 'Type the reason (at least '.$min.' characters) - it is stored with the action.');
        return mb_substr($reason, 0, 200);
    }

    /** Minimal CSV parser (quoted cells, CRLF). Returns list of assoc rows keyed by the header row (lower-cased, spaces -> _). */
    private static function csv(string $text): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text)); if ($text === '') { return []; }
        $lines = array_values(array_filter(explode("\n", $text), static fn ($l) => trim($l) !== '')); if (count($lines) < 2) { return []; }
        $parse = static function (string $line): array { $out = []; $cur = ''; $q = false; $n = strlen($line); for ($i = 0; $i < $n; $i++) { $ch = $line[$i]; if ($q) { if ($ch === '"' && ($i + 1 < $n && $line[$i + 1] === '"')) { $cur .= '"'; $i++; } elseif ($ch === '"') { $q = false; } else { $cur .= $ch; } } elseif ($ch === '"') { $q = true; } elseif ($ch === ',') { $out[] = trim($cur); $cur = ''; } else { $cur .= $ch; } } $out[] = trim($cur); return $out; };
        $head = array_map(static fn ($h) => strtolower(str_replace([' ', '-'], '_', trim((string) $h))), $parse(array_shift($lines)));
        $rows = []; foreach ($lines as $l) { $cells = $parse($l); $rows[] = array_intersect_key(array_combine($head, array_pad($cells, count($head), '')) ?: [], array_flip($head)); }
        return $rows;
    }

    /** Reseller from an import row: workspace + owner login (random password; the owner uses Forgot password to set it). */
    private static function createReseller(array $row, string $by): int
    {
        return DB::transaction(static function () use ($row, $by): int {
            $base = preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $row['name'])) ?? 'reseller'; $slug = trim($base, '-') ?: 'reseller'; $n = 1;
            while (DB::table('resellers')->where('slug', $slug)->exists()) { $slug = trim($base, '-').'-'.(++$n); }
            $rid = (int) DB::table('resellers')->insertGetId(['name' => mb_substr((string) $row['name'], 0, 120), 'slug' => $slug, 'status' => in_array($row['status'] ?? '', ['active', 'trial', 'suspended'], true) ? $row['status'] : 'trial', 'settings' => json_encode(array_filter(['phone' => $row['phone'] ?? null, 'imported_by' => $by])), 'created_at' => now(), 'updated_at' => now()]);
            $uid = (int) DB::table('users')->insertGetId(['name' => mb_substr((string) $row['name'], 0, 120), 'email' => mb_substr((string) $row['email'], 0, 190), 'phone' => isset($row['phone']) ? self::digits((string) $row['phone']) : null, 'role' => 'reseller', 'password' => \Illuminate\Support\Facades\Hash::make(\Illuminate\Support\Str::random(40)), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('reseller_members')->insert(['reseller_id' => $rid, 'user_id' => $uid, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);
            return $rid;
        });
    }

    private static function download(string $content, string $name, string $type): \Illuminate\Http\Response
    {
        return response($content, 200, ['Content-Type' => $type, 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'no-store']);
    }

    private static function csvFile(array $columns, array $rows): string
    {
        $esc = static fn ($v) => '"'.str_replace('"', '""', (string) ($v ?? '')).'"';
        $out = implode(',', array_map($esc, $columns))."\n";
        foreach ($rows as $r) { $out .= implode(',', array_map($esc, array_map(static fn ($c) => is_array($r) ? ($r[$c] ?? '') : ($r->{$c} ?? ''), $columns)))."\n"; }
        return $out;
    }

    private function store(string $dir, string $name, string $content): string
    {
        $path = $dir.'/'.$name; \Illuminate\Support\Facades\Storage::makeDirectory($dir); \Illuminate\Support\Facades\Storage::put($path, $content); return $path;
    }

    // ---------------------------------------------------------------------------------------------- AI: copy, translate, extract
    private function generateCopy(Request $request, string $feature, string $table, string $eventPrefix): \Illuminate\Http\JsonResponse
    {
        $rid = $feature === 'admin' ? 0 : $this->tenant($request);
        $d = $request->validate(['kind' => 'required|in:sms,email,whatsapp,promo,announcement,winback', 'brief' => 'required|string|min:4|max:600', 'tone' => 'nullable|in:friendly,formal,short', 'language' => 'nullable|string|max:8']);
        $tone = (string) ($d['tone'] ?? 'friendly'); $lang = (string) ($d['language'] ?? 'en'); $business = (string) ($rid ? DB::table('resellers')->where('id', $rid)->value('name') : (string) config('app.name'));
        $prompt = "Write one {$tone} ".strtoupper($d['kind'])." message for {$business} (a Kenyan Wi-Fi/hotspot provider) about: {$d['brief']}. Plain text, no hashtags, at most 300 characters, language {$lang}.";
        $ai = AiGateway::call($feature === 'admin' ? 'copy' : 'reseller_ai', $prompt);
        $local = self::localCopy($d['kind'], $tone, $business, $d['brief']);
        $draft = $ai['ok'] ? trim($ai['text']) : $local;
        $id = DB::table($table)->insertGetId(['reseller_id' => $rid ?: null, 'kind' => $d['kind'], 'brief' => mb_substr($d['brief'], 0, 600), 'tone' => $tone, 'language' => $lang, 'draft' => mb_substr($draft, 0, 2000), 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
        ProductEvents::track($rid ?: null, $feature, 'ai.copy', 'generate');
        return response()->json(['id' => $id, 'draft' => $draft, 'alternatives' => array_values(array_unique(array_filter([$local, self::localCopy($d['kind'], $tone === 'short' ? 'friendly' : 'short', $business, $d['brief'])]))), 'explain' => AiGateway::explain($ai), 'message' => 'Draft saved for review. Edit it in the list before sending.'], 201);
    }

    private static function localCopy(string $kind, string $tone, string $business, string $brief): string
    {
        $brief = rtrim($brief, '. ');
        return match ($tone) {
            'formal' => match ($kind) { 'email' => "Dear customer,\n\n{$brief}.\n\n{$business} - keeping you connected.", 'whatsapp', 'sms' => "{$business}: {$brief}. Reply STOP to opt out.", 'winback' => "We miss you at {$business}. {$brief}. Your next bundle is one tap away.", default => "Notice from {$business}: {$brief}." },
            'short' => mb_substr("{$brief}. {$business}.", 0, 160),
            default => match ($kind) { 'email' => "Hi!\n\n{$brief}.\n\nThanks for choosing {$business}.", 'whatsapp' => "Hi! {$brief}. Any questions, just reply here. - {$business}", 'sms' => "{$business}: {$brief}. Dial *384*# or open the portal to get started.", 'promo' => "🔥 {$brief}! Grab yours on the portal today - {$business}.", 'announcement' => "Heads up from {$business}: {$brief}.", 'winback' => "It's been a while! {$brief}. Come back and get connected in seconds - {$business}.", default => "{$business}: {$brief}." },
        };
    }

    public function aiCopy(Request $request) { return $this->generateCopy($request, 'admin', 'copy_drafts', 'admin'); }
    public function resCopy(Request $request) { return $this->generateCopy($request, 'reseller', 'reseller_copy_drafts', 'reseller'); }

    private function translate(Request $request, string $table, string $feature): \Illuminate\Http\JsonResponse
    {
        $rid = $feature === 'admin' ? 0 : $this->tenant($request);
        $d = $request->validate(['text' => 'required|string|min:2|max:2000', 'target' => 'required|in:sw,en,fr,es,de,ar']);
        $names = ['sw' => 'Kiswahili', 'en' => 'English', 'fr' => 'French', 'es' => 'Spanish', 'de' => 'German', 'ar' => 'Arabic'];
        $memory = DB::table($table)->whereNull('deleted_at')->where('target_language', $d['target'])->where('source_text', $d['text'])->orderByDesc('id')->first();
        if ($memory) { return response()->json(['translated' => (string) $memory->target_text, 'explain' => 'Reused an accepted translation from your memory.', 'remembered' => true]); }
        $ai = AiGateway::call($feature === 'admin' ? 'translate' : 'reseller_ai', "Translate to {$names[$d['target']]}. Output only the translation, keep placeholders like {{name}} unchanged.\n\n".$d['text']);
        if (! $ai['ok']) { return response()->json(['translated' => null, 'explain' => AiGateway::explain($ai).' Translation is unavailable right now.'], 200); }
        $text = trim($ai['text']);
        $id = DB::table($table)->insertGetId(($feature === 'reseller' ? ['reseller_id' => $rid] : []) + ['source_language' => 'en', 'target_language' => $d['target'], 'source_text' => mb_substr($d['text'], 0, 2000), 'target_text' => mb_substr($text, 0, 2000), 'provider' => $ai['provider'], 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['id' => $id, 'translated' => $text, 'explain' => AiGateway::explain($ai), 'remembered' => true], 201);
    }

    public function aiTranslate(Request $request) { return $this->translate($request, 'translation_memory', 'admin'); }
    public function resTranslate(Request $request) { return $this->translate($request, 'reseller_translation_memory', 'reseller'); }

    /** Field extraction from pasted text: local regexes always run; a provider (when configured) adds fields. */
    private function extract(Request $request, string $documentType, string $text): array
    {
        $fields = ['document_type' => $documentType, 'chars' => mb_strlen($text)];
        if (preg_match('/\b(?:name|jina)\s*[:\-]\s*([A-Za-z .\'-]{3,60})/i', $text, $m)) { $fields['name'] = trim($m[1]); }
        if (preg_match('/\b(?:id|id no|id number|namba)\s*[:\-]?\s*(\d{6,9})\b/i', $text, $m)) { $fields['id_number'] = $m[1]; }
        if (preg_match_all('/\b(\d{1,2}[\/.-]\d{1,2}[\/.-]\d{2,4})\b/', $text, $m)) { $fields['dates'] = array_slice(array_unique($m[1]), 0, 3); }
        if (preg_match('/\b(KSh|KES|Ksh)?\s*(\d{1,3}(?:,\d{3})*(?:\.\d{2})|\d+(?:\.\d{2})?)\b/', $text, $m)) { $fields['first_amount'] = (float) str_replace(',', '', $m[2]); }
        if (preg_match('/(?:total|jumla|amount paid|balance)\D{0,10}(KSh|KES|Ksh)?\s*(\d{1,3}(?:,\d{3})*(?:\.\d{2})?)/i', $text, $m)) { $fields['total'] = (float) str_replace(',', '', $m[2]); $fields['currency'] = strtoupper($m[1] ?: 'KES') === 'KES' ? 'KES' : 'KES'; }
        if (preg_match('/\b(INV|INV-|INVOICE|RECEIPT|RCT)[- ]?(\w{3,12})/i', $text, $m)) { $fields['reference'] = strtoupper($m[1]).'-'.$m[2]; }
        if (preg_match('/\b(?:MPesa|M-Pesa)\b.*?\b([A-Z0-9]{6,12})\b/i', $text, $m)) { $fields['mpesa_code'] = $m[1]; }
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $text) ?: [])));
        $fields['vendor'] = $lines[0] ?? null; $fields['line_count'] = count($lines);
        $ai = AiGateway::call('extract', "Extract fields from this {$documentType} as strict JSON with keys: name, id_number, date, amount, currency, vendor, reference. Only keys present in the text.\n\n".mb_substr($text, 0, 3000));
        if ($ai['ok']) { $j = json_decode($ai['text'], true); if (is_array($j)) { foreach ($j as $k => $v) { if (is_scalar($v) && $v !== '' && $v !== null) { $fields['ai_'.$k] = $v; } } } }
        $fields['_explain'] = AiGateway::explain($ai);
        return $fields;
    }

    public function aiExtract(Request $request)
    {
        $this->admin($request);
        $d = $request->validate(['document_type' => 'required|in:kyc_id,receipt,invoice', 'text' => 'required|string|min:10|max:8000', 'reseller_id' => 'nullable|integer']);
        if (! empty($d['reseller_id'])) { abort_unless(DB::table('resellers')->where('id', $d['reseller_id'])->exists(), 404); }
        $fields = $this->extract($request, $d['document_type'], $d['text']); $explain = $fields['_explain']; unset($fields['_explain']);
        $id = DB::table('kyc_extractions')->insertGetId(['reseller_id' => $d['reseller_id'] ?? null, 'document_type' => $d['document_type'], 'file_name' => 'pasted-text-'.now()->format('Ymd-His'), 'extracted_fields' => json_encode($fields), 'status' => 'pending_review', 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($request, (int) ($d['reseller_id'] ?? 0), 'admin.ai_extract', 'kyc_extraction', $id, ['document_type' => $d['document_type']]);
        return response()->json(['id' => $id, 'fields' => $fields, 'status' => 'pending_review', 'explain' => $explain, 'message' => 'Nothing was written to a profile. Confirm the fields on the review queue.'], 201);
    }

    public function receiptExtract(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['text' => 'required|string|min:10|max:8000']);
        $f = $this->extract($request, 'receipt', $d['text']); $explain = $f['_explain']; unset($f['_explain']);
        $amountMinor = isset($f['total']) ? (int) round($f['total'] * 100) : (isset($f['first_amount']) ? (int) round($f['first_amount'] * 100) : null);
        $date = isset($f['dates'][0]) ? \Illuminate\Support\Carbon::parse($f['dates'][0]) : now();
        $id = DB::table('expense_receipts')->insertGetId(['reseller_id' => $rid, 'vendor' => mb_substr((string) ($f['vendor'] ?? 'Unknown vendor'), 0, 120), 'file_name' => 'pasted-text-'.now()->format('Ymd-His'), 'amount_minor' => $amountMinor, 'currency' => 'KES', 'expense_date' => $date, 'category' => 'other', 'status' => 'pending_review', 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($request, $rid, 'reseller.receipt_extracted', 'expense_receipt', $id, ['fields' => $f]);
        return response()->json(['id' => $id, 'fields' => $f, 'amount_minor' => $amountMinor, 'status' => 'pending_review', 'explain' => $explain, 'message' => 'Saved to the review queue. Confirm the amount and category before it counts as an expense.'], 201);
    }

    // ---------------------------------------------------------------------------------------------- admin intelligence (AK)
    /** Narrate the briefing (AK.97): plain-text script for the browser's speech engine; voice/rate from AI narration settings. */
    public function narrate(Request $request)
    {
        $this->admin($request);
        $settings = DB::table('ai_narration_settings')->whereNull('deleted_at')->orderByDesc('id')->first();
        $doc = InsightService::get('briefing', (int) $request->query('tenant', 0), 'admin', []);
        $script = $doc['summary'];
        foreach (($doc['tiles'] ?? []) as $t) { $script .= ' '.$t['label'].': '.($t['value'] ?? ''); }
        foreach (array_slice($doc['suggestions'] ?? [], 0, 3) as $i => $s) { $script .= ' Suggestion '.($i + 1).': '.($s['text'] ?? $s['title'] ?? ''); }
        ProductEvents::track(null, 'admin', 'ai.narration', 'narrate');
        return response()->json(['text' => trim($script), 'voice' => (string) ($settings?->voice ?? 'default'), 'rate' => (float) ($settings?->rate ?? 1), 'auto_play' => (bool) ($settings?->auto_play ?? false), 'status' => $doc['status']]);
    }

    public function complianceApply(Request $request)
    {
        $this->admin($request); $this->assertNotFrozen($request, 'compliance');
        $d = $request->validate(['pack_id' => 'required|integer', 'reseller_id' => 'required|integer']);
        $pack = DB::table('compliance_packs')->where('id', $d['pack_id'])->whereNull('deleted_at')->first(); abort_unless($pack && $pack->enabled, 404, 'Unknown compliance pack.');
        abort_unless(DB::table('resellers')->where('id', $d['reseller_id'])->exists(), 404, 'Unknown reseller.');
        $obligations = json_decode((string) $pack->obligations, true) ?: array_filter(array_map('trim', preg_split('/\R/', (string) $pack->obligations) ?: []));
        $created = 0;
        foreach (array_slice($obligations, 0, 50) as $i => $o) {
            $line = is_array($o) ? (string) ($o['obligation'] ?? $o['title'] ?? json_encode($o)) : (string) $o; if (trim($line) === '') { continue; }
            DB::table('compliance_deadlines')->insert(['jurisdiction' => (string) $pack->jurisdiction, 'obligation' => mb_substr($line, 0, 255), 'due_at' => now()->addDays(30 + $i), 'frequency' => 'once', 'owner' => 'reseller #'.$d['reseller_id'].' / '.$this->actor($request), 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]); $created++;
        }
        $this->audit($request, (int) $d['reseller_id'], 'admin.compliance_pack_applied', 'reseller', (int) $d['reseller_id'], ['pack' => $pack->code, 'obligations' => $created]);
        return response()->json(['applied' => true, 'obligations' => $created, 'message' => $created.' obligation(s) added to the compliance calendar for this reseller.'], 201);
    }

    public function outageNotify(Request $request)
    {
        $this->admin($request); $this->assertNotFrozen($request, 'operations');
        $d = $request->validate(['outage_id' => 'required|integer']);
        $outage = DB::table('regional_outages')->where('id', $d['outage_id'])->whereNull('deleted_at')->first(); abort_unless($outage, 404);
        $region = (string) $outage->region;
        // Resellers tag their region in Settings (settings JSON); when none is tagged every active reseller is told (an outage notice is never silently dropped).
        $targets = array_values(array_unique(array_map('intval', DB::table('resellers')->whereIn('status', ['active', 'trial'])->where(static fn ($q) => $q->where('settings', 'like', '%"region":"'.$region.'"%')->orWhere('settings', 'like', '%"region": "'.$region.'"%'))->pluck('id')->all()
            ?: DB::table('resellers')->whereIn('status', ['active', 'trial'])->pluck('id')->all())));
        $sent = 0; $skipped = 0;
        foreach ($targets as $rid) {
            $r = FeatureService::notifyReseller($rid, 'warning', 'Service notice: '.$region, ($outage->summary ?: $outage->severity.' outage in '.$region).' - we are working on it and will update the status page.', '/status');
            $sent += $r > 0 ? 1 : 0; $skipped += $r > 0 ? 0 : 1;
        }
        DB::table('regional_outages')->where('id', $outage->id)->update(['updated_at' => now()]);
        $this->audit($request, 0, 'admin.outage_notified', 'regional_outage', (int) $outage->id, ['region' => $region, 'notified' => $sent]);
        return response()->json(['notified' => $sent, 'skipped' => $skipped, 'region' => $region, 'message' => $sent.' reseller inbox(es) updated; SMS goes out where a provider is configured.']);
    }

    public function leakResolve(Request $request)
    {
        $this->admin($request);
        $d = $request->validate(['id' => 'required|integer', 'status' => 'required|in:recovered,waived,false_positive', 'resolution' => 'nullable|string|max:200']);
        $case = DB::table('leak_cases')->where('id', $d['id'])->whereNull('deleted_at')->first(); abort_unless($case, 404);
        if ($d['status'] === 'waived') { abort_if(trim((string) ($d['resolution'] ?? '')) === '', 422, 'A waived leak needs a written resolution.'); }
        $resolution = trim((string) ($d['resolution'] ?? '')) !== '' ? $d['resolution'] : ucfirst(str_replace('_', ' ', $d['status'])).' by '.$this->actor($request);
        DB::table('leak_cases')->where('id', $case->id)->update(['status' => $d['status'], 'resolution' => mb_substr($resolution, 0, 200), 'updated_at' => now()]);
        $this->audit($request, (int) ($case->reseller_id ?? 0), 'admin.leak_resolved', 'leak_case', (int) $case->id, ['status' => $d['status'], 'amount_minor' => $case->amount_minor]);
        return response()->json(['resolved' => true, 'id' => (int) $case->id, 'status' => $d['status'], 'resolution' => $resolution]);
    }

    public function aiFeedback(Request $request)
    {
        $this->admin($request);
        $d = $request->validate(['feature' => 'required|string|max:80', 'suggestion_key' => 'required|string|max:160', 'verdict' => 'required|in:useful,not_useful,acted_on', 'comment' => 'nullable|string|max:500', 'subject' => 'nullable|string|max:120']);
        $id = DB::table('ai_suggestion_feedback')->insertGetId($d + ['created_at' => now(), 'updated_at' => now()]);
        return response()->json(['recorded' => true, 'id' => $id, 'message' => 'Thanks - suggestions you mark as not useful are shown less often.'], 201);
    }

    /** Run an admin macro (AM.117): steps run in order, the first failure stops. Steps: notify=<text>, announce=<text>, note=<text>, flag=<flag_key>:<on|off>, freeze=<minutes>:<title>. */
    public function runMacro(Request $request)
    {
        $this->admin($request); $this->assertNotFrozen($request, 'macros');
        $d = $request->validate(['macro_id' => 'required|integer', 'reseller_id' => 'nullable|integer', 'reason' => 'required|string|min:5|max:200']);
        $macro = DB::table('admin_macros')->where('id', $d['macro_id'])->whereNull('deleted_at')->first(); abort_unless($macro && $macro->enabled, 404, 'Unknown or disabled macro.');
        $rid = (int) ($d['reseller_id'] ?? 0); if ($rid > 0) { abort_unless(DB::table('resellers')->where('id', $rid)->exists(), 404); }
        $steps = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $macro->steps) ?: []), static fn ($s) => $s !== '' && ! str_starts_with($s, '#')));
        abort_if($steps === [], 422, 'This macro has no steps.');
        $results = []; $ok = true;
        foreach ($steps as $step) {
            [$verb, $arg] = array_pad(explode('=', $step, 2), 2, '');
            $r = match (strtolower(trim($verb))) {
                'notify' => $rid > 0 ? tap(['ok' => FeatureService::notifyReseller($rid, 'info', 'Notice from '.config('app.name'), $arg, '/dashboard') > 0], static fn (&$x) => $x['detail'] = 'reseller inbox') : ['ok' => false, 'detail' => 'notify needs a reseller'],
                'announce' => tap(['ok' => (bool) DB::table('platform_announcements')->insertGetId(['audience' => 'all', 'title' => mb_substr($arg, 0, 120), 'body' => mb_substr($arg, 0, 500), 'level' => 'info', 'published' => true, 'starts_at' => now(), 'ends_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()])], static fn (&$x) => $x['detail'] = 'announcement'),
                'note' => ['ok' => true, 'detail' => 'noted: '.$arg],
                'flag' => (static function () use (&$rid, $arg): array { [$key, $on] = array_pad(explode(':', $arg, 2), 2, 'on'); if ($rid <= 0) { return ['ok' => false, 'detail' => 'flag needs a reseller']; } $region = 'reseller:'.$rid; $row = DB::table('regional_feature_flags')->where('region', $region)->where('flag_key', trim($key))->whereNull('deleted_at')->orderByDesc('id')->first(); if ($row) { DB::table('regional_feature_flags')->where('id', $row->id)->update(['enabled' => $on !== 'off', 'updated_at' => now()]); } else { DB::table('regional_feature_flags')->insert(['region' => $region, 'flag_key' => trim($key), 'enabled' => $on !== 'off', 'created_at' => now(), 'updated_at' => now()]); } return ['ok' => true, 'detail' => 'flag '.$key.'='.($on !== 'off' ? 'on' : 'off')]; })(),
                'freeze' => (static function () use ($arg): array { [$minutes, $title] = array_pad(explode(':', $arg, 2), 2, 'Macro freeze'); DB::table('change_freezes')->insert(['title' => mb_substr($title, 0, 120), 'reason' => 'macro', 'starts_at' => now(), 'ends_at' => now()->addMinutes(max(5, min(1440, (int) $minutes))), 'scope' => 'all', 'enforced' => true, 'created_at' => now(), 'updated_at' => now()]); return ['ok' => true, 'detail' => 'freeze '.$minutes.' min']; })(),
                default => ['ok' => false, 'detail' => 'unknown step '.$step],
            };
            $results[] = ['step' => $step] + $r; if (! $r['ok']) { $ok = false; break; }
        }
        $this->audit($request, $rid, 'admin.macro_run', 'admin_macro', (int) $macro->id, ['reason' => $d['reason'], 'steps' => count($results), 'ok' => $ok]);
        return response()->json(['ran' => true, 'ok' => $ok, 'results' => $results, 'message' => $ok ? 'Every step ran.' : 'Stopped at the first failing step.'], $ok ? 200 : 409);
    }

    public function incidentUpdate(Request $request)
    {
        $this->admin($request);
        $d = $request->validate(['incident_id' => 'required|integer', 'action' => 'required|in:push,resolve', 'update' => 'nullable|string|max:500']);
        $inc = DB::table('platform_incidents')->where('id', $d['incident_id'])->whereNull('deleted_at')->first(); abort_unless($inc, 404);
        $updates = json_decode((string) ($inc->updates ?? '[]'), true) ?: [];
        if ($d['action'] === 'resolve') {
            $updates[] = ['at' => now()->toIso8601String(), 'text' => (string) ($d['update'] ?? 'Resolved by '.$this->actor($request))];
            DB::table('platform_incidents')->where('id', $inc->id)->update(['status' => 'resolved', 'resolved_at' => now(), 'updates' => json_encode($updates), 'updated_at' => now()]);
            DB::table('status_incidents')->where('title', $inc->title)->whereNull('resolved_at')->update(['status' => 'resolved', 'resolved_at' => now(), 'updates' => json_encode($updates), 'updated_at' => now()]);
        } else {
            $severityMap = ['sev1' => 'critical', 'sev2' => 'major', 'sev3' => 'minor', 'sev4' => 'minor'];
            $statusMap = ['declared' => 'investigating', 'investigating' => 'investigating', 'identified' => 'identified', 'monitoring' => 'monitoring', 'resolved' => 'resolved'];
            $updates[] = ['at' => now()->toIso8601String(), 'text' => (string) ($d['update'] ?? 'Update by '.$this->actor($request))];
            $row = ['title' => $inc->title, 'status' => $statusMap[$inc->status] ?? 'investigating', 'severity' => $severityMap[$inc->severity] ?? 'minor', 'service' => $inc->component, 'started_at' => $inc->created_at, 'updates' => json_encode($updates), 'updated_at' => now()];
            $existing = DB::table('status_incidents')->where('title', $inc->title)->orderByDesc('id')->first();
            if ($existing) { DB::table('status_incidents')->where('id', $existing->id)->update($row); $sid = (int) $existing->id; } else { $sid = (int) DB::table('status_incidents')->insertGetId($row + ['created_at' => now()]); }
            DB::table('platform_incidents')->where('id', $inc->id)->update(['updates' => json_encode($updates), 'updated_at' => now()]);
            $this->audit($request, 0, 'admin.incident_pushed', 'platform_incident', (int) $inc->id, ['status_incident' => $sid]);
            return response()->json(['pushed' => true, 'status_incident_id' => $sid, 'url' => url('/status')]);
        }
        $this->audit($request, 0, 'admin.incident_resolved', 'platform_incident', (int) $inc->id);
        return response()->json(['resolved' => true, 'id' => (int) $inc->id]);
    }

    // ---------------------------------------------------------------------------------------------- admin operations (AM)
    /** Import preview (AM.140): parse + validate, store the validated rows; nothing is written until bulk-imports/commit. */
    public function bulkImport(Request $request)
    {
        $this->admin($request);
        $d = $request->validate(['entity' => 'required|in:resellers,clients,packages', 'csv' => 'required|string|max:200000', 'reseller_id' => 'nullable|integer']);
        $rows = self::csv($d['csv']); abort_if($rows === [], 422, 'Paste a header row and at least one data row.');
        abort_if(count($rows) > 500, 422, 'At most 500 rows per import.');
        $report = []; $ok = 0; $failed = 0; $clean = [];
        foreach ($rows as $i => $row) {
            $errors = [];
            if ($d['entity'] === 'resellers') { if (trim((string) ($row['name'] ?? '')) === '') { $errors[] = 'name required'; } if (! filter_var((string) ($row['email'] ?? ''), FILTER_VALIDATE_EMAIL)) { $errors[] = 'valid email required'; } if (DB::table('users')->where('email', $row['email'] ?? '')->exists()) { $errors[] = 'email already registered'; } }
            elseif ($d['entity'] === 'clients') { $rid = (int) ($row['reseller_id'] ?? $d['reseller_id'] ?? 0); if (! DB::table('resellers')->where('id', $rid)->exists()) { $errors[] = 'unknown reseller_id'; } if (strlen(self::digits((string) ($row['phone'] ?? ''))) < 9) { $errors[] = 'phone (9+ digits) required'; } }
            else { $rid = (int) ($row['reseller_id'] ?? $d['reseller_id'] ?? 0); if (! DB::table('resellers')->where('id', $rid)->exists()) { $errors[] = 'unknown reseller_id'; } if (trim((string) ($row['name'] ?? '')) === '') { $errors[] = 'name required'; } if (! is_numeric($row['price_minor'] ?? null) || (int) $row['price_minor'] <= 0) { $errors[] = 'price_minor (minor units) required'; } if (! is_numeric($row['speed_mbps'] ?? null) || ! is_numeric($row['validity_minutes'] ?? null)) { $errors[] = 'speed_mbps and validity_minutes required'; } }
            if ($errors) { $failed++; $report[] = 'Row '.($i + 2).': '.implode('; ', $errors); } else { $ok++; $clean[] = $row; }
        }
        $id = DB::table('bulk_imports_admin')->insertGetId(['entity' => $d['entity'], 'file_name' => 'pasted-'.now()->format('Ymd-His').'.csv', 'rows_total' => count($rows), 'rows_ok' => $ok, 'rows_failed' => $failed, 'status' => 'previewed', 'report' => json_encode(['errors' => array_slice($report, 0, 50), 'rows' => $clean, 'reseller_id' => $d['reseller_id'] ?? null]), 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['preview_id' => $id, 'rows_total' => count($rows), 'rows_ok' => $ok, 'rows_failed' => $failed, 'errors' => array_slice($report, 0, 50), 'message' => $failed === 0 ? 'All rows validate. Commit from the list below to write them.' : 'Fix the listed rows and preview again, or commit the valid rows only.'], 201);
    }

    public function bulkImportCommit(Request $request)
    {
        $this->admin($request); $this->assertNotFrozen($request, 'imports');
        $d = $request->validate(['id' => 'required|integer']);
        $job = DB::table('bulk_imports_admin')->where('id', $d['id'])->whereNull('deleted_at')->first(); abort_unless($job && $job->status === 'previewed', 409, 'This preview was already committed.');
        $data = json_decode((string) $job->report, true) ?: []; $written = 0; $errors = [];
        foreach (($data['rows'] ?? []) as $i => $row) {
            try {
                if ($job->entity === 'resellers') { self::createReseller($row, $this->actor($request)); }
                elseif ($job->entity === 'clients') { $rid = (int) ($row['reseller_id'] ?? $data['reseller_id'] ?? 0); if (DB::table('isp_clients')->where('reseller_id', $rid)->where('phone', 'like', '%'.substr(self::digits((string) $row['phone']), -9))->exists()) { throw new \RuntimeException('duplicate phone'); } DB::table('isp_clients')->insert(['reseller_id' => $rid, 'name' => mb_substr((string) ($row['name'] ?? ''), 0, 160) ?: 'Customer', 'phone' => self::digits((string) $row['phone']), 'email' => ! empty($row['email']) ? $row['email'] : null, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]); }
                else { $rid = (int) ($row['reseller_id'] ?? $data['reseller_id'] ?? 0); DB::table('internet_packages')->insert(['reseller_id' => $rid, 'name' => mb_substr((string) $row['name'], 0, 120), 'speed_mbps' => (int) $row['speed_mbps'], 'price_minor' => (int) $row['price_minor'], 'currency' => strtoupper((string) ($row['currency'] ?? 'KES')), 'validity_minutes' => (int) $row['validity_minutes'], 'data_cap_mb' => isset($row['data_cap_mb']) && $row['data_cap_mb'] !== '' ? (int) $row['data_cap_mb'] : null, 'enabled' => (bool) ($row['enabled'] ?? true), 'created_at' => now(), 'updated_at' => now()]); }
                $written++;
            } catch (\Throwable $e) { $errors[] = 'Row '.($i + 2).': '.$e->getMessage(); }
        }
        DB::table('bulk_imports_admin')->where('id', $job->id)->update(['status' => 'committed', 'rows_ok' => $written, 'report' => json_encode(['errors' => $errors] + $data), 'updated_at' => now()]);
        $this->audit($request, 0, 'admin.bulk_import_committed', 'bulk_import', (int) $job->id, ['entity' => $job->entity, 'written' => $written]);
        return response()->json(['committed' => true, 'written' => $written, 'errors' => $errors]);
    }

    /** Start (and finish) an export job (AM.141): bounded, allow-listed, token-protected download. */
    public function exportRun(Request $request)
    {
        $this->admin($request);
        $d = $request->validate(['report' => 'required|in:resellers,payments,sessions,clients,audit,tax', 'format' => 'required|in:csv,json', 'from' => 'nullable|date', 'to' => 'nullable|date', 'reseller_id' => 'nullable|integer', 'reason' => 'nullable|string|max:200']);
        [$table, $columns, $tenantCol, $dateCol] = self::REPORTS[$d['report']];
        $q = DB::table($table); if (in_array('deleted_at', Schema::getColumnListing($table), true)) { $q->whereNull('deleted_at'); }
        if (! empty($d['reseller_id']) && $tenantCol) { $q->where($tenantCol, (int) $d['reseller_id']); }
        if ($d['report'] === 'tax') { $q->where('status', 'succeeded'); }
        if ($dateCol) { if (! empty($d['from'])) { $q->where($dateCol, '>=', \Illuminate\Support\Carbon::parse($d['from'])->startOfDay()); } if (! empty($d['to'])) { $q->where($dateCol, '<=', \Illuminate\Support\Carbon::parse($d['to'])->endOfDay()); } }
        $rows = $q->orderByDesc('id')->limit(5000)->get($columns)->map(static fn ($r) => (array) $r)->all();
        $token = Str::lower(Str::random(32)); $ext = $d['format'];
        $content = $ext === 'csv' ? self::csvFile($columns, $rows) : json_encode(['report' => $d['report'], 'generated_at' => now()->toIso8601String(), 'rows' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $path = $this->store('exports', $token.'.'.$ext, $content);
        $id = DB::table('export_jobs')->insertGetId(['report' => $d['report'], 'format' => $ext, 'status' => 'done', 'row_count' => count($rows), 'download_token' => hash('sha256', $token), 'filters' => json_encode(['from' => $d['from'] ?? null, 'to' => $d['to'] ?? null, 'reseller_id' => $d['reseller_id'] ?? null]), 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($request, 0, 'admin.export_run', 'export_job', $id, ['report' => $d['report'], 'rows' => count($rows), 'reason' => $d['reason'] ?? null]);
        return response()->json(['id' => $id, 'rows' => count($rows), 'download_url' => '/api/admin/ext/exports/download/'.rawurlencode($token), 'expires' => 'Files are deleted after 24 hours.', 'message' => 'Export ready.'], 201);
    }

    private function exportDownload(Request $request, string $token): \Illuminate\Http\Response
    {
        $this->admin($request); $token = trim($token, '/'); abort_unless(preg_match('/^[A-Za-z0-9]{32}$/', $token) === 1, 404);
        $job = DB::table('export_jobs')->where('download_token', hash('sha256', $token))->whereNull('deleted_at')->first(); abort_unless($job, 404);
        $path = 'exports/'.$token.'.'.$job->format; abort_unless(\Illuminate\Support\Facades\Storage::exists($path), 410, 'This export has expired. Run it again.');
        return self::download((string) \Illuminate\Support\Facades\Storage::get($path), $job->report.'-'.now()->format('Ymd-His').'.'.$job->format, $job->format === 'csv' ? 'text/csv; charset=utf-8' : 'application/json');
    }

    /** Read-only SQL (AM.145 / AM.149 dbt models): SELECT only, allow-listed tables, 500 rows, audited. */
    public function query(Request $request)
    {
        $this->admin($request);
        $d = $request->validate(['sql' => 'required|string|max:4000', 'model_id' => 'nullable|integer']);
        $sql = trim($d['sql']); if (! empty($d['model_id'])) { $sql = trim((string) (DB::table('dbt_models')->where('id', $d['model_id'])->whereNull('deleted_at')->value('sql') ?: $sql)); }
        if (! preg_match('/^\s*(select|with)\b/i', $sql)) { abort(422, 'Only SELECT statements are allowed.'); }
        if (preg_match('/;\s*\S/', $sql) || preg_match('/\b(insert|update|delete|drop|alter|truncate|grant|create|replace|load_file|outfile|sleep|benchmark)\b/i', preg_replace('/\'(?:[^\']|\'\')*\'/', "''", $sql))) { abort(422, 'This statement is not allowed.'); }
        preg_match_all('/\b(?:from|join)\s+`?([a-z_][a-z0-9_]*)`?/i', $sql, $m);
        foreach (array_unique(array_map('strtolower', $m[1])) as $t) { if (! in_array($t, self::ALLOWED_TABLES, true) && ! preg_match('/^[a-z0-9_]+_ext$/', $t)) { abort(422, 'Table "'.$t.'" is not on the allow-list.'); } }
        $sql = rtrim($sql, "; \n\r"); $sql = preg_replace('/\blimit\s+\d+\s*$/i', '', $sql).' LIMIT 501';
        $rows = DB::select($sql); $over = count($rows) > 500; $rows = array_slice($rows, 0, 500);
        $columns = $rows === [] ? [] : array_keys((array) $rows[0]);
        $this->audit($request, 0, 'admin.query_run', 'query', 0, ['sql' => mb_substr($sql, 0, 500)]);
        return response()->json(['columns' => $columns, 'rows' => array_map(static fn ($r) => (array) $r, $rows), 'row_count' => count($rows), 'truncated' => $over, 'ms' => null]);
    }

    /** Import a threat list (AM.154): addresses become ip_bans with the feed as source; never bans private ranges. */
    public function threatImport(Request $request)
    {
        $this->admin($request); $this->assertNotFrozen($request, 'security');
        $d = $request->validate(['feed_id' => 'required|integer', 'list' => 'nullable|string|max:200000']);
        $feed = DB::table('threat_feeds')->where('id', $d['feed_id'])->whereNull('deleted_at')->first(); abort_unless($feed, 404);
        $text = (string) ($d['list'] ?? '');
        if (trim($text) === '') {
            abort_unless(filter_var((string) $feed->url, FILTER_VALIDATE_URL), 422, 'This feed has no URL; paste the list instead.');
            $res = Http::timeout(10)->get($feed->url); abort_unless($res->successful(), 502, 'The feed did not answer (HTTP '.$res->status().').'); $text = (string) $res->body();
        }
        $candidates = match ($feed->format) {
            'json' => array_map(static fn ($x) => (string) (is_array($x) ? ($x['ip'] ?? $x['ipv4'] ?? '') : $x), json_decode($text, true) ?: []),
            'csv' => array_map(static fn ($l) => trim(explode(',', $l)[0] ?? ''), array_slice(preg_split('/\R/', $text) ?: [], 1)),
            default => array_map('trim', preg_split('/[\s,]+/', $text) ?: []),
        };
        $added = 0; $skipped = 0;
        foreach (array_slice(array_filter(array_unique($candidates)), 0, 5000) as $c) {
            $c = trim($c); $ip = trim(explode('/', $c)[0]);
            $isCidr = preg_match('/^(\d{1,3}\.){3}\d{1,3}\/\d{1,2}$/', $c) === 1;
            if (! filter_var($ip, FILTER_VALIDATE_IP) || (! $isCidr && ! filter_var($c, FILTER_VALIDATE_IP))) { $skipped++; continue; }
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) { $skipped++; continue; }
            if (DB::table('ip_bans')->where('ip_address', $c)->exists()) { $skipped++; continue; }
            DB::table('ip_bans')->insert(['ip_address' => $c, 'reason' => mb_substr('Threat feed '.$feed->name, 0, 500), 'source' => 'feed', 'banned_by' => $request->user()->id, 'created_at' => now()]); $added++;
        }
        DB::table('threat_feeds')->where('id', $feed->id)->update(['last_import_at' => now(), 'updated_at' => now()]);
        $this->audit($request, 0, 'admin.threat_import', 'threat_feed', (int) $feed->id, ['added' => $added, 'skipped' => $skipped]);
        return response()->json(['added' => $added, 'skipped' => $skipped, 'message' => $added.' address(es) banned from '.$feed->name.'.']);
    }

    public function complianceReport(Request $request)
    {
        $this->admin($request);
        $d = $request->validate(['framework' => 'required|in:gdpr,dpa_ke,popia,ccpa,soc2', 'period' => 'required|string|max:20', 'recipients' => 'nullable|string|max:2000']);
        $frameworks = ['gdpr' => 'GDPR (EU)', 'dpa_ke' => 'Kenya Data Protection Act 2019', 'popia' => 'POPIA (ZA)', 'ccpa' => 'CCPA (CA)', 'soc2' => 'SOC 2'];
        $period = preg_match('/^\d{4}-\d{2}$/', $d['period']) ? $d['period'] : now()->format('Y-m'); [$y, $m] = array_map('intval', explode('-', $period));
        $openDsr = (int) DB::table('dsr_requests')->whereIn('status', ['received', 'in_progress'])->count();
        $dsrInPeriod = (int) DB::table('dsr_requests')->whereYear('created_at', $y)->whereMonth('created_at', $m)->count();
        $retention = (int) DB::table('data_retention_policies')->whereNull('deleted_at')->where('enabled', true)->count();
        $evidenceValid = (int) DB::table('compliance_evidence')->whereNull('deleted_at')->where('status', 'valid')->count();
        $evidenceExpired = (int) DB::table('compliance_evidence')->whereNull('deleted_at')->where('expires_at', '<', now())->count();
        $holds = (int) DB::table('legal_holds')->whereNull('deleted_at')->whereNull('released_at')->count();
        $audits = (int) DB::table('audit_events')->whereYear('created_at', $y)->whereMonth('created_at', $m)->count();
        $deadlinesOpen = (int) DB::table('compliance_deadlines')->whereNull('deleted_at')->where('status', 'open')->where('due_at', '<', now()->addDays(30))->count();
        $summary = "{$frameworks[$d['framework']]} report for {$period}: {$dsrInPeriod} data-subject request(s) received ({$openDsr} open), {$retention} retention policies active, {$evidenceValid} valid evidence items ({$evidenceExpired} expired), {$holds} legal hold(s), {$deadlinesOpen} obligation(s) due within 30 days, {$audits} audit events recorded.";
        $recipients = array_values(array_filter(array_map('trim', preg_split('/[\R,;]+/', (string) ($d['recipients'] ?? '')) ?: []), static fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
        $status = 'generated'; $mailed = 0;
        foreach (array_slice($recipients, 0, 10) as $to) { try { Mail::raw($summary."\n\nGenerated ".now()->toIso8601String().' from '.config('app.name').'.', static fn ($msg) => $msg->to($to)->subject($frameworks[$d['framework']].' compliance report - '.$period)); $mailed++; } catch (\Throwable) {} }
        if ($recipients !== []) { $status = $mailed > 0 ? 'sent' : 'generated'; }
        $id = DB::table('compliance_report_runs')->insertGetId(['framework' => $d['framework'], 'period' => $period, 'recipients' => json_encode($recipients), 'status' => $status, 'summary' => $summary, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($request, 0, 'admin.compliance_report', 'compliance_report_run', $id, ['framework' => $d['framework'], 'mailed' => $mailed]);
        return response()->json(['id' => $id, 'summary' => $summary, 'mailed' => $mailed, 'status' => $status, 'metrics' => compact('openDsr', 'dsrInPeriod', 'retention', 'evidenceValid', 'evidenceExpired', 'holds', 'audits', 'deadlinesOpen')], 201);
    }

    /** SCIM bearer token (AM.152): shown once, stored as a hash. */
    public function scimToken(Request $request)
    {
        $this->admin($request); $this->assertNotFrozen($request, 'security');
        $d = $request->validate(['directory_id' => 'required|integer']);
        $dir = DB::table('scim_directories')->where('id', $d['directory_id'])->whereNull('deleted_at')->first(); abort_unless($dir, 404);
        $token = 'scim_'.Str::random(40);
        DB::table('scim_directories')->where('id', $dir->id)->update(['token_hint' => '…'.substr($token, -4), 'token_hash' => hash('sha256', $token), 'updated_at' => now()]);
        $this->audit($request, 0, 'admin.scim_token_issued', 'scim_directory', (int) $dir->id);
        return response()->json(['token' => $token, 'base_url' => url('/api/scim/v2'), 'message' => 'Copy the token now - it is not shown again. Store it in the identity provider.'], 201);
    }

    public function changelogGenerate(Request $request)
    {
        $this->admin($request);
        $d = $request->validate(['version' => 'required|string|max:20', 'notes' => 'required|string|max:6000', 'title' => 'nullable|string|max:160']);
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $d['notes']) ?: []), static fn ($l) => $l !== ''));
        $ai = AiGateway::call('copy', "Rewrite these release notes as a customer-facing changelog: one line per item, grouped under 'New', 'Improved', 'Fixed', plain language.\n\n".implode("\n", array_slice($lines, 0, 60)));
        $entries = $ai['ok'] ? array_values(array_filter(array_map('trim', preg_split('/\R/', $ai['text']) ?: []))) : array_map(static fn ($l) => preg_replace('/^(feat|fix|chore|docs|refactor|perf)\s*[:\-]\s*/i', '', $l), $lines);
        $title = (string) ($d['title'] ?? ('Release '.$d['version']));
        $id = DB::table('changelogs_ext')->insertGetId(['version' => $d['version'], 'title' => $title, 'source' => $ai['ok'] ? 'provider:'.$ai['provider'] : 'manual', 'entries' => implode("\n", $entries), 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['id' => $id, 'version' => $d['version'], 'entries' => $entries, 'explain' => AiGateway::explain($ai), 'message' => 'Saved as a draft. Publish it from the list when ready.'], 201);
    }

    /** Board pack (AM.131): the month in numbers; JSON for the page, PDF for the pack. */
    private function boardPackData(): array
    {
        $since = now()->startOfMonth(); $prev = now()->subMonth()->startOfMonth();
        $sum = static fn ($from, $to) => (int) DB::table('billing_payments')->where('status', 'succeeded')->where('created_at', '>=', $from)->where('created_at', '<', $to)->sum('amount_minor');
        $count = static fn ($from, $to) => (int) DB::table('billing_payments')->where('status', 'succeeded')->where('created_at', '>=', $from)->where('created_at', '<', $to)->count();
        $top = DB::table('billing_payments')->selectRaw('reseller_id, SUM(amount_minor) as minor, COUNT(*) as payments')->where('status', 'succeeded')->where('created_at', '>=', $since)->groupBy('reseller_id')->orderByDesc('minor')->limit(10)->get()->map(static fn ($r) => ['reseller' => (string) DB::table('resellers')->where('id', $r->reseller_id)->value('name'), 'minor' => (int) $r->minor, 'payments' => (int) $r->payments])->all();
        return ['period' => $since->format('F Y'), 'kpi' => ['Takings (minor)' => $sum($since, now()), 'Previous month (minor)' => $sum($prev, $since), 'Payments' => $count($since, now()), 'Active resellers' => (int) DB::table('resellers')->where('status', 'active')->count(), 'New resellers' => (int) DB::table('resellers')->where('created_at', '>=', $since)->count(),
            'Active sessions' => (int) DB::table('client_sessions')->where('status', 'active')->where('paid_until', '>', now())->count(), 'Incidents' => (int) DB::table('platform_incidents')->where('created_at', '>=', $since)->count(), 'Refunds (minor)' => (int) DB::table('refunds')->where('status', 'processed')->where('created_at', '>=', $since)->sum('amount_minor'),
            'Open DSRs' => (int) DB::table('dsr_requests')->whereIn('status', ['received', 'in_progress'])->count(), 'Routers offline' => (int) DB::table('isp_routers')->where('enabled', true)->where('health', 'offline')->count()], 'top_resellers' => $top];
    }

    public function boardPack(Request $request)
    {
        $this->admin($request); $data = $this->boardPackData(); $data['pdf_url'] = '/api/admin/ext/board-pack/pdf';
        return response()->json($data);
    }

    public function boardPackPdf(Request $request)
    {
        $this->admin($request); $data = $this->boardPackData();
        $pdf = new MiniPdf(); $pdf->addPage(); $y = 40;
        $pdf->text(40, $y, 'Board pack - '.$data['period'], 18, 'F1', [0.03, 0.33, 0.91]); $y += 22;
        $pdf->text(40, $y, config('app.name').' - generated '.now()->format('j M Y H:i'), 9, 'F1', [0.4, 0.45, 0.55]); $y += 18;
        $pdf->line(40, $y, 555, $y, 0.6, [0.85, 0.88, 0.94]); $y += 16;
        foreach ($data['kpi'] as $label => $value) { $pdf->text(40, $y, $label, 10, 'F1'); $pdf->text(300, $y, number_format((int) $value), 10, 'F1', [0.03, 0.33, 0.91]); $y += 14; if ($y > 780) { $pdf->addPage(); $y = 40; } }
        $y += 8; $pdf->text(40, $y, 'Top resellers by takings', 12, 'F1'); $y += 14;
        foreach ($data['top_resellers'] as $i => $r) { $pdf->text(40, $y, ($i + 1).'. '.$r['reseller'], 10, 'F1'); $pdf->text(300, $y, number_format(intdiv($r['minor'], 100)).' / '.$r['payments'].' payments', 10, 'F1'); $y += 13; if ($y > 790) { $pdf->addPage(); $y = 40; } }
        $this->audit($request, 0, 'admin.board_pack', 'board_pack', 0, ['period' => $data['period']]);
        return response($pdf->render(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="board-pack-'.now()->format('Y-m').'.pdf"']);
    }

    // ---------------------------------------------------------------------------------------------- reseller AI (AN)
    public function promoImage(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['title' => 'required|string|max:80', 'subtitle' => 'nullable|string|max:120', 'package_id' => 'nullable|integer', 'cta' => 'nullable|string|max:40', 'palette' => 'nullable|in:sunset,ocean,forest,mono,brand', 'format' => 'nullable|in:square,story,banner']);
        $pkg = ! empty($d['package_id']) ? DB::table('internet_packages')->where('id', $d['package_id'])->where('reseller_id', $rid)->first() : null;
        [$w, $h] = match ($d['format'] ?? 'square') { 'story' => [1080, 1920], 'banner' => [1200, 628], default => [1080, 1080] };
        $palettes = ['sunset' => ['#ff7a59', '#ffb347', '#2b1d4f'], 'ocean' => ['#0b6fb8', '#5fd3f3', '#062a4a'], 'forest' => ['#1f8a4c', '#9be15d', '#0f2e1d'], 'mono' => ['#222222', '#8a8a8a', '#f5f5f5'], 'brand' => ['#071b57', '#ffc247', '#ffffff']];
        [$c1, $c2, $ink] = $palettes[$d['palette'] ?? 'sunset'];
        $business = (string) DB::table('resellers')->where('id', $rid)->value('name');
        $esc = static fn (string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $price = $pkg ? $pkg->currency.' '.number_format(((int) $pkg->price_minor) / 100, 0) : '';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'" role="img" aria-label="'.$esc($d['title']).'">'
            .'<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="'.$c1.'"/><stop offset="1" stop-color="'.$c2.'"/></linearGradient></defs>'
            .'<rect width="'.$w.'" height="'.$h.'" fill="url(#g)"/>'
            .'<circle cx="'.(int) ($w * 0.85).'" cy="'.(int) ($h * 0.15).'" r="'.(int) ($w * 0.22).'" fill="#ffffff" fill-opacity="0.12"/>'
            .'<circle cx="'.(int) ($w * 0.12).'" cy="'.(int) ($h * 0.9).'" r="'.(int) ($w * 0.18).'" fill="#ffffff" fill-opacity="0.10"/>'
            .'<text x="'.(int) ($w * 0.07).'" y="'.(int) ($h * 0.4).'" font-family="Arial, Helvetica, sans-serif" font-size="'.(int) ($w * 0.075).'" font-weight="bold" fill="#ffffff">'.mb_substr($esc($d['title']), 0, 40).'</text>'
            .($d['subtitle'] ? '<text x="'.(int) ($w * 0.07).'" y="'.(int) ($h * 0.49).'" font-family="Arial, Helvetica, sans-serif" font-size="'.(int) ($w * 0.04).'" fill="#ffffff" fill-opacity="0.9">'.mb_substr($esc($d['subtitle']), 0, 60).'</text>' : '')
            .($price ? '<text x="'.(int) ($w * 0.07).'" y="'.(int) ($h * 0.62).'" font-family="Arial, Helvetica, sans-serif" font-size="'.(int) ($w * 0.09).'" font-weight="bold" fill="#ffffff">'.$esc($price).'</text>' : '')
            .(($d['cta'] ?? '') !== '' ? '<rect x="'.(int) ($w * 0.07).'" y="'.(int) ($h * 0.7).'" width="'.(int) ($w * 0.4).'" height="'.(int) ($h * 0.09).'" rx="'.(int) ($h * 0.045).'" fill="'.$ink.'"/><text x="'.(int) ($w * 0.27).'" y="'.(int) ($h * 0.76).'" text-anchor="middle" font-family="Arial, Helvetica, sans-serif" font-size="'.(int) ($w * 0.04).'" font-weight="bold" fill="#ffffff">'.$esc($d['cta']).'</text>' : '')
            .'<text x="'.(int) ($w * 0.07).'" y="'.(int) ($h * 0.93).'" font-family="Arial, Helvetica, sans-serif" font-size="'.(int) ($w * 0.028).'" fill="#ffffff" fill-opacity="0.85">'.$esc($business).'</text></svg>';
        $id = DB::table('promo_images')->insertGetId(['reseller_id' => $rid, 'title' => $d['title'], 'subtitle' => $d['subtitle'] ?? null, 'package_id' => $pkg?->id, 'cta' => $d['cta'] ?? null, 'palette' => $d['palette'] ?? 'sunset', 'format' => $d['format'] ?? 'square', 'prompt' => 'svg', 'created_at' => now(), 'updated_at' => now()]);
        $path = $this->store('promo/'.$rid, 'poster-'.$id.'.svg', $svg);
        return response()->json(['id' => $id, 'svg' => $svg, 'data_url' => 'data:image/svg+xml;base64,'.base64_encode($svg), 'download_url' => '/api/reseller/ext/files/promo-'.((int) $rid).'-poster-'.((int) $id).'.svg', 'width' => $w, 'height' => $h, 'message' => 'Poster rendered from your own bundle price. Share the download link or print it.'], 201);
    }

    public function voiceRender(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['text' => 'required|string|min:3|max:600', 'language' => 'nullable|string|max:8', 'voice' => 'nullable|string|max:60', 'campaign' => 'nullable|string|max:80']);
        $provider = (string) (getenv('VOICE_PROVIDER') ?: ($_ENV['VOICE_PROVIDER'] ?? ''));
        $id = DB::table('voice_messages')->insertGetId(['reseller_id' => $rid, 'campaign' => $d['campaign'] ?? null, 'text' => $d['text'], 'language' => $d['language'] ?? 'sw', 'voice' => $d['voice'] ?? null, 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
        if ($provider === '') { return response()->json(['id' => $id, 'rendered' => false, 'status' => 'draft', 'explain' => 'Voice rendering is not configured right now. The message is saved as a draft; try again after audio generation is enabled.'], 201); }
        return response()->json(['id' => $id, 'rendered' => false, 'status' => 'draft', 'explain' => 'Voice rendering is not available right now. The message stays a draft; contact platform support if this continues.'], 201);
    }

    /** Win-back (AO.191): first step of the sequence to the audience phones via the normal notifier (SMS/WhatsApp settings apply). */
    public function winbackRun(Request $request, Notifier $notifier)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['sequence_id' => 'required|integer']);
        $seq = DB::table('winback_sequences')->where('id', $d['sequence_id'])->where('reseller_id', $rid)->whereNull('deleted_at')->first(); abort_unless($seq && $seq->enabled, 404, 'Unknown or disabled sequence.');
        $days = ['inactive_30' => 30, 'inactive_60' => 60, 'inactive_90' => 90, 'churned' => 90][$seq->audience] ?? 30;
        $max = max(1, min(500, (int) ($seq->max_contacts ?? 50)));
        $phones = DB::table('isp_clients')->where('reseller_id', $rid)->where('status', 'active')->where('marketing_opt_in', true)
            ->whereNotExists(static fn ($q) => $q->select(DB::raw(1))->from('billing_payments as p')->whereColumn('p.isp_client_id', 'isp_clients.id')->where('p.status', 'succeeded')->where('p.created_at', '>=', now()->subDays($days)))
            ->orderBy('id')->limit($max)->pluck('phone')->all();
        $steps = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $seq->steps) ?: [])));
        $body = $steps[0] ?? 'We miss you! Your next bundle is one tap away on the portal.';
        $result = $notifier->send($rid, 'winback', ['business' => (string) DB::table('resellers')->where('id', $rid)->value('name')], $phones, 'winback-'.$seq->id, $body);
        $this->audit($request, $rid, 'reseller.winback_run', 'winback_sequence', (int) $seq->id, ['audience' => $seq->audience, 'recipients' => count($phones), 'status' => $result['status']]);
        return response()->json(['sent' => $result['recipients'] ?? 0, 'channels' => $result['channels'] ?? [], 'status' => $result['status'], 'reason' => $result['reason'] ?? null, 'message' => ($result['reason'] ?? null) === 'no_sms_provider' ? 'No SMS/WhatsApp provider is configured, so nothing was sent. Add one under Settings.' : 'Step 1 sent to '.($result['recipients'] ?? 0).' client(s) who opted in.']);
    }

    public function pushSend(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['audience_id' => 'required|integer', 'title' => 'required|string|max:80', 'body' => 'required|string|max:200', 'url' => 'nullable|string|max:190']);
        $aud = DB::table('push_audiences')->where('id', $d['audience_id'])->where('reseller_id', $rid)->whereNull('deleted_at')->first(); abort_unless($aud, 404);
        if (! WebPush::configured()) { return response()->json(['sent' => 0, 'reason' => 'vapid_not_configured', 'explain' => 'Push delivery needs VAPID keys on the server (VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY). The campaign text was not sent.'], 200); }
        $phoneQ = DB::table('client_push_subscriptions')->where('reseller_id', $rid)->whereNull('deleted_at');
        if ($aud->filter === 'package') { $phoneQ->whereIn('client_phone', DB::table('billing_payments as p')->where('p.reseller_id', $rid)->where('p.status', 'succeeded')->where('p.internet_package_id', (int) $aud->filter_value)->join('isp_clients as c', 'c.id', '=', 'p.isp_client_id')->selectRaw("SUBSTRING(REPLACE(REPLACE(REPLACE(c.phone,'+',''),' ',''),'-',''), -9)")); }
        $subs = $phoneQ->orderByDesc('id')->limit(2000)->get();
        $sent = 0; $failed = 0;
        foreach ($subs as $s) { $r = WebPush::send((string) $s->endpoint, (string) $s->p256dh, (string) $s->auth, ['title' => $d['title'], 'body' => $d['body'], 'url' => $d['url'] ?? '/connect', 'tag' => 'audience-'.$aud->id]); if ($r['ok']) { $sent++; } else { $failed++; if (($r['reason'] ?? '') === 'gone') { DB::table('client_push_subscriptions')->where('id', $s->id)->delete(); } } }
        $this->audit($request, $rid, 'reseller.push_sent', 'push_audience', (int) $aud->id, ['sent' => $sent, 'failed' => $failed]);
        return response()->json(['sent' => $sent, 'failed' => $failed, 'subscriptions' => count($subs), 'message' => $sent.' device(s) reached.']);
    }

    public function qrPoster(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['name' => 'required|string|max:80', 'size' => 'nullable|in:a4,a5,a6', 'caption' => 'nullable|string|max:120', 'slug' => 'nullable|string|max:80', 'show_price' => 'nullable|boolean', 'show_logo' => 'nullable|boolean']);
        $slug = (string) ($d['slug'] ?? DB::table('sales_points')->where('reseller_id', $rid)->orderBy('id')->value('slug'));
        abort_unless($slug !== '', 422, 'Add a sales point (portal link) first - the poster needs a portal URL.');
        $id = DB::table('qr_posters')->insertGetId(['reseller_id' => $rid, 'name' => $d['name'], 'size' => $d['size'] ?? 'a4', 'caption' => $d['caption'] ?? null, 'show_price' => (bool) ($d['show_price'] ?? true), 'show_logo' => (bool) ($d['show_logo'] ?? true), 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['id' => $id, 'poster_url' => url('/reseller/portal-qr/poster?id='.$id.'&slug='.rawurlencode($slug).'&size='.($d['size'] ?? 'a4').'&name='.rawurlencode($d['name']).($d['caption'] ? '&caption='.rawurlencode($d['caption']) : '')), 'qr_url' => '/api/reseller/ext/qr/portal.svg?slug='.rawurlencode($slug), 'message' => 'Poster saved. Open the print view and use your browser\'s Print.'], 201);
    }

    public function qrSvg(Request $request)
    {
        $rid = $this->tenant($request);
        $slug = (string) $request->query('slug', ''); abort_unless($slug !== '' && DB::table('sales_points')->where('slug', $slug)->where('reseller_id', $rid)->exists(), 404);
        $pointId = (int) DB::table('sales_points')->where('slug', $slug)->where('reseller_id', $rid)->value('id');
        // The poster points at the reseller's own domain when it has one that is already serving.
        $text = \App\Support\CustomDomain::portalUrl($pointId, $slug, $request->query('ref') ? 'ref='.rawurlencode((string) $request->query('ref')) : '');
        $svg = \App\Support\QrCode::svg($text, (int) $request->query('size', 320));
        abort_if($svg === null, 422, 'The portal link is too long to encode.');
        return response($svg, 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'public, max-age=3600']);
    }

    /**
     * Router label QR (round 4): encodes a router's connection details (name, host, API port, vendor, site, API user and,
     * only on request, the API password) so the console's "Scan for details" can fill the add-router form from a
     * sticker instead of typing. The clear password is only ever put into the code the operator asked for; the audit
     * row records that a label was printed, never what was in it.
     */
    public function qrRouterSvg(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['router' => 'required|integer', 'secret' => 'nullable|in:0,1', 'size' => 'nullable|integer|min:96|max=640']);
        $r = DB::table('isp_routers')->where('id', $d['router'])->where('reseller_id', $rid)->first(); abort_unless($r, 404, 'Router not found.');
        $creds = $r->credentials_encrypted ? (json_decode((string)\Illuminate\Support\Facades\Crypt::decryptString($r->credentials_encrypted), true) ?: []) : [];
        $payload = ['v' => 1, 'k' => 'netbill-router', 'n' => (string)$r->name, 'h' => (string)$r->host, 'p' => (int)$r->api_port, 'vendor' => (string)($r->vendor ?? ''), 'site' => (int)($r->sales_point_id ?? 0), 'user' => (string)($creds['username'] ?? '')];
        $withSecret = (string)($d['secret'] ?? '0') === '1';
        if ($withSecret && isset($creds['password'])) { $payload['pass'] = (string)$creds['password']; }
        $json = (string)json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        abort_unless(\App\Support\QrCode::matrix($json) !== null, 422, 'The label carries too much text for one QR code: shorten the router name or untick "include password".');
        $this->audit($request, $rid, 'router.label_qr', 'isp_router', (int)$r->id, ['includes_password' => isset($payload['pass'])]);
        return response(\App\Support\QrCode::svg($json, (int)($d['size'] ?? 320)), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'no-store']);
    }

    /** Global search (AP.213): clients, packages, routers, sessions, payments - tenant scoped. */
    public function search(Request $request)
    {
        $rid = $this->tenant($request);
        $q = trim((string) $request->query('q', '')); abort_unless(mb_strlen($q) >= 2, 422, 'Type at least two characters.');
        $like = '%'.$q.'%'; $digits = self::digits($q);
        $clients = DB::table('isp_clients')->where('reseller_id', $rid)->where(static fn ($w) => $w->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like))->orderByDesc('id')->limit(6)->get(['id', 'name', 'phone', 'status']);
        $packages = DB::table('internet_packages')->where('reseller_id', $rid)->where('name', 'like', $like)->orderByDesc('id')->limit(5)->get(['id', 'name', 'price_minor', 'enabled']);
        $routers = DB::table('isp_routers')->where('reseller_id', $rid)->where(static fn ($w) => $w->where('name', 'like', $like)->orWhere('host', 'like', $like))->limit(5)->get(['id', 'name', 'host', 'health']);
        $payments = DB::table('billing_payments')->where('reseller_id', $rid)->where(static fn ($w) => $w->where('reference', 'like', $like)->when($digits !== '', static fn ($x) => $x->orWhere('provider_reference', 'like', '%'.$digits.'%')))->orderByDesc('id')->limit(5)->get(['id', 'reference', 'amount_minor', 'status', 'created_at']);
        $sessions = DB::table('client_sessions')->where('reseller_id', $rid)->where(static fn ($w) => $w->where('mac_address', 'like', $like)->orWhere('ip_address', 'like', $like))->orderByDesc('id')->limit(5)->get(['id', 'mac_address', 'ip_address', 'status', 'paid_until']);
        return response()->json(['q' => $q, 'clients' => $clients->all(), 'packages' => $packages->all(), 'routers' => $routers->all(), 'payments' => $payments->all(), 'sessions' => $sessions->all(), 'total' => $clients->count() + $packages->count() + $routers->count() + $payments->count() + $sessions->count()]);
    }

    // ---------------------------------------------------------------------------------------------- reseller operations (AP)
    private function selection(string $selection): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', preg_split('/\D+/', $selection) ?: []))));
        return $ids;
    }

    /** Bulk operation (AP.218): dry run first; disconnect and disable need a reason. */
    public function bulkRun(Request $request, Notifier $notifier)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['entity' => 'required|in:clients,sessions,packages,routers', 'operation' => 'required|in:message,tag,discount,enable,disable,disconnect', 'selection' => 'required|string|max:2000', 'payload' => 'nullable|string|max:600', 'dry_run' => 'nullable|boolean', 'reason' => 'nullable|string|max:200']);
        if (in_array($d['operation'], ['disconnect', 'disable'], true) && empty($d['dry_run'])) { self::reason($request); }
        abort_if(in_array($d['operation'], ['tag', 'discount'], true), 422, 'This operation is not available yet - use Coupons for discounts.');
        $matrix = ['message' => ['clients'], 'enable' => ['packages', 'routers'], 'disable' => ['packages', 'routers'], 'disconnect' => ['sessions']];
        abort_unless(in_array($d['entity'], $matrix[$d['operation']] ?? [], true), 422, ucfirst($d['operation']).' applies to '.implode(' / ', $matrix[$d['operation']] ?? []).'.');
        $ids = $this->selection($d['selection']); abort_if($ids === [], 422, 'Select at least one row (ids) or use a segment.');
        $table = self::ENTITY_TABLES[$d['entity']]; $dry = ! empty($d['dry_run']);
        $rows = DB::table($table)->where('reseller_id', $rid)->whereIn('id', $ids)->limit(500)->get();
        $affected = 0; $errors = [];
        if (! $dry) {
            foreach ($rows as $row) {
                try {
                    switch ($d['operation']) {
                        case 'enable': DB::table($table)->where('id', $row->id)->update(['enabled' => true, 'updated_at' => now()]); break;
                        case 'disable': DB::table($table)->where('id', $row->id)->update(['enabled' => false, 'updated_at' => now()]); break;
                        case 'disconnect': $r = SessionLifecycleService::end([$row], self::reason($request), (int) $request->user()->id, $rid); $affected += $r['ended']; break;
                        case 'message': $result = $notifier->send($rid, 'custom', ['business' => (string) DB::table('resellers')->where('id', $rid)->value('name')], [(string) ($row->phone ?? '')], 'bulk-'.now()->format('Ymd'), (string) ($d['payload'] ?? '')); if (($result['status'] ?? '') === 'skipped') { $errors[] = ($result['reason'] ?? 'skipped'); } break;
                    }
                    if ($d['operation'] !== 'disconnect') { $affected++; }
                } catch (\Throwable $e) { $errors[] = '#'.$row->id.': '.$e->getMessage(); }
            }
        }
        $id = DB::table('bulk_runs')->insertGetId(['reseller_id' => $rid, 'entity' => $d['entity'], 'operation' => $d['operation'], 'selection' => mb_substr($d['selection'], 0, 1000), 'payload' => $d['payload'] ?? null, 'dry_run' => $dry, 'status' => $errors === [] ? 'done' : 'failed', 'affected' => $dry ? $rows->count() : $affected, 'created_at' => now(), 'updated_at' => now()]);
        if (! $dry) { $this->audit($request, $rid, 'reseller.bulk_run', 'bulk_run', $id, ['operation' => $d['operation'], 'affected' => $affected, 'reason' => $d['reason'] ?? null]); }
        return response()->json(['id' => $id, 'dry_run' => $dry, 'matched' => $rows->count(), 'affected' => $dry ? $rows->count() : $affected, 'errors' => array_slice($errors, 0, 20), 'message' => $dry ? $rows->count().' row(s) match. Untick Dry run to apply.' : $affected.' row(s) updated.'], 201);
    }

    /** Disconnect now (AP.224): the typed reason is stored on every session; router kicks are best-effort. */
    public function bulkDisconnect(Request $request)
    {
        $rid = $this->tenant($request); $reason = self::reason($request);
        $d = $request->validate(['scope' => 'required|in:site,router,segment,all', 'scope_value' => 'nullable|string|max:120']);
        $q = DB::table('client_sessions')->where('reseller_id', $rid)->where('status', 'active');
        if ($d['scope'] === 'router') { $routers = $this->selection((string) ($d['scope_value'] ?? '')); abort_if($routers === [], 422, 'Name the router (id).'); $q->whereIn('isp_router_id', $routers); }
        elseif ($d['scope'] === 'site') { $ids = $this->selection((string) ($d['scope_value'] ?? '')); abort_if($ids === [], 422, 'Name the site (router id).'); $q->whereIn('isp_router_id', $ids); }
        elseif ($d['scope'] === 'segment') { $name = trim((string) ($d['scope_value'] ?? '')); $seg = DB::table('client_segments')->where('reseller_id', $rid)->whereNull('deleted_at')->where('name', $name)->first(); abort_unless($seg, 422, 'Unknown segment name.'); $q->whereIn('isp_client_id', \App\Services\Extension\SegmentResolver::members($rid, json_decode((string) $seg->rule, true) ?: [])); }
        $rows = $q->limit(2000)->get();
        $result = SessionLifecycleService::end($rows, $reason, (int) $request->user()->id, $rid);
        $id = DB::table('bulk_disconnects')->insertGetId(['reseller_id' => $rid, 'scope' => $d['scope'], 'scope_value' => $d['scope_value'] ?? null, 'reason' => $reason, 'sessions' => $result['ended'], 'undone' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($request, $rid, 'reseller.bulk_disconnect', 'bulk_disconnect', $id, ['scope' => $d['scope'], 'ended' => $result['ended'], 'kicks' => $result['router_kicks']]);
        return response()->json(['id' => $id, 'ended' => $result['ended'], 'router_kicks' => $result['router_kicks'], 'errors' => $result['errors'], 'message' => $result['ended'].' session(s) ended. Routers were told to drop the devices.'], 201);
    }

    public function digestSend(Request $request, Notifier $notifier)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['digest_id' => 'required|integer']);
        $digest = DB::table('reseller_digests')->where('id', $d['digest_id'])->where('reseller_id', $rid)->whereNull('deleted_at')->first(); abort_unless($digest, 404);
        $days = ['daily' => 1, 'weekly' => 7, 'monthly' => 30][$digest->kind] ?? 1;
        $rev = FeatureService::report($rid, 'revenue', ['days' => $days]);
        $summary = ucfirst($digest->kind).' takings: '.number_format(intdiv((int) ($rev['summary']['collected_minor'] ?? 0), 100)).' KES from '.(int) ($rev['summary']['payments'] ?? 0).' payment(s) over '.$days.' day(s).';
        $phones = array_values(array_unique(array_filter(array_map(static fn ($r) => $notifier->msisdn((string) $r->phone), DB::table('reseller_members')->where('reseller_id', $rid)->join('users', 'users.id', '=', 'reseller_members.user_id')->whereIn('reseller_members.role', ['owner', 'manager'])->get()))));
        $recipients = trim((string) ($digest->recipients ?? '')) !== '' ? array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $digest->recipients) ?: []))) : $phones;
        $result = match ($digest->channel) {
            'email' => tap(['status' => 'sent', 'recipients' => count($recipients)], static function (&$x) use ($recipients, $summary, $digest) { $ok = 0; foreach (array_slice($recipients, 0, 10) as $to) { if (filter_var($to, FILTER_VALIDATE_EMAIL)) { try { Mail::raw($summary, static fn ($m) => $m->to($to)->subject('Your '.$digest->kind.' digest')); $ok++; } catch (\Throwable) {} } } $x = ['status' => $ok > 0 ? 'sent' : 'failed', 'recipients' => $ok]; }),
            'push' => ['status' => 'skipped', 'reason' => 'push_digests_use_the_push_page', 'recipients' => 0],
            default => $notifier->send($rid, 'custom', ['business' => (string) DB::table('resellers')->where('id', $rid)->value('name')], $recipients, 'digest-'.$digest->id, $summary),
        };
        DB::table('reseller_digests')->where('id', $digest->id)->update(['last_sent_at' => now(), 'updated_at' => now()]);
        $this->audit($request, $rid, 'reseller.digest_sent', 'reseller_digest', (int) $digest->id, ['channel' => $digest->channel, 'status' => $result['status'] ?? null]);
        return response()->json(['sent' => $result['status'] ?? 'unknown', 'recipients' => $result['recipients'] ?? 0, 'reason' => $result['reason'] ?? null, 'summary' => $summary, 'message' => ($result['reason'] ?? '') === 'no_sms_provider' ? 'No SMS provider configured - add one under Settings.' : 'Digest sent via '.$digest->channel.'.']);
    }

    public function reportRun(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['report_id' => 'required|integer']);
        $report = DB::table('reseller_reports')->where('id', $d['report_id'])->where('reseller_id', $rid)->whereNull('deleted_at')->first(); abort_unless($report, 404);
        $days = ['today' => 1, 'yesterday' => 2, 'last_7' => 7, 'last_30' => 30, 'this_month' => 30, 'last_month' => 60, 'custom' => 30][$report->period] ?? 30;
        $kind = in_array($report->kind, ['revenue', 'payments', 'sessions', 'clients', 'routers', 'platform_invoices'], true) ? $report->kind : 'revenue';
        $result = FeatureService::report($rid, $kind, ['days' => $days]);
        $runId = FeatureService::saveReportRun($rid, $kind, $report->format ?: 'table', $result);
        DB::table('reseller_reports')->where('id', $report->id)->increment('runs');
        return response()->json(['report' => $result, 'run_id' => $runId, 'format' => $report->format, 'group_by' => $report->group_by, 'message' => 'Use the CSV / PDF buttons on the table.']);
    }

    /**
     * Undo (AP.230): reverts the calling staff member's last reversible record mutation made within ten minutes
     * (field update, toggle, soft delete) using the hash-chained audit row that recorded the before-values.
     * Secret fields are never stored in the audit payload and therefore cannot be reverted.
     */
    public function undoLast(Request $request)
    {
        $rid = $this->tenant($request); $actor = (int)$request->user()->id;
        $last = DB::table('audit_events')->where('reseller_id', $rid)->where('actor_id', $actor)
            ->whereIn('event', ['record.updated', 'record.toggled', 'record.soft_deleted', 'record.restored'])
            ->where('created_at', '>=', now()->subMinutes(10))->orderByDesc('id')->first();
        abort_unless($last, 404, 'Nothing to undo: no change of yours in the last ten minutes.');
        $meta = json_decode((string)$last->metadata, true) ?: [];
        $resource = (string)$last->subject_type; $def = \App\Support\RecordCatalog::find($resource); abort_unless($def, 409, 'Unknown record type.');
        $table = (string)$def['table']; $id = (int)$last->subject_id; $ts = ! empty($def['timestamps']) ? ['updated_at' => now()] : [];
        $hasRid = in_array('reseller_id', \Illuminate\Support\Facades\Schema::getColumnListing($table), true);
        $scope = static fn($q) => $hasRid ? $q->where('reseller_id', $rid) : $q;   // user-owned tables carry no tenant column
        $row = $scope(DB::table($table)->where('id', $id))->first();
        // Each closure arm is invoked immediately (the trailing "()"): without it the arm evaluates to the Closure
        // itself, which is truthy, so the response claimed "undone" while no UPDATE ever ran.
        $undone = match ($last->event) {
            'record.updated' => (static function () use ($row, $meta, $table, $id, $ts, $scope) {
                abort_unless($row && empty($row->deleted_at), 409, 'The record no longer exists.');
                $before = array_intersect_key((array)($meta['before'] ?? []), array_flip((array)($meta['fields'] ?? [])));
                unset($before['id'], $before['created_at'], $before['updated_at'], $before['deleted_at'], $before['reseller_id']);
                $before = array_filter($before, static fn($v) => $v !== '[redacted]');
                abort_if($before === [], 409, 'That change only touched secrets and cannot be reverted.');
                return $scope(DB::table($table)->where('id', $id))->update($before + $ts);
            })(),
            'record.toggled' => (static function () use ($row, $meta, $table, $id, $ts, $scope) {
                abort_unless($row && empty($row->deleted_at), 409, 'The record no longer exists.');
                return $scope(DB::table($table)->where('id', $id))->update([(string)($meta['field'] ?? '') => (bool)($meta['before'] ?? false)] + $ts);
            })(),
            'record.soft_deleted', 'record.restored' => $scope(DB::table($table)->where('id', $id))->update(['deleted_at' => $last->event === 'record.soft_deleted' ? null : now()] + $ts),
        };
        $this->audit($request, $rid, 'record.undone', $resource, $id, ['undid' => $last->event, 'audit_id' => (int)$last->id]);
        return response()->json(['undone' => (bool)$undone, 'event' => $last->event, 'resource' => $resource, 'id' => $id, 'message' => $undone ? 'Your last change was reverted.' : 'The record had already changed; nothing was reverted.']);
    }

    /** Restore from trash (AP.221): puts the snapshot back into the owning table (allow-listed). */
    public function trashRestore(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['id' => 'required|integer']);
        $item = DB::table('trash_items')->where('id', $d['id'])->where('reseller_id', $rid)->whereNull('deleted_at')->first(); abort_unless($item, 404);
        $table = (string) $item->entity; abort_unless(in_array($table, ['isp_clients', 'internet_packages', 'isp_routers', 'coupon_codes', 'sales_points', 'client_segments', 'saved_views', 'quick_actions', 'faq_entries', 'client_rewards', 'family_members'], true) || preg_match('/^[a-z0-9_]+_ext$/', $table), 422, 'This item cannot be restored automatically.');
        $snap = json_decode((string) $item->snapshot, true) ?: []; unset($snap['id'], $snap['created_at'], $snap['updated_at'], $snap['deleted_at']);
        $cols = Schema::getColumnListing($table); $snap = array_intersect_key($snap, array_flip($cols));
        $restored = DB::table($table)->where('id', $item->entity_id)->where('reseller_id', $rid)->update($snap + ['deleted_at' => null, 'updated_at' => now()]);
        if (! $restored && $snap !== []) { $restored = DB::table($table)->insertGetId($snap + ['reseller_id' => $rid, 'created_at' => now(), 'updated_at' => now()]) ? 1 : 0; }
        DB::table('trash_items')->where('id', $item->id)->update(['deleted_at' => now(), 'updated_at' => now()]);
        $this->audit($request, $rid, 'reseller.trash_restored', $table, (int) $item->entity_id, ['label' => $item->label]);
        return response()->json(['restored' => (bool) $restored, 'entity' => $table, 'id' => (int) $item->entity_id]);
    }

    /** Import preview (AP.222): clients, packages, MAC allow-list, vouchers, expenses. */
    public function importPreview(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['kind' => 'required|in:clients,packages,mac_allowlist,vouchers,expenses', 'csv' => 'required|string|max:200000']);
        $rows = self::csv($d['csv']); abort_if($rows === [], 422, 'Paste a header row and at least one data row.'); abort_if(count($rows) > 500, 422, 'At most 500 rows per import.');
        $errors = []; $clean = [];
        foreach ($rows as $i => $row) {
            $e = [];
            switch ($d['kind']) {
                case 'clients': if (strlen(self::digits((string) ($row['phone'] ?? ''))) < 9) { $e[] = 'phone (9+ digits) required'; } if (DB::table('isp_clients')->where('reseller_id', $rid)->where('phone', 'like', '%'.substr(self::digits((string) ($row['phone'] ?? '')), -9))->exists()) { $e[] = 'phone already exists'; } break;
                case 'packages': if (trim((string) ($row['name'] ?? '')) === '') { $e[] = 'name required'; } if (! is_numeric($row['price_minor'] ?? null) || (int) $row['price_minor'] <= 0) { $e[] = 'price_minor (minor units) required'; } if (! is_numeric($row['speed_mbps'] ?? null) || ! is_numeric($row['validity_minutes'] ?? null)) { $e[] = 'speed_mbps and validity_minutes required'; } break;
                case 'mac_allowlist': if (! preg_match('/^([0-9a-fA-F]{2}[:-]){5}[0-9a-fA-F]{2}$/', (string) ($row['mac_address'] ?? ''))) { $e[] = 'mac_address (AA:BB:CC:DD:EE:FF) required'; } if (strlen(self::digits((string) ($row['client_phone'] ?? ''))) < 9) { $e[] = 'client_phone required'; } break;
                case 'vouchers': if (strlen(trim((string) ($row['code'] ?? ''))) < 6) { $e[] = 'code (6+ characters) required'; } if (! DB::table('internet_packages')->where('id', (int) ($row['package_id'] ?? 0))->where('reseller_id', $rid)->exists()) { $e[] = 'package_id must be one of your bundles'; } break;
                case 'expenses': if (! is_numeric($row['amount_minor'] ?? null)) { $e[] = 'amount_minor required'; } break;
            }
            if ($e) { $errors[] = 'Row '.($i + 2).': '.implode('; ', $e); } else { $clean[] = $row; }
        }
        $id = DB::table('data_imports')->insertGetId(['reseller_id' => $rid, 'kind' => $d['kind'], 'file_name' => 'pasted-'.now()->format('Ymd-His').'.csv', 'rows_total' => count($rows), 'rows_ok' => count($clean), 'rows_failed' => count($errors), 'status' => 'preview', 'errors' => json_encode(['errors' => array_slice($errors, 0, 50), 'rows' => $clean]), 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['preview_id' => $id, 'rows_total' => count($rows), 'rows_ok' => count($clean), 'rows_failed' => count($errors), 'errors' => array_slice($errors, 0, 50), 'message' => 'Nothing is written until you commit the preview.'], 201);
    }

    public function importCommit(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['id' => 'required|integer']);
        $job = DB::table('data_imports')->where('id', $d['id'])->where('reseller_id', $rid)->whereNull('deleted_at')->first(); abort_unless($job && $job->status === 'preview', 409, 'This preview was already committed.');
        $data = json_decode((string) $job->errors, true) ?: []; $written = 0; $errors = [];
        foreach (($data['rows'] ?? []) as $i => $row) {
            try {
                switch ($job->kind) {
                    case 'clients': DB::table('isp_clients')->insert(['reseller_id' => $rid, 'name' => mb_substr((string) ($row['name'] ?? ''), 0, 160) ?: 'Customer', 'phone' => self::digits((string) $row['phone']), 'email' => ! empty($row['email']) ? $row['email'] : null, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]); break;
                    case 'packages': DB::table('internet_packages')->insert(['reseller_id' => $rid, 'name' => mb_substr((string) $row['name'], 0, 120), 'speed_mbps' => (int) $row['speed_mbps'], 'price_minor' => (int) $row['price_minor'], 'currency' => strtoupper((string) ($row['currency'] ?? 'KES')), 'validity_minutes' => (int) $row['validity_minutes'], 'data_cap_mb' => isset($row['data_cap_mb']) && $row['data_cap_mb'] !== '' ? (int) $row['data_cap_mb'] : null, 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]); break;
                    case 'mac_allowlist': DB::table('mac_allowlist_ext')->insert(['reseller_id' => $rid, 'client_phone' => substr(self::digits((string) $row['client_phone']), -9), 'mac_address' => strtolower(preg_replace('/[^0-9a-f]/i', '', (string) $row['mac_address']) ?: ''), 'label' => mb_substr((string) ($row['label'] ?? 'Imported'), 0, 40), 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]); break;
                    case 'vouchers': $code = strtoupper(preg_replace('/\s+/', '', (string) $row['code']) ?? ''); DB::table('internet_vouchers')->insert(['reseller_id' => $rid, 'internet_package_id' => (int) $row['package_id'], 'code_hash' => hash_hmac('sha256', $code, (string) config('app.key')), 'code_suffix' => substr($code, -4), 'status' => 'issued', 'issued_by' => $request->user()->id, 'expires_at' => ! empty($row['expires_at']) ? \Illuminate\Support\Carbon::parse($row['expires_at']) : null, 'created_at' => now(), 'updated_at' => now()]); break;
                    case 'expenses': DB::table('expense_receipts')->insert(['reseller_id' => $rid, 'vendor' => mb_substr((string) ($row['vendor'] ?? 'Imported'), 0, 120), 'file_name' => 'import-'.now()->format('Ymd-His'), 'amount_minor' => (int) $row['amount_minor'], 'currency' => strtoupper((string) ($row['currency'] ?? 'KES')), 'expense_date' => isset($row['expense_date']) && $row['expense_date'] !== '' ? \Illuminate\Support\Carbon::parse($row['expense_date']) : now(), 'category' => in_array($row['category'] ?? '', ['hardware', 'connectivity', 'transport', 'licenses', 'marketing', 'other'], true) ? $row['category'] : 'other', 'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]); break;
                }
                $written++;
            } catch (\Throwable $e) { $errors[] = 'Row '.($i + 2).': '.$e->getMessage(); }
        }
        DB::table('data_imports')->where('id', $job->id)->update(['status' => 'committed', 'rows_ok' => $written, 'errors' => json_encode(['errors' => $errors] + $data), 'updated_at' => now()]);
        $this->audit($request, $rid, 'reseller.import_committed', 'data_import', (int) $job->id, ['kind' => $job->kind, 'written' => $written]);
        return response()->json(['committed' => true, 'written' => $written, 'errors' => $errors]);
    }

    /** Emergency stop (AP.225): sales stop at checkout server-side until released; the reason is shown to clients. */
    public function emergencyToggle(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['active' => 'required|boolean', 'scope' => 'required|in:all,sales,campaigns,auto_connect', 'reason' => 'required|string|min:5|max:200']);
        $reason = mb_substr($d['reason'], 0, 200);
        if ($d['active']) {
            DB::table('emergency_stops')->where('reseller_id', $rid)->whereNull('ended_at')->whereNull('deleted_at')->update(['ended_at' => now(), 'ended_by' => $this->actor($request), 'updated_at' => now()]);
            $id = DB::table('emergency_stops')->insertGetId(['reseller_id' => $rid, 'scope' => $d['scope'], 'reason' => $reason, 'started_at' => now(), 'ended_at' => null, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($request, $rid, 'reseller.emergency_stop_started', 'emergency_stop', $id, ['scope' => $d['scope'], 'reason' => $reason]);
            return response()->json(['stopped' => true, 'id' => $id, 'scope' => $d['scope'], 'message' => 'Stopped. Clients see the reason on the portal; release it here when ready.'], 201);
        }
        $updated = DB::table('emergency_stops')->where('reseller_id', $rid)->whereNull('ended_at')->whereNull('deleted_at')->update(['ended_at' => now(), 'ended_by' => $this->actor($request), 'updated_at' => now()]);
        abort_unless($updated > 0, 409, 'Nothing was stopped.');
        $this->audit($request, $rid, 'reseller.emergency_stop_released', 'emergency_stop', 0, ['reason' => $reason]);
        return response()->json(['stopped' => false, 'released' => $updated, 'message' => 'Released. Sales continue.']);
    }

    public function investorCreate(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['name' => 'required|string|max:120', 'expires_in_days' => 'nullable|integer|min:1|max:365', 'sections' => 'nullable|string|max:120']);
        $token = Str::lower(Str::random(32));
        $days = (int) ($d['expires_in_days'] ?? 30);
        $id = DB::table('investor_links')->insertGetId(['reseller_id' => $rid, 'name' => $d['name'], 'token' => $token, 'sections' => $d['sections'] ?? 'takings,growth,routers', 'expires_at' => now()->addDays($days), 'revoked' => false, 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($request, $rid, 'reseller.investor_link_created', 'investor_link', $id, ['name' => $d['name'], 'days' => $days]);
        return response()->json(['id' => $id, 'url' => url('/investor/'.$token), 'expires_at' => now()->addDays($days)->toIso8601String(), 'message' => 'Share this link. It shows takings and growth only - never client names or numbers. Revoke it from the list.'], 201);
    }

    public function snapshotClose(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['collected_minor' => 'required|integer|min:0', 'note' => 'nullable|string|max:160', 'day' => 'nullable|date']);
        $day = \Illuminate\Support\Carbon::parse((string) ($d['day'] ?? now()->toDateString()));
        $q = static fn (string $status) => DB::table('billing_payments')->where('reseller_id', $rid)->where('status', $status)->whereDate('created_at', $day->toDateString());
        $expected = (int) $q('succeeded')->sum('amount_minor'); $refunds = (int) DB::table('refunds')->where('reseller_id', $rid)->where('status', 'processed')->whereDate('processed_at', $day->toDateString())->sum('amount_minor');
        $sold = (int) $q('succeeded')->count();
        $id = DB::table('day_snapshots')->insertGetId(['reseller_id' => $rid, 'day' => $day->startOfDay(), 'expected_minor' => $expected, 'collected_minor' => (int) $d['collected_minor'], 'difference_minor' => (int) $d['collected_minor'] - $expected, 'refunds_minor' => $refunds, 'sessions_sold' => $sold, 'note' => $d['note'] ?? null, 'closed_by' => $this->actor($request), 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($request, $rid, 'reseller.day_snapshot_closed', 'day_snapshot', $id, ['expected' => $expected, 'collected' => (int) $d['collected_minor']]);
        return response()->json(['id' => $id, 'expected_minor' => $expected, 'collected_minor' => (int) $d['collected_minor'], 'difference_minor' => (int) $d['collected_minor'] - $expected, 'refunds_minor' => $refunds, 'sessions_sold' => $sold, 'message' => ((int) $d['collected_minor']) === $expected ? 'Takings match the online payments.' : 'Short/over by '.number_format(abs(((int) $d['collected_minor']) - $expected) / 100, 2).' - noted.'], 201);
    }

    /** Agent sale (AQ.243): records a cash/agent sale for a client; a session is only ever created by a real payment or voucher. */
    public function agentSale(Request $request, Notifier $notifier)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['agent' => 'required|string|max:120', 'client_phone' => 'required|string|min:7|max:32', 'package_id' => 'required|integer', 'method' => 'required|in:cash,mpesa,card,voucher', 'amount_minor' => 'nullable|integer|min:0', 'receipt_no' => 'nullable|string|max:40', 'status' => 'nullable|in:sold,cashup,void']);
        $pkg = DB::table('internet_packages')->where('id', $d['package_id'])->where('reseller_id', $rid)->first(); abort_unless($pkg, 404);
        $phone = self::digits($d['client_phone']);
        $client = DB::table('isp_clients')->where('reseller_id', $rid)->where('phone', 'like', '%'.substr($phone, -9))->first() ?: (object) ['id' => DB::table('isp_clients')->insertGetId(['reseller_id' => $rid, 'name' => 'Customer', 'phone' => $phone, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()])];
        $amount = (int) ($d['amount_minor'] ?? $pkg->price_minor); $receipt = (string) ($d['receipt_no'] ?? 'AG-'.now()->format('ymd').'-'.strtoupper(Str::random(4)));
        $id = DB::table('agent_sales')->insertGetId(['reseller_id' => $rid, 'agent' => $d['agent'], 'client_phone' => $phone, 'package_id' => (int) $pkg->id, 'amount_minor' => $amount, 'method' => $d['method'], 'receipt_no' => $receipt, 'status' => $d['status'] ?? 'sold', 'sold_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $receiptTxt = "{$receipt}: {$pkg->name} for ".number_format($amount / 100, 2).' '.$pkg->currency.' ('.$d['method'].'). Thank you - '.DB::table('resellers')->where('id', $rid)->value('name').'.';
        $sent = $notifier->send($rid, 'custom', ['business' => (string) DB::table('resellers')->where('id', $rid)->value('name')], [$phone], 'agent-sale', $receiptTxt);
        $this->audit($request, $rid, 'reseller.agent_sale', 'agent_sale', $id, ['agent' => $d['agent'], 'amount' => $amount, 'method' => $d['method'], 'client_id' => (int) $client->id]);
        return response()->json(['id' => $id, 'receipt_no' => $receipt, 'client_id' => (int) $client->id, 'receipt_sent' => ($sent['status'] ?? '') === 'sent', 'explain' => ($sent['reason'] ?? null) === 'no_sms_provider' ? 'Receipt saved; no SMS provider configured so it was not texted.' : null, 'message' => 'Sale recorded. To connect the client now, sell a voucher or have them pay on the portal - cash sales never create a session by themselves.'], 201);
    }

    private function pdfResponse(MiniPdf $pdf, string $name): \Illuminate\Http\Response
    {
        return response($pdf->render(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$name.'"']);
    }

    private function takingsByMonth(int $rid, int $months = 6): array
    {
        return DB::table('billing_payments')->where('reseller_id', $rid)->where('status', 'succeeded')->where('created_at', '>=', now()->subMonths($months)->startOfMonth())->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as month, SUM(amount_minor) as minor, COUNT(*) as payments")->groupBy('month')->orderBy('month')->get()->all();
    }

    public function packGenerate(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['period' => 'required|string|max:20', 'highlights' => 'nullable|string|max:2000', 'asks' => 'nullable|string|max:1000', 'shared_with' => 'nullable|string|max:120']);
        $months = $this->takingsByMonth($rid, 6); $name = (string) DB::table('resellers')->where('id', $rid)->value('name');
        $pdf = new MiniPdf(); $pdf->addPage(); $y = 40;
        $pdf->text(40, $y, $name.' - investor pack '.$d['period'], 18, 'F1', [0.03, 0.33, 0.91]); $y += 24;
        $pdf->text(40, $y, 'Takings by month (KES)', 12, 'F1'); $y += 14;
        $max = max(1, (int) collect($months)->max('minor'));
        foreach ($months as $m) { $pdf->rect(40, $y, max(2, (int) (400 * ((int) $m->minor) / $max)), 10, [0.3, 0.5, 0.95]); $pdf->text(450, $y + 9, $m->month.'  '.number_format(intdiv((int) $m->minor, 100)).'  ('.$m->payments.')', 9, 'F1'); $y += 16; }
        $y += 10; $pdf->text(40, $y, 'Highlights', 12, 'F1'); $y += 14; foreach (array_slice(array_filter(array_map('trim', preg_split('/\R/', (string) ($d['highlights'] ?? '')) ?: [])), 0, 12) as $h) { $pdf->text(40, $y, '- '.$h, 10, 'F1'); $y += 13; }
        $y += 10; $pdf->text(40, $y, 'The ask', 12, 'F1'); $y += 14; foreach (array_slice(array_filter(array_map('trim', preg_split('/\R/', (string) ($d['asks'] ?? '')) ?: [])), 0, 8) as $a) { $pdf->text(40, $y, '- '.$a, 10, 'F1'); $y += 13; }
        $y += 16; $pdf->text(40, $y, 'Active clients '.DB::table('isp_clients')->where('reseller_id', $rid)->where('status', 'active')->count().' - routers online '.DB::table('isp_routers')->where('reseller_id', $rid)->where('enabled', true)->where('health', '<>', 'offline')->count(), 9, 'F1', [0.4, 0.45, 0.55]);
        $path = $this->store('investor/'.$rid, 'pack-'.$d['period'].'-'.now()->format('YmdHis').'.pdf', $pdf->render());
        $id = DB::table('investor_packs')->insertGetId(['reseller_id' => $rid, 'period' => $d['period'], 'highlights' => $d['highlights'] ?? null, 'asks' => $d['asks'] ?? null, 'file_path' => $path, 'generated_at' => now(), 'shared_with' => $d['shared_with'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['id' => $id, 'download_url' => '/api/reseller/ext/files/pack-'.((int) $id).'.pdf', 'months' => $months, 'message' => 'Pack generated. Share the download link or the investor view link.'], 201);
    }

    public function planGenerate(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['title' => 'required|string|max:160', 'period' => 'required|string|max:60', 'assumptions' => 'nullable|string|max:3000', 'sections' => 'nullable|string|max:2000']);
        $name = (string) DB::table('resellers')->where('id', $rid)->value('name'); $months = $this->takingsByMonth($rid, 6);
        $pdf = new MiniPdf(); $pdf->addPage(); $y = 40;
        $pdf->text(40, $y, $d['title'], 18, 'F1', [0.03, 0.33, 0.91]); $y += 20; $pdf->text(40, $y, $name.' - '.$d['period'], 10, 'F1', [0.4, 0.45, 0.55]); $y += 20;
        foreach (['Where we are' => 'Last 6 months: '.implode(', ', array_map(static fn ($m) => $m->month.' '.number_format(intdiv((int) $m->minor, 100)).' KES', $months)).'. Active clients: '.DB::table('isp_clients')->where('reseller_id', $rid)->where('status', 'active')->count().'.',
            'Assumptions' => (string) ($d['assumptions'] ?? ''), 'Plan' => (string) ($d['sections'] ?? '')] as $head => $body) {
            $pdf->text(40, $y, $head, 12, 'F1'); $y += 14;
            foreach (array_slice(array_filter(array_map('trim', preg_split('/\R/', $body) ?: [])), 0, 25) as $line) { $pdf->text(40, $y, mb_substr($line, 0, 110), 10, 'F1'); $y += 13; if ($y > 790) { $pdf->addPage(); $y = 40; } }
            $y += 8;
        }
        $path = $this->store('plans/'.$rid, 'plan-'.now()->format('YmdHis').'.pdf', $pdf->render());
        $id = DB::table('business_plans')->insertGetId(['reseller_id' => $rid, 'title' => $d['title'], 'period' => $d['period'], 'sections' => $d['sections'] ?? null, 'assumptions' => $d['assumptions'] ?? null, 'file_path' => $path, 'generated_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['id' => $id, 'download_url' => '/api/reseller/ext/files/plan-'.((int) $id).'.pdf', 'message' => 'Plan generated from your real takings.'], 201);
    }

    public function statementGenerate(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['lender' => 'required|string|max:120', 'purpose' => 'required|string|max:160', 'period_from' => 'required|date', 'period_to' => 'required|date|after_or_equal:period_from']);
        $from = \Illuminate\Support\Carbon::parse($d['period_from'])->startOfDay(); $to = \Illuminate\Support\Carbon::parse($d['period_to'])->endOfDay();
        abort_unless($from->diffInDays($to) <= 400, 422, 'Pick a period under 14 months.');
        $q = DB::table('billing_payments')->where('reseller_id', $rid)->where('status', 'succeeded')->whereBetween('created_at', [$from, $to]);
        $turnover = (int) (clone $q)->sum('amount_minor'); $count = (int) (clone $q)->count(); $byMethod = (clone $q)->selectRaw('provider, SUM(amount_minor) as minor, COUNT(*) as n')->groupBy('provider')->get();
        $name = (string) DB::table('resellers')->where('id', $rid)->value('name');
        $pdf = new MiniPdf(); $pdf->addPage(); $y = 40;
        $pdf->text(40, $y, 'Statement of takings', 18, 'F1', [0.03, 0.33, 0.91]); $y += 22;
        foreach ([['Business', $name], ['Prepared for', $d['lender']], ['Purpose', $d['purpose']], ['Period', $from->format('j M Y').' - '.$to->format('j M Y')], ['Succeeded payments', (string) $count], ['Turnover', number_format($turnover / 100, 2).' KES'], ['Generated', now()->format('j M Y H:i').' - platform records']] as [$k, $v]) { $pdf->text(40, $y, $k, 10, 'F1', [0.4, 0.45, 0.55]); $pdf->text(180, $y, (string) $v, 10, 'F1'); $y += 14; }
        $y += 8; $pdf->text(40, $y, 'By method', 11, 'F1'); $y += 13; foreach ($byMethod as $m) { $pdf->text(40, $y, strtoupper((string) $m->provider), 10, 'F1'); $pdf->text(180, $y, number_format(((int) $m->minor) / 100, 2).' KES  ('.$m->n.')', 10, 'F1'); $y += 12; }
        $path = $this->store('statements/'.$rid, 'statement-'.now()->format('YmdHis').'.pdf', $pdf->render());
        $id = DB::table('lender_statements')->insertGetId(['reseller_id' => $rid, 'lender' => $d['lender'], 'purpose' => $d['purpose'], 'period_from' => $from, 'period_to' => $to, 'turnover_minor' => $turnover, 'file_path' => $path, 'generated_at' => now(), 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($request, $rid, 'reseller.lender_statement', 'lender_statement', $id, ['lender' => $d['lender'], 'turnover' => $turnover]);
        return response()->json(['id' => $id, 'download_url' => '/api/reseller/ext/files/statement-'.((int) $id).'.pdf', 'turnover_minor' => $turnover, 'payments' => $count, 'message' => 'Statement generated from succeeded payments only.'], 201);
    }

    /** Tax schedule (AQ.248): VAT included in succeeded payments for the period, CSV or PDF. */
    public function taxSchedule(Request $request)
    {
        $rid = $this->tenant($request);
        $d = $request->validate(['period' => 'required|string|max:12', 'format' => 'required|in:csv,pdf']);
        if (preg_match('/^(\d{4})-(\d{2})$/', $d['period'], $m)) { $from = \Illuminate\Support\Carbon::createFromDate((int) $m[1], (int) $m[2], 1)->startOfDay(); $to = (clone $from)->endOfMonth(); $kind = 'vat'; }
        elseif (preg_match('/^(\d{4})-Q([1-4])$/', $d['period'], $m)) { $from = \Illuminate\Support\Carbon::createFromDate((int) $m[1], ((int) $m[2] - 1) * 3 + 1, 1)->startOfDay(); $to = (clone $from)->addMonths(3)->subDay()->endOfDay(); $kind = 'vat'; }
        else { abort(422, 'Use YYYY-MM or YYYY-Qn.'); }
        $rows = DB::table('billing_payments')->where('reseller_id', $rid)->where('status', 'succeeded')->whereBetween('created_at', [$from, $to])->orderBy('created_at')->get(['reference', 'provider', 'amount_minor', 'currency', 'created_at']);
        $total = (int) $rows->sum('amount_minor'); $tax = FeatureService::taxFor(max(1, $total)); $rateBps = (int) ($tax['rate_bps'] ?? 0);
        $taxable = $rateBps > 0 ? (int) round($total * 10000 / (10000 + $rateBps)) : $total; $taxMinor = $total - $taxable;
        $period = $d['period'];
        DB::table('tax_filings')->insert(['reseller_id' => $rid, 'period' => $period, 'kind' => $kind, 'taxable_minor' => $taxable, 'tax_minor' => $taxMinor, 'status' => 'due', 'reference' => 'TAX-'.strtoupper(Str::random(6)), 'created_at' => now(), 'updated_at' => now()]);
        $this->audit($request, $rid, 'reseller.tax_schedule', 'tax_filing', 0, ['period' => $period, 'total' => $total, 'tax' => $taxMinor]);
        if ($d['format'] === 'csv') {
            $esc = static fn ($v) => '"'.str_replace('"', '""', (string) $v).'"';
            $lines = ['period,'.$esc($period), 'from,'.$esc($from->toDateString()), 'to,'.$esc($to->toDateString()), 'payments,'.$rows->count(), 'gross_minor,'.$total, 'rate_bps,'.$rateBps, 'taxable_minor,'.$taxable, 'tax_minor,'.$taxMinor, '', 'reference,provider,amount_minor,currency,created_at'];
            foreach ($rows as $r) { $lines[] = implode(',', [$esc($r->reference), $esc($r->provider), $esc($r->amount_minor), $esc($r->currency), $esc($r->created_at)]); }
            return self::download(implode("\n", $lines)."\n", 'tax-schedule-'.$period.'.csv', 'text/csv; charset=utf-8');
        }
        $pdf = new MiniPdf(); $pdf->addPage(); $y = 40; $name = (string) DB::table('resellers')->where('id', $rid)->value('name');
        $pdf->text(40, $y, 'Tax schedule '.$period, 18, 'F1', [0.03, 0.33, 0.91]); $y += 22;
        foreach ([['Business', $name], ['Period', $from->format('j M Y').' - '.$to->format('j M Y')], ['Succeeded payments', (string) $rows->count()], ['Gross (incl. tax)', number_format($total / 100, 2).' KES'], ['Rate', $rateBps.' bps'], ['Taxable', number_format($taxable / 100, 2).' KES'], ['Tax', number_format($taxMinor / 100, 2).' KES']] as [$k, $v]) { $pdf->text(40, $y, $k, 10, 'F1', [0.4, 0.45, 0.55]); $pdf->text(180, $y, (string) $v, 10, 'F1'); $y += 14; }
        $y += 8; $pdf->text(40, $y, 'Payments', 11, 'F1'); $y += 13;
        foreach ($rows->take(40) as $r) { $pdf->text(40, $y, substr((string) $r->reference, -14), 9, 'F1'); $pdf->text(160, $y, substr((string) $r->created_at, 0, 16), 9, 'F1'); $pdf->text(300, $y, number_format(((int) $r->amount_minor) / 100, 2), 9, 'F1'); $y += 11; if ($y > 790) { $pdf->addPage(); $y = 40; } }
        if ($rows->count() > 40) { $pdf->text(40, $y + 4, '… '.($rows->count() - 40).' more (export CSV for the full list)', 8, 'F1', [0.5, 0.55, 0.65]); }
        return $this->pdfResponse($pdf, 'tax-schedule-'.$period.'.pdf');
    }

    /** Tokenised file downloads for generated PDFs/posters (no directory listing; every row is checked against the tenant). */
    private function fileDownload(Request $request, string $action): \Illuminate\Http\Response
    {
        $rid = $this->tenant($request); $file = basename(trim(substr($action, strlen('files/')), '/')); abort_unless($file !== '' && preg_match('/^[A-Za-z0-9.-]+$/', $file) === 1, 404);
        $path = null; $mime = 'application/pdf';
        if (preg_match('/^promo-(\d+)-poster-(\d+)\.svg$/', $file, $m) === 1) {
            abort_unless((int) $m[1] === $rid && DB::table('promo_images')->where('id', (int) $m[2])->where('reseller_id', $rid)->whereNull('deleted_at')->exists(), 404);
            $path = 'promo/'.$rid.'/poster-'.$m[2].'.svg'; $mime = 'image/svg+xml';
        } else {
            $table = preg_match('/^pack-(\d+)\.pdf$/', $file, $m) === 1 ? 'investor_packs' : (preg_match('/^plan-(\d+)\.pdf$/', $file, $m) === 1 ? 'business_plans' : (preg_match('/^statement-(\d+)\.pdf$/', $file, $m) === 1 ? 'lender_statements' : null));
            abort_unless($table, 404);
            $row = DB::table($table)->where('id', (int) $m[1])->where('reseller_id', $rid)->whereNull('deleted_at')->first(); abort_unless($row && $row->file_path, 404);
            $path = (string) $row->file_path;
        }
        abort_unless(\Illuminate\Support\Facades\Storage::exists($path), 410, 'File missing - generate it again.');
        return self::download((string) \Illuminate\Support\Facades\Storage::get($path), $file, $mime);
    }
}
