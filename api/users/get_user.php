<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../system/db.php';

function tableHasColumn(mysqli $mysqli, string $table, string $column): bool {
    $tbl = $mysqli->real_escape_string($table);
    $col = $mysqli->real_escape_string($column);
    $res = $mysqli->query("SHOW COLUMNS FROM `{$tbl}` LIKE '{$col}'");
    if (!$res) {
        return false;
    }
    $has = $res->num_rows > 0;
    $res->free();
    return $has;
}

function columnOrNull(mysqli $mysqli, string $table, string $column, string $alias): string {
    if (tableHasColumn($mysqli, $table, $column)) {
        return "`{$column}` AS `{$alias}`";
    }
    return "NULL AS `{$alias}`";
}

$uid = isset($_GET['uid']) ? trim($_GET['uid']) : '';
if ($uid === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing uid']);
    exit;
}
$uid_norm = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $uid));

$studentEmail = columnOrNull($mysqli, 'students', 'email', 'email');
$studentPhone = columnOrNull($mysqli, 'students', 'phone', 'phone');
$studentNotes = columnOrNull($mysqli, 'students', 'notes', 'notes');
$facultyEmail = columnOrNull($mysqli, 'faculty', 'email', 'email');
$facultyPhone = columnOrNull($mysqli, 'faculty', 'phone', 'phone');
$facultyNotes = columnOrNull($mysqli, 'faculty', 'notes', 'notes');
$staffEmail = columnOrNull($mysqli, 'staff', 'email', 'email');
$staffPhone = columnOrNull($mysqli, 'staff', 'phone', 'phone');
$staffNotes = columnOrNull($mysqli, 'staff', 'notes', 'notes');
$visitorEmail = columnOrNull($mysqli, 'visitors', 'email', 'email');
$visitorPhone = columnOrNull($mysqli, 'visitors', 'phone', 'phone');
$visitorNotes = columnOrNull($mysqli, 'visitors', 'notes', 'notes');
$eventEmail = columnOrNull($mysqli, 'event_visitors', 'email', 'email');
$eventPhone = columnOrNull($mysqli, 'event_visitors', 'phone', 'phone');
$eventNotes = columnOrNull($mysqli, 'event_visitors', 'notes', 'notes');

$studentPhoto = columnOrNull($mysqli, 'students', 'photo', 'photo');
$facultyPhoto = columnOrNull($mysqli, 'faculty', 'photo', 'photo');
$staffPhoto = columnOrNull($mysqli, 'staff', 'photo', 'photo');
$visitorPhoto = columnOrNull($mysqli, 'visitors', 'photo', 'photo');
$eventPhoto = columnOrNull($mysqli, 'event_visitors', 'photo', 'photo');

$sql = "SELECT uid, name, student_id, course, school_year, section,
         NULL AS faculty_id, NULL AS staff_id, NULL AS department,
         NULL AS purpose, NULL AS valid_until,
         {$studentEmail}, {$studentPhone}, {$studentNotes}, {$studentPhoto}, 'student' AS role
     FROM students WHERE REPLACE(UPPER(uid), ':', '') = ?
     UNION ALL
     SELECT uid, name, NULL, NULL, NULL, NULL,
         faculty_id, NULL, department,
         NULL, NULL,
         {$facultyEmail}, {$facultyPhone}, {$facultyNotes}, {$facultyPhoto}, 'faculty' AS role
     FROM faculty WHERE REPLACE(UPPER(uid), ':', '') = ?
     UNION ALL
     SELECT uid, name, NULL, NULL, NULL, NULL,
         NULL, staff_id, department,
         NULL, NULL,
         {$staffEmail}, {$staffPhone}, {$staffNotes}, {$staffPhoto}, 'staff' AS role
     FROM staff WHERE REPLACE(UPPER(uid), ':', '') = ?
     UNION ALL
     SELECT uid, name, NULL, NULL, NULL, NULL,
         NULL, NULL, NULL,
         purpose, valid_until,
         {$visitorEmail}, {$visitorPhone}, {$visitorNotes}, {$visitorPhoto}, 'visitor' AS role
     FROM visitors WHERE REPLACE(UPPER(uid), ':', '') = ?
     UNION ALL
     SELECT uid, name, NULL, NULL, NULL, NULL,
         NULL, NULL, NULL,
         event_name, valid_until,
         {$eventEmail}, {$eventPhone}, {$eventNotes}, {$eventPhoto}, 'event' AS role
     FROM event_visitors WHERE REPLACE(UPPER(uid), ':', '') = ?
     UNION ALL
     SELECT uid, name, NULL, NULL, NULL, NULL,
         NULL, NULL, NULL,
         NULL, NULL, NULL, NULL, NULL, NULL, 'admin' AS role
     FROM admins WHERE REPLACE(UPPER(uid), ':', '') = ?
     LIMIT 1";

$stmt = $mysqli->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Query preparation failed']);
    exit;
}
$stmt->bind_param('ssssss', $uid_norm, $uid_norm, $uid_norm, $uid_norm, $uid_norm, $uid_norm);
$stmt->execute();
$res = $stmt->get_result();
$user = $res->fetch_assoc();
$stmt->close();

if (!$user) {
    echo json_encode(['ok' => false, 'error' => 'User not found']);
    exit;
}

if (($user['role'] ?? '') === 'event') {
    $eventStmt = $mysqli->prepare(
        'SELECT event_name, event_type, valid_from, valid_until
         FROM event_visitors
         WHERE REPLACE(UPPER(uid), \':\', \'\') = ?
         LIMIT 1'
    );
    if ($eventStmt) {
        $eventStmt->bind_param('s', $uid_norm);
        $eventStmt->execute();
        $eventData = $eventStmt->get_result()->fetch_assoc();
        $eventStmt->close();
        if ($eventData) {
            $user['event_name'] = $eventData['event_name'];
            $user['event_type'] = $eventData['event_type'];
            $user['valid_from'] = $eventData['valid_from'];
            $user['event_valid_until'] = $eventData['valid_until'];
        }
    }
}

if (!empty($user['photo'])) {
    $photoPath = __DIR__ . '/../../uploads/' . basename($user['photo']);
    if (!is_file($photoPath)) {
        $user['photo'] = null;
    }
}

echo json_encode(['ok' => true, 'data' => $user]);
