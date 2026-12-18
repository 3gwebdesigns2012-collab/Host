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
 * Tenant-branded recruiting, account, billing and Remitova service email templates.
 */
class EmailTemplatesSeeder extends Seeder
{
    /**
     * Polite, professional, tenant-branded email templates for existing workflows and digital services.
     *
     * @return array<int, array{0:string,1:string,2:string,3:string,4:string}>
     */
    public static function definitions(): array
    {
        return [
            ['application_received', 'Application Received — No Fee Charged', 'careers', 'We received your application for {job_title} at {company}', '<p>Dear {name},</p><p>Thank you for applying for <strong>{job_title}</strong> ({application_code}). Your application has been received. There is no application or processing fee. Track progress anytime: <a href="{track_url}">{track_url}</a>.</p><p>Warm regards,<br>{company} Talent Team</p>'],
            ['application_fee_receipt', 'Official Application Fee Receipt', 'careers', 'Receipt {invoice_no} — {company}', '<p>Dear {name},</p><p>Please find your official confirmation for application fee payment of <strong>{currency} {fee_amount}</strong> for <strong>{job_title}</strong>. Retain reference <strong>{invoice_no}</strong> for your records.</p><p>Thank you,<br>{company}</p>'],
            ['application_fee_waived', 'Application Fee Waiver Confirmed', 'careers', 'Fee waiver applied — {application_code}', '<p>Dear {name},</p><p>Your waiver code has been approved for <strong>{job_title}</strong> at {company}. Your application ({application_code}) is now under review.</p>'],
            ['application_fee_refunded', 'Application Fee Refund Processed', 'careers', 'Refund confirmation — {application_code}', '<p>Dear {name},</p><p>A refund of <strong>{currency} {amount}</strong> for application {application_code} has been initiated. Please allow 2–5 business days for settlement.</p>'],
            ['application_draft_reminder_1', 'Abandoned Draft Reminder (24h)', 'careers', 'Finish your {job_title} application at {company}', '<p>Dear {name},</p><p>Your draft application for <strong>{job_title}</strong> is safely saved. Return whenever ready to complete your submission.</p>'],
            ['application_draft_reminder_2', 'Abandoned Draft Final Reminder (72h)', 'careers', 'Final reminder: {job_title} at {company}', '<p>Dear {name},</p><p>Friendly reminder that your saved draft for <strong>{job_title}</strong> expires soon. Reach us at {support_email} if you need assistance.</p>'],
            ['account_created_after_application', 'Candidate Account Created + Credentials', 'auth', 'Welcome to {company} — Your Account Is Ready', '<p>Dear {name},</p><p>An account has been created for you at <strong>{company}</strong> following your application ({application_code}) for <strong>{job_title}</strong>.</p><p>Login URL: <a href="{login_url}">{login_url}</a><br>Email: <strong>{email}</strong><br>Temporary Password: <strong>{temp_password}</strong><br>First-Login 6-Digit OTP: <strong>{otp_code}</strong></p><p>For your security, please confirm your OTP and set a personal password upon first sign-in.</p>'],
            ['first_login_otp', 'First-Login 6-Digit Security OTP', 'auth', 'Your {company} Verification Code: {otp_code}', '<p>Dear {name},</p><p>Your one-time 6-digit verification code is <strong style="font-size:20px;">{otp_code}</strong>. It expires in 24 hours. Never share this code with anyone.</p>'],
            ['resume_parsed_confirmation', 'Resume Parsed & Profile Updated', 'careers', 'We have processed your CV — {application_code}', '<p>Dear {name},</p><p>Your uploaded resume for <strong>{job_title}</strong> has been securely parsed to enrich your candidate profile while redacting sensitive identifiers.</p>'],
            ['application_under_review', 'Application Under Review', 'careers', 'Update on {application_code}: Under Review', '<p>Dear {name},</p><p>Our hiring team is currently reviewing your application for <strong>{job_title}</strong>. Thank you for your patience.</p>'],
            ['application_shortlisted', 'Congratulations — Shortlisted', 'careers', 'You have been shortlisted for {job_title} at {company}', '<p>Dear {name},</p><p>We are pleased to share that your application ({application_code}) for <strong>{job_title}</strong> has been shortlisted! We will reach out shortly with next steps.</p>'],
            ['interview_invitation', 'Interview Invitation', 'careers', 'Interview Invitation: {job_title} — {company}', '<p>Dear {name},</p><p>We would love to invite you to an interview for <strong>{job_title}</strong> on <strong>{interview_date}</strong> ({interview_location}). Reply to {support_email} if you need to reschedule.</p>'],
            ['interview_reminder_24h', 'Interview Reminder (24 Hours)', 'careers', 'Reminder: Your interview tomorrow with {company}', '<p>Dear {name},</p><p>Friendly reminder of your upcoming interview for <strong>{job_title}</strong> tomorrow at {interview_date}.</p>'],
            ['interview_rescheduled', 'Interview Rescheduled', 'careers', 'Updated interview time — {job_title}', '<p>Dear {name},</p><p>Your interview for <strong>{job_title}</strong> has been moved to <strong>{interview_date}</strong>. Thank you for your flexibility.</p>'],
            ['interview_thank_you', 'Post-Interview Thank You', 'careers', 'Thank you for interviewing with {company}', '<p>Dear {name},</p><p>Thank you for taking the time to speak with our panel regarding <strong>{job_title}</strong>. We will share feedback soon.</p>'],
            ['offer_letter_sent', 'Formal Offer Letter Ready for E-Sign', 'careers', 'Offer Letter: {job_title} at {company}', '<p>Dear {name},</p><p>Congratulations! Your formal offer letter for <strong>{job_title}</strong> is ready to review and sign electronically: <a href="{offer_url}">Open Offer Letter</a>.</p>'],
            ['offer_signed_welcome', 'Offer Accepted & Welcome Aboard', 'careers', 'Welcome to {company}, {name}!', '<p>Dear {name},</p><p>We received your signed offer letter for <strong>{job_title}</strong>. Welcome to the {company} family!</p>'],
            ['application_rejected', 'Polite Application Decline', 'careers', 'Update on your {job_title} application at {company}', '<p>Dear {name},</p><p>Thank you sincerely for applying for <strong>{job_title}</strong> ({application_code}) and sharing your background with us. After careful consideration, we are moving forward with other candidates whose experience more closely aligns with current needs. We appreciate your interest and encourage you to apply for future openings.</p><p>Warm wishes,<br>{company} Talent Team</p>'],
            ['application_withdrawn', 'Application Withdrawal Confirmed', 'careers', 'Application withdrawn — {application_code}', '<p>Dear {name},</p><p>As requested, your application ({application_code}) for <strong>{job_title}</strong> has been withdrawn. We wish you every success.</p>'],
            ['application_on_hold', 'Role Placed Temporarily On Hold', 'careers', 'Status update: {job_title} ({application_code})', '<p>Dear {name},</p><p>Recruitment for <strong>{job_title}</strong> is temporarily paused. Your profile remains prioritized once resumed.</p>'],
            ['talent_pool_invite', 'Talent Pool Invitation', 'careers', 'Join the {company} Priority Talent Network', '<p>Dear {name},</p><p>We were impressed by your profile and would be honored to keep you in our talent pool for upcoming opportunities at {company}.</p>'],
            ['job_alert_new_role', 'New Job Alert Match', 'careers', 'New opening matching your alerts: {job_title}', '<p>Hello {name},</p><p>A new position — <strong>{job_title}</strong> — has just been posted at {company}. Visit {site_url}/careers to view details.</p>'],
            ['background_check_notice', 'Verification & Reference Check Notice', 'careers', 'Reference check update — {job_title}', '<p>Dear {name},</p><p>As the final step for <strong>{job_title}</strong>, our HR team will be contacting your listed referees.</p>'],
            ['agent_welcome_unverified', 'Services Referral Partner Welcome — Verify to Unlock', 'verification', 'Welcome {name}! Complete partner verification to start referring clients', '<p>Dear {name},</p><p>Your Services Referral Partner account is ready! Complete your identity verification and complete any required refundable verification deposit to access referral links and eligible commission details.</p>'],
            ['agent_verification_reminder', 'Services Referral Partner Verification Reminder', 'verification', 'Complete your {company} referral partner verification', '<p>Dear {name},</p><p>Just one quick step remains to activate your referral partner workspace and review any verification credit in your wallet.</p>'],
            ['agent_verification_fee_paid', 'Verification Deposit Received & Credited', 'verification', 'Verification deposit credited to your {company} wallet!', '<p>Dear {name},</p><p>We received your refundable verification deposit of <strong>{currency} {amount}</strong> (Ref: {reference}). The full amount has been <strong>credited immediately to your wallet</strong> (Balance: {currency} {wallet_balance}).</p>'],
            ['agent_verification_approved', 'Services Referral Partner Account Verified & Unlocked', 'verification', '🎉 You are now a Verified {company} Services Referral Partner!', '<p>Dear {name},</p><p>Congratulations! Your referral partner account (<strong>{agent_code}</strong>) is verified. Your referral code is <strong>{referral_code}</strong>. Review your partner resources and wallet in your Remitova workspace.</p>'],
            ['agent_verification_rejected', 'Verification Document Resubmission Needed', 'verification', 'Action needed on your {company} referral partner verification', '<p>Dear {name},</p><p>Please review the verification request and securely upload a clearer identity document in your Remitova workspace. Your wallet balance remains available in account billing.</p>'],
            ['wallet_credited', 'Wallet Credit Confirmation', 'wallet', '{currency} {amount} credited to your {company} wallet', '<p>Dear {name},</p><p>Your wallet has been credited with <strong>{currency} {amount}</strong>. Updated balance: <strong>{currency} {wallet_balance}</strong>.</p>'],
            ['wallet_debited', 'Wallet Debit Confirmation', 'wallet', '{currency} {amount} debited from your {company} wallet', '<p>Dear {name},</p><p>A debit of <strong>{currency} {amount}</strong> was posted to your wallet. Updated balance: <strong>{currency} {wallet_balance}</strong>.</p>'],
            ['wallet_topup_success', 'Wallet Top-Up Successful', 'wallet', 'Wallet top-up confirmed — {company}', '<p>Dear {name},</p><p>Your voluntary top-up of <strong>{currency} {amount}</strong> succeeded. Balance: {currency} {wallet_balance}.</p>'],
            ['wallet_spend_receipt', 'Wallet Purchase Receipt', 'wallet', 'Service paid from wallet — {company}', '<p>Dear {name},</p><p>Thank you! You spent <strong>{currency} {amount}</strong> from your wallet toward platform promotional services.</p>'],
            ['wallet_frozen_notice', 'Wallet Temporarily Frozen Notice', 'wallet', 'Important security notice on your {company} wallet', '<p>Dear {name},</p><p>Your wallet has been temporarily frozen for a routine review. Please contact {support_email} for rapid resolution.</p>'],
            ['wallet_unfrozen_notice', 'Wallet Re-Activated', 'wallet', 'Your {company} wallet is active again', '<p>Dear {name},</p><p>Good news — your wallet has been restored to active status.</p>'],
            ['wallet_monthly_statement', 'Monthly Wallet Statement Ready', 'wallet', 'Your monthly {company} wallet statement', '<p>Dear {name},</p><p>Your monthly statement is ready to download as PDF or CSV from the Remitova wallet and billing workspace.</p>'],
            ['commission_earned_pending', 'New Referral Commission Pending', 'payout', 'You earned a new commission on {company}!', '<p>Dear {name},</p><p>Great work! A referred client completed a transaction generating <strong>{currency} {amount}</strong> pending commission.</p>'],
            ['commission_approved', 'Referral Commission Approved & Credited', 'payout', 'Commission approved: {currency} {amount}', '<p>Dear {name},</p><p>Your commission of <strong>{currency} {amount}</strong> has been approved and added to your withdrawable balance.</p>'],
            ['withdrawal_requested', 'Withdrawal Request Received', 'payout', 'Withdrawal request received ({currency} {amount})', '<p>Dear {name},</p><p>We received your withdrawal request for <strong>{currency} {amount}</strong>. It will be processed on our next scheduled payout cycle.</p>'],
            ['withdrawal_approved_paid', 'Payout Disbursed Successfully', 'payout', 'Payout sent! {currency} {amount} — {company}', '<p>Dear {name},</p><p>Your net payout of <strong>{currency} {amount}</strong> has been disbursed. Download your WHT tax receipt from your portal.</p>'],
            ['withdrawal_failed_retry', 'Payout Retry Notice', 'payout', 'Action needed: Payout delivery retry', '<p>Dear {name},</p><p>Your payout could not be delivered on the first attempt. Please verify your mobile money or bank number inside your portal.</p>'],
            ['tier_upgraded', 'Services Referral Partner Tier Upgraded', 'payout', '🏆 Congratulations on reaching a higher Referral Partner Tier!', '<p>Dear {name},</p><p>Thanks to your outstanding referrals at {company}, you now qualify for higher commission percentages!</p>'],
            ['wht_certificate_ready', 'Withholding Tax Certificate Available', 'payout', 'Your {company} WHT tax certificate is ready', '<p>Dear {name},</p><p>Your statutory withholding tax receipt is ready for print/download inside your Payouts tab.</p>'],
            ['password_changed_notice', 'Password Changed Successfully', 'auth', 'Security alert: Password updated on {company}', '<p>Dear {name},</p><p>Your password was recently changed. If this was not you, contact {support_email} immediately.</p>'],
            ['admin_new_paid_application', 'Admin Alert: New Job Application', 'careers', 'New application received: {job_title} ({application_code})', '<p>Hello Admin,</p><p><strong>{name}</strong> submitted application {application_code} for {job_title}. No application fee was charged. Review the candidate record in the careers workspace.</p>'],
            ['admin_ai_shortlist_alert', 'Admin Alert: High-Scoring AI Candidate', 'careers', '⭐ High AI Score candidate for {job_title}', '<p>Hello Admin,</p><p>Our AI analyst strongly recommends reviewing {name} ({application_code}) for {job_title}.</p>'],
            ['gdpr_data_export_ready', 'Privacy Data Export Complete', 'auth', 'Your {company} personal data export', '<p>Dear {name},</p><p>Your requested personal data export has been fulfilled in compliance with data protection law.</p>'],
            ['dealer_welcome_referred', 'Welcome Referred Client', 'services', 'Welcome to {company} — your service referral is active', '<p>Dear {name},</p><p>Welcome to {company}. Your referral has been linked to your client account. Explore our digital services and contact us to discuss scope, delivery and pricing.</p>'],
            ['support_ticket_received', 'Support Ticket Confirmation', 'support', 'We received your support inquiry — {company}', '<p>Dear {name},</p><p>Our dedicated support team has received your ticket and will respond promptly. Reference: {support_email}.</p>'],
            ['support_ticket_resolved', 'Support Ticket Resolved', 'support', 'Your {company} support ticket is resolved', '<p>Dear {name},</p><p>We are glad we could help! Reply anytime if you need further assistance from {company}.</p>'],
            ['onboarding_checklist_complete', 'Onboarding Checklist Completed', 'verification', 'All onboarding steps complete — {company}', '<p>Dear {name},</p><p>Your profile, KYC, and security settings are 100% complete. Wishing you tremendous success with {company}!</p>'],
            ['service_enquiry_received', 'Service Enquiry Received', 'services', 'We received your service enquiry — {company}', '<p>Dear {name},</p><p>Thank you for asking about <strong>{service_name}</strong>. Our team will review your requirements and follow up at <a href="{url}">your workspace</a>.</p>'],
            ['project_brief_received', 'Project Brief Received', 'services', 'Project brief received: {project_title}', '<p>Dear {name},</p><p>We received your brief for <strong>{project_title}</strong> ({project_type}). Reference: <strong>{reference}</strong>. A Remitova specialist will review your goals and follow up with practical next steps.</p><p><a href="{url}">View your project brief</a></p>'],
            ['service_order_received', 'Service Order Received', 'services', 'Order {order_number} received — {service_name}', '<p>Dear {name},</p><p>Your order for <strong>{service_name}</strong> has been received. Order reference: <strong>{order_number}</strong>. Amount: {currency} {amount}. Review your invoice and order status at <a href="{url}">your account</a>.</p>'],
            ['service_order_updated', 'Service Order Update', 'services', 'Update on order {order_number}', '<p>Dear {name},</p><p>Your order <strong>{order_number}</strong> is now <strong>{status}</strong>.</p><p>{details}</p><p><a href="{url}">Review your order</a> or contact support if you need help.</p>'],
            ['payment_receipt_service', 'Service Payment Confirmation', 'billing', 'Payment received — {amount} ({reference})', '<p>Dear {name},</p><p>We received your payment of <strong>{currency} {amount}</strong> for Remitova services. Reference: <strong>{reference}</strong>. Review your invoice or receipt at <a href="{url}">your billing workspace</a>.</p>'],
            ['hosting_service_ready', 'Hosting Service Ready', 'services', 'Your hosting service is ready', '<p>Dear {name},</p><p>Your hosting service <strong>{service_name}</strong> is ready. Access service details securely from <a href="{url}">your Remitova workspace</a>. Contact {support_email} if you need setup assistance.</p>'],
            ['domain_request_received', 'Domain Request Received', 'services', 'We received your domain request for {domain}', '<p>Dear {name},</p><p>Your request for <strong>{domain}</strong> is under review. This is not a completed registration; a registrar must confirm final availability and pricing. Track your request at <a href="{url}">your workspace</a>.</p>'],
            ['support_request_received', 'Support Request Received', 'support', 'We received your support request {ticket_number}', '<p>Dear {name},</p><p>Your support request <strong>{ticket_number}</strong> is in our queue. The Remitova team will follow up through your support workspace: <a href="{url}">view request</a>.</p>'],
        ];
    }

