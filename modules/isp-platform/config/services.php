<?php
return [
    'remitova' => [
        'shared_secret' => env('REMITOVA_ISP_SHARED_SECRET'),
    ],
    'password_breach_check' => (bool)env('PASSWORD_BREACH_CHECK_ENABLED', true),
 'vertext'=>['key'=>env('VERTEXT_API_KEY')],
 'access_control_token'=>env('ACCESS_CONTROL_TOKEN'),
 'snapcashpay'=>['base_url'=>env('SNAPCASHPAY_BASE_URL','https://uat.snapcashpay.com/api/v1'),'api_key'=>env('SNAPCASHPAY_API_KEY'),'webhook_secret'=>env('SNAPCASHPAY_WEBHOOK_SECRET')],
];
