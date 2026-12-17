<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds 29 WhatsApp Business API providers + 20 Global & African SMS providers
 * with realistic API base URLs, auth types, international/country & telco capabilities.
 * All start inactive with 0.00 balance until Admin enters API credentials & balance.
 */
class MessagingProvidersSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('messaging_providers')) {
            return;
        }

        $now = now();
        $rows = [];

        $wa = [
            ['meta_cloud', 'Meta WhatsApp Cloud API', 'Global', 'https://graph.facebook.com/v20.0/{phone_number_id}/messages', 'bearer', 'https://developers.facebook.com/docs/whatsapp/cloud-api', 1, 0.014, 'USD', true, ['*'], ['*']],
            ['twilio_wa', 'Twilio WhatsApp API', 'Global', 'https://api.twilio.com/2010-04-01/Accounts/{account_sid}/Messages.json', 'basic', 'https://www.twilio.com/docs/whatsapp', 2, 0.005, 'USD', true, ['*'], ['*']],
            ['dialog360', '360dialog', 'Global / EU', 'https://waba.360dialog.io/v1/messages', 'header', 'https://docs.360dialog.com', 3, 0.015, 'USD', true, ['*'], ['*']],
            ['vonage_wa', 'Vonage Messages API', 'Global', 'https://api.nexmo.com/v1/messages', 'bearer', 'https://developer.vonage.com/en/messages/overview', 4, 0.006, 'USD', true, ['*'], ['*']],
            ['infobip_wa', 'Infobip WhatsApp', 'Global / Africa', 'https://api.infobip.com/whatsapp/1/message/text', 'header', 'https://www.infobip.com/docs/api/channels/whatsapp', 5, 0.012, 'USD', true, ['*'], ['*']],
            ['gupshup_wa', 'Gupshup', 'Global / Asia / Africa', 'https://api.gupshup.io/wa/api/v1/msg', 'header', 'https://docs.gupshup.io', 6, 0.008, 'USD', true, ['*'], ['*']],
            ['wati_wa', 'WATI', 'Global / SMB', 'https://live-server.wati.io/api/v1/sendSessionMessage', 'bearer', 'https://docs.wati.io', 7, 0.018, 'USD', true, ['*'], ['*']],
            ['interakt_wa', 'Interakt', 'Global / India / Africa', 'https://api.interakt.ai/v1/public/message/', 'basic', 'https://www.interakt.shop/resource-center', 8, 0.015, 'USD', true, ['*'], ['*']],
            ['aisensy_wa', 'AiSensy', 'Global', 'https://backend.aisensy.com/campaign/t1/api/v2', 'bearer', 'https://wiki.aisensy.com', 9, 0.014, 'USD', true, ['*'], ['*']],
            ['respond_io_wa', 'Respond.io', 'Global', 'https://api.respond.io/v2/contact/message', 'bearer', 'https://developers.respond.io', 10, 0.016, 'USD', true, ['*'], ['*']],
            ['messagebird_wa', 'Bird (MessageBird) WhatsApp', 'Global', 'https://conversations.messagebird.com/v1/send', 'header', 'https://docs.bird.com', 11, 0.009, 'USD', true, ['*'], ['*']],
            ['sinch_wa', 'Sinch Conversation API', 'Global', 'https://us.conversation.api.sinch.com/v1/projects/{account_sid}/messages:send', 'basic', 'https://developers.sinch.com', 12, 0.011, 'USD', true, ['*'], ['*']],
            ['cm_com_wa', 'CM.com WhatsApp Business', 'Global / EU / Africa', 'https://gw.cmtelecom.com/v1.0/message', 'header', 'https://developers.cm.com', 13, 0.013, 'USD', true, ['*'], ['*']],
            ['kaleyra_wa', 'Kaleyra WhatsApp', 'Global', 'https://api.kaleyra.io/v1/{account_sid}/messages', 'header', 'https://developers.kaleyra.io', 14, 0.012, 'USD', true, ['*'], ['*']],
            ['karix_wa', 'Karix', 'Global / MENA / Asia', 'https://rcmapi.instaalerts.zone/services/rcm/sendMessage', 'bearer', 'https://www.karix.com', 15, 0.012, 'USD', true, ['*'], ['*']],
            ['yellow_ai_wa', 'Yellow.ai', 'Global / Enterprise', 'https://cloud.yellow.ai/api/engagements/notifications/v2/push', 'header', 'https://docs.yellow.ai', 16, 0.015, 'USD', true, ['*'], ['*']],
            ['gallabox_wa', 'Gallabox', 'Global / SMB', 'https://server.gallabox.com/devapi/messages/whatsapp', 'header', 'https://docs.gallabox.com', 17, 0.014, 'USD', true, ['*'], ['*']],
            ['doubletick_wa', 'DoubleTick', 'Global', 'https://public.doubletick.io/whatsapp/message/text', 'bearer', 'https://doubletick.io', 18, 0.015, 'USD', true, ['*'], ['*']],
            ['zoko_wa', 'Zoko', 'Global / E-Commerce', 'https://chat.zoko.io/v2/message', 'header', 'https://docs.zoko.io', 19, 0.015, 'USD', true, ['*'], ['*']],
            ['trengo_wa', 'Trengo', 'Global / EU', 'https://app.trengo.com/api/v2/wa_sessions', 'bearer', 'https://developers.trengo.com', 20, 0.017, 'USD', true, ['*'], ['*']],
            ['turn_io_wa', 'Turn.io', 'Africa / Impact / Global', 'https://whatsapp.turn.io/v1/messages', 'bearer', 'https://whatsapp.turn.io/docs', 21, 0.010, 'USD', true, ['*'], ['*']],
            ['clickatell_wa', 'Clickatell WhatsApp', 'Africa / Global', 'https://platform.clickatell.com/v1/message', 'bearer', 'https://docs.clickatell.com', 22, 0.011, 'USD', true, ['*'], ['*']],
            ['africastalking_wa', "Africa's Talking WhatsApp", 'Pan-Africa', 'https://chat.africastalking.com/whatsapp/message/send', 'header', 'https://developers.africastalking.com', 23, 0.008, 'USD', true, ['KE', 'UG', 'TZ', 'RW', 'NG', 'GH', 'ZA', 'ZM', 'MW', 'ET'], ['*']],
            ['termii_wa', 'Termii WhatsApp', 'West & East Africa', 'https://api.ng.termii.com/api/send/template', 'bearer', 'https://developers.termii.com', 24, 0.009, 'USD', true, ['NG', 'GH', 'KE', 'UG', 'ZA', 'CM', 'CI'], ['*']],
            ['beem_wa', 'Beem Africa WhatsApp', 'East & Southern Africa', 'https://apicontacts.beem.africa/v1/whatsapp/send', 'basic', 'https://docs.beem.africa', 25, 0.009, 'USD', true, ['TZ', 'KE', 'UG', 'RW', 'ZM', 'ZA', 'CD'], ['*']],
            ['ultramsg_wa', 'UltraMsg', 'Global', 'https://api.ultramsg.com/{account_sid}/messages/chat', 'query', 'https://docs.ultramsg.com', 26, 0.002, 'USD', true, ['*'], ['*']],
            ['greenapi_wa', 'Green-API', 'Global', 'https://api.green-api.com/waInstance{account_sid}/sendMessage/{api_key}', 'custom', 'https://green-api.com/en/docs', 27, 0.002, 'USD', true, ['*'], ['*']],
            ['whapi_cloud_wa', 'Whapi.Cloud', 'Global', 'https://gate.whapi.cloud/messages/text', 'bearer', 'https://whapi.readme.io', 28, 0.003, 'USD', true, ['*'], ['*']],
            ['evolution_api_wa', 'Evolution API (Self-Hosted)', 'Self-Hosted / Global', 'https://your-evolution-host/message/sendText/{sender_id}', 'header', 'https://doc.evolution-api.com', 29, 0.000, 'USD', true, ['*'], ['*']],
        ];

        foreach ($wa as $p) {
            $rows[] = [
                'channel' => 'whatsapp',
                'slug' => $p[0],
                'name' => $p[1],
                'region_focus' => $p[2],
                'api_base_url' => $p[3],
                'auth_type' => $p[4],
                'extra_config_json' => json_encode(['docs_url' => $p[5]]),
                'is_active' => false,
                'priority' => $p[6],
                'credit_balance' => 0,
                'cost_per_message' => $p[7],
                'balance_currency' => $p[8],
                'min_balance_threshold' => 0,
                'supports_international' => $p[9],
                'supports_otp' => true,
                'supports_media' => true,
                'supported_countries_json' => json_encode($p[10]),
                'supported_telcos_json' => json_encode($p[11]),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $sms = [
            ['twilio_sms', 'Twilio Global SMS', 'Global (180+ countries)', 'https://api.twilio.com/2010-04-01/Accounts/{account_sid}/Messages.json', 'basic', 'https://www.twilio.com/docs/sms', 1, 0.045, 'USD', true, ['*'], ['*']],
            ['vonage_sms', 'Vonage (Nexmo) SMS', 'Global', 'https://rest.nexmo.com/sms/json', 'bearer', 'https://developer.vonage.com/en/messaging/sms/overview', 2, 0.038, 'USD', true, ['*'], ['*']],
            ['infobip_sms', 'Infobip Global SMS', 'Global / Tier-1 Direct', 'https://api.infobip.com/sms/2/text/advanced', 'header', 'https://www.infobip.com/docs/api/channels/sms', 3, 0.035, 'USD', true, ['*'], ['*']],
            ['sinch_sms', 'Sinch SMS API', 'Global', 'https://us.sms.api.sinch.com/xms/v1/{account_sid}/batches', 'bearer', 'https://developers.sinch.com/docs/sms', 4, 0.036, 'USD', true, ['*'], ['*']],
            ['plivo_sms', 'Plivo SMS', 'Global (190+ countries)', 'https://api.plivo.com/v1/Account/{account_sid}/Message/', 'basic', 'https://www.plivo.com/docs/sms', 5, 0.034, 'USD', true, ['*'], ['*']],
            ['messagebird_sms', 'Bird (MessageBird) SMS', 'Global', 'https://rest.messagebird.com/messages', 'header', 'https://docs.bird.com', 6, 0.037, 'USD', true, ['*'], ['*']],
            ['telnyx_sms', 'Telnyx SMS', 'Global / US / EU / AF', 'https://api.telnyx.com/v2/messages', 'bearer', 'https://developers.telnyx.com/docs/messaging', 7, 0.025, 'USD', true, ['*'], ['*']],
            ['clicksend_sms', 'ClickSend SMS', 'Global', 'https://rest.clicksend.com/v3/sms/send', 'basic', 'https://developers.clicksend.com', 8, 0.041, 'USD', true, ['*'], ['*']],
            ['clickatell_sms', 'Clickatell SMS', 'Africa & Global', 'https://platform.clickatell.com/messages', 'bearer', 'https://docs.clickatell.com', 9, 0.029, 'USD', true, ['*'], ['*']],
            ['bandwidth_sms', 'Bandwidth Messaging', 'North America / Global', 'https://messaging.bandwidth.com/api/v2/users/{account_sid}/messages', 'basic', 'https://dev.bandwidth.com', 10, 0.019, 'USD', true, ['US', 'CA', 'GB', 'DE', 'FR', 'AU'], ['*']],
            ['aws_sns_sms', 'Amazon SNS SMS', 'Global (AWS 200+ regions)', 'https://sns.us-east-1.amazonaws.com/', 'custom', 'https://docs.aws.amazon.com/sns', 11, 0.028, 'USD', true, ['*'], ['*']],
            ['cm_com_sms', 'CM.com SMS Gateway', 'Global / EU / Africa', 'https://gw.cmtelecom.com/v1.0/message', 'header', 'https://developers.cm.com', 12, 0.032, 'USD', true, ['*'], ['*']],
            ['kaleyra_sms', 'Kaleyra Global SMS', 'Global', 'https://api.kaleyra.io/v1/{account_sid}/messages', 'header', 'https://developers.kaleyra.io', 13, 0.031, 'USD', true, ['*'], ['*']],
            ['bulksms_global', 'BulkSMS.com', 'South Africa / Global', 'https://api.bulksms.com/v1/messages', 'basic', 'https://www.bulksms.com/developer', 14, 0.024, 'USD', true, ['*'], ['*']],
            ['textlocal_sms', 'Textlocal (Webex)', 'UK / EU / India / Global', 'https://api.txtlocal.com/send/', 'query', 'https://api.txtlocal.com/docs', 15, 0.033, 'USD', true, ['GB', 'IE', 'IN', 'KE', 'NG', 'ZA'], ['*']],
            ['africastalking_sms', "Africa's Talking SMS", 'Pan-Africa Direct', 'https://api.africastalking.com/version1/messaging', 'header', 'https://developers.africastalking.com/docs/sms', 16, 0.008, 'USD', true, ['KE', 'UG', 'TZ', 'RW', 'NG', 'GH', 'ZA', 'ZM', 'MW', 'ET', 'BW', 'NA', 'ZW', 'SN', 'CI', 'CM'], ['safaricom', 'airtel', 'telkom', 'equitel', 'faiba', 'mtn', 'vodacom', 'tigo', 'halotel', 'glo', '9mobile', 'cellc', 'orange']],
            ['advanta_sms', 'Advanta Africa SMS', 'Kenya Local Bulk SMS', 'https://quicksms.advantasms.com/api/services/sendsms/', 'bearer', 'https://www.advantasms.com', 17, 0.005, 'USD', false, ['KE'], ['safaricom', 'airtel', 'telkom', 'equitel']],
            ['celcom_sms', 'Celcom Africa SMS', 'East Africa (Safaricom/Airtel)', 'https://isms.celcomafrica.com/api/services/sendsms/', 'bearer', 'https://celcomafrica.com', 18, 0.005, 'USD', false, ['KE', 'UG', 'TZ'], ['safaricom', 'airtel', 'telkom', 'mtn']],
            ['termii_sms', 'Termii Global/Africa SMS', 'West, East & South Africa', 'https://api.ng.termii.com/api/sms/send', 'bearer', 'https://developers.termii.com', 19, 0.011, 'USD', true, ['NG', 'GH', 'KE', 'UG', 'TZ', 'ZA', 'CM', 'CI', 'SN', 'US', 'GB'], ['mtn', 'airtel', 'glo', '9mobile', 'safaricom', 'vodacom']],
            ['beem_sms', 'Beem Africa SMS', 'Tanzania / East & South Africa', 'https://apisms.beem.africa/v1/send', 'basic', 'https://docs.beem.africa', 20, 0.009, 'USD', true, ['TZ', 'KE', 'UG', 'RW', 'ZM', 'ZA', 'CD', 'MW'], ['vodacom', 'airtel', 'tigo', 'halotel', 'safaricom', 'mtn']],
        ];

        foreach ($sms as $p) {
            $rows[] = [
                'channel' => 'sms',
                'slug' => $p[0],
                'name' => $p[1],
                'region_focus' => $p[2],
                'api_base_url' => $p[3],
                'auth_type' => $p[4],
                'extra_config_json' => json_encode(['docs_url' => $p[5]]),
                'is_active' => false,
                'priority' => $p[6],
                'credit_balance' => 0,
                'cost_per_message' => $p[7],
                'balance_currency' => $p[8],
                'min_balance_threshold' => 0,
                'supports_international' => $p[9],
                'supports_otp' => true,
                'supports_media' => false,
                'supported_countries_json' => json_encode($p[10]),
                'supported_telcos_json' => json_encode($p[11]),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('messaging_providers')->insertOrIgnore($chunk);
        }
    }
}
