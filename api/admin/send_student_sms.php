<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../system/db.php';
require_once __DIR__ . '/../system/auth.php';
require_once __DIR__ . '/../../bin/textbee_utils.php';

require_admin_session();

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid request body']);
    exit;
}
$uid = trim((string)($data['uid'] ?? ''));
$message = trim((string)($data['message'] ?? ''));
$uidNorm = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $uid));

if ($uidNorm === '' || !preg_match('/^[0-9A-F]+$/', $uidNorm) || $message === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Select a student and enter a message']);
    exit;
}
if (mb_strlen($message) > 480) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Message must be 480 characters or less']);
    exit;
}

$stmt = $mysqli->prepare("SELECT uid, name, phone FROM students WHERE REPLACE(UPPER(uid), ':', '') = ? LIMIT 1");
$stmt->bind_param('s', $uidNorm);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$student || trim((string)$student['phone']) === '') {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Student or student phone number not found']);
    exit;
}

$phone = normalize_ph_number((string)$student['phone']);
if (!$phone) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid Philippines phone number']);
    exit;
}

$eventType = 'admin_message';
$config = require __DIR__ . '/../system/config.php';
$provider = strtolower((string)($config['sms_provider'] ?? 'sim900a')) === 'textbee'
    ? 'textbee'
    : 'sim900a';
$fallbackAt = $provider === 'sim900a' ? date('Y-m-d H:i:s', time() + 60) : null;
$stmt = $mysqli->prepare(
    "INSERT INTO notifications (uid, phone, message, event_type, provider, status, fallback_at)
     VALUES (?, ?, ?, ?, ?, 'queued', ?)"
);
$stmt->bind_param('ssssss', $uidNorm, $phone, $message, $eventType, $provider, $fallbackAt);
if (!$stmt->execute()) {
    $stmt->close();
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Unable to queue SMS']);
    exit;
}
$id = $stmt->insert_id;
$stmt->close();
echo json_encode([
    'ok' => true,
    'action' => $provider === 'textbee' ? 'queued_for_textbee' : 'queued_for_sim900a',
    'notification_id' => $id
]);
