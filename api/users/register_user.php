<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../system/db.php';
require_once __DIR__ . '/../system/auth.php';
require_once __DIR__ . '/../cache/cache.php';
require_admin_session();

function tableHasColumn(mysqli $mysqli, string $table, string $column): bool {
    $tbl = $mysqli->real_escape_string($table);
    $col = $mysqli->real_escape_string($column);
    $res = $mysqli->query("SHOW COLUMNS FROM `{$tbl}` LIKE '{$col}'");
    if (!$res) return false;
    $has = $res->num_rows > 0;
    $res->free();
    return $has;
}

function insertOrUpdateRole(mysqli $mysqli, string $table, array $baseColumns, array $baseValues, array $updatableColumns): bool {
    $columns = $baseColumns;
    $values = $baseValues;
    $updateParts = [];

    foreach ($updatableColumns as $column) {
        $updateParts[] = "`{$column}` = VALUES(`{$column}`)";
    }

    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $columnList = '`' . implode('`, `', $columns) . '`';
    $sql = "INSERT INTO `{$table}` ({$columnList}) VALUES ({$placeholders}) ON DUPLICATE KEY UPDATE " . implode(', ', $updateParts);

    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        return false;
    }

    $types = '';
    foreach ($columns as $column) {
        $types .= 's';
    }

    $bindValues = [];
    foreach ($columns as $column) {
        $bindValues[] = $baseValues[$column] ?? null;
    }

    $bindArgs = [$types];
    foreach ($bindValues as $index => $value) {
        $bindArgs[$index + 1] = &$bindValues[$index];
    }
    call_user_func_array([$stmt, 'bind_param'], $bindArgs);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$uid = isset($_POST['uid']) ? trim($_POST['uid']) : '';
$name = isset($_POST['name']) ? trim($_POST['name']) : '';
$studentId = isset($_POST['student_id']) ? trim($_POST['student_id']) : '';
$course = isset($_POST['department']) ? trim($_POST['department']) : (isset($_POST['course']) ? trim($_POST['course']) : '');
$schoolYear = isset($_POST['school_year']) ? trim($_POST['school_year']) : '';
$section = isset($_POST['section']) ? trim($_POST['section']) : '';
$facultyId = isset($_POST['faculty_id']) ? trim($_POST['faculty_id']) : '';
$staffId = isset($_POST['staff_id']) ? trim($_POST['staff_id']) : '';
$department = isset($_POST['department']) ? trim($_POST['department']) : '';
$purpose = isset($_POST['purpose']) ? trim($_POST['purpose']) : '';
$validUntil = isset($_POST['valid_until']) ? trim($_POST['valid_until']) : '';
$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$phone = isset($_POST['phone']) ? trim($_POST['phone']) : '';
$notes = isset($_POST['notes']) ? trim($_POST['notes']) : '';
$role = isset($_POST['role']) ? trim($_POST['role']) : 'student';
$validUntil = $validUntil === '' ? null : $validUntil;

if ($uid === '' || $name === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing required fields (uid, name)']);
    exit;
}

if (!preg_match('/^[0-9A-Fa-f:]+$/', $uid)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid uid format']);
    exit;
}

$photoFileName = null;
if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Photo upload failed']);
        exit;
    }

    $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Unsupported photo format']);
        exit;
    }

    $uploadDir = __DIR__ . '/../../uploads/';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Unable to create photo upload directory']);
        exit;
    }
    $photoFileName = preg_replace('/[^A-Za-z0-9_\-]/', '', $uid) . '_' . time() . '.jpg';
    if (!move_uploaded_file($_FILES['photo']['tmp_name'], $uploadDir . $photoFileName)) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Unable to save photo']);
        exit;
    }
}

