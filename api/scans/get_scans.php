<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../system/db.php';
require_once __DIR__ . '/../system/auth.php';

require_admin_session();

if (!ensure_admin_roles($mysqli)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Unable to initialize admin roles']);
    exit;
}

$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 30;
if ($limit <= 0 || $limit > 500) {
    $limit = 30;
}

$sinceId = isset($_GET['since_id']) ? (int)$_GET['since_id'] : 0;

$admin_uid_filter = isset($_GET['admin_uid']) ? trim($_GET['admin_uid']) : null;
$suspicious_filter = isset($_GET['suspicious']) ? (int)$_GET['suspicious'] : 0;

$whereParts = ["s.id > $sinceId"];
if ($admin_uid_filter !== null && $admin_uid_filter !== '') {
    $whereParts[] = "s.admin_uid = '" . $mysqli->real_escape_string($admin_uid_filter) . "'";
}
if ($suspicious_filter) {
    $whereParts[] = 'ss.cur_id IS NOT NULL';
}
$where_clause = 'WHERE ' . implode(' AND ', $whereParts);

// Suspicious detection: same direction back-to-back for same uid
$suspiciousJoin = '';
if ($suspicious_filter) {
    $suspiciousJoin = '
    LEFT JOIN (
        SELECT s2.id AS cur_id
        FROM scans s1
        JOIN scans s2 ON s2.uid = s1.uid AND s2.id = (
            SELECT MIN(x.id) FROM scans x WHERE x.uid = s1.uid AND x.id > s1.id
        )
        WHERE s1.direction = s2.direction
    ) ss ON ss.cur_id = s.id ';
} else {
    $suspiciousJoin = 'LEFT JOIN (SELECT 1 AS cur_id WHERE 1=0) ss ON 1=0 ';
}

$result = $mysqli->query(
    'SELECT s.id, s.uid, s.direction, s.created_at, s.admin_uid,
            COALESCE(p.name, "New User") AS name, p.role, p.admin_role,
            COALESCE(p.department, "") AS department,
            COALESCE(a.name, "") AS admin_name,
            CASE WHEN ss.cur_id IS NULL THEN 0 ELSE 1 END AS suspicious
     FROM scans s
     LEFT JOIN (
          SELECT uid, name, "student" AS role, NULL AS department, NULL AS admin_role FROM students
          UNION ALL
          SELECT uid, name, "faculty" AS role, department, NULL AS admin_role FROM faculty
          UNION ALL
          SELECT uid, name, "staff" AS role, department, NULL AS admin_role FROM staff
          UNION ALL
          SELECT uid, name, "visitor" AS role, NULL AS department, NULL AS admin_role FROM visitors
          UNION ALL
          SELECT uid, name, "admin" AS role, NULL AS department, admin_role FROM admins
      ) p ON REPLACE(UPPER(s.uid), \':\', \'\') = REPLACE(UPPER(p.uid), \':\', \'\')
     LEFT JOIN admins a ON REPLACE(UPPER(s.admin_uid), \':\', \'\') = REPLACE(UPPER(a.uid), \':\', \'\')
     ' . $suspiciousJoin . $where_clause . '
     ORDER BY s.id DESC
     LIMIT ' . (int)$limit
);

if (!$result) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Unable to load scan records']);
    exit;
}

$rows = [];
while ($row = $result->fetch_assoc()) {
    $rows[] = $row;
}
$result->free();

echo json_encode(['ok' => true, 'data' => $rows, 'count' => count($rows)]);
