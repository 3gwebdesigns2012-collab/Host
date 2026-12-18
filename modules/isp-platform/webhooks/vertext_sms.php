<?php
/**
 * NetFlow ISP - Vertext.co.ke SMS Delivery Report (DLR) Webhook
 * Updates legal SMS log with carrier delivery receipts.
 */

require_once dirname(__DIR__) . '/app/config/detect.php';
require_once dirname(__DIR__) . '/app/config/database.php';

header('Content-Type: application/json');

$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Empty payload']);
    exit;
}

$messageId = $data['message_id'] ?? $data['id'] ?? null;
$status = strtolower($data['status'] ?? 'delivered');

if ($messageId) {
    $pdo = db();
    $stmt = $pdo->prepare("UPDATE sms_log SET status = ?, gateway_response = ?, updated_at = NOW() WHERE message_id = ?");
    $stmt->execute([$status, $rawInput, $messageId]);
}

echo json_encode(['status' => 'success', 'acknowledged' => true]);
exit;
