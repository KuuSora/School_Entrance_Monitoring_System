<?php
header('Content-Type: application/json');
error_reporting(0);
ini_set('display_errors', 0);
require_once __DIR__ . '/../system/db.php';
require_once __DIR__ . '/../system/auth.php';
require_admin_session();

$scanId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($scanId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid scan id']);
    exit;
}

$sql = "SELECT s.id, s.uid, s.direction, s.created_at, s.admin_uid, s.resolved, s.resolved_at, s.resolution_note,
               prev_scan.id AS prev_id, prev_scan.created_at AS prev_created_at, prev_scan.direction AS prev_direction,
               COALESCE(p.name, 'New User') AS name, COALESCE(p.role, 'unknown') AS role,
               COALESCE(p.department, '') AS department, COALESCE(admin_user.name, '') AS admin_name
        FROM scans s
        JOIN scans prev_scan ON prev_scan.id = (
            SELECT MAX(x.id) FROM scans x
            WHERE REPLACE(UPPER(x.uid), ':', '') = REPLACE(UPPER(s.uid), ':', '')
              AND x.id < s.id
        )
        LEFT JOIN (
            SELECT uid, name, 'student' AS role, course AS department FROM students
            UNION ALL SELECT uid, name, 'faculty' AS role, department FROM faculty
            UNION ALL SELECT uid, name, 'staff' AS role, department FROM staff
            UNION ALL SELECT uid, name, COALESCE(visitor_type, 'visitor') AS role, purpose AS department FROM visitors
            UNION ALL SELECT uid, name, 'admin' AS role, NULL AS department FROM admins
        ) p ON REPLACE(UPPER(s.uid), ':', '') = REPLACE(UPPER(p.uid), ':', '')
        LEFT JOIN admins admin_user ON REPLACE(UPPER(s.admin_uid), ':', '') = REPLACE(UPPER(admin_user.uid), ':', '')
        WHERE s.id = ? AND s.direction = prev_scan.direction
        LIMIT 1";

$stmt = $mysqli->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB prepare failed']);
    exit;
}
$stmt->bind_param('i', $scanId);
if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'DB execute failed']);
    $stmt->close();
    exit;
}
$result = $stmt->get_result();
$row = $result ? $result->fetch_assoc() : null;
$result->free();
$stmt->close();

if (!$row) {
    echo json_encode(['ok' => false, 'error' => 'Suspicious scan not found']);
    exit;
}

function suspiciousProfileColumn(mysqli $mysqli, string $table, string $column, string $alias): string {
    $tableName = $mysqli->real_escape_string($table);
    $columnName = $mysqli->real_escape_string($column);
    $result = $mysqli->query("SHOW COLUMNS FROM `{$tableName}` LIKE '{$columnName}'");
    if (!$result) {
        return "NULL AS `{$alias}`";
    }
    $exists = $result->num_rows > 0;
    $result->free();
    return $exists ? "`{$column}` AS `{$alias}`" : "NULL AS `{$alias}`";
}

$studentEmail = suspiciousProfileColumn($mysqli, 'students', 'email', 'email');
$facultyEmail = suspiciousProfileColumn($mysqli, 'faculty', 'email', 'email');
$staffEmail = suspiciousProfileColumn($mysqli, 'staff', 'email', 'email');
$visitorEmail = suspiciousProfileColumn($mysqli, 'visitors', 'email', 'email');
$studentPhone = suspiciousProfileColumn($mysqli, 'students', 'phone', 'phone');
$facultyPhone = suspiciousProfileColumn($mysqli, 'faculty', 'phone', 'phone');
$staffPhone = suspiciousProfileColumn($mysqli, 'staff', 'phone', 'phone');
$visitorPhone = suspiciousProfileColumn($mysqli, 'visitors', 'phone', 'phone');
$studentPhoto = suspiciousProfileColumn($mysqli, 'students', 'photo', 'photo');
$facultyPhoto = suspiciousProfileColumn($mysqli, 'faculty', 'photo', 'photo');
$staffPhoto = suspiciousProfileColumn($mysqli, 'staff', 'photo', 'photo');
$visitorPhoto = suspiciousProfileColumn($mysqli, 'visitors', 'photo', 'photo');
$adminPhoto = suspiciousProfileColumn($mysqli, 'admins', 'photo', 'photo');

