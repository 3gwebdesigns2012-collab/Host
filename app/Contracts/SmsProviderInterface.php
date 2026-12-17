<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Contracts;

interface SmsProviderInterface
{
    public function driverName(): string;

    /**
     * Send an SMS to ONE recipient (used for OTP verification & single texts).
     *
     * @return array{success:bool,status:string,endpoint:string,http_status:?int,message_id:?string,cost:?float,error:?string,raw:array}
     */
    public function sendSingle(string $to, string $message): array;

    /**
     * Send a bulk campaign SMS to multiple recipients.
     *
     * @param  array<int, string>  $recipients
     * @return array{success:bool,status:string,endpoint:string,http_status:?int,message_id:?string,cost:?float,error:?string,raw:array}
     */
    public function sendBulk(array $recipients, string $message, ?string $campaign = null): array;

    /**
     * Fetch available SMS credit balance.
     *
     * @return array{success:bool,provider:string,balance:?string,currency:string,units:?float,message:?string,raw:array}
     */
    public function checkBalance(): array;
}
