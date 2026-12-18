<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\CareerCommTemplate;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

/**
 * Tenant-branded WhatsApp templates for recruiting, account security, billing and digital services.
 */
class WhatsappTemplatesSeeder extends Seeder
{
    public static function definitions(): array
    {
        return [
            ['wa_app_received', 'WhatsApp: Application Received — No Fee Charged', 'careers', 'Hello {name} 👋 Thank you for applying for *{job_title}* at *{company}*! Applying is free. Reference: `{application_code}`. Track status: {track_url}'],
            ['wa_fee_receipt', 'WhatsApp: Fee Payment Receipt', 'careers', '✅ Payment Confirmed! *{currency} {fee_amount}* received for *{job_title}* ({application_code}). Invoice: `{invoice_no}`. — {company}'],
            ['wa_fee_waived', 'WhatsApp: Waiver Confirmed', 'careers', '🎟 Your fee waiver for *{job_title}* at *{company}* has been applied! Ref: `{application_code}`.'],
            ['wa_fee_refunded', 'WhatsApp: Fee Refunded', 'careers', 'Hi {name}, your refund of *{currency} {amount}* for `{application_code}` has been processed by *{company}*.'],
            ['wa_account_ready', 'WhatsApp: Account Ready + OTP', 'auth', 'Welcome to *{company}*, {name}! 🔐 Sign in at {login_url} using `{email}`. Your 6-digit first-login OTP is *{otp_code}*.'],
            ['wa_otp_code', 'WhatsApp: Verification OTP', 'auth', '*{company}* security code: *{otp_code}*. Please keep it confidential.'],
            ['wa_shortlisted', 'WhatsApp: Shortlisted 🎉', 'careers', 'Congratulations {name}! 🌟 Your application `{application_code}` for *{job_title}* at *{company}* has been *shortlisted*.'],
            ['wa_interview_invite', 'WhatsApp: Interview Invitation', 'careers', '📅 Hi {name}, you are invited to interview for *{job_title}* at *{company}* on *{interview_date}* ({interview_location}).'],
            ['wa_interview_reminder', 'WhatsApp: Interview Reminder', 'careers', '⏰ Friendly reminder: Your *{company}* interview for *{job_title}* is tomorrow at *{interview_date}*. Best of luck!'],
            ['wa_offer_letter', 'WhatsApp: Offer Letter Ready', 'careers', '🎉 Wonderful news {name}! Your formal offer letter for *{job_title}* at *{company}* is ready to review & e-sign: {offer_url}'],
            ['wa_welcome_hired', 'WhatsApp: Welcome to the Team', 'careers', '🤝 Welcome aboard *{company}*, {name}! We are thrilled to have you join us as *{job_title}*.'],
            ['wa_polite_decline', 'WhatsApp: Polite Application Update', 'careers', 'Dear {name}, thank you sincerely for applying for *{job_title}* at *{company}*. We have sent a full update to your email and encourage you to stay connected for future roles.'],
            ['wa_draft_recovery', 'WhatsApp: Finish Saved Draft', 'careers', 'Hi {name}, your draft application for *{job_title}* at *{company}* is waiting for you. Need help? Reply anytime!'],
            ['wa_job_alert', 'WhatsApp: New Job Opening', 'careers', '💼 New role at *{company}*: *{job_title}*! Apply now at {site_url}/careers'],
            ['wa_agent_verify_banner', 'WhatsApp: Verify Services Referral Partner Account', 'verification', '🛡️ Hi {name}, complete your *{company}* referral partner verification to access your tools. Review your account for any required deposit.'],
            ['wa_agent_credit_instant', 'WhatsApp: Deposit Credited to Wallet', 'verification', '💳 Done! Your *{currency} {amount}* refundable verification deposit is now inside your *{company}* wallet. Balance: *{currency} {wallet_balance}*.'],
            ['wa_agent_unlocked', 'WhatsApp: Referral Partner Portal Unlocked', 'verification', '🚀 Congrats {name}! You are now a *Verified {company} Services Referral Partner* (`{agent_code}`). Share code *{referral_code}* with clients exploring Remitova digital services.'],
            ['wa_agent_kyc_action', 'WhatsApp: Update Verification Documents', 'verification', 'Hi {name}, please review the verification request and securely update your identity document in your *{company}* workspace.'],
            ['wa_commission_new', 'WhatsApp: New Commission Earned', 'payout', '💰 Cha-ching, {name}! You just earned *{currency} {amount}* commission on *{company}*!'],
            ['wa_withdrawal_queued', 'WhatsApp: Withdrawal Queued', 'payout', '📲 Withdrawal request for *{currency} {amount}* received! Scheduled for our next payout cycle. — {company}'],
            ['wa_payout_disbursed', 'WhatsApp: Payout Disbursed', 'payout', '✅ Payout sent! *{currency} {amount}* has been dispatched to your payout account. Download your WHT receipt on *{company}*.'],
            ['wa_wallet_topup', 'WhatsApp: Wallet Top-Up', 'wallet', '➕ Your *{company}* wallet was topped up by *{currency} {amount}*. Balance: *{currency} {wallet_balance}*.'],
            ['wa_wallet_purchase', 'WhatsApp: Wallet Purchase', 'wallet', '🧾 *{currency} {amount}* applied from your *{company}* wallet. Balance: *{currency} {wallet_balance}*.'],
            ['wa_agent_promo_share', 'WhatsApp: Shareable Remitova Services', 'referrals', 'Explore digital services from *{company}*. Share my referral code *{referral_code}* and learn more: {site_url}'],
            ['wa_support_reply', 'WhatsApp: Support Team Reply', 'support', '🎧 *{company} Support* has replied to your ticket. Need more help? Reach us at {support_email}.'],
            ['wa_service_enquiry', 'WhatsApp: Service Enquiry Received', 'services', '👋 Hi {name}, we received your enquiry about *{service_name}* at *{company}*. Our team will review it and follow up: {url}'],
            ['wa_project_brief', 'WhatsApp: Project Brief Received', 'services', '📝 We received your *{project_type}* project brief, {project_title}. Reference: `{reference}`. Track it here: {url}'],
            ['wa_service_order', 'WhatsApp: Service Order Received', 'services', '✅ Order `{order_number}` received for *{service_name}*. Amount: {amount} {currency}. Review invoice: {url}'],
            ['wa_service_order_update', 'WhatsApp: Service Order Update', 'services', '📦 Order `{order_number}` is now *{status}*. Details: {details}. Track: {url}'],
            ['wa_service_payment', 'WhatsApp: Service Payment Confirmation', 'billing', '✅ Payment received: *{amount} {currency}* (Ref `{reference}`). View invoice: {url}'],
            ['wa_hosting_ready', 'WhatsApp: Hosting Service Ready', 'services', '☁️ Your *{service_name}* service is ready. Sign in to view access details securely: {url}'],
            ['wa_domain_request', 'WhatsApp: Domain Request Received', 'services', '🌐 Request received for *{domain}* (Ref `{reference}`). This is not yet a registration. Track: {url}'],
            ['wa_support_request', 'WhatsApp: Support Request Received', 'support', '🎧 Support request `{ticket_number}` received. The Remitova team will follow up: {url}'],
        ];
    }

