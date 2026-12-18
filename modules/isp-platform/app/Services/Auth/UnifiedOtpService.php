<?php
namespace App\Services\Auth;

use App\Jobs\DeliverUnifiedOtpJob;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class UnifiedOtpService
{
    private function digest(string $code): string { return hash_hmac('sha256',$code,(string)config('app.key')); }

    public function send(int $userId): void
    {
        $attempt=DB::transaction(function() use($userId) {
            $user=DB::table('users')->where('id',$userId)->lockForUpdate()->first();
            if(!$user) throw new RuntimeException('Account not found');
            if($user->verified_at) throw new RuntimeException('Account is already verified');
            if(!$user->phone && !$user->email) throw new RuntimeException('A verified delivery destination is required');
            $last=DB::table('verification_codes')->where('user_id',$userId)->orderByDesc('id')->first();
            // A failed delivery expires its code immediately; let the user retry without a dead-minute cooldown.
            if($last && strtotime($last->created_at)>time()-60 && strtotime($last->expires_at)>time()) throw new RuntimeException('Please wait before requesting another code');
            $recent=DB::table('verification_codes')->where('user_id',$userId)->where('created_at','>=',now()->subHour())->count();
            if($recent>=5) throw new RuntimeException('Verification delivery limit reached; try again later');
            $code=(string)random_int(100000,999999);
            $id=DB::table('verification_codes')->insertGetId(['user_id'=>$userId,'destination'=>$user->phone ?: $user->email,'code_hash'=>$this->digest($code),'attempts'=>0,'expires_at'=>now()->addMinutes(10),'created_at'=>now(),'updated_at'=>now()]);
            return ['user'=>$user,'code'=>$code,'id'=>$id];
        });

        // Verification happens on a web request, so never leave the user waiting for an unmonitored queue worker.
        // The job still centralizes delivery/audit handling, but dispatchSync executes it on the sync connection.
        try {
            DeliverUnifiedOtpJob::dispatchSync((int)$attempt['id'],Crypt::encryptString($attempt['code']));
        } catch (\Throwable $error) {
            // Never leave a usable-but-undelivered code behind; record a safe diagnostic without the OTP or provider secrets.
            try {
                $expired = DB::table('verification_codes')->where('id',$attempt['id'])->whereNull('verified_at')->where('expires_at','>',now())
                    ->update(['expires_at'=>now(),'updated_at'=>now()]);
                if ($expired > 0) {
                    DB::table('audit_events')->insert(['actor_id'=>$userId,'event'=>'account.otp_delivery_failed','subject_type'=>'verification_code','subject_id'=>(string)$attempt['id'],
                        'metadata'=>json_encode(['exception'=>class_basename($error)]),'created_at'=>now()]);
                }
            } catch (\Throwable $auditError) { report($auditError); }
            throw $error;
        }
    }

    public function verify(int $userId, string $code): bool
    {
        return DB::transaction(function() use($userId,$code) {
            $row=DB::table('verification_codes')->where('user_id',$userId)->whereNull('verified_at')->orderByDesc('id')->lockForUpdate()->first();
            if(!$row || $row->attempts>=5 || strtotime($row->expires_at)<=time()) return false;
            if(!hash_equals($row->code_hash,$this->digest($code))) { DB::table('verification_codes')->where('id',$row->id)->increment('attempts'); return false; }
            DB::table('verification_codes')->where('id',$row->id)->update(['verified_at'=>now(),'updated_at'=>now()]);
            DB::table('users')->where('id',$userId)->update(['verified_at'=>now(),'email_verified_at'=>now(),'updated_at'=>now()]);
            DB::table('audit_events')->insert(['actor_id'=>$userId,'event'=>'account.verified','metadata'=>json_encode(['method'=>'unified_otp']),'ip_address'=>request()->ip(),'created_at'=>now()]);
            return true;
        });
    }
}