// Upsert registration data by role.
$role = strtolower($role);
if (!in_array($role, ['student', 'faculty', 'staff', 'visitor', 'lgu', 'admin'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid card role']);
    exit;
}
$isMasterAdmin = is_master_admin();
$uidNorm = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $uid));
$existingRole = null;
$roleLookup = $mysqli->prepare(
    "SELECT role FROM (
        SELECT REPLACE(UPPER(uid), ':', '') AS uid_norm, 'student' AS role FROM students
        UNION ALL SELECT REPLACE(UPPER(uid), ':', ''), 'faculty' FROM faculty
        UNION ALL SELECT REPLACE(UPPER(uid), ':', ''), 'staff' FROM staff
        UNION ALL SELECT REPLACE(UPPER(uid), ':', ''), COALESCE(visitor_type, 'visitor') FROM visitors
        UNION ALL SELECT REPLACE(UPPER(uid), ':', ''), 'admin' FROM admins
    ) registered_cards
    WHERE uid_norm = ? LIMIT 1"
);
if (!$roleLookup) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Unable to verify card type']);
    exit;
}
$roleLookup->bind_param('s', $uidNorm);
$roleLookup->execute();
$roleRow = $roleLookup->get_result()->fetch_assoc();
$roleLookup->close();
$existingRole = $roleRow['role'] ?? null;

$roleTables = [
    'student' => 'students',
    'faculty' => 'faculty',
    'staff' => 'staff',
    'visitor' => 'visitors',
    'lgu' => 'visitors',
    'admin' => 'admins',
];
$roleChange = $existingRole !== null && $role !== $existingRole;
$sourceTable = $existingRole !== null ? ($roleTables[$existingRole] ?? null) : null;
$targetTable = $roleTables[$role] ?? null;
$roleTransfer = $roleChange && $sourceTable !== $targetTable;

if ($roleChange && !$isMasterAdmin) {
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'error' => 'Only the master admin can change a registered card role'
    ]);
    exit;
}

if ($roleTransfer && ($sourceTable === null || $targetTable === null)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Unable to change this card role']);
    exit;
}

if (!$isMasterAdmin && (!in_array($role, ['visitor', 'lgu'], true) || ($existingRole !== null && $existingRole !== $role))) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Regular admins can only register or edit visitor and LGU cards']);
    exit;
}

if ($role === 'student' && $studentId === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing student_id for student']);
    exit;
}
if ($role === 'student' && $section === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing section for student']);
    exit;
}
if ($role === 'faculty' && $facultyId === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing faculty_id for faculty']);
    exit;
}
if ($role === 'staff' && $staffId === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing staff_id for staff']);
    exit;
}

$hasAdminDepartment = false;
$hasAdminPhoto = false;
if ($role === 'admin') {
    $hasAdminDepartment = tableHasColumn($mysqli, 'admins', 'department');
    if (!$hasAdminDepartment && !$mysqli->query("ALTER TABLE admins ADD COLUMN IF NOT EXISTS department VARCHAR(128) NULL")) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Unable to enable admin department storage']);
        exit;
    }
    $hasAdminPhoto = tableHasColumn($mysqli, 'admins', 'photo');
    if (!$hasAdminPhoto && !$mysqli->query("ALTER TABLE admins ADD COLUMN IF NOT EXISTS photo VARCHAR(255) NULL")) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Unable to enable admin photo storage']);
        exit;
    }
    $hasAdminDepartment = true;
    $hasAdminPhoto = true;
}

if ($roleTransfer && !$mysqli->begin_transaction()) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Unable to start card role change']);
    exit;
}

if ($roleTransfer && $photoFileName === null && tableHasColumn($mysqli, $sourceTable, 'photo')) {
    $photoLookup = $mysqli->prepare("SELECT photo FROM `{$sourceTable}` WHERE uid = ?");
    if (!$photoLookup) {
        $mysqli->rollback();
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Unable to preserve card photo']);
        exit;
    }
    $photoLookup->bind_param('s', $uid);
    if (!$photoLookup->execute()) {
        $photoLookup->close();
        $mysqli->rollback();
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Unable to preserve card photo']);
        exit;
    }
    $photoRow = $photoLookup->get_result()->fetch_assoc();
    $photoLookup->close();
    $photoFileName = $photoRow['photo'] ?? null;
}

