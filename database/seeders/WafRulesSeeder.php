<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seeder 116 — Part 11: OWASP Core WAF Custom Rules (SQLi, XSS, LFI, SSRF, Bot Protection).
 */
class WafRulesSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('waf_custom_rules')) {
            return;
        }
        $now = now();
        $rules = [
            ['WAF-SQLI-001', 'UNION SELECT SQL Injection', 'sqli', 'any', '/\bunion\b.{1,30}\bselect\b/i', 'block', 'critical'],
            ['WAF-SQLI-002', 'Boolean Tautology Probe', 'sqli', 'query', '/(\bor\b|\band\b)\s+1\s*=\s*1/i', 'block', 'high'],
            ['WAF-SQLI-003', 'SLEEP / BENCHMARK Timing Attack', 'sqli', 'any', '/\b(sleep|benchmark|waitfor\s+delay)\s*\(/i', 'block', 'critical'],
            ['WAF-XSS-001', 'Inline Script Tag Injection', 'xss', 'query', '/<\s*script\b[^>]*>/i', 'block', 'high'],
            ['WAF-XSS-002', 'DOM Event Handler Payload', 'xss', 'query', '/\bon(error|load|mouseover|focus)\s*=/i', 'block', 'high'],
            ['WAF-LFI-001', 'Directory Traversal /etc/passwd', 'lfi', 'uri', '/(\.\.\/|\.\.\\\\|\/etc\/passwd|win\.ini)/i', 'block', 'critical'],
            ['WAF-LFI-002', 'PHP Wrapper Stream Injection', 'lfi', 'any', '/php:\/\/(filter|input|expect)/i', 'block', 'critical'],
            ['WAF-OWASP-001', 'Dotenv / Git Direct Exposure Probe', 'owasp', 'uri', '/\/(\.env|\.git|wp-login\.php|xmlrpc\.php)/i', 'block', 'high'],
            ['WAF-OWASP-002', 'Cloud Metadata SSRF Attempt', 'owasp', 'any', '/169\.254\.169\.254|metadata\.google\.internal/i', 'block', 'critical'],
            ['WAF-BOT-001', 'Aggressive Scanner User-Agent', 'bot', 'user_agent', '/(sqlmap|nikto|acunetix|nmap|masscan|dirbuster)/i', 'block', 'high'],
            ['WAF-BOT-002', 'Empty User-Agent POST Flood', 'bot', 'user_agent', '/^$/', 'log', 'info'],
            ['WAF-RATE-001', 'High-Volume API Enumeration Pattern', 'ratelimit', 'uri', '/\/api\/v1\/[^?]+\?(?:[^#]*&)?(?:page|limit)=[5-9]\d{2,}(?:&|$)/i', 'challenge', 'warning'],
        ];
        $rows = [];
        foreach ($rules as $r) {
            $rows[] = [
                'tenant_id' => null,
                'code' => $r[0],
                'name' => $r[1],
                'category' => $r[2],
                'target_field' => $r[3],
                'pattern' => $r[4],
                'action' => $r[5],
                'severity' => $r[6],
                'is_active' => true,
                'hits_count' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach ($rows as $row) {
            $existing = DB::table('waf_custom_rules')
                ->whereNull('tenant_id')
                ->where('code', $row['code'])
                ->exists();
            if ($existing) {
                $updates = $row;
                unset($updates['tenant_id'], $updates['code'], $updates['created_at'], $updates['hits_count']);
                DB::table('waf_custom_rules')
                    ->whereNull('tenant_id')
                    ->where('code', $row['code'])
                    ->update($updates);
                continue;
            }

            DB::table('waf_custom_rules')->insert($row);
        }
    }
}
