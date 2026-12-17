<?php
namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;

final class VertextService
{
    public function send(string $to, string $message, string $type = 'single', ?int $resellerId = null, ?string $apiKey = null, bool $redactMessageForLogs = false): array
    {
        $key = (string)($apiKey ?: config('services.vertext.key'));
        if ($key === '') throw new \RuntimeException('Vertext API key is not configured');
        $response = Http::timeout(8)->withHeaders(['X-API-Key'=>$key])->post('https://api.vertext.co.ke/v1/sms/send', ['to'=>$to,'message'=>$message]);
        $json = $response->json();
        $providerRejected = is_array($json) && $this->providerRejected($json);
        $accepted = $response->successful() && ! $providerRejected;
        $logMessage = $redactMessageForLogs ? '[verification message redacted]' : $message;
        $logResponse = json_encode($json ?? ['body'=>$response->body()]);
        if ($redactMessageForLogs && is_string($logResponse)) {
            if (preg_match('/(?<!\\d)\\d{6}(?!\\d)/', $message, $codeMatch)) { $logResponse = str_replace($codeMatch[0], '[REDACTED]', $logResponse); }
            $logResponse = str_replace($message, '[verification message redacted]', $logResponse);
        }
        DB::table('sms_logs')->insert(['reseller_id'=>$resellerId,'provider'=>'vertext','recipient'=>$to,'message'=>$logMessage,'status'=>$accepted ? 'sent' : 'failed','type'=>$type,'provider_response'=>$logResponse,'created_at'=>now(),'updated_at'=>now()]);
        if (!$response->successful()) throw new \RuntimeException('SMS delivery failed with provider status '.$response->status());
        if ($providerRejected) throw new \RuntimeException('Vertext rejected the SMS message.');
        return is_array($json) ? $json : ['status'=>'sent'];
    }

    /** Explicit provider failures override an otherwise successful HTTP status. */
    private function providerRejected(array $result): bool
    {
        $data = is_array($result['data'] ?? null) ? $result['data'] : [];
        $statusValue = $result['status'] ?? $data['status'] ?? null;
        $status = is_scalar($statusValue) ? strtolower(trim((string) $statusValue)) : '';
        $error = $result['error'] ?? $result['errors'] ?? $data['error'] ?? $data['errors'] ?? null;
        if ($error !== null && $error !== '' && $error !== [] && $error !== false && $error !== 0) { return true; }
        if (in_array($status, ['false', 'no'], true) || (is_numeric($status) && (float) $status >= 400)) { return true; }

        $rejection = '/\\b(?:fail(?:ed|ure)?|unsuccessful|reject(?:ed)?|declin(?:ed|e)|error|unable|insufficient|invalid|denied|blocked|undeliverable|no\\s+credits|not\\s+enough\\s+(?:credits|balance)|not\\s+(?:successful|sent|accepted|delivered))\\b/';
        if ($status !== '' && preg_match($rejection, $status)) { return true; }
        $messageValue = $result['message'] ?? $data['message'] ?? '';
        $message = is_scalar($messageValue) ? strtolower(trim((string) $messageValue)) : '';
        if ($message !== '' && preg_match($rejection, $message)) { return true; }

        foreach (['success', 'accepted'] as $key) {
            $success = $result[$key] ?? $data[$key] ?? null;
            if ($success === null) { continue; }
            $successValue = is_scalar($success) ? strtolower(trim((string) $success)) : '';
            if (! in_array($successValue, ['true', '1', 'yes', 'ok', 'success', 'successful', 'accepted', 'sent', 'queued', 'delivered', 'processed', '200', '201', '202'], true)) { return true; }
        }

        return false;
    }

    public function bulk(array $recipients, string $message, string $campaign, ?int $resellerId = null, ?string $apiKey = null): array
    {
        $key=(string)($apiKey ?: config('services.vertext.key'));
        if($key==='') throw new \RuntimeException('Vertext API key is not configured');
        $response=Http::timeout(12)->withHeaders(['X-API-Key'=>$key])->post('https://api.vertext.co.ke/v1/sms/bulk',['to'=>array_values($recipients),'message'=>$message,'campaign'=>$campaign]);
        $json=$response->json(); $status=$response->successful()?'sent':'failed';
        foreach($recipients as $to) DB::table('sms_logs')->insert(['reseller_id'=>$resellerId,'provider'=>'vertext','recipient'=>$to,'message'=>$message,'campaign'=>$campaign,'status'=>$status,'type'=>'bulk','provider_response'=>json_encode($json ?? ['body'=>$response->body()]),'created_at'=>now(),'updated_at'=>now()]);
        if(!$response->successful()) throw new \RuntimeException('Bulk SMS delivery failed with provider status '.$response->status());
        return is_array($json)?$json:['status'=>'sent'];
    }

    public function balance(?string $apiKey = null): array
    {
        $response = Http::timeout(8)->withHeaders(['X-API-Key'=>(string)($apiKey ?: config('services.vertext.key'))])->get('https://api.vertext.co.ke/v1/sms/balance')->throw();
        return $response->json() ?? [];
    }
}
