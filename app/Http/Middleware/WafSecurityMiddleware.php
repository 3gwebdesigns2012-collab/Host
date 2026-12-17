<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Middleware;

use App\Models\SecurityBlockedIp;
use App\Models\SecurityWafLog;
use App\Models\Setting;
use App\Services\DeploymentUpgradeService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Lightweight Application-Layer Web Application Firewall (WAF) & Anti-Hack Shield.
 * - Blocks admin-listed malicious IPs and bad scraper/scanner User-Agents stored in DB.
 * - Inspects query strings & URIs for classic SQL injection, XSS, path traversal, and PHP wrapper probes.
 * - Never blocks authenticated Super Admins editing rich text/HTML code snippets inside /admin/*.
 */
class WafSecurityMiddleware
{
    /**
     * @var array<string, array{pattern:string,severity:string}>
     */
    private const RULES = [
        'path_traversal' => ['pattern' => '#(\.\./|\.\.\\\\|%2e%2e%2f|%2e%2e/|\.\.%2f|/etc/passwd|/proc/self)#i', 'severity' => 'high'],
        'sqli_probe' => ['pattern' => '#(\bunion\b\s+\b(all\s+)?select\b|\binformation_schema\b|\bload_file\s*\(|\binto\s+outfile\b|\bbenchmark\s*\(\d+|\bsleep\s*\(\d+\)|\bwaitfor\s+delay\b|\bor\s+[\'"]?1[\'"]?\s*=\s*[\'"]?1\b|\bdrop\s+table\b|\btruncate\s+table\b|\bxp_cmdshell\b)#i', 'severity' => 'critical'],
        'xss_probe' => ['pattern' => '#(<\s*script\b|javascript\s*:|vbscript\s*:|<\s*iframe\b|on(error|load|mouseover|focus|click)\s*=\s*["\']?\w+\(|document\.cookie)#i', 'severity' => 'high'],
        'phishing_redirect' => ['pattern' => '#((redirect|next|return_to|goto|url)=https?://(?!localhost|127\.0\.0\.1)[^&]*(login|verify|mpesa|bank|paypal|ecitizen|kra)[^&]*|@evil\.|javascript://)#i', 'severity' => 'high'],
        'header_injection' => ['pattern' => '#(%0d%0a|%0a%0d|\r\n(set-cookie|location|content-type):)#i', 'severity' => 'critical'],
        'php_stream_probe' => ['pattern' => '#(php://(input|filter|memory)|expect://|data://text/plain|\bbase64_decode\s*\(|\beval\s*\(\s*\$_(GET|POST|REQUEST)|\bpassthru\s*\(|\bshell_exec\s*\()#i', 'severity' => 'critical'],
        'null_byte' => ['pattern' => '#(\x00|%00)#', 'severity' => 'high'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        // Always block direct probes to .env, Git metadata, and server config files (even on Nginx / non-Apache hosts)
        $rawPath = strtolower(rawurldecode('/'.ltrim((string) $request->getPathInfo(), '/')));
        if (preg_match('#(^|/)\.env($|\.|~|-)|(^|/)\.(git|htaccess|htpasswd|user\.ini)(/|$)|^/(composer\.(json|lock)|phpunit\.xml(\.dist)?|artisan|wp-config\.php|php\.ini|web\.config|deploy-.*\.sh)$|\.(sql|sqlite3?|bak|backup|old|orig|save|swp|log|pem|key|p12|pfx)$#i', $rawPath) === 1) {
            return response('Forbidden', 403)->header('X-Content-Type-Options', 'nosniff');
        }

        if (! DeploymentUpgradeService::isInstalled()) {
            return $next($request);
        }

        $ip = (string) ($request->ip() ?? '');
        $ua = (string) ($request->userAgent() ?? '');

        try {
            if (! (bool) Setting::getValue('security.waf_enabled', true)) {
                return $next($request);
            }

            // 1. Check DB IP blocklist (skip localhost during unit tests)
            if ($ip !== '' && ! app()->runningUnitTests() && Schema::hasTable('security_blocked_ips')) {
                $blocked = SecurityBlockedIp::query()
                    ->where('ip_address', $ip)
                    ->where('is_active', true)
                    ->where(static fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                    ->exists();

                if ($blocked) {
                    $this->logHit('blocked_ip', 'high', $request, $ip);

                    return response('Access denied by security firewall.', 403);
                }
            }

            // 2. Check DB-configured blocked malicious scanner/bot User-Agents
            $badAgentsRaw = (string) Setting::getValue('security.blocked_user_agents', "sqlmap\nnikto\nnmap\nmasscan\nacunetix\nhavij\nzgrab\ndirbuster");
            if ($ua !== '' && trim($badAgentsRaw) !== '') {
                foreach (preg_split('/[\r\n,]+/', $badAgentsRaw) ?: [] as $needle) {
                    $needle = strtolower(trim($needle));
                    if ($needle !== '' && str_contains(strtolower($ua), $needle)) {
                        $this->logHit('blocked_user_agent', 'medium', $request, $ua);

                        return response('Automated security scanner blocked.', 403);
                    }
                }
            }
        } catch (Throwable) {
            // Never trigger HTTP 500 if DB is transiently unavailable
            return $next($request);
        }

        // 3. Inspect raw URI + query string for injection / traversal probes
        $rawQuery = urldecode((string) $request->getRequestUri());
        foreach (self::RULES as $rule => $meta) {
            if (preg_match($meta['pattern'], $rawQuery)) {
                $this->logHit($rule, $meta['severity'], $request, $rawQuery);

                return response('Malicious request pattern blocked.', 403);
            }
        }

        // 4. Inspect public form input values (exclude admin settings/code snippet routes so admins can save HTML/scripts)
        if (! $request->is('admin/*') && in_array($request->method(), ['POST', 'PUT', 'PATCH'], true)) {
            foreach ($request->except(['_token', 'password', 'password_confirmation', 'current_password', 'new_password', 'signature_data', 'content', 'html_code']) as $key => $val) {
                if (! is_string($val) || $val === '') {
                    continue;
                }
                if (preg_match(self::RULES['sqli_probe']['pattern'], $val) || preg_match(self::RULES['php_stream_probe']['pattern'], $val)) {
                    $this->logHit('payload_injection', 'critical', $request, "{$key}=".Str::limit($val, 180));

                    return response('Suspicious payload blocked by firewall.', 403);
                }
            }
        }

        return $next($request);
    }

    protected function logHit(string $rule, string $severity, Request $request, string $sample): void
    {
        try {
            if (Schema::hasTable('security_waf_logs')) {
                SecurityWafLog::query()->create([
                    'rule' => $rule,
                    'severity' => $severity,
                    'ip_address' => (string) ($request->ip() ?? '0.0.0.0'),
                    'method' => $request->method(),
                    'path' => Str::limit('/'.ltrim($request->path(), '/'), 190),
                    'user_agent' => Str::limit((string) ($request->userAgent() ?? ''), 250),
                    'sample' => Str::limit($sample, 400),
                ]);
            }
        } catch (Throwable) {
            // Suppress log errors
        }
    }
}