    public function run(): void
    {
        $defs = self::definitions();
        $now = now();
        $rows = [];
        foreach (Tenant::query()->pluck('id') as $tid) {
            foreach ($defs as [$key, $name, $cat, $subject, $body]) {
                $rows[] = [
                    'tenant_id' => $tid,
                    'channel' => 'email',
                    'template_key' => $key,
                    'language_code' => 'en',
                    'name' => $name,
                    'category' => $cat,
                    'subject' => $subject,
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
            ->where('channel', 'email')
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
                'subject' => 'Workflow retired — {company}',
                'body' => '<p>This legacy marketplace notification is retired. For current software, hosting, cloud, cybersecurity or support services, contact {company} through the service workspace.</p>',
                'is_active' => false,
                'updated_at' => $now,
            ]);
        \Illuminate\Support\Facades\DB::table('career_comm_templates')
            ->where('channel', 'email')
            ->whereIn('template_key', ['application_fee_receipt', 'application_fee_waived', 'application_fee_refunded'])
            ->update([
                'name' => 'Retired applicant-fee notification',
                'category' => 'archived',
                'subject' => null,
                'body' => 'This applicant-fee workflow has been retired. Employment applications are free. Historical transactions remain available in the candidate record.',
                'is_active' => false,
                'updated_at' => $now,
            ]);
    }
}
