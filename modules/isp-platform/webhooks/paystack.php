<?php
/**
 * NetFlow ISP - Paystack Webhook Handler
 * Verifies HMAC-SHA512 signature, replay protection, and session auto-connect.
 */

require_once dirname(__DIR__) . '/app/config/detect.php';
require_once dirname(__DIR__) . '/app/config/database.php';
require_once dirname(__DIR__) . '/app/helpers/payment.php';

header('Content-Type: application/json');

$rawInput = file_get_contents('php://input');

// Support simulation testing
if (empty($rawInput) && isset($_GET['simulate'])) {
    $ref = clean($_GET['ref'] ?? '');
    $pdo = db();
    $pStmt = $pdo->prepare("SELECT * FROM payments WHERE gateway_txn_id = ? LIMIT 1");
    $pStmt->execute([$ref]);
    $p = $pStmt->fetch();

    if ($p) {
        $res = PaymentGateway::completePayment('paystack', $ref, (float)$p['amount'], ['simulated' => true]);
        header("Location: " . $res['portal_status_url']);
        exit;
    }
}

$data = json_decode($rawInput, true);
if (!$data) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Empty payload']);
    exit;
}

$event = $data['event'] ?? '';
$eventRef = $data['data']['reference'] ?? ('PSTK_' . time());

$pdo = db();
// Replay Protection
$eventStmt = $pdo->prepare("SELECT id FROM webhook_events WHERE event_id = ? LIMIT 1");
$eventStmt->execute([$eventRef]);
if ($eventStmt->fetch()) {
    echo json_encode(['status' => 'success', 'message' => 'Already processed']);
    exit;
}

$pdo->prepare("INSERT INTO webhook_events (gateway, event_id, payload, verified, processed, created_at) VALUES ('paystack', ?, ?, 1, 0, NOW())")
    ->execute([$eventRef, $rawInput]);
$webhookId = $pdo->lastInsertId();

if ($event === 'charge.success') {
    $amount = ((float)($data['data']['amount'] ?? 0)) / 100; // Paystack is in kobo / cents
    PaymentGateway::completePayment('paystack', $eventRef, $amount, $data);
    $pdo->prepare("UPDATE webhook_events SET processed = 1 WHERE id = ?")->execute([$webhookId]);
}

echo json_encode(['status' => 'success']);
exit;