    public function run(): void
    {
        $defs = self::definitions();
        $now = now();
        $rows = [];
        foreach (Tenant::query()->pluck('id') as $tid) {
            foreach ($defs as [$key, $name, $cat, $body]) {
                $rows[] = [
                    'tenant_id' => $tid,
                    'channel' => 'whatsapp',
                    'template_key' => $key,
                    'language_code' => 'en',
                    'name' => $name,
                    'category' => $cat,
                    'subject' => null,
                    'body' => $body,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            \Illuminate\Support\Facades\DB::table('career_comm_templates')->upsert($chunk, ['tenant_id', 'channel', 'template_key', 'language_code'], ['name', 'category', 'subject', 'body', 'is_active', 'updated_at']);
        }
        \Illuminate\Support\Facades\DB::table('career_comm_templates')
            ->where('channel', 'whatsapp')
            ->whereNotIn('template_key', array_column($defs, 0))
            ->where(function ($query) {
                $query->whereIn('category', ['automotive', 'marketplace', 'vehicles', 'dealers', 'imports', 'auctions', 'escrow'])
                    ->orWhere(function ($copy) {
                        foreach (['%automotive%', '%vehicle%', '%vehicles%', '%car %', '%cars%', '%dealership%', '%showroom%', '%motor vehicle%', '%test drive%', '%auction%', '%car import%', '%vehicle import%', '%NTSA%', '%voitures%', '%kenya auto deals%', '%votara%'] as $legacyPhrase) {
                            $copy->orWhere('name', 'like', $legacyPhrase)
                                ->orWhere('subject', 'like', $legacyPhrase)
                                ->orWhere('body', 'like', $legacyPhrase);
                        }
                    })
                    ->orWhere(function ($keys) {
                        foreach (['vehicle_', 'listing_', 'dealer_', 'import_', 'auction_', 'escrow_', 'test_drive_', 'buyer_', 'wishlist_'] as $prefix) {
                            $keys->orWhere('template_key', 'like', $prefix.'%');
                        }
                        $keys->orWhereRaw('LEFT(template_key, 4) = ?', ['car_']);
                    });
            })
            ->update([
                'name' => 'Retired marketplace notification',
                'category' => 'archived',
                'subject' => null,
                'body' => 'ℹ️ This legacy marketplace message is retired. For Remitova digital services or support, visit your service workspace.',
                'is_active' => false,
                'updated_at' => $now,
            ]);
        \Illuminate\Support\Facades\DB::table('career_comm_templates')
            ->where('channel', 'whatsapp')
            ->whereIn('template_key', ['wa_fee_receipt', 'wa_fee_waived', 'wa_fee_refunded'])
            ->update([
                'name' => 'Retired applicant-fee notification',
                'category' => 'archived',
                'subject' => null,
                'body' => 'Applicant-fee messaging is retired. Employment applications are free. Historical transactions remain available in the candidate record.',
                'is_active' => false,
                'updated_at' => $now,
            ]);
    }
}
