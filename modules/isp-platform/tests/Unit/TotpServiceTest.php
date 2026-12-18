<?php
namespace Tests\Unit;

use App\Services\Auth\TotpService;
use PHPUnit\Framework\TestCase;

final class TotpServiceTest extends TestCase
{
    public function test_rfc4226_hmac_sha1_vector(): void
    {
        $secret='GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        self::assertSame('287082',(new TotpService())->at($secret,1));
    }
    public function test_generated_secret_verifies_with_allowed_clock_skew(): void
    {
        $service=new TotpService(); $secret=$service->secret(); $time=1_700_000_000; $code=$service->at($secret,(int)floor($time/30));
        self::assertTrue($service->verify($secret,$code,$time+30));
        self::assertFalse($service->verify($secret,'abcdef',$time));
    }
}
