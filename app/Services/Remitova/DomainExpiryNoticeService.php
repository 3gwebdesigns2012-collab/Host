<?php

namespace App\Services\Remitova;

use App\Models\UserNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DomainExpiryNoticeService
{
    /** Notify domain owners at most once per expiry stage. This never initiates a renewal or charges a payment method. */
    public function sendDueNotices(): int
    {
        if (! Schema::hasTable('remitova_domain_expiry_notices') || ! Schema::hasTable('remitova_domains')) {
            return 0;
        }

        $today = now()->startOfDay();
        $created = 0;
        DB::table('remitova_domains')->where('status', 'active')->whereNotNull('expires_at')
            ->orderBy('id')->select(['id', 'tenant_id', 'user_id', 'domain', 'expires_at'])
            ->chunkById(100, function ($domains) use ($today, &$created) {
                foreach ($domains as $domain) {
                    $expiresAt = Carbon::parse($domain->expires_at)->startOfDay();
                    $daysRemaining = (int) $today->diff($expiresAt)->format('%r%a');
                    $stage = match (true) {
                        $daysRemaining < 0 => 'expired',
                        $daysRemaining <= 1 => 'expires_1_day',
                        $daysRemaining <= 7 => 'expires_7_days',
                        $daysRemaining <= 30 => 'expires_30_days',
                        default => null,
                    };
                    if ($stage === null) continue;

                    $newNotice = DB::transaction(function () use ($domain, $stage, $expiresAt) {
                        $inserted = DB::table('remitova_domain_expiry_notices')->insertOrIgnore([
                            'tenant_id' => $domain->tenant_id,
                            'domain_id' => $domain->id,
                            'user_id' => $domain->user_id,
                            'stage' => $stage,
                            'delivery_status' => 'queued',
                            'sent_at' => null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        if ($inserted !== 1) return false;

                        $notification = UserNotification::sendTo(
                            (int) $domain->user_id,
                            'domains',
                            $stage === 'expired' ? 'Domain expiry date has passed' : 'Domain expiry reminder',
                            sprintf('%s %s its recorded expiry date (%s). Contact support or your registrar before assuming the domain can be renewed.',
                                $domain->domain,
                                $stage === 'expired' ? 'passed' : 'is approaching',
                                $expiresAt->toDateString()),
                            route('remitova.portal.domains'),
                            '🌐',
                            $stage === 'expired' ? 'warning' : 'info',
                        );
                        DB::table('remitova_domain_expiry_notices')->where('domain_id', $domain->id)->where('stage', $stage)->update([
                            'delivery_status' => $notification ? 'sent' : 'suppressed',
                            'sent_at' => $notification ? now() : null,
                            'updated_at' => now(),
                        ]);

                        return true;
                    });
                    $created += $newNotice ? 1 : 0;
                }
            });

        return $created;
    }
}
