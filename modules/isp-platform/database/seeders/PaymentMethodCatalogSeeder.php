<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class PaymentMethodCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $mobile=['mpesa_daraja'=>'M-Pesa Daraja','snapcashpay'=>'SnapCashPay','airtel_money'=>'Airtel Money','tkash'=>'Telkom T-Kash','equitel'=>'Equity Mobile / Equitel','pesalink'=>'Pesalink','kopokopo'=>'Kopo Kopo','flutterwave'=>'Flutterwave','paystack'=>'Paystack Kenya','dpo'=>'DPO Pay','pesapal'=>'Pesapal','intasend'=>'IntaSend','tingg'=>'Cellulant Tingg','jenga'=>'Equity Jenga','mula'=>'Mula','ussd'=>'USSD Pay','qr_pay'=>'QR Pay','cards'=>'Visa / Mastercard','bank_debit'=>'Bank Direct Debit','agent_cash'=>'Agent Cash','cheque'=>'Cheque','payment_links'=>'Mobile Money Pay Links','mpesa_global'=>'M-Pesa GlobalPay','mpesa_paybill'=>'M-Pesa Paybill / Till (manual confirmation)'];
        $banks=['kcb'=>'KCB Buni','equity_bank'=>'Equity Bank','cooperative'=>'Co-operative Bank','absa'=>'Absa','standard_chartered'=>'Standard Chartered','ncba'=>'NCBA','stanbic'=>'Stanbic','dtb'=>'DTB','family_bank'=>'Family Bank','i_and_m'=>'I&M Bank','prime'=>'Prime Bank','boa'=>'Bank of Africa','sbm'=>'SBM Bank','hfc'=>'HFC Bank','sidian'=>'Sidian Bank','ecobank'=>'Ecobank','gulf_african'=>'Gulf African Bank','first_community'=>'First Community Bank','credit_bank'=>'Credit Bank','victoria_commercial'=>'Victoria Commercial Bank','kingdom'=>'Kingdom Bank'];
        foreach ($mobile as $code=>$name) DB::table('payment_method_catalog')->updateOrInsert(['code'=>$code],['name'=>$name,'category'=>'mobile_money','updated_at'=>now(),'created_at'=>now()]);
        foreach ($banks as $code=>$name) DB::table('payment_method_catalog')->updateOrInsert(['code'=>'bank_'.$code],['name'=>$name,'category'=>'bank','updated_at'=>now(),'created_at'=>now()]);
        // Config-described aggregator adapters (config/aggregators.php); the main admin enables one per platform once credentials are validated.
        foreach (array_keys((array) config('aggregators', [])) as $code) { DB::table('payment_method_catalog')->updateOrInsert(['code'=>$code], ['name'=>config('aggregators.'.$code.'.name', ucfirst($code)), 'category'=>'mobile_money', 'globally_enabled'=>false, 'updated_at'=>now(), 'created_at'=>now()]); }
        DB::table('payment_method_catalog')->updateOrInsert(['code'=>'statement_import'],['name'=>'Bank Statement Import (CSV/OFX/MT940)','category'=>'bank_import','globally_enabled'=>false,'updated_at'=>now(),'created_at'=>now()]);
    }
}
