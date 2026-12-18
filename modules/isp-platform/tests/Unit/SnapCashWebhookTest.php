<?php
namespace Tests\Unit;

use App\Services\Payments\SnapCashWebhook;
use PHPUnit\Framework\TestCase;

final class SnapCashWebhookTest extends TestCase
{
    public function test_accepts_valid_legacy_hmac(): void
    {
        $body = '{"event_id":"evt-1"}'; $secret='test-secret';
        self::assertTrue((new SnapCashWebhook())->verify($body,['x-snap-signature'=>hash_hmac('sha256',$body,$secret)],$secret,1000));
    }
    public function test_accepts_the_documented_sha256_prefixed_signature(): void
    {
        // Snap Pay's own merchant client computes 'sha256=' . hash_hmac('sha256', $raw, $secret) over the exact raw bytes.
        $body = '{"event":"transaction.succeeded","transaction_ref":"SCP-1","amount_minor":1000}'; $secret='whsec_test'; $handler=new SnapCashWebhook();
        self::assertTrue($handler->verify($body,['x-snap-signature'=>'sha256='.hash_hmac('sha256',$body,$secret)],$secret));
        self::assertTrue($handler->verify($body,['x-snap-signature'=>'SHA256='.strtoupper(hash_hmac('sha256',$body,$secret))],$secret), 'scheme prefix and digest are case-insensitive');
        self::assertFalse($handler->verify($body.' ',['x-snap-signature'=>'sha256='.hash_hmac('sha256',$body,$secret)],$secret), 'a re-serialised body is not the signed body');
        self::assertFalse($handler->verify($body,['x-snap-signature'=>'sha1='.sha1($body)],$secret));
    }
    public function test_accepts_fresh_v2_and_rejects_replay_window(): void
    {
        $body='{}'; $secret='secret'; $ts=1000; $sig=hash_hmac('sha256',$ts.'.'.$body,$secret); $handler=new SnapCashWebhook();
        self::assertTrue($handler->verify($body,['x-snap-signature-v2'=>"t=$ts,v1=$sig"],$secret,1000));
        self::assertFalse($handler->verify($body,['x-snap-signature-v2'=>"t=$ts,v1=$sig"],$secret,1301));
        // A secret roll puts two v1 values on every delivery; any match is accepted, and a stale t is refused.
        $new='secret-rotated'; $sig2=hash_hmac('sha256',$ts.'.'.$body,$new);
        self::assertTrue($handler->verify($body,['x-snap-signature-v2'=>"t=$ts,v1=$sig2,v1=$sig"],$secret,1000));
        self::assertTrue($handler->verify($body,['x-snap-signature-v2'=>"t=$ts,v1=$sig,v1=$sig2"],$secret,1000));
        self::assertFalse($handler->verify($body,['x-snap-signature-v2'=>"t=$ts,v1=$sig2,v1=$sig"],$secret,1301));
        self::assertFalse($handler->verify($body,['x-snap-signature-v2'=>"t=$ts,v1=$sig2"],$secret,1000));
    }
    public function test_rejects_bad_or_missing_secret(): void
    {
        $handler=new SnapCashWebhook();
        self::assertFalse($handler->verify('payload',['x-snap-signature'=>'bad'],'secret',1000));
        self::assertFalse($handler->verify('payload',['x-snap-signature'=>hash_hmac('sha256','payload','')],'',1000));
    }
}
