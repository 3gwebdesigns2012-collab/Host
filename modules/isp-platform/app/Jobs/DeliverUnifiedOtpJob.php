<?php
namespace App\Jobs;

use App\Services\Auth\OtpDeliveryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class DeliverUnifiedOtpJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public int $tries=3;
    public int $timeout=30;
    public function backoff(): array { return [20,60]; }
    public function __construct(public int $verificationId,public string $encryptedCode) {}

    public function failed(\Throwable $exception): void
    {
        $userId=DB::table('verification_codes')->where('id',$this->verificationId)->value('user_id');
        $expired=DB::table('verification_codes')->where('id',$this->verificationId)->whereNull('verified_at')->where('expires_at','>',now())
            ->update(['expires_at'=>now(),'updated_at'=>now()]);
        if($expired>0) DB::table('audit_events')->insert(['actor_id'=>$userId,'event'=>'account.otp_delivery_failed','subject_type'=>'verification_code','subject_id'=>(string)$this->verificationId,
            'metadata'=>json_encode(['exception'=>class_basename($exception)]),'created_at'=>now()]);
        report($exception);
    }

    public function handle(OtpDeliveryService $delivery): void
    {
        $row=DB::table('verification_codes as v')->join('users as u','u.id','=','v.user_id')->where('v.id',$this->verificationId)->select(['v.user_id','v.destination','v.expires_at','v.verified_at','u.phone','u.email'])->first();
        if(!$row || $row->verified_at || strtotime($row->expires_at)<=time()) return;
        $channel=$delivery->deliver($row,Crypt::decryptString($this->encryptedCode));
        DB::table('audit_events')->insert(['actor_id'=>$row->user_id,'event'=>'account.otp_sent','subject_type'=>'verification_code','subject_id'=>(string)$this->verificationId,'metadata'=>json_encode(['channel'=>$channel]),'created_at'=>now()]);
    }
}
