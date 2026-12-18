<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Services;

use App\Models\Setting;
use App\Models\VisitorSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Part 26: Live Visitor Statistics (Unique Today / Week / Month / Year + 5-min Online Counter).
 * KDPA-compliant: stores only daily salted SHA-256 hashes (zero raw IP persistence).
 */
class VisitorStatsService
{
    private const BOT_PATTERNS = [
        'bot', 'crawl', 'spider', 'slurp', 'mediapartners', 'facebookexternalhit',
        'bingpreview', 'curl/', 'wget/', 'python-requests', 'httpclient', 'scrapy',
        'headlesschrome', 'lighthouse', 'pingdom', 'uptimerobot', 'gptbot', 'ccbot',
        'anthropic-ai', 'bytespider', 'ahrefs', 'semrush', 'mj12bot', 'dotbot',
    ];

    public function isEnabled(): bool
    {
        return (bool) Setting::getValue('visitor_stats.enabled', true);
    }

    public function isBot(?string $userAgent): bool
    {
        $ua = strtolower(trim((string) $userAgent));
        if ($ua === '') {
            return false;
        }
        foreach (self::BOT_PATTERNS as $needle) {
            if (str_contains($ua, $needle)) {
                return true;
            }
        }

        return false;
    }

    public function anonymizeHash(string $ip, string $ua, string $date): string
    {
        $salt = (string) config('app.key', 'kad-visitor-salt');

        return hash('sha256', "{$salt}|{$date}|{$ip}|".substr($ua, 0, 160));
    }

    public function recordVisit(Request $request): void
    {
        try {
            if (! $this->isEnabled() || ! Schema::hasTable('visitor_sessions')) {
                return;
            }

            $ua = (string) ($request->userAgent() ?? '');
            if ($this->isBot($ua)) {
                return;
            }

            $today = now()->toDateString();
            $hash = $this->anonymizeHash((string) ($request->ip() ?? '0.0.0.0'), $ua, $today);
            $path = Str::limit('/'.ltrim($request->path(), '/'), 190);
            $device = preg_match('/mobile|android|iphone|ipod/i', $ua)
                ? 'mobile'
                : (preg_match('/ipad|tablet/i', $ua) ? 'tablet' : 'desktop');

            $existing = VisitorSession::query()
                ->where('visitor_hash', $hash)
                ->where('visit_date', $today)
                ->first();

            if ($existing) {
                $existing->forceFill([
                    'last_path' => $path,
                    'page_views' => $existing->page_views + 1,
                    'user_id' => $request->user()?->id ?? $existing->user_id,
                    'last_seen_at' => now(),
                ])->save();
            } else {
                VisitorSession::query()->create([
                    'visitor_hash' => $hash,
                    'visit_date' => $today,
                    'last_path' => $path,
                    'page_views' => 1,
                    'user_id' => $request->user()?->id,
                    'device_type' => $device,
                    'first_seen_at' => now(),
                    'last_seen_at' => now(),
                ]);
                Cache::forget('kad_visitor_stats_summary');
            }
        } catch (Throwable) {
            // Never disrupt page rendering
        }
    }

    /**
     * @return array{enabled:bool,online:int,today:int,week:int,month:int,year:int,window_minutes:int}
     */
    public function summary(bool $fresh = false): array
    {
        if (! $this->isEnabled() || ! Schema::hasTable('visitor_sessions')) {
            return ['enabled' => false, 'online' => 0, 'today' => 0, 'week' => 0, 'month' => 0, 'year' => 0, 'window_minutes' => 5];
        }

        $compute = function (): array {
            $window = max(1, (int) Setting::getValue('visitor_stats.online_window_minutes', 5));
            $offsetYear = max(0, (int) Setting::getValue('visitor_stats.base_offset_year', 0));
            $now = now();

            $online = VisitorSession::query()
                ->where('last_seen_at', '>=', (clone $now)->subMinutes($window))
                ->count();

            $today = VisitorSession::query()
                ->whereDate('visit_date', $now->toDateString())
                ->count();

            $week = VisitorSession::query()
                ->where('visit_date', '>=', (clone $now)->startOfWeek()->toDateString())
                ->count();

            $month = VisitorSession::query()
                ->where('visit_date', '>=', (clone $now)->startOfMonth()->toDateString())
                ->count();

            $year = VisitorSession::query()
                ->where('visit_date', '>=', (clone $now)->startOfYear()->toDateString())
                ->count() + $offsetYear;

            return [
                'enabled' => true,
                'online' => max(1, $online),
                'today' => $today,
                'week' => $week,
                'month' => $month,
                'year' => $year,
                'window_minutes' => $window,
            ];
        };

        if ($fresh || app()->runningUnitTests()) {
            return $compute();
        }

        return Cache::remember('kad_visitor_stats_summary', 45, $compute);
    }
}
