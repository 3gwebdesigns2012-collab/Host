<?php
namespace App\Services\Auth;

final class TotpService
{
    private const ALPHABET='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    public function secret(): string
    {
        $data=random_bytes(20); $bits=''; foreach(str_split($data) as $b) $bits.=str_pad(decbin(ord($b)),8,'0',STR_PAD_LEFT);
        $out=''; foreach(str_split($bits,5) as $chunk) $out.=self::ALPHABET[bindec(str_pad($chunk,5,'0'))]; return $out;
    }
    private function decode(string $secret): string
    {
        $bits=''; foreach(str_split(strtoupper(rtrim($secret,'='))) as $c) { $n=strpos(self::ALPHABET,$c); if($n===false) return ''; $bits.=str_pad(decbin($n),5,'0',STR_PAD_LEFT); }
        $out=''; foreach(str_split($bits,8) as $chunk) if(strlen($chunk)===8) $out.=chr(bindec($chunk)); return $out;
    }
    public function at(string $secret, int $counter): string
    {
        $key=$this->decode($secret); if($key==='') return '';
        $binary=pack('N2',($counter>>32)&0xffffffff,$counter&0xffffffff); $hash=hash_hmac('sha1',$binary,$key,true); $offset=ord($hash[19])&0x0f;
        $value=unpack('N',substr($hash,$offset,4))[1]&0x7fffffff; return str_pad((string)($value%1000000),6,'0',STR_PAD_LEFT);
    }
    public function verify(string $secret, string $code, ?int $time=null): bool
    {
        if(!preg_match('/^\d{6}$/',$code)) return false; $counter=(int)floor(($time ?? time())/30);
        for($d=-1;$d<=1;$d++) if(hash_equals($this->at($secret,$counter+$d),$code)) return true; return false;
    }
}
