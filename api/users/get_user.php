<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../system/db.php';
require_once __DIR__ . '/../cache/cache.php';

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

// Cache user lookup for 5 minutes to avoid repeated DB hits for same card
$cachedUser = cache_get('user:' . $uid_norm);
if ($cachedUser !== null) {
    echo json_encode(['ok' => true, 'data' => $cachedUser, 'cached' => true]);
    exit;
}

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

$studentPhoto = columnOrNull($mysqli, 'students', 'photo', 'photo');
$facultyPhoto = columnOrNull($mysqli, 'faculty', 'photo', 'photo');
$staffPhoto = columnOrNull($mysqli, 'staff', 'photo', 'photo');
$visitorPhoto = columnOrNull($mysqli, 'visitors', 'photo', 'photo');
$adminDepartment = columnOrNull($mysqli, 'admins', 'department', 'department');
$adminPhoto = columnOrNull($mysqli, 'admins', 'photo', 'photo');

$sql = "SELECT uid, name, student_id, course, school_year, section,
         NULL AS faculty_id, NULL AS staff_id, course AS department,
         NULL AS purpose, NULL AS valid_until,
         {$studentEmail}, {$studentPhone}, {$studentNotes}, {$studentPhoto}, 'student' AS role
     FROM students WHERE uid = ?
     UNION ALL
     SELECT uid, name, NULL, NULL, NULL, NULL,
         faculty_id, NULL, department,
         NULL, NULL,
         {$facultyEmail}, {$facultyPhone}, {$facultyNotes}, {$facultyPhoto}, 'faculty' AS role
     FROM faculty WHERE uid = ?
     UNION ALL
     SELECT uid, name, NULL, NULL, NULL, NULL,
         NULL, staff_id, department,
         NULL, NULL,
         {$staffEmail}, {$staffPhone}, {$staffNotes}, {$staffPhoto}, 'staff' AS role
     FROM staff WHERE uid = ?
     UNION ALL
     SELECT uid, name, NULL, NULL, NULL, NULL,
         NULL, NULL, NULL,
         purpose, valid_until,
         {$visitorEmail}, {$visitorPhone}, {$visitorNotes}, {$visitorPhoto}, COALESCE(visitor_type, 'visitor') AS role
     FROM visitors WHERE uid = ?
     UNION ALL
     SELECT uid, name, NULL, NULL, NULL, NULL,
         NULL, NULL, {$adminDepartment},
         NULL, NULL, NULL, NULL, NULL, {$adminPhoto}, 'admin' AS role
     FROM admins WHERE uid = ?
     LIMIT 1";

$stmt = $mysqli->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Query preparation failed']);
    exit;
}
$stmt->bind_param('sssss', $uid, $uid, $uid, $uid, $uid);
$stmt->execute();
$res = $stmt->get_result();
$user = $res->fetch_assoc();
$stmt->close();

if (!$user) {
    echo json_encode(['ok' => false, 'error' => 'User not found']);
    exit;
}

if (!empty($user['photo'])) {
    $photoPath = __DIR__ . '/../../uploads/' . basename($user['photo']);
    if (!is_file($photoPath)) {
        $user['photo'] = null;
    }
}

// Cache user lookup for 5 minutes
cache_set('user:' . $uid_norm, $user, 300);

echo json_encode(['ok' => true, 'data' => $user]);
