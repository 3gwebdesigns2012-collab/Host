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
 * Tenant-branded SMS templates for recruiting, account security, billing and digital services.
 */
class SmsTemplatesSeeder extends Seeder
{
    public static function definitions(): array
    {
        return [
            ['sms_app_received', 'Application Received — No Fee Charged', 'careers', 'Hi {name}, {company} received your {job_title} application ({application_code}). Applying is free. Thank you!'],
            ['sms_fee_paid', 'Application Fee Paid SMS', 'careers', '{company}: Fee of {currency} {fee_amount} confirmed for {application_code}. Invoice: {invoice_no}.'],
            ['sms_fee_waived', 'Application Fee Waived SMS', 'careers', '{company}: Your fee waiver was applied to application {application_code}.'],
            ['sms_fee_refunded', 'Fee Refunded SMS', 'careers', '{company}: Refund of {currency} {amount} initiated for {application_code}.'],
            ['sms_account_created', 'Account Created SMS', 'auth', 'Welcome to {company}, {name}! Sign in with {email}. OTP: {otp_code}. Check email for temp password.'],
            ['sms_first_login_otp', 'First-Login 6-Digit OTP SMS', 'auth', '{company} security code: {otp_code}. Valid 24h. Do not share with anyone.'],
            ['sms_2fa_code', '2FA Login Code SMS', 'auth', '{company} 2FA code: {otp_code}. Expires in 10 minutes.'],
            ['sms_app_shortlisted', 'Shortlisted Notice SMS', 'careers', 'Great news {name}! You are shortlisted for {job_title} at {company}. Check your email.'],
            ['sms_interview_invite', 'Interview Invite SMS', 'careers', '{company}: Interview for {job_title} scheduled on {interview_date}. Details sent via email.'],
            ['sms_interview_reminder', 'Interview Reminder SMS', 'careers', 'Reminder: Your {company} interview for {job_title} is tomorrow at {interview_date}.'],
            ['sms_offer_sent', 'Offer Letter Ready SMS', 'careers', 'Congrats {name}! Your {company} offer letter for {job_title} is ready to e-sign. Check email.'],
            ['sms_offer_signed', 'Welcome Aboard SMS', 'careers', 'Welcome to the {company} team, {name}! Signed offer confirmed.'],
            ['sms_app_rejected', 'Polite Decline SMS', 'careers', 'Hi {name}, thank you for applying to {company} ({application_code}). We have emailed an update.'],
            ['sms_draft_reminder', 'Draft Reminder SMS', 'careers', 'Hi {name}, finish your saved {job_title} draft on {company} before it expires.'],
            ['sms_agent_verify_prompt', 'Referral Partner Verification Reminder SMS', 'verification', '{company}: Complete referral partner verification to access your Remitova partner tools. Review your account for any required deposit.'],
            ['sms_agent_fee_credited', 'Deposit Credited SMS', 'verification', '{company}: Your refundable {currency} {amount} deposit is credited to your wallet. Bal: {currency} {wallet_balance}.'],
            ['sms_agent_approved', 'Referral Partner Approved SMS', 'verification', 'Congrats {name}! Your {company} referral partner account ({agent_code}) is verified. Code: {referral_code}.'],
            ['sms_agent_kyc_retry', 'Referral Partner Verification Retry SMS', 'verification', '{company}: Please review your verification request and securely update your identity document in your Remitova workspace.'],
            ['sms_commission_earned', 'Commission Earned SMS', 'payout', '{company}: You earned {currency} {amount} commission! View details in your wallet.'],
            ['sms_withdrawal_received', 'Withdrawal Request SMS', 'payout', '{company}: Withdrawal request of {currency} {amount} queued for next payout cycle.'],
            ['sms_payout_sent', 'Payout Sent SMS', 'payout', '{company}: Payout of {currency} {amount} sent! Download your receipt in your portal.'],
            ['sms_wallet_topup', 'Wallet Top-Up SMS', 'wallet', '{company}: Wallet credited {currency} {amount}. New bal: {currency} {wallet_balance}.'],
            ['sms_wallet_spend', 'Wallet Spend SMS', 'wallet', '{company}: {currency} {amount} used from wallet. New bal: {currency} {wallet_balance}.'],
            ['sms_wallet_frozen', 'Wallet Security Hold SMS', 'wallet', '{company}: Your wallet is temporarily on hold. Contact {support_email}.'],
            ['sms_ticket_update', 'Support Ticket Reply SMS', 'support', '{company} Support replied to your ticket. Sign in to view the response.'],
            ['sms_service_enquiry', 'Service Enquiry Received SMS', 'services', '{company}: We received your enquiry about {service_name}. Our team will follow up. Track: {url}'],
            ['sms_project_brief', 'Project Brief Received SMS', 'services', '{company}: Project brief {reference} received. We will review and follow up. View: {url}'],
            ['sms_service_order', 'Service Order Received SMS', 'services', '{company}: Order {order_number} received for {service_name}. Invoice: {url}'],
            ['sms_service_order_update', 'Service Order Update SMS', 'services', '{company}: Order {order_number} is now {status}. Details: {url}'],
            ['sms_service_payment', 'Service Payment Confirmation SMS', 'billing', '{company}: Payment {amount} {currency} received (Ref {reference}). Invoice: {url}'],
            ['sms_hosting_ready', 'Hosting Service Ready SMS', 'services', '{company}: Your {service_name} service is ready. Sign in to view access details: {url}'],
            ['sms_domain_request', 'Domain Request Received SMS', 'services', '{company}: Domain request for {domain} received (Ref {reference}). Not yet registered. Track: {url}'],
            ['sms_support_request', 'Support Request Received SMS', 'support', '{company}: Support request {ticket_number} received. Track updates: {url}'],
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
                    'channel' => 'sms',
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
            ->where('channel', 'sms')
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
                'body' => '{company}: This legacy marketplace message is retired. For current digital services or support, visit your service workspace.',
                'is_active' => false,
                'updated_at' => $now,
            ]);
        \Illuminate\Support\Facades\DB::table('career_comm_templates')
            ->where('channel', 'sms')
            ->whereIn('template_key', ['sms_fee_paid', 'sms_fee_waived', 'sms_fee_refunded'])
            ->update([
                'name' => 'Retired applicant-fee notification',
                'category' => 'archived',
                'subject' => null,
                'body' => '{company}: Applicant fees are retired. Employment applications are free. See historical records in your account.',
                'is_active' => false,
                'updated_at' => $now,
            ]);
    }
}
