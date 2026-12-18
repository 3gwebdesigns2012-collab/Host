<?php
namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class BreachedPasswordChecker
{
    /** Returns null only when the breach-check provider is unreachable. */
    public function isBreached(string $password): ?bool
    {
        if(!config('services.password_breach_check',true)) return false;
        $hash=strtoupper(sha1($password)); $prefix=substr($hash,0,5); $suffix=substr($hash,5);
        try {
            $body=Cache::remember('hibp:sha1-prefix:'.$prefix,now()->addHours(6),function() use($prefix) {
                $response=Http::timeout(4)->withHeaders(['Add-Padding'=>'true','User-Agent'=>'RemitOva-PasswordSafety/1.0'])->get('https://api.pwnedpasswords.com/range/'.$prefix);
                if(!$response->successful()) throw new RuntimeException('Password breach-check provider returned HTTP '.$response->status());
                return $response->body();
            });
        } catch(\Throwable $e) { report($e); return null; }
        return self::rangeContains($suffix,(string)$body);
    }

    public static function rangeContains(string $suffix,string $body): bool
    {
        $suffix=strtoupper($suffix);
        foreach(preg_split('/\r?\n/',trim($body)) as $line) {
            if($line==='') continue; [$candidate]=array_pad(explode(':',$line,2),1,'');
            if(strlen($candidate)===35 && ctype_xdigit($candidate) && hash_equals($suffix,strtoupper($candidate))) return true;
        }
        return false;
    }
}
