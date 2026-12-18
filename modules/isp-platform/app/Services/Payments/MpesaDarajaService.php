<?php
namespace App\Services\Payments;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class MpesaDarajaService
{
    private function base(array $credentials): string
    {
        return ($credentials['environment'] ?? 'sandbox')==='live' ? 'https://api.safaricom.co.ke' : 'https://sandbox.safaricom.co.ke';
    }
    private function token(array $credentials): string
    {
        $key=(string)($credentials['consumer_key'] ?? ''); $secret=(string)($credentials['consumer_secret'] ?? '');
        if($key==='' || $secret==='') throw new RuntimeException('M-Pesa Daraja consumer credentials are missing');
        $cacheKey='daraja.token.'.hash('sha256',$this->base($credentials).'|'.$key);
        return Cache::remember($cacheKey,now()->addMinutes(55),function() use($credentials,$key,$secret) {
            $r=Http::withBasicAuth($key,$secret)->acceptJson()->timeout(10)->get($this->base($credentials).'/oauth/v1/generate',['grant_type'=>'client_credentials'])->throw();
            $token=(string)($r->json('access_token') ?? ''); if($token==='') throw new RuntimeException('M-Pesa OAuth returned no access token'); return $token;
        });
    }
    /** Kenyan mobile numbers → 2547XXXXXXXX / 2541XXXXXXXX (the format Daraja uses in STK requests and callbacks). @return string the normalised number, or '' when it is not a Kenyan mobile number */
    public static function normalisePhone(string $phone): string
    {
        $phone = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($phone, '0') && strlen($phone) === 10) { $phone = '254'.substr($phone, 1); }
        return preg_match('/^254[17]\d{8}$/', $phone) === 1 ? $phone : '';
    }

    public function stkPush(array $credentials, string $phone, int $amountKes, string $reference, string $callbackUrl): array
    {
        $short=(string)($credentials['short_code'] ?? ''); $passkey=(string)($credentials['passkey'] ?? '');
        if($short==='' || $passkey==='' || $amountKes<1) throw new RuntimeException('M-Pesa STK credentials or amount are invalid');
        $phone=preg_replace('/\D+/','',$phone);
        if(str_starts_with($phone,'0')) $phone='254'.substr($phone,1);
        elseif(str_starts_with($phone,'+')) $phone=substr($phone,1);
        if(!preg_match('/^254\d{9}$/',$phone)) throw new RuntimeException('Enter a valid Kenyan M-Pesa phone number');
        $timestamp=now()->format('YmdHis'); $password=base64_encode($short.$passkey.$timestamp);
        $body=['BusinessShortCode'=>$short,'Password'=>$password,'Timestamp'=>$timestamp,'TransactionType'=>$credentials['transaction_type'] ?? 'CustomerPayBillOnline','Amount'=>$amountKes,'PartyA'=>$phone,'PartyB'=>$short,'PhoneNumber'=>$phone,'CallBackURL'=>$callbackUrl,'AccountReference'=>substr('NB'.preg_replace('/[^A-Za-z0-9]/','',$reference),0,12),'TransactionDesc'=>'Internet access'];
        return Http::withToken($this->token($credentials))->acceptJson()->asJson()->timeout(12)->post($this->base($credentials).'/mpesa/stkpush/v1/processrequest',$body)->throw()->json() ?? [];
    }
}
