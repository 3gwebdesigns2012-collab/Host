<?php
namespace App\Services\Sms;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class AfricasTalkingService
{
    /** @return array<string,mixed> */
    public function balance(array $credentials): array
    {
        $username = trim((string)($credentials['username'] ?? ''));
        $apiKey = trim((string)($credentials['api_key'] ?? ''));
        if ($username === '' || $apiKey === '') {
            throw new RuntimeException('Africa\'s Talking credentials are required to check the balance');
        }

        $response = Http::acceptJson()->withHeaders(['apiKey' => $apiKey])->timeout(8)
            ->get('https://api.africastalking.com/version1/user', ['username' => $username])
            ->throw();
        $data = $response->json();

        return is_array($data) ? $data : [];
    }

    public function send(array $credentials, array $recipients, string $message, ?string $campaign=null, ?int $resellerId=null, bool $redactMessageForLogs=false): array
    {
        $username=(string)($credentials['username'] ?? ''); $apiKey=(string)($credentials['api_key'] ?? '');
        if($username==='' || $apiKey==='' || !$recipients) throw new RuntimeException('Africa\'s Talking credentials and recipients are required');
        $form=['username'=>$username,'to'=>implode(',',$recipients),'message'=>$message];
        if(!empty($credentials['sender_id'])) $form['from']=$credentials['sender_id'];
        $response=Http::asForm()->acceptJson()->withHeaders(['apiKey'=>$apiKey])->timeout(15)->post('https://api.africastalking.com/version1/messaging',$form);
        $data=$response->json() ?? []; $reports=$data['SMSMessageData']['Recipients'] ?? [];
        $mapped=[]; foreach($reports as $report) $mapped[(string)($report['number'] ?? '')]=$report;
        foreach($recipients as $to) {
            $report=$mapped[$to] ?? null;
            $statusCode=(int)($report['statusCode'] ?? 0);
            $logStatus=!$response->successful()?'failed':($statusCode===101?'sent':($statusCode===102?'queued':($report?'failed':'unknown')));
            $logMessage=$redactMessageForLogs?'[verification message redacted]':$message;
            $logResponse=json_encode($report ?? $data);
            if($redactMessageForLogs && is_string($logResponse)) {
                if(preg_match('/(?<!\\d)\\d{6}(?!\\d)/',$message,$codeMatch)) $logResponse=str_replace($codeMatch[0],'[REDACTED]',$logResponse);
                $logResponse=str_replace($message,'[verification message redacted]',$logResponse);
            }
            DB::table('sms_logs')->insert(['reseller_id'=>$resellerId,'provider'=>'africas_talking','recipient'=>$to,'message'=>$logMessage,'campaign'=>$campaign,'status'=>$logStatus,'type'=>count($recipients)>1?'bulk':'single','provider_response'=>$logResponse,'cost_minor'=>null,'created_at'=>now(),'updated_at'=>now()]);
        }
        if(!$response->successful()) throw new RuntimeException('Africa\'s Talking returned HTTP '.$response->status());
        return $data;
    }
}
