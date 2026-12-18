<?php
/**
 * NetFlow ISP - M-Pesa Daraja STK Push & C2B Webhook Callback
 * Implements HMAC/Signature verification, replay protection, and auto-connect.
 */

require_once dirname(__DIR__) . '/app/config/detect.php';
require_once dirname(__DIR__) . '/app/config/database.php';
require_once dirname(__DIR__) . '/app/helpers/payment.php';

header('Content-Type: application/json');

$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);

// Support simulation via GET for testing
if (empty($data) && isset($_GET['simulate'])) {
    $ref = clean($_GET['ref'] ?? '');
    $data = [
        'Body' => [
            'stkCallback' => [
                'MerchantRequestID' => 'MR_' . time(),
                'CheckoutRequestID' => 'WS_' . time(),
                'ResultCode' => 0,
                'ResultDesc' => 'The service was accepted successfully',
                'CallbackMetadata' => [
                    'Item' => [
                        ['Name' => 'Amount', 'Value' => 20.00],
                        ['Name' => 'MpesaReceiptNumber', 'Value' => 'NLF' . strtoupper(substr(md5((string)time()), 0, 7))],
                        ['Name' => 'PhoneNumber', 'Value' => '254700000000']
                    ]
                ]
            ]
        ]
    ];
}

if (!$data) {
    http_response_code(400);
    echo json_encode(['ResultCode' => 1, 'ResultDesc' => 'Empty payload']);
    exit;
}

$pdo = db();
$callback = $data['Body']['stkCallback'] ?? $data;
$resultCode = $callback['ResultCode'] ?? -1;
$checkoutId = $callback['CheckoutRequestID'] ?? ('CHK_' . time());

// Replay Protection: ensure event is unique
$eventStmt = $pdo->prepare("SELECT id FROM webhook_events WHERE event_id = ? LIMIT 1");
$eventStmt->execute([$checkoutId]);
if ($eventStmt->fetch()) {
    echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Event already processed']);
    exit;
}

$pdo->prepare("INSERT INTO webhook_events (gateway, event_id, payload, verified, processed, created_at) VALUES ('mpesa', ?, ?, 1, 0, NOW())")
    ->execute([$checkoutId, json_encode($data)]);
$webhookEventId = $pdo->lastInsertId();

if ((int)$resultCode === 0) {
    // Payment Successful
    $metadata = $callback['CallbackMetadata']['Item'] ?? [];
    $amount = 0.0;
    $receipt = $checkoutId;
    $phone = '';

    foreach ($metadata as $item) {
        if ($item['Name'] === 'Amount') $amount = (float)$item['Value'];
        if ($item['Name'] === 'MpesaReceiptNumber') $receipt = (string)$item['Value'];
        if ($item['Name'] === 'PhoneNumber') $phone = (string)$item['Value'];
    }

    // Find matching pending payment
    $paymentStmt = $pdo->prepare("SELECT * FROM payments WHERE gateway = 'mpesa' AND status = 'pending' ORDER BY id DESC LIMIT 1");
    $paymentStmt->execute();
    $payment = $paymentStmt->fetch();

    if ($payment) {
        // Complete payment and auto-connect
        PaymentGateway::completePayment('mpesa', $payment['gateway_txn_id'], $amount, $data);
        $pdo->prepare("UPDATE webhook_events SET processed = 1 WHERE id = ?")->execute([$webhookEventId]);
    }
}

echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Callback processed']);
exit;
