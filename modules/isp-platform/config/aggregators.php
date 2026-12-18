<?php

/**
 * Mobile-money aggregator adapters (feature 7.13).
 *
 * Each profile describes enough of a provider's STK-push API and webhook format for AggregatorClient and
 * AggregatorWebhook to talk to it without provider-specific code: base URL per environment, authentication,
 * request body mapping, where the provider's own reference sits in the response, how callbacks are
 * authenticated and which payload fields carry status, reference and amount.
 *
 * Sources: PayHero docs (docs.payhero.co.ke, POST /api/v2/payments, Basic auth, channel_id, provider "m-pesa",
 * external_reference, status QUEUED, Daraja-style callback signed with x-payhero-signature), Paystack payment
 * channels docs (POST /charge with mobile_money {phone, provider: mpesa|atl}, data.status pay_offline,
 * x-paystack-signature HMAC-SHA512 of the raw body with the secret key, charge.success), Kopo Kopo API docs
 * (POST /api/v2/incoming_payments "M-PESA STK Push", Bearer token, 201 + Location, X-KopoKopo-Signature
 * HMAC-SHA256 of the raw body with the client secret, topics stk_payment_received_webhook / buygoods_transaction_received),
 * IntaSend (POST /api/v1/payment/mpesa-stk-push/ Bearer secret key, amount/phone_number/api_ref). IntaSend and
 * iotec callback authentication is not documented publicly in a form we could verify; those profiles therefore
 * require a callback token in the URL and an explicit `webhook_secret` before events are accepted.
 * Validate each provider in its sandbox with the reseller's own credentials before enabling it (docs/AGGREGATORS.md).
 *
 * Credentials a reseller stores per method (PUT /api/reseller/payment-methods/{code}, encrypted):
 *   payhero   : token, channel_id, [environment=live]            - no sandbox exists
 *   paystack  : secret_key, [environment], [channels]
 *   intasend  : secret_key, [environment]
 *   iotec     : api_token, [environment]
 *   kopokopo  : client_id, client_secret, till_number, [environment]
 * plus webhook_secret where the provider signs callbacks, and `callback_token` for the providers that do not.
 */