$uidNorm = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $row['uid']));
$profileSql = "SELECT * FROM (
    SELECT uid, name, student_id, course, school_year, section,
           NULL AS faculty_id, NULL AS staff_id, course AS department,
           NULL AS purpose, NULL AS valid_until, {$studentEmail}, {$studentPhone}, {$studentPhoto}, 'student' AS role
    FROM students
    UNION ALL
    SELECT uid, name, NULL, NULL, NULL, NULL,
           faculty_id, NULL, department, NULL, NULL, {$facultyEmail}, {$facultyPhone}, {$facultyPhoto}, 'faculty' AS role
    FROM faculty
    UNION ALL
    SELECT uid, name, NULL, NULL, NULL, NULL,
           NULL, staff_id, department, NULL, NULL, {$staffEmail}, {$staffPhone}, {$staffPhoto}, 'staff' AS role
    FROM staff
    UNION ALL
    SELECT uid, name, NULL, NULL, NULL, NULL,
           NULL, NULL, NULL, purpose, valid_until, {$visitorEmail}, {$visitorPhone}, {$visitorPhoto}, COALESCE(visitor_type, 'visitor') AS role
    FROM visitors
    UNION ALL
    SELECT uid, name, NULL, NULL, NULL, NULL,
           NULL, NULL, NULL, NULL, NULL, NULL, NULL, {$adminPhoto}, 'admin' AS role
    FROM admins
) person
WHERE REPLACE(UPPER(person.uid), ':', '') = ?
LIMIT 1";
$profileStmt = $mysqli->prepare($profileSql);
if (!$profileStmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Profile query preparation failed']);
    exit;
}
$profileStmt->bind_param('s', $uidNorm);
$profileOk = $profileStmt->execute();
if (!$profileOk) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Profile query failed']);
    $profileStmt->close();
    exit;
}
$profileResult = $profileStmt->get_result();
$profile = $profileResult ? $profileResult->fetch_assoc() : null;
$profileStmt->close();
if ($profile && !empty($profile['photo'])) {
    $photoPath = __DIR__ . '/../../uploads/' . basename($profile['photo']);
    if (!is_file($photoPath)) {
        $profile['photo'] = null;
    }
}

$historySql = "SELECT s.id, s.direction, s.created_at, s.resolved, s.resolved_at, s.resolution_note,
                      prev_scan.created_at AS prev_created_at, s.admin_uid,
                      COALESCE(admin_user.name, '') AS admin_name
               FROM scans s
               JOIN scans prev_scan ON prev_scan.id = (
                   SELECT MAX(x.id) FROM scans x
                   WHERE REPLACE(UPPER(x.uid), ':', '') = REPLACE(UPPER(s.uid), ':', '')
                     AND x.id < s.id
               )
               LEFT JOIN admins admin_user ON REPLACE(UPPER(s.admin_uid), ':', '') = REPLACE(UPPER(admin_user.uid), ':', '')
               WHERE REPLACE(UPPER(s.uid), ':', '') = ?
                 AND s.direction = prev_scan.direction
               ORDER BY s.id DESC
               LIMIT 100";
$historyStmt = $mysqli->prepare($historySql);
if (!$historyStmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'History query preparation failed']);
    exit;
}
$historyStmt->bind_param('s', $uidNorm);
$historyOk = $historyStmt->execute();
if (!$historyOk) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'History query failed']);
    $historyStmt->close();
    exit;
}
$historyResult = $historyStmt->get_result();
$history = [];
while ($historyResult && ($historyRow = $historyResult->fetch_assoc())) {
    $history[] = $historyRow;
}
$historyStmt->close();

echo json_encode([
    'ok' => true,
    'data' => [
        'id' => $row['id'],
        'uid' => $row['uid'],
        'name' => $row['name'],
        'role' => $row['role'],
        'department' => $row['department'],
        'direction' => $row['direction'],
        'prev_direction' => $row['prev_direction'],
        'created_at' => $row['created_at'],
        'prev_created_at' => $row['prev_created_at'],
        'admin_name' => $row['admin_name'] !== '' ? $row['admin_name'] : $row['admin_uid'],
        'admin_uid' => $row['admin_uid'],
        'resolved' => (int) $row['resolved'],
        'resolved_at' => $row['resolved_at'],
        'resolution_note' => $row['resolution_note'],
        'profile' => $profile,
        'history' => $history
    ]
]);
