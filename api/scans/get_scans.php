<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../system/db.php';
require_once __DIR__ . '/../system/auth.php';

require_admin_session();

$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 30;
if ($limit <= 0 || $limit > 500) {
    $limit = 30;
}

$sinceId = isset($_GET['since_id']) ? (int)$_GET['since_id'] : 0;
$sinceId = max(0, $sinceId);

$admin_uid_filter = isset($_GET['admin_uid']) ? trim($_GET['admin_uid']) : null;
$review_filter = isset($_GET['review'])
    ? trim($_GET['review'])
    : ((isset($_GET['suspicious']) && (int)$_GET['suspicious'] === 1) ? 'suspicious' : 'all');
$valid_review_filters = ['all', 'suspicious', 'pending', 'handled'];
if (!in_array($review_filter, $valid_review_filters, true)) {
    $review_filter = 'all';
}

$whereParts = ["s.id > $sinceId"];
if ($admin_uid_filter !== null && $admin_uid_filter !== '') {
    $whereParts[] = "s.admin_uid = '" . $mysqli->real_escape_string($admin_uid_filter) . "'";
}
if ($review_filter !== 'all') {
    $whereParts[] = 'previous_scan.id IS NOT NULL AND previous_scan.direction = s.direction';
    if ($review_filter === 'pending') {
        $whereParts[] = 's.resolved = 0';
    } elseif ($review_filter === 'handled') {
        $whereParts[] = 's.resolved = 1';
    }
}
$where_clause = 'WHERE ' . implode(' AND ', $whereParts);

$result = $mysqli->query(
    'SELECT s.id, s.uid, s.direction, s.created_at, s.admin_uid,
            COALESCE(p.name, "New User") AS name, p.role, p.admin_role,
            COALESCE(p.department, "") AS department,
            COALESCE(a.name, "") AS admin_name,
            scan_status.suspicious, scan_status.resolved, scan_status.resolved_at,
            scan_status.resolution_note
     FROM (
          SELECT s.id,
                 CASE
                     WHEN previous_scan.id IS NOT NULL AND previous_scan.direction = s.direction THEN 1
                     ELSE 0
                 END AS suspicious,
                 s.resolved, s.resolved_at, COALESCE(s.resolution_note, "") AS resolution_note
          FROM scans s
          LEFT JOIN scans previous_scan ON previous_scan.id = (
               SELECT MAX(previous_scan_lookup.id)
               FROM scans previous_scan_lookup
               WHERE REPLACE(UPPER(previous_scan_lookup.uid), \':\', \'\') = REPLACE(UPPER(s.uid), \':\', \'\')
                 AND previous_scan_lookup.id < s.id
          )
          ' . $where_clause . '
          ORDER BY s.id DESC
          LIMIT ' . (int)$limit . '
     ) scan_status
     INNER JOIN scans s ON s.id = scan_status.id
     LEFT JOIN (
          SELECT uid, name, "student" AS role, course AS department, NULL AS admin_role FROM students
          UNION ALL
          SELECT uid, name, "faculty" AS role, department, NULL AS admin_role FROM faculty
          UNION ALL
          SELECT uid, name, "staff" AS role, department, NULL AS admin_role FROM staff
          UNION ALL
          SELECT uid, name, COALESCE(visitor_type, "visitor") AS role, NULL AS department, NULL AS admin_role FROM visitors
          UNION ALL
          SELECT uid, name, "admin" AS role, NULL AS department, admin_role FROM admins
      ) p ON REPLACE(UPPER(s.uid), \':\', \'\') = REPLACE(UPPER(p.uid), \':\', \'\')
     LEFT JOIN admins a ON REPLACE(UPPER(s.admin_uid), \':\', \'\') = REPLACE(UPPER(a.uid), \':\', \'\')
     ORDER BY s.id DESC'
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
