<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../system/db.php';
require_once __DIR__ . '/../system/auth.php';
require_admin_session();

// Auto-create dashboard notifications for new suspicious scans (consecutive IN/IN or OUT/OUT)
// that don't already have a notification record.
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
if ($limit <= 0 || $limit > 500) $limit = 50;

$admin_uid_filter = isset($_GET['admin_uid']) ? trim($_GET['admin_uid']) : null;
if ($admin_uid_filter === '') {
    $admin_uid_filter = null;
}

$whereParts = [
    "s1.direction = s2.direction AND s1.direction IN ('IN', 'OUT')",
    "NOT EXISTS (
        SELECT 1 FROM admins admin_card
        WHERE REPLACE(UPPER(admin_card.uid), ':', '') = REPLACE(UPPER(s2.uid), ':', '')
    )"
];
if ($admin_uid_filter) {
    $admin_uid_safe = $mysqli->real_escape_string($admin_uid_filter);
    $whereParts[] = "s2.admin_uid = '" . $admin_uid_safe . "'";
}
$whereClause = implode(' AND ', $whereParts);

$sql = "SELECT s2.id, s2.uid, s2.direction, s2.created_at, s1.id AS prev_id, s1.created_at AS prev_created_at, s2.admin_uid,
               COALESCE(a.name, '') AS admin_name,
               COALESCE(p.name, 'New User') AS name, COALESCE(p.role, 'unknown') AS role
        FROM scans s1
        JOIN scans s2 ON s2.uid = s1.uid AND s2.id = (
            SELECT MIN(x.id) FROM scans x WHERE x.uid = s1.uid AND x.id > s1.id
        )
        LEFT JOIN admins a ON s2.admin_uid = a.uid
        LEFT JOIN (
            SELECT uid, name, 'student' AS role FROM students
            UNION ALL SELECT uid, name, 'faculty' AS role FROM faculty
            UNION ALL SELECT uid, name, 'staff' AS role FROM staff
            UNION ALL SELECT uid, name, COALESCE(visitor_type, 'visitor') AS role FROM visitors
            UNION ALL SELECT uid, name, 'admin' AS role FROM admins
        ) p ON s2.uid = p.uid
        WHERE " . $whereClause . "
        ORDER BY s2.id DESC
        LIMIT " . (int)$limit;

$res = $mysqli->query($sql);
$suspicious = [];
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $suspicious[] = $r;
    }
    $res->free();
}

// Check which suspicious scans already have notifications to avoid duplicates
$existingRefs = [];
$refRes = $mysqli->query("SELECT reference_id FROM dashboard_notifications WHERE type='suspicious_scan' AND reference_id IS NOT NULL");
if ($refRes) {
    while ($row = $refRes->fetch_assoc()) {
        $existingRefs[] = $row['reference_id'];
    }
    $refRes->free();
}

$created = 0;
$stmt = $mysqli->prepare(
    "INSERT INTO dashboard_notifications (type, title, message, reference_id, is_read, created_at)
     VALUES ('suspicious_scan', ?, ?, ?, 0, NOW())"
);
if ($stmt) {
    foreach ($suspicious as $scan) {
        $refId = (string)($scan['id'] ?? '');
        if (in_array($refId, $existingRefs, true)) {
            continue;
        }
        $name = htmlspecialchars((string)($scan['name'] ?? 'New User'), ENT_QUOTES, 'UTF-8');
        $role = ucfirst((string)($scan['role'] ?? 'unknown'));
        $direction = strtoupper((string)($scan['direction'] ?? ''));
        $time = date('M j, g:i A', strtotime((string)($scan['created_at'] ?? '')));
        $title = "Suspicious Scan Detected";
        $message = "$name ($role) — $direction at $time";
        $stmt->bind_param('sss', $title, $message, $refId);
        if ($stmt->execute()) {
            $created++;
        }
    }
    $stmt->close();
}

echo json_encode([
    'ok' => true,
    'suspicious_count' => count($suspicious),
    'new_notifications' => $created
]);
