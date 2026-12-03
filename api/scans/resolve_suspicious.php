<?php
header('Content-Type: application/json');
error_reporting(0);
ini_set('display_errors', 0);
require_once __DIR__ . '/../system/db.php';
require_once __DIR__ . '/../system/auth.php';
require_admin_session();

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data) || empty($data['scan_id'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'scan_id is required']);
    exit;
}

$scanId = (int) $data['scan_id'];
if ($scanId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid scan_id']);
    exit;
}

$resolutionNote = isset($data['resolution_note']) && is_string($data['resolution_note'])
    ? trim($data['resolution_note'])
    : '';
if ($resolutionNote === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'A handling note is required']);
    exit;
}
if (mb_strlen($resolutionNote, 'UTF-8') > 500) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Handling note must be 500 characters or fewer']);
    exit;
}

$checkStmt = $mysqli->prepare(
    "SELECT s.id
     FROM scans s
     JOIN scans prev_scan ON prev_scan.id = (
         SELECT MAX(x.id)
         FROM scans x
         WHERE REPLACE(UPPER(x.uid), ':', '') = REPLACE(UPPER(s.uid), ':', '')
           AND x.id < s.id
     )
     WHERE s.id = ? AND s.direction = prev_scan.direction
     LIMIT 1"
);
if (!$checkStmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB validation failed']);
    exit;
}
$checkStmt->bind_param('i', $scanId);
if (!$checkStmt->execute()) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB validation failed']);
    $checkStmt->close();
    exit;
}
$checkResult = $checkStmt->get_result();
$isSuspicious = $checkResult && $checkResult->num_rows > 0;
$checkStmt->close();
if (!$isSuspicious) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Suspicious scan not found']);
    exit;
}

$stmt = $mysqli->prepare(
    "UPDATE scans
     SET resolved = 1, resolved_at = NOW(), resolution_note = ?
     WHERE id = ? AND resolved = 0"
);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB prepare failed']);
    exit;
}
$stmt->bind_param('si', $resolutionNote, $scanId);
if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB update failed']);
    $stmt->close();
    exit;
}
$affected = $stmt->affected_rows;
$stmt->close();

if ($affected === 0) {
    echo json_encode(['ok' => false, 'error' => 'Scan not found or already resolved']);
    exit;
}

echo json_encode(['ok' => true, 'scan_id' => $scanId, 'resolved' => true]);
