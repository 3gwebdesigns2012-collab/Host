<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\NotificationTrigger;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/** Seeds Remitova service, account, billing and support notifications across email, SMS and WhatsApp. */
class NotificationTriggersSeeder extends Seeder
{
    public function run(): void
    {
        $triggers = [];

        // Keep stable event keys for existing callers, but make every customer-facing message Remitova-specific.
        // The old event keys for automotive-only workflows are retained as disabled records for backward compatibility.
        $serviceCopy = [
            'user_registered' => ['Welcome to Remitova', 'Welcomes a new customer to the digital-services workspace.', 'Welcome to {site_name}, {name}', "Hello {name},\n\nWelcome to {site_name}. Your {account_type} account is ready. Explore software, hosting, cloud, security, growth and support services: {url}", 'Welcome to {site_name}, {name}. Explore digital services: {url}', "Karibu *{site_name}*, {name}! Your account is ready. Explore digital services: {url}", '{name}, {email}, {account_type}, {url}, {site_name}'],
            'inquiry_received' => ['New Client Service Enquiry', 'Notifies the Remitova team or service provider of a customer enquiry.', 'New service enquiry: {service_name}', "Hello {name},\n\n{client_name} sent an enquiry about {service_name}.\nMessage: {message}\n\nReview and respond from your workspace: {url}", '{site_name}: New enquiry about {service_name} from {client_name}. Review: {url}', "📩 *New service enquiry*\n{client_name} asked about *{service_name}*.\n{url}", '{name}, {client_name}, {client_phone}, {service_name}, {message}, {url}, {site_name}'],
            'payment_received' => ['Service Payment Confirmed', 'Confirms a payment and links to the relevant receipt or invoice.', 'Payment received — {amount} (Ref {reference})', "Hello {name},\n\nWe received your payment of {amount} for Remitova services (reference {reference}). Your receipt or invoice is available here: {url}", '{site_name}: Payment of {amount} received (Ref {reference}). Receipt: {url}', "✅ Payment received: *{amount}* (Ref {reference}).\nReceipt: {url}", '{name}, {amount}, {reference}, {url}, {site_name}'],
            'kyc_approved' => ['Account Verification Approved', 'Confirms approval of customer or service-partner account verification.', 'Your {site_name} verification is approved', "Congratulations {name},\n\nYour account verification has been approved. You can now continue setting up your Remitova service workspace: {url}", '{site_name}: Your account verification is approved. Continue setup: {url}', "🛡️ Your *{site_name}* account verification is approved. Continue setup: {url}", '{name}, {url}, {site_name}'],
            'kyc_rejected' => ['Verification Update Required', 'Explains how to update account verification documents.', 'Action needed: update your {site_name} verification', "Hello {name},\n\nWe need an update to your account verification: {reason}\nReview the requested changes securely here: {url}", '{site_name}: Verification update needed ({reason}). Review: {url}', "⚠️ Please update your account verification: {reason}\nReview securely: {url}", '{name}, {reason}, {url}, {site_name}'],
            'subscription_expiring' => ['Service Plan Renewal Reminder', 'Reminds customers before a service plan or subscription expires.', 'Your {package_name} plan expires in {days_left} days', "Hello {name},\n\nYour {package_name} plan expires on {expires_on}. Review renewal options to avoid interruption to your digital services: {url}", '{site_name}: {package_name} expires on {expires_on}. Review renewal options: {url}', "⏰ *{package_name}* expires on {expires_on}. Review renewal options: {url}", '{name}, {package_name}, {days_left}, {expires_on}, {url}, {site_name}'],
            'package_upgraded' => ['Service Package Activated', 'Confirms activation of a purchased or upgraded service package.', 'Your {package_name} package is active on {site_name}', "Hello {name},\n\nYour payment of {amount} is confirmed and {package_name} is active until {expires_at}.\n{details}\n\nManage your services and billing: {url}", '{site_name}: {package_name} is active until {expires_at}. Manage services: {url}', "🎉 *{package_name} is active!*\nAmount: {amount} · Until: {expires_at}\n{details}\n{url}", '{name}, {package_name}, {amount}, {expires_at}, {service_details}, {details}, {url}, {site_name}'],
            'package_expiry_reminder' => ['Service Plan Expiry Reminder', 'Reminds a customer when a service package is nearing expiry.', 'Action needed: {package_name} expires in {time_left}', "Hello {name},\n\nYour {package_name} plan expires on {expires_at} ({time_left}). Renew or contact support to keep your service available: {url}", '{site_name}: {package_name} expires {expires_at} ({time_left}). Renew: {url}', "⏰ *{package_name}* expires in *{time_left}* ({expires_at}). Review renewal: {url}", '{name}, {package_name}, {time_left}, {expires_at}, {url}, {site_name}'],
            'package_expired_downgraded' => ['Service Plan Expired', 'Explains a service-plan lapse and directs the customer to account options.', 'Your {package_name} plan has expired', "Hello {name},\n\nYour {package_name} plan expired on {expires_at}. Your account remains available; some paid services may be paused.\n{details}\n\nReview plans or contact support: {url}", '{site_name}: {package_name} expired. Review service options: {url}', "⚠️ *{package_name}* has expired. Review service options or contact support: {url}", '{name}, {package_name}, {expires_at}, {service_details}, {details}, {url}, {site_name}'],
            'admin_user_welcome' => ['Your Remitova Account Is Ready', 'Shares account access instructions with an admin-created user.', 'Your {site_name} account is ready', "Hello {name},\n\nYour {user_type} account is ready.\nEmail: {email}\nTemporary password: {password}\nSign in: {url}\nExpires: {expiry_date}\n\nChange your temporary password after signing in.", '{site_name}: Your account is ready. Sign in: {url}', "👋 Your *{site_name}* account is ready. Sign in securely: {url}", '{name}, {email}, {password}, {user_type}, {expiry_date}, {url}, {site_name}'],
            'sales_agent_payout' => ['Referral Commission Payout Sent', 'Notifies a Remitova referral partner when commission is paid.', 'Referral payout sent: {amount} ({reference})', "Hello {name},\n\nYour referral commission payout of {amount} (after applicable withholding of {wht_amount}) was sent via {gateway}.\nReference: {reference}\n\nView your statement: {url}", '{site_name}: Referral payout of {amount} sent. Ref: {reference}. Statement: {url}', "💸 Referral payout sent: *{amount}* via {gateway}. Ref: {reference}.\n{url}", '{name}, {amount}, {wht_amount}, {gateway}, {destination}, {reference}, {url}, {site_name}'],
            'job_application_received' => ['Application Received', 'Confirms receipt of a job application to Remitova.', 'Application received: {job_title} ({application_code})', "Hello {name},\n\nThank you for applying for {job_title} at {site_name}.\nReference: {application_code}\n{details}\n\nTrack your application: {url}", '{site_name}: Application received for {job_title}. Ref {application_code}. Track: {url}', "📄 We received your application for *{job_title}*. Ref: {application_code}.\n{url}", '{name}, {job_title}, {application_code}, {details}, {url}, {site_name}'],
            'account_otp_verification' => ['Account Verification Code', 'Delivers one-time codes for account verification.', 'Your {site_name} verification code: {otp_code}', "Hello {name},\n\nUse {otp_code} to verify your {site_name} account. It expires in {expires_minutes} minutes. Never share this code.", '{site_name} code: {otp_code}. Expires in {expires_minutes} min. Never share it.', "🔐 *{site_name} code:* {otp_code} (expires in {expires_minutes} min). Never share it.", '{name}, {otp_code}, {expires_minutes}, {url}, {site_name}'],
            'password_reset_requested' => ['Password Reset Requested', 'Provides a secure password reset link.', 'Reset your {site_name} password', "Hello {name},\n\nA password reset was requested for your {site_name} account. Use this link within 60 minutes: {url}\n\nIf this was not you, contact support.", '{site_name}: Password reset requested. Check your email or use: {url}', "🔑 Password reset requested for your {site_name} account. If this wasn't you, contact support.", '{name}, {email}, {url}, {site_name}'],
            'password_reset_confirmed' => ['Password Changed', 'Confirms a password change and directs customers to support if unexpected.', 'Your {site_name} password was updated', "Hello {name},\n\nYour {site_name} password changed on {changed_at}. If this was not you, contact support immediately: {url}", '{site_name}: Your password changed on {changed_at}. Contact support if this was not you.', "✅ Your {site_name} password changed on {changed_at}. Contact support if this was not you.", '{name}, {email}, {changed_at}, {ip_address}, {url}, {site_name}'],
            'new_device_login_alert' => ['New Sign-In Alert', 'Alerts customers to a sign-in from a new device.', 'New sign-in to your {site_name} account', "Hello {name},\n\nA new sign-in occurred on {login_at}.\nDevice: {device}\nIP: {ip_address}\nIf you do not recognize it, secure your account: {url}", '{site_name}: New sign-in at {login_at} from {ip_address}. Secure your account if this was not you.', "🛡️ New {site_name} sign-in\nDevice: {device}\nTime: {login_at}\nSecure your account: {url}", '{name}, {ip_address}, {device}, {login_at}, {url}, {site_name}'],
            'direct_message_received' => ['New Workspace Message', 'Notifies a customer about a new message in their workspace.', 'New message from {sender_name} on {site_name}', "Hello {name},\n\n{sender_name} sent you a message:\n{message_preview}\n\nReply securely in your workspace: {url}", '{site_name}: New message from {sender_name}. View: {url}', "💬 New message from *{sender_name}*:\n{message_preview}\nReply: {url}", '{name}, {sender_name}, {message_preview}, {url}, {site_name}'],
            'payment_failed_retry' => ['Payment Not Completed', 'Explains a failed payment and provides a safe retry route.', 'Payment not completed — Ref {reference}', "Hello {name},\n\nYour payment of {amount} (reference {reference}) was not completed.\nReason: {reason}\n\nReview your invoice and retry securely: {url}", '{site_name}: Payment {amount} (Ref {reference}) was not completed. Retry securely: {url}', "❌ Payment not completed: {amount} (Ref {reference}).\nReason: {reason}\nRetry: {url}", '{name}, {amount}, {reference}, {reason}, {url}, {site_name}'],
            'trial_activated' => ['Service Trial Activated', 'Welcomes a customer activating a service package trial.', 'Your {package_name} trial is active', "Hello {name},\n\nYour {package_name} trial is active until {expires_at}.\n{details}\n\nExplore your service workspace: {url}", '{site_name}: {package_name} trial active until {expires_at}. Open: {url}', "🎁 *{package_name} trial is active* until {expires_at}.\n{url}", '{name}, {package_name}, {expires_at}, {service_details}, {details}, {url}, {site_name}'],
            'kyc_submitted' => ['Verification Documents Received', 'Confirms receipt of account verification documents.', 'Verification submitted to {site_name}', "Hello {name},\n\nWe received your verification documents. Our team will review them and update your account status. Track progress: {url}", '{site_name}: Verification documents received. Track status: {url}', "📋 We received your verification documents. Track status: {url}", '{name}, {url}, {site_name}'],
            'pro_profile_approved' => ['Technology Partner Profile Approved', 'Notifies an approved digital-services partner.', 'Your {category_name} partner profile is approved', "Congratulations {name},\n\nYour {category_name} service-partner profile is approved on {site_name}. View your profile: {url}", '{site_name}: Your {category_name} partner profile is approved. View: {url}', "🏅 Your *{category_name}* service-partner profile is approved: {url}", '{name}, {category_name}, {url}, {site_name}'],
            'support_ticket_replied' => ['Support Request Updated', 'Notifies a customer that support replied to their request.', 'Support update #{ticket_code}: {ticket_subject}', "Hello {name},\n\nOur support team replied to request #{ticket_code} ({ticket_subject}):\n{reply_text}\n\nView and reply: {url}", '{site_name}: Support replied to request #{ticket_code}. View: {url}', "🎧 Support update #{ticket_code}:\n{reply_text}\n{url}", '{name}, {ticket_code}, {ticket_subject}, {reply_text}, {url}, {site_name}'],
            'project_brief_received' => ['Project Brief Received', 'Confirms submission of a digital project brief.', 'We received your project brief — {project_title}', "Hello {name},\n\nThank you for sharing your {project_type} project brief, {project_title}. Reference: {reference}. A Remitova specialist will review your goals and follow up using the contact details you provided. For additional context, visit: {url}", '{site_name}: Project brief {reference} received. A Remitova specialist will follow up after review. {url}', "📝 We received your *{project_type}* brief, {project_title}. Ref: {reference}. Our team will follow up: {url}", '{name}, {project_type}, {project_title}, {reference}, {url}, {site_name}'],
            'contact_message_received' => ['Contact Enquiry Received', 'Confirms receipt of a general digital-services enquiry.', 'We received your message — {subject}', "Hello {name},\n\nThank you for contacting Remitova about {subject}. Your enquiry reference is {reference}. Our team will review it and follow up using the contact details you provided. Track your request or contact support: {url}", '{site_name}: We received your enquiry (Ref {reference}). Our team will follow up: {url}', "📩 We received your message about *{subject}* (Ref {reference}). Our team will follow up: {url}", '{name}, {subject}, {reference}, {url}, {site_name}'],
            'service_order_received' => ['Service Order Received', 'Confirms a digital-service order and invoice are ready.', 'Order {order_number} received — {service_name}', "Hello {name},\n\nWe received your order for {service_name}. Order: {order_number}. Amount: {amount} {currency}.\nReview your order and invoice: {url}", '{site_name}: Order {order_number} received for {service_name}. Amount {amount} {currency}. {url}', "✅ Order *{order_number}* received for *{service_name}*. Amount: {amount} {currency}.\n{url}", '{name}, {order_number}, {service_name}, {amount}, {currency}, {url}, {site_name}'],
            'order_created' => ['Order Received — Action May Be Required', 'Notifies the client when any order instance is created (storefront, API, admin and domain requests).', 'We received your order {order_number}', "Hello {name},\n\nWe received your order {order_number} for {service_name}.\nAmount: {amount} {currency}\nInvoice: {invoice_number}\n\nReview your order and pay the invoice securely: {url}\n\nThank you for choosing {site_name}.", '{site_name}: Order {order_number} received for {service_name}. Amount {amount} {currency}. {url}', "✅ Order *{order_number}* received for *{service_name}*.\nAmount: {amount} {currency}\nInvoice: {invoice_number}\n{url}", '{name}, {order_number}, {service_name}, {amount}, {currency}, {invoice_number}, {url}, {site_name}'],
            'order_created_admin' => ['New Platform Order', 'Alerts platform admins that a new order was placed (by a client, the API or on behalf of a client).', 'New order {order_number} — {amount} {currency}', "Hello {name},\n\nA new order was placed on {site_name}.\nOrder: {order_number}\nClient: {client_name} ({client_email})\nService: {service_name}\nAmount: {amount} {currency}\nInvoice: {invoice_number}\n\nOpen the order flow: {url}", '{site_name}: New order {order_number} from {client_name} — {amount} {currency}. {url}', "🆕 New order *{order_number}* from *{client_name}* — {amount} {currency}.\n{url}", '{name}, {order_number}, {client_name}, {client_email}, {service_name}, {amount}, {currency}, {invoice_number}, {url}, {site_name}'],
            'hosting_service_ready' => ['Hosting Service Ready', 'Confirms hosting activation and links to the secure service workspace without sending credentials.', 'Your hosting service is ready — {service_name}', "Hello {name},\n\nYour hosting service {service_name} has been activated. Sign in to open your control panel using the secure one-time access button: {url}\nNameservers: {nameservers}\n\nWe never send panel passwords by email.", '{site_name}: Hosting service {service_name} is ready. Access it securely from your workspace: {url}', "🎉 Your hosting service *{service_name}* is ready. Open it securely from your workspace: {url}\nNameservers: {nameservers}", '{name}, {service_name}, {nameservers}, {url}, {site_name}'],
            'hosting_plan_changed' => ['Hosting Plan Changed', 'Confirms a paid hosting plan upgrade was applied by the configured provider.', 'Hosting plan updated — {service_name}', "Hello {name},\n\nYour hosting plan change has been applied to {service_name}. Review the updated service and renewal details here: {url}\n\nProvider access credentials are never sent by email.", '{site_name}: Hosting plan changed for {service_name}. Review it securely: {url}', "✅ Your hosting plan for *{service_name}* has been updated. Review it securely: {url}", '{name}, {service_name}, {old_plan}, {new_plan}, {url}, {site_name}'],
            'domain_request_received' => ['Domain Request Received', 'Confirms a domain registration request is under review.', 'Domain request received: {domain}', "Hello {name},\n\nWe received your request for {domain} (reference {reference}). This is a request only; registration and final availability must be confirmed by a registrar. Track the request: {url}", '{site_name}: Domain request received for {domain} (Ref {reference}). Track: {url}', "🌐 Domain request received: *{domain}* (Ref {reference}). Registration is not complete yet.\n{url}", '{name}, {domain}, {reference}, {url}, {site_name}'],
            'service_order_updated' => ['Service Order Updated', 'Notifies a customer when a service order changes status.', 'Update on Remitova order {order_number}', "Hello {name},\n\nYour order {order_number} for {service_name} is now {status}.\n{details}\n\nReview your service order: {url}", '{site_name}: Order {order_number} for {service_name} is now {status}. {url}', "📦 Order *{order_number}* for *{service_name}* is now *{status}*.\n{details}\n{url}", '{name}, {order_number}, {service_name}, {status}, {details}, {url}, {site_name}'],
            'project_brief_updated' => ['Project Brief Updated', 'Notifies a customer when Remitova reviews or updates their project brief.', 'Project brief update: {project_title}', "Hello {name},\n\nYour project brief {reference} ({project_title}) is now {status}.\n{details}\n\nFor questions, contact the Remitova team: {url}", '{site_name}: Project {reference} ({project_title}) is now {status}. {url}', "📝 Project brief *{project_title}* is now *{status}*.\n{details}\n{url}", '{name}, {project_title}, {reference}, {status}, {details}, {url}, {site_name}'],
            'support_ticket_received' => ['Support Request Received', 'Confirms receipt of an IT service, project, billing, hosting, security or account support request.', 'We received your {category} support request {ticket_number}', "Hello {name},\n\nYour {category} support request {ticket_number} ({subject}) is in our queue. The Remitova team will reply through your support workspace: {url}", '{site_name}: {category} support request {ticket_number} received. Track it here: {url}', "🎧 Your *{category}* support request *{ticket_number}* is in our queue. Track it here: {url}", '{name}, {ticket_number}, {category}, {subject}, {url}, {site_name}'],
        ];
        $legacyEvents = [
            'listing_sold','saved_search_match','listing_sold_auto_archive','listing_published','listing_pending_review',
            'listing_rejected','listing_expiring_soon','listing_boost_activated','buyer_inquiry_confirmation',
            'wishlist_added','price_drop',
            'test_drive_booked','import_booking_created','import_status_updated','escrow_funded','escrow_released',
            'auction_outbid_alert','inspection_scheduled',
            'application_fee_paid','application_fee_waived','application_fee_receipt',
            'job_application_fee_paid','job_application_fee_received','job_application_payment_required',
        ];
        foreach ($serviceCopy as $eventKey => $copy) {
            $triggers[] = [
                'event_key' => $eventKey, 'name' => $copy[0], 'description' => $copy[1],
                'email_subject' => $copy[2], 'email_body' => $copy[3], 'sms_body' => $copy[4],
                'whatsapp_body' => $copy[5], 'available_placeholders' => $copy[6],
            ];
        }
        foreach ($legacyEvents as $eventKey) {
            $triggers[] = [
                'event_key' => $eventKey, 'name' => 'Legacy workflow disabled',
                'description' => 'This workflow is retired; Remitova now provides digital services and project support.',
                'email_subject' => 'Legacy workflow update from {site_name}',
                'email_body' => "Hello {name},\n\nThis workflow is no longer active. For current digital services or help with an existing request, contact Remitova support: {url}",
                'sms_body' => '{site_name}: This workflow is retired. Contact support for current services: {url}',
                'whatsapp_body' => "ℹ️ This workflow is retired. For current Remitova services or existing requests, contact support: {url}",
                'available_placeholders' => '{name}, {url}, {site_name}',
            ];
        }

        foreach ($triggers as $row) {
            $isLegacy = in_array($row['event_key'], $legacyEvents, true);
            $trigger = NotificationTrigger::query()->firstOrNew(['event_key' => $row['event_key']]);
            $isNew = ! $trigger->exists;
            $customCopy = $isNew ? [] : $trigger->only(['email_subject', 'email_body', 'sms_body', 'whatsapp_body', 'available_placeholders']);
            $trigger->fill($row);
            if ($isNew) {
                $trigger->fill(['is_active' => ! $isLegacy, 'send_email' => true, 'send_sms' => true, 'send_whatsapp' => true, 'send_push' => false]);
            } else {
                // Re-seeding updates defaults without discarding administrator-authored message copy.
                // Old automotive text is deliberately replaced as part of the Remitova migration.
                $legacyCopyPattern = '/automotive|dealership|vehicle|\\bbuyers?\\b|showroom|inspection|importer|seller/i';
                foreach ($customCopy as $field => $value) {
                    if (is_string($value) && trim($value) !== '' && ! preg_match($legacyCopyPattern, $value)) {
                        $trigger->{$field} = $value;
                    }
                }
                if ($isLegacy) {
                    $trigger->is_active = false;
                }
            }
            $trigger->save();
        }

        // Disable any older marketplace event keys that predate the explicit compatibility list above.
        // Keep their rows for audit/history, but overwrite stored copy so no legacy automotive text remains
        // available to a manual send or an accidentally re-enabled workflow.
        NotificationTrigger::query()
            ->whereNotIn('event_key', array_keys($serviceCopy))
            ->where(function ($query) {
                foreach ([
                    'listing_', 'buyer_', 'dealer_', 'vehicle_', 'import_', 'auction_', 'escrow_',
                    'rental_', 'parts_', 'mechanic_', 'insurance_', 'finance_', 'saved_search_', 'wishlist_',
                    'test_drive_', 'salvage_', 'inspection_', 'trade_in_',
                ] as $prefix) {
                    $query->orWhere('event_key', 'like', $prefix.'%');
                }
                $query->orWhereRaw('LEFT(event_key, 4) = ?', ['car_']);
                $query->orWhere(function ($copy) {
                    foreach (['%automotive%', '%vehicle%', '%vehicles%', '%car %', '%cars%', '%dealership%', '%showroom%', '%motor vehicle%', '%test drive%', '%auction%', '%car import%', '%vehicle import%', '%NTSA%', '%voitures%', '%kenya auto deals%', '%votara%'] as $legacyPhrase) {
                        foreach (['name', 'description', 'email_subject', 'email_body', 'sms_body', 'whatsapp_body'] as $column) {
                            $copy->orWhere($column, 'like', $legacyPhrase);
                        }
                    }
                });
            })
            ->update([
                'name' => 'Legacy workflow disabled',
                'description' => 'This marketplace workflow is retired. Contact Remitova support for current service or account assistance.',
                'email_subject' => 'Workflow retired — {site_name}',
                'email_body' => "Hello {name},\n\nThis legacy workflow is no longer active. For current digital services or help with an existing request, contact Remitova support: {url}",
                'sms_body' => '{site_name}: This legacy workflow is retired. Contact support for current services: {url}',
                'whatsapp_body' => "ℹ️ This legacy workflow is retired. For Remitova services or account help, contact support: {url}",
                'available_placeholders' => '{name}, {url}, {site_name}',
                'is_active' => false,
                'updated_at' => now(),
            ]);

        Setting::query()->whereIn('key', ['ecitizen.enabled', 'ecitizen.api_url', 'ecitizen.api_key', 'ecitizen.agency_code', 'brand.ntsa_licence_no'])->delete();

        // Default brand / 4x2 footer / service-scope notice / email tracking / Web Push settings
        $brandDefaults = [
            ['brand.company_legal_name', 'Remitova', 'brand', 'string'],
            ['brand.trade_name', 'Remitova', 'brand', 'string'],
            ['brand.tagline', 'Innovate. Develop. Dominate.', 'brand', 'string'],
            ['brand.registration_number', '', 'brand', 'string'],
            ['brand.kra_pin', '', 'brand', 'string'],
            ['brand.vat_number', '', 'brand', 'string'],
            ['brand.dpo_registration_no', '', 'brand', 'string'],
            ['brand.founded_year', '2024', 'brand', 'string'],
            ['brand.phone_primary', '', 'brand', 'string'],
            ['brand.phone_secondary', '', 'brand', 'string'],
            ['brand.phone_support', '', 'brand', 'string'],
            ['brand.whatsapp_number', '', 'brand', 'string'],
            ['brand.email_primary', '', 'brand', 'string'],
            ['brand.email_support', '', 'brand', 'string'],
            ['brand.email_sales', '', 'brand', 'string'],
            ['brand.email_dpo', '', 'brand', 'string'],
            ['brand.admin_alert_email', '', 'brand', 'string'],
            ['brand.physical_address', 'Nairobi, Kenya', 'brand', 'string'],
            ['brand.postal_address', 'P.O. Box 00100, Nairobi, Kenya', 'brand', 'string'],
            ['brand.county', 'Nairobi', 'brand', 'string'],
            ['brand.working_hours', 'Mon–Sat: 8:00 AM – 6:00 PM EAT', 'brand', 'string'],
            ['brand.mpesa_paybill', '', 'brand', 'string'],
            ['brand.mpesa_account', '', 'brand', 'string'],
            ['brand.bank_details', '', 'brand', 'string'],
            ['brand.about_short', 'Remitova helps organizations plan, build and operate Digital Services, infrastructure and business systems.', 'brand', 'string'],
            // Footer 4 columns + Row 2 rich text
            ['footer.col1_note', 'Digital services, infrastructure and practical support for growing teams.', 'brand', 'string'],
            ['footer.col2_title', 'Explore Remitova', 'brand', 'string'],
            ['footer.col3_title', 'Services & platform', 'brand', 'string'],
            ['footer.col4_title', 'Company & Contacts', 'brand', 'string'],
            ['footer.row2_text', 'Protect your accounts, review service scopes before ordering, and contact Remitova support through your workspace for assistance.', 'brand', 'string'],
            ['footer.copyright', '', 'brand', 'string'],
            // Social Media links
            ['social.facebook', '', 'brand', 'string'],
            ['social.twitter', '', 'brand', 'string'],
            ['social.instagram', '', 'brand', 'string'],
            ['social.tiktok', '', 'brand', 'string'],
            ['social.youtube', '', 'brand', 'string'],
            ['social.linkedin', '', 'brand', 'string'],
            ['social.whatsapp_channel', '', 'brand', 'string'],
            ['social.telegram', '', 'brand', 'string'],
            // Public contacts + anti-fraud disclaimer (user explicitly requested NO login gate by default!)
            ['service_safety.show_notice', '1', 'service_safety', 'boolean'],
            ['service_safety.notice_text', 'Service information and indicative prices are subject to confirmation. Review the agreed scope, provider details and payment terms before authorizing work.', 'service_safety', 'string'],
            // Email Open Tracking
            ['email_tracking.enabled', '1', 'email', 'boolean'],
            ['email_tracking.notify_admin_on_open', '1', 'email', 'boolean'],
            ['email_tracking.skip_admin_opens', '1', 'email', 'boolean'],
            // Web Push (free browser Notifications API + optional VAPID keys)
            ['push.enabled', '1', 'push', 'boolean'],
            ['push.mode', 'free_browser', 'push', 'string'],
            ['push.vapid_public_key', '', 'push', 'string'],
            ['push.vapid_private_key', '', 'push', 'secret'],
            ['push.vapid_subject', '', 'push', 'string'],
            ['push.onesignal_app_id', '', 'push', 'string'],
            // PWA Prompt (once per day per device)
            ['pwa.prompt_enabled', '1', 'pwa', 'boolean'],
            ['pwa.prompt_interval_hours', '24', 'pwa', 'integer'],
            ['pwa.app_short_name', 'Remitova', 'pwa', 'string'],
        ];

        foreach ($brandDefaults as [$k, $v, $g, $t]) {
            if (Setting::query()->where('key', $k)->doesntExist()) {
                Setting::setValue($k, $v, $g, $t, $t === 'secret');
            }
        }
    }
}
