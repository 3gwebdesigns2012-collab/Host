<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\FraudRiskList;
use App\Models\FraudRule;

/** Remitova platform security scanner for phishing, payment abuse and credential theft. */
class ScamScannerService
{
    /**
     * @param  array<string, ?string>  $entities  e.g. ['phone' => '+254...', 'email' => '...', 'ip' => '...', 'domain' => 'example.test']
     * @return array{risk_score:int,verdict:string,matched_rules:array,risk_list_hits:array}
     */
    public function scan(string $text, string $targetType = 'message', array $entities = []): array
    {
        $score = 0;
        $matchedRules = [];
        $listHits = [];

        // Check active risk lists first
        foreach ($entities as $entityType => $rawVal) {
            $val = strtolower(trim((string) $rawVal));
            if ($val === '') {
                continue;
            }
            $hits = FraudRiskList::query()
                ->where('is_active', true)
                ->where('entity_type', $entityType)
                ->whereRaw('LOWER(entity_value) = ?', [$val])
                ->get();

            foreach ($hits as $hit) {
                if ($hit->list_type === 'whitelist') {
                    return [
                        'risk_score' => 0,
                        'verdict' => 'clean',
                        'matched_rules' => [],
                        'risk_list_hits' => [['list_type' => 'whitelist', 'entity' => "{$entityType}:{$val}", 'reason' => $hit->reason]],
                    ];
                }
                $weight = $hit->list_type === 'blacklist' ? 90 : 40;
                $score += $weight;
                $listHits[] = [
                    'list_type' => $hit->list_type,
                    'entity' => "{$entityType}:{$val}",
                    'reason' => $hit->reason,
                    'weight' => $weight,
                ];
            }
        }

        // Check active fraud regex rules
        if (trim($text) !== '') {
            $rules = FraudRule::query()
                ->where('is_active', true)
                ->whereIn('target_type', [$targetType, 'all', 'message'])
                ->get();

            foreach ($rules as $rule) {
                if ($targetType !== 'all' && ! in_array($rule->target_type, [$targetType, 'all', 'message'], true)) {
                    continue;
                }
                $pattern = (string) $rule->pattern;
                if ($rule->code === 'SCAM_FAKE_ESCROW_LINK') {
                    // Trust only configured Remitova tenant domains and the current canonical site host.
                    $trustedHosts = [\App\Support\SiteUrl::host()];
                    try {
                        $domainMap = app(TenantManager::class)->domainMap();
                        foreach (array_keys($domainMap) as $dom) {
                            $clean = \App\Support\SiteUrl::normalizeHost((string) $dom, true);
                            if ($clean !== '') {
                                $trustedHosts[] = $clean;
                            }
                        }
                    } catch (\Throwable) {
                    }
                    $trustedHosts = array_values(array_unique(array_filter($trustedHosts)));
                    $escaped = array_map(static fn (string $h): string => preg_quote($h, '/'), $trustedHosts);
                    $allowExpr = implode('|', $escaped);
                    $pattern = '/https?:\/\/(?!(?:www\.)?(?:'.$allowExpr.'))[^\s]*(pay|login|verify|password|invoice|api[-_]?key)/i';
                }
                $ok = @preg_match($pattern, $text);
                if ($ok === 1) {
                    $score += (int) $rule->risk_weight;
                    $rule->increment('hits_count');
                    $matchedRules[] = [
                        'code' => $rule->code,
                        'name' => $rule->name,
                        'weight' => $rule->risk_weight,
                        'action' => $rule->action,
                    ];
                }
            }
        }

        $score = min(100, max(0, $score));
        $verdict = match (true) {
            $score >= 70 => 'blocked',
            $score >= 45 => 'high_risk',
            $score >= 20 => 'review',
            default => 'clean',
        };

        return [
            'risk_score' => $score,
            'verdict' => $verdict,
            'matched_rules' => $matchedRules,
            'risk_list_hits' => $listHits,
        ];
    }
}
