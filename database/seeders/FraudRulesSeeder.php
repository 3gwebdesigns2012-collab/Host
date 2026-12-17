<?php

namespace Database\Seeders;

use App\Models\FraudRiskList;
use App\Models\FraudRule;
use Illuminate\Database\Seeder;

/** Seeds service-platform fraud, impersonation and credential-theft detection rules. */
class FraudRulesSeeder extends Seeder
{
    public function run(): void
    {
        $appHostRegex = preg_quote(\App\Support\SiteUrl::host(), '/');
        $rules = [
            ['SCAM_UPFRONT_DEPOSIT', 'Unrequested Upfront Payment Pressure', 'message', '/\\b(send|pay|deposit)\\b.{0,35}\\b(before contract|to reserve access|activation fee|urgent transfer)\\b/i', 45, 'flag', 'Flags pressure to pay before service scope, provider and invoice are verified.'],
            ['SCAM_WIRE_CRYPTO', 'Untraceable Payment Demand', 'message', '/\\b(western union|moneygram|bitcoin|usdt|crypto|gift ?card|binance pay)\\b/i', 60, 'block', 'Blocks requests to use untraceable payment methods outside approved checkout.'],
            ['SCAM_OUT_OF_COUNTRY', 'Urgent Account or Service Threat', 'message', '/\\b(account will be deleted today|urgent security breach|pay now to restore|administrator requires payment)\\b/i', 35, 'flag', 'Flags urgency and account-threat narratives commonly used in phishing.'],
            ['SCAM_SUSPICIOUS_EXTERNAL_LINK', 'Suspicious External Payment or Login Link', 'message', '/https?:\\/\\/(?!(?:www\\.)?(?:'.$appHostRegex.'))[^\\s]*(pay|login|verify|password|invoice|mpesa)/i', 70, 'block', 'Flags lookalike payment and credential-harvesting URLs.'],
            ['SCAM_PIN_OTP_THEFT', 'Request for OTP, API Key or Password', 'message', '/\\b(send me|share|forward|paste)\\b.{0,35}\\b(otp|verification code|api key|secret key|password|mpesa pin)\\b/i', 80, 'block', 'Stops attempts to collect credentials or verification codes.'],
            ['SCAM_OFF_PLATFORM_BULK', 'Request to Evade Secure Support', 'message', '/\\b(telegram only|signal only|disable security|send credentials privately|bypass support)\\b/i', 25, 'flag', 'Monitors attempts to move sensitive service conversations outside approved channels.'],
            ['SCAM_FAKE_SERVICE_INVOICE', 'Fake Service Invoice or Authorization Claim', 'message', '/\\b(fake invoice|unofficial payment link|bypass approval|unlicensed support|unauthorized access)\\b/i', 85, 'hold_review', 'Flags fraudulent invoices, unauthorized access claims and unapproved service requests.'],
            ['SCAM_TOO_GOOD_PRICE', 'Unrealistic Service Offer or Guarantee', 'message', '/\\b(lifetime hosting for free|guaranteed first on google|100% secure forever|unlimited cloud for [0-9]+)\\b/i', 55, 'hold_review', 'Flags misleading technology guarantees and suspiciously unrealistic offers.'],
            ['SCAM_FAKE_BANK_SLIP', 'Unverified Payment Proof or Refund Claim', 'message', '/\\b(screenshot confirms payment|overpaid refund balance|release access before settlement|fake transfer receipt)\\b/i', 50, 'alert_admin', 'Flags payment screenshots and refund claims that require provider verification.'],
            ['SCAM_IMPERSONATION', 'Fake Remitova Staff or Provider Claim', 'message', '/\\b(remitova administrator send money|support agent needs your password|cloud provider requires your otp|official remitova wallet)\\b/i', 75, 'block', 'Stops brand impersonation and requests for passwords, codes or off-platform payment.'],
        ];

        // Keep historic identifier records for audit, but stop matching or displaying auto plates/VINs.
        FraudRiskList::query()->whereIn('entity_type', ['plate', 'vin'])->where('is_active', true)->update([
            'is_active' => false,
            'reason' => 'Retired automotive identifier; no longer used by Remitova security checks.',
            'updated_at' => now(),
        ]);

        $activeCodes = array_column($rules, 0);
        FraudRule::query()->whereNotIn('code', $activeCodes)->where('is_active', true)->update([
            'name' => 'Retired legacy marketplace fraud rule',
            'target_type' => 'message',
            'pattern' => '/(?!) /',
            'description' => 'This legacy marketplace rule was retired during the Remitova digital-services transition.',
            'is_active' => false,
        ]);

        // Keep old identifiers for audit/history, but scrub stale titles and matchers even
        // when an operator had already disabled them before this migration.
        FraudRule::query()->whereIn('code', ['SCAM_FAKE_AUCTION_DUTY', 'SCAM_FAKE_ESCROW_LINK'])->update([
            'name' => 'Retired legacy fraud identifier',
            'target_type' => 'message',
            'pattern' => '/(?!) /',
            'description' => 'This legacy fraud-rule identifier is retired. The active service-safety rule has a Remitova identifier.',
            'is_active' => false,
            'updated_at' => now(),
        ]);

        foreach ($rules as [$code, $name, $target, $pattern, $weight, $action, $desc]) {
            FraudRule::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'target_type' => $target,
                    'pattern' => $pattern,
                    'risk_weight' => $weight,
                    'action' => $action,
                    'description' => $desc,
                    'is_active' => true,
                ]
            );
        }
    }
}
