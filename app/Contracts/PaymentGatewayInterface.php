<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Contracts;

use App\Models\PaymentGateway;
use Illuminate\Http\Request;

/**
 * Unified Payment Gateway Abstraction (Part 19 Pillar AV).
 * Implemented by M-Pesa Daraja, SnapCashPay, IntaSend, and Paystack drivers.
 */
interface PaymentGatewayInterface
{
    public function slug(): string;

    /**
     * Initiate a payment request (STK Push, hosted checkout redirect, or sandbox simulation).
     *
     * @param  array<string, mixed>  $metadata
     * @return array{success:bool,status:string,gateway_reference:?string,redirect_url:?string,message:string,raw:array}
     */
    public function initiate(PaymentGateway $gateway, float $amount, string $currency, string $reference, array $metadata = []): array;

    /**
     * Query / verify payment status by internal or gateway reference.
     *
     * @return array{success:bool,status:string,gateway_reference:?string,amount:?float,message:string,raw:array}
     */
    public function verify(PaymentGateway $gateway, string $reference): array;

    /**
     * Refund full or partial amount on a completed transaction.
     *
     * @return array{success:bool,status:string,refund_reference:?string,message:string,raw:array}
     */
    public function refund(PaymentGateway $gateway, string $transactionId, float $amount, string $reason = ''): array;

    /**
     * Verify signature and parse an inbound gateway webhook request.
     *
     * @return array{valid_signature:bool,reference:?string,gateway_reference:?string,status:string,amount:?float,raw:array,error:?string}
     */
    public function webhookHandle(PaymentGateway $gateway, Request $request): array;
}