$ok = false;

if ($role === 'student') {
    $hasEmail = tableHasColumn($mysqli, 'students', 'email');
    $hasPhone = tableHasColumn($mysqli, 'students', 'phone');
    $hasNotes = tableHasColumn($mysqli, 'students', 'notes');
    $hasPhoto = tableHasColumn($mysqli, 'students', 'photo');
    $baseColumns = ['uid', 'name', 'student_id', 'course', 'school_year', 'section'];
    $baseValues = [
        'uid' => $uid,
        'name' => $name,
        'student_id' => $studentId,
        'course' => $course,
        'school_year' => $schoolYear,
        'section' => $section,
        'email' => $email,
        'phone' => $phone,
        'notes' => $notes,
        'photo' => $photoFileName,
    ];
    if ($hasEmail) $baseColumns[] = 'email';
    if ($hasPhone) $baseColumns[] = 'phone';
    if ($hasNotes) $baseColumns[] = 'notes';
    if ($hasPhoto && $photoFileName !== null) $baseColumns[] = 'photo';
    $updatableColumns = array_values(array_intersect(['name', 'student_id', 'course', 'school_year', 'section'], $baseColumns));
    if ($hasEmail) $updatableColumns[] = 'email';
    if ($hasPhone) $updatableColumns[] = 'phone';
    if ($hasNotes) $updatableColumns[] = 'notes';
    if ($hasPhoto && $photoFileName !== null) $updatableColumns[] = 'photo';
    $ok = insertOrUpdateRole($mysqli, 'students', $baseColumns, $baseValues, $updatableColumns);
} else if ($role === 'faculty') {
    $hasEmail = tableHasColumn($mysqli, 'faculty', 'email');
    $hasPhone = tableHasColumn($mysqli, 'faculty', 'phone');
    $hasNotes = tableHasColumn($mysqli, 'faculty', 'notes');
    $hasPhoto = tableHasColumn($mysqli, 'faculty', 'photo');
    $baseColumns = ['uid', 'name', 'faculty_id', 'department'];
    $baseValues = [
        'uid' => $uid,
        'name' => $name,
        'faculty_id' => $facultyId,
        'department' => $department,
        'email' => $email,
        'phone' => $phone,
        'notes' => $notes,
        'photo' => $photoFileName,
    ];
    if ($hasEmail) $baseColumns[] = 'email';
    if ($hasPhone) $baseColumns[] = 'phone';
    if ($hasNotes) $baseColumns[] = 'notes';
    if ($hasPhoto && $photoFileName !== null) $baseColumns[] = 'photo';
    $updatableColumns = array_values(array_intersect(['name', 'faculty_id', 'department'], $baseColumns));
    if ($hasEmail) $updatableColumns[] = 'email';
    if ($hasPhone) $updatableColumns[] = 'phone';
    if ($hasNotes) $updatableColumns[] = 'notes';
    if ($hasPhoto && $photoFileName !== null) $updatableColumns[] = 'photo';
    $ok = insertOrUpdateRole($mysqli, 'faculty', $baseColumns, $baseValues, $updatableColumns);
} else if ($role === 'staff') {
    $hasEmail = tableHasColumn($mysqli, 'staff', 'email');
    $hasPhone = tableHasColumn($mysqli, 'staff', 'phone');
    $hasNotes = tableHasColumn($mysqli, 'staff', 'notes');
    $hasPhoto = tableHasColumn($mysqli, 'staff', 'photo');
    $baseColumns = ['uid', 'name', 'staff_id', 'department'];
    $baseValues = [
        'uid' => $uid,
        'name' => $name,
        'staff_id' => $staffId,
        'department' => $department,
        'email' => $email,
        'phone' => $phone,
        'notes' => $notes,
        'photo' => $photoFileName,
    ];
    if ($hasEmail) $baseColumns[] = 'email';
    if ($hasPhone) $baseColumns[] = 'phone';
    if ($hasNotes) $baseColumns[] = 'notes';
    if ($hasPhoto && $photoFileName !== null) $baseColumns[] = 'photo';
    $updatableColumns = array_values(array_intersect(['name', 'staff_id', 'department'], $baseColumns));
    if ($hasEmail) $updatableColumns[] = 'email';
    if ($hasPhone) $updatableColumns[] = 'phone';
    if ($hasNotes) $updatableColumns[] = 'notes';
    if ($hasPhoto && $photoFileName !== null) $updatableColumns[] = 'photo';
    $ok = insertOrUpdateRole($mysqli, 'staff', $baseColumns, $baseValues, $updatableColumns);
} else if (in_array($role, ['visitor', 'lgu'], true)) {
    $hasEmail = tableHasColumn($mysqli, 'visitors', 'email');
    $hasPhone = tableHasColumn($mysqli, 'visitors', 'phone');
    $hasNotes = tableHasColumn($mysqli, 'visitors', 'notes');
    $hasPhoto = tableHasColumn($mysqli, 'visitors', 'photo');
    $baseColumns = ['uid', 'name', 'purpose', 'valid_until', 'visitor_type'];
    $baseValues = [
        'uid' => $uid,
        'name' => $name,
        'purpose' => $purpose,
        'valid_until' => $validUntil,
        'visitor_type' => $role,
        'email' => $email,
        'phone' => $phone,
        'notes' => $notes,
        'photo' => $photoFileName,
    ];
    if ($hasEmail) $baseColumns[] = 'email';
    if ($hasPhone) $baseColumns[] = 'phone';
    if ($hasNotes) $baseColumns[] = 'notes';
    if ($hasPhoto && $photoFileName !== null) $baseColumns[] = 'photo';
    $updatableColumns = array_values(array_intersect(['name', 'purpose', 'valid_until', 'visitor_type'], $baseColumns));
    if ($hasEmail) $updatableColumns[] = 'email';
    if ($hasPhone) $updatableColumns[] = 'phone';
    if ($hasNotes) $updatableColumns[] = 'notes';
    if ($hasPhoto && $photoFileName !== null) $updatableColumns[] = 'photo';
    $ok = insertOrUpdateRole($mysqli, 'visitors', $baseColumns, $baseValues, $updatableColumns);
} else if ($role === 'admin') {
    $baseColumns = ['uid', 'name'];
    $baseValues = [
        'uid' => $uid,
        'name' => $name,
        'department' => $department,
        'photo' => $photoFileName,
    ];
    $updatableColumns = ['name'];
    if ($hasAdminDepartment) {
        $baseColumns[] = 'department';
        $updatableColumns[] = 'department';
    }
    if ($hasAdminPhoto && $photoFileName !== null) {
        $baseColumns[] = 'photo';
        $updatableColumns[] = 'photo';
    }
    $ok = insertOrUpdateRole($mysqli, 'admins', $baseColumns, $baseValues, $updatableColumns);
}

if ($roleTransfer) {
    if (!$ok) {
        $mysqli->rollback();
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Unable to save card with the new role']);
        exit;
    }

    $deleteSource = $mysqli->prepare("DELETE FROM `{$sourceTable}` WHERE uid = ?");
    if (!$deleteSource) {
        $mysqli->rollback();
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Unable to remove the previous card role']);
        exit;
    }
    $deleteSource->bind_param('s', $uid);
    $deleted = $deleteSource->execute() && $deleteSource->affected_rows === 1;
    $deleteSource->close();
    if (!$deleted || !$mysqli->commit()) {
        $mysqli->rollback();
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Unable to complete card role change']);
        exit;
    }
}

if ($ok) {
    cache_delete('user:' . $uidNorm);
}

echo json_encode(['ok' => $ok]);
