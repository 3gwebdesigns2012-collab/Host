<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace Database\Seeders;

use App\Models\PaymentGateway;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Seeder 22 (Part 33): Multi-Gateway Payment Registry (M-Pesa Daraja, SnapCashPay, IntaSend, Paystack).
 * Seeded as inactive/sandbox placeholders so Admin enters encrypted credentials at /admin/settings/payments.
 */
class PaymentGatewaysSeeder extends Seeder
{
    public function run(): void
    {
        $gateways = [
            [
                'slug' => 'mpesa',
                'name' => 'M-Pesa Daraja (Lipa na M-Pesa)',
                'provider' => 'mpesa',
                'environment' => 'sandbox',
                'is_active' => false,
                'is_default' => true,
                'supported_currencies' => ['KES'],
                'min_amount' => 10,
                'max_amount' => 250000,
                'fee_percent' => 0.0,
                'fee_fixed_kes' => 0.0,
                'sort_order' => 1,
                'docs_url' => 'https://developer.safaricom.co.ke/',
                'description' => 'Safaricom M-Pesa STK Push, C2B Paybill/Till, B2C v3 automatic agent payouts & reversals.',
                'placeholder_creds' => [
                    'consumer_key' => '',
                    'consumer_secret' => '',
                    'shortcode' => '174379',
                    'passkey' => '',
                    'transaction_type' => 'CustomerPayBillOnline',
                    'callback_url' => '',
                    'b2c_shortcode' => '',
                    'initiator_name' => '',
                    'security_credential' => '',
                    'initiator_password' => '',
                    'b2c_command_id' => 'BusinessPayment',
                    'b2c_public_cert' => '',
                    'b2c_result_url' => '',
                    'b2c_timeout_url' => '',
                ],
            ],
            [
                'slug' => 'snapcashpay',
                'name' => 'SnapCashPay',
                'provider' => 'snapcashpay',
                'environment' => 'sandbox',
                'is_active' => false,
                'is_default' => false,
                'supported_currencies' => ['KES', 'UGX'],
                'min_amount' => 50,
                'max_amount' => 500000,
                'fee_percent' => 1.5,
                'fee_fixed_kes' => 0.0,
                'sort_order' => 2,
                'docs_url' => 'https://snapcashpay.com/docs',
                'description' => 'Fast Kenya/Uganda mobile checkout (M-Pesa & Airtel) & automatic agent withdrawal payouts (Mobile, Paybill & Till) via SnapCashPay API v1.',
                'placeholder_creds' => ['api_key' => '', 'api_secret' => '', 'merchant_id' => '', 'base_url' => ''],
            ],
            [
                'slug' => 'intasend',
                'name' => 'IntaSend (M-Pesa, Card & Bank)',
                'provider' => 'intasend',
                'environment' => 'sandbox',
                'is_active' => false,
                'is_default' => false,
                'supported_currencies' => ['KES', 'USD', 'GBP', 'EUR'],
                'min_amount' => 50,
                'max_amount' => 2000000,
                'fee_percent' => 2.5,
                'fee_fixed_kes' => 0.0,
                'sort_order' => 3,
                'docs_url' => 'https://developers.intasend.com/',
                'description' => 'Accept Visa/Mastercard, M-Pesa STK, PesaLink bank transfers & B2C payouts.',
                'placeholder_creds' => ['publishable_key' => '', 'secret_key' => '', 'wallet_id' => '', 'webhook_challenge' => ''],
            ],
            [
                'slug' => 'paystack',
                'name' => 'Paystack (Multi-Currency Cards & Mobile)',
                'provider' => 'paystack',
                'environment' => 'sandbox',
                'is_active' => false,
                'is_default' => false,
                'supported_currencies' => ['KES', 'NGN', 'GHS', 'ZAR', 'USD'],
                'min_amount' => 50,
                'max_amount' => 5000000,
                'fee_percent' => 2.9,
                'fee_fixed_kes' => 0.0,
                'sort_order' => 4,
                'docs_url' => 'https://paystack.com/docs/',
                'description' => 'Cards, mobile money, bank, USSD, subaccounts & split commissions (HMAC SHA-512).',
                'placeholder_creds' => ['public_key' => '', 'secret_key' => '', 'default_subaccount' => ''],
            ],
        ];

        foreach ($gateways as $row) {
            $creds = $row['placeholder_creds'];
            unset($row['placeholder_creds']);

            $existing = PaymentGateway::query()->where('slug', $row['slug'])->first();
            if (! $existing) {
                $gw = new PaymentGateway($row);
                $gw->setEncryptedCredentials($creds);
                $gw->save();
            }
        }

        if (Setting::query()->where('key', 'payments.global_test_mode')->doesntExist()) {
            Setting::setValue('payments.global_test_mode', false, 'payments', 'boolean');
        }
        if (Setting::query()->where('key', 'payments.etims_enabled')->doesntExist()) {
            Setting::setValue('payments.etims_enabled', false, 'payments', 'boolean');
        }
    }
}
