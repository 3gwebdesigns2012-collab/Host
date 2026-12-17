<?php
namespace Tests\Unit;

use App\Jobs\DeliverUnifiedOtpJob;
use PHPUnit\Framework\TestCase;

final class DeliverUnifiedOtpJobTest extends TestCase
{
    public function test_payload_contains_ciphertext_and_job_uses_bounded_retry_backoff(): void
    {
        $ciphertext='encrypted-otp-ciphertext';
        $job=new DeliverUnifiedOtpJob(42,$ciphertext);

        self::assertSame(42,$job->verificationId);
        self::assertSame($ciphertext,$job->encryptedCode);
        self::assertSame(3,$job->tries);
        self::assertSame([20,60],$job->backoff());
    }
}