return [
    'payhero' => [
        'name' => 'PayHero (Kenya)',
        'environments' => ['live' => 'https://backend.payhero.co.ke/api/v2', 'sandbox' => 'https://backend.payhero.co.ke/api/v2'],
        'collection' => [
            'path' => '/payments',
            'auth' => ['type' => 'basic_token', 'credential' => 'token'],
            'amount_units' => 'major',
            'body' => ['amount' => '{amount}', 'phone_number' => '{phone_local}', 'channel_id' => '{credential:channel_id}', 'provider' => 'm-pesa', 'external_reference' => '{reference}', 'callback_url' => '{callback}'],
            'reference_key' => ['reference', 'transaction_id', 'id', 'data.reference'],
            'status_key' => ['status'],
            'accepted_status' => ['QUEUED', 'SUCCESS', 'PENDING', 'OK', 'ACCEPTED'],
        ],
        'webhook' => [
            'signature' => ['scheme' => 'hmac_sha256_body', 'header' => 'x-payhero-signature', 'credential' => 'webhook_secret'],
            // Daraja-shaped callback: ResultCode 0 = paid, Amount, MpesaReceiptNumber, PhoneNumber, ExternalReference
            'status_path' => ['ResultCode', 'result_code', 'status'],
            'reference_path' => ['ExternalReference', 'external_reference', 'reference'],
            'receipt_path' => ['MpesaReceiptNumber', 'mpesa_receipt_number', 'receipt'],
            'phone_path' => ['PhoneNumber', 'phone_number'],
            'amount_path' => ['Amount', 'amount'],
            'amount_units' => 'major',
            'status_map' => ['0' => 'succeeded', 'SUCCESS' => 'succeeded', 'COMPLETED' => 'succeeded', 'FAILED' => 'failed', '1032' => 'failed', 'CANCELLED' => 'failed', 'PENDING' => 'processing', 'QUEUED' => 'processing', 'PROCESSING' => 'processing'],
        ],
    ],
    'paystack' => [
        'name' => 'Paystack Kenya (M-Pesa, Airtel Money)',
        'environments' => ['live' => 'https://api.paystack.co', 'sandbox' => 'https://api.paystack.co'],
        'collection' => [
            'path' => '/charge',
            'auth' => ['type' => 'bearer', 'credential' => 'secret_key'],
            'amount_units' => 'minor', // Paystack takes the amount in minor units (kobo/cents)
            'body' => ['email' => '{email}', 'amount' => '{amount}', 'currency' => '{currency}', 'reference' => '{reference}', 'mobile_money' => ['phone' => '{phone_plus}', 'provider' => '{channel_provider}']], // Paystack asks for the country code: +2547…
            'reference_key' => ['data.reference', 'reference'],
            'status_key' => ['data.status', 'status'],
            'accepted_status' => ['pay_offline', 'send_otp', 'send_address', 'open_url', 'success'],
            'prompt_seconds' => 180, // the customer has 180 s to approve a Paystack mobile-money prompt
        ],
        'webhook' => [
            'signature' => ['scheme' => 'hmac_sha512_body', 'header' => 'x-paystack-signature', 'credential' => 'secret_key'],
            'status_path' => ['event', 'data.status'],
            'reference_path' => ['data.reference', 'reference'],
            'amount_path' => ['data.amount', 'amount'],
            'amount_units' => 'minor', // webhook amounts are in minor units
            'status_map' => ['charge.success' => 'succeeded', 'success' => 'succeeded', 'charge.failed' => 'failed', 'failed' => 'failed', 'pending' => 'processing', 'pay_offline' => 'processing', 'processing' => 'processing'],
        ],
    ],
    'intasend' => [
        'name' => 'IntaSend',
        'environments' => ['live' => 'https://payment.intasend.com/api/v1', 'sandbox' => 'https://sandbox.intasend.com/api/v1'],
        'collection' => [
            'path' => '/payment/mpesa-stk-push/',
            'auth' => ['type' => 'bearer', 'credential' => 'secret_key'],
            'amount_units' => 'major',
            'body' => ['amount' => '{amount}', 'phone_number' => '{phone}', 'api_ref' => '{reference}'],
            'reference_key' => ['invoice.reference', 'reference', 'id'],
            'status_key' => ['state', 'status'],
            'accepted_status' => ['PENDING', 'SUCCESS', 'OK', 'ACCEPTED', 'QUEUED'],
        ],
        'webhook' => [
            'signature' => ['scheme' => 'callback_token', 'query' => 'token', 'credential' => 'callback_token'],
            'status_path' => ['state', 'status', 'invoice.state'],
            'reference_path' => ['invoice.reference', 'reference', 'api_ref'],
            'receipt_path' => ['invoice.mpesa_reference', 'mpesa_reference', 'receipt'],
            'amount_path' => ['invoice.net_amount', 'amount', 'net_amount'],
            'amount_units' => 'major',
            'status_map' => ['COMPLETE' => 'succeeded', 'COMPLETED' => 'succeeded', 'SUCCESS' => 'succeeded', 'FAILED' => 'failed', 'CANCELLED' => 'failed', 'PENDING' => 'processing', 'PROCESSING' => 'processing'],
        ],
    ],
    'iotec' => [
        'name' => 'iotec Solutions',
        'environments' => ['live' => 'https://api.iotec.co.ke', 'sandbox' => 'https://sandbox.api.iotec.co.ke'],
        'collection' => [
            'path' => '/v1/payments/stk',
            'auth' => ['type' => 'bearer', 'credential' => 'api_token'],
            'amount_units' => 'major',
            'body' => ['amount' => '{amount}', 'phone_number' => '{phone}', 'reference' => '{reference}', 'callback_url' => '{callback}'],
            'reference_key' => ['reference', 'transaction_id', 'id', 'data.reference'],
            'status_key' => ['status'],
            'accepted_status' => ['SUCCESS', 'PENDING', 'OK', 'ACCEPTED', 'QUEUED', '0'],
        ],
        'webhook' => [
            'signature' => ['scheme' => 'callback_token', 'query' => 'token', 'credential' => 'callback_token'],
            'status_path' => ['status', 'result_code', 'ResultCode', 'data.status'],
            'reference_path' => ['reference', 'external_reference', 'merchant_reference', 'data.reference'],
            'receipt_path' => ['receipt', 'mpesa_receipt_number', 'MpesaReceiptNumber'],
            'amount_path' => ['amount', 'data.amount'],
            'amount_units' => 'major',
            'status_map' => ['SUCCESS' => 'succeeded', '0' => 'succeeded', 'COMPLETED' => 'succeeded', 'FAILED' => 'failed', 'PENDING' => 'processing', 'PROCESSING' => 'processing'],
        ],
    ],
    'kopokopo' => [
        'name' => 'Kopo Kopo (Lipa na M-Pesa till / STK push)',
        'environments' => ['live' => 'https://api.kopokopo.com', 'sandbox' => 'https://sandbox.kopokopo.com'],
        'collection' => [
            'path' => '/api/v2/incoming_payments',
            'amount_units' => 'major',
            'auth' => ['type' => 'oauth2_client_credentials', 'token_path' => '/api/v1/oauth/token', 'credential' => ['client_id', 'client_secret']],
            'body' => ['payment_channel' => 'M-PESA STK Push', 'till_number' => '{credential:till_number}', 'subscriber' => ['first_name' => '{first_name}', 'last_name' => '{last_name}', 'phone_number' => '{phone_plus}'], 'amount' => ['currency' => '{currency}', 'value' => '{amount}'], 'metadata' => ['reference' => '{reference}', 'notes' => 'RemitOva bundle'], '_links' => ['callback_url' => '{callback}']],
            'reference_key' => ['reference', 'id'],
            'reference_header' => 'Location',
            'status_key' => ['status'],
            'accepted_status' => ['SUCCESS', 'PENDING', 'OK', 'ACCEPTED', 'QUEUED', 'Pending'],
        ],
        'webhook' => [
            'signature' => ['scheme' => 'hmac_sha256_body', 'header' => 'x-kopokopo-signature', 'credential' => 'client_secret'],
            'status_path' => ['topic', 'data.topic', 'status'],
            'reference_path' => ['event.resource.reference', 'data.reference', 'reference', 'metadata.reference'],
            'receipt_path' => ['event.resource.id', 'event.resource.receipt', 'receipt'],
            'amount_path' => ['event.resource.amount', 'data.amount', 'amount'],
            'amount_units' => 'major',
            'phone_path' => ['event.resource.phone_number', 'data.phone_number', 'phone_number'],
            'status_map' => ['stk_payment_received_webhook' => 'succeeded', 'buygoods_transaction_received' => 'succeeded', 'b2b_transaction_received' => 'succeeded', 'Success' => 'succeeded', 'Received' => 'succeeded', 'SUCCESS' => 'succeeded', 'Failed' => 'failed', 'FAILED' => 'failed', 'Pending' => 'processing', 'PENDING' => 'processing'],
        ],
    ],
];
