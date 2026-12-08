<?php
header('Content-Type: application/json');
error_reporting(0);
ini_set('display_errors', 0);
require_once __DIR__ . '/../system/db.php';
require_once __DIR__ . '/../system/auth.php';
require_admin_session();

$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
if ($limit <= 0 || $limit > 500) $limit = 50;
$loadAll = isset($_GET['all']) && $_GET['all'] === '1';
$limitClause = $loadAll ? '' : ' LIMIT ' . (int)$limit;

$admin_uid_filter = isset($_GET['admin_uid']) ? trim($_GET['admin_uid']) : null;
if ($admin_uid_filter === '') {
    $admin_uid_filter = null;
}

// Find consecutive scans for the same UID where direction didn't change (IN/IN or OUT/OUT)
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

// Compare each scan with the immediately previous scan for the same normalized UID.
$sql = "SELECT s2.id, s2.uid, s2.direction, s2.created_at, s1.id AS prev_id, s1.created_at AS prev_created_at, s2.admin_uid,
               COALESCE(st.name, f.name, stf.name, v.name, ad.name, 'New User') AS name,
               COALESCE(adm.name, '') AS admin_name, s2.resolved, s2.resolved_at,
               CASE
                   WHEN ad.uid IS NOT NULL THEN 'admin'
                   WHEN st.uid IS NOT NULL THEN 'student'
                   WHEN f.uid IS NOT NULL THEN 'faculty'
                   WHEN stf.uid IS NOT NULL THEN 'staff'
                   WHEN v.uid IS NOT NULL THEN COALESCE(v.visitor_type, 'visitor')
                   ELSE 'unknown'
               END AS role
        FROM (
            SELECT s2.id AS scan_id, s1.id AS prev_id
            FROM scans s2
            INNER JOIN scans s1 ON s1.id = (
                SELECT MAX(previous_scan.id)
                FROM scans previous_scan
                WHERE REPLACE(UPPER(previous_scan.uid), ':', '') = REPLACE(UPPER(s2.uid), ':', '')
                  AND previous_scan.id < s2.id
            )
            WHERE " . $whereClause . "
            ORDER BY s2.id DESC
            " . $limitClause . "
        ) suspicious
        INNER JOIN scans s2 ON s2.id = suspicious.scan_id
        INNER JOIN scans s1 ON s1.id = suspicious.prev_id
        LEFT JOIN students st ON REPLACE(UPPER(s2.uid), ':', '') = REPLACE(UPPER(st.uid), ':', '')
        LEFT JOIN faculty f ON REPLACE(UPPER(s2.uid), ':', '') = REPLACE(UPPER(f.uid), ':', '')
        LEFT JOIN staff stf ON REPLACE(UPPER(s2.uid), ':', '') = REPLACE(UPPER(stf.uid), ':', '')
        LEFT JOIN visitors v ON REPLACE(UPPER(s2.uid), ':', '') = REPLACE(UPPER(v.uid), ':', '')
        LEFT JOIN admins ad ON REPLACE(UPPER(s2.uid), ':', '') = REPLACE(UPPER(ad.uid), ':', '')
        LEFT JOIN admins adm ON REPLACE(UPPER(s2.admin_uid), ':', '') = REPLACE(UPPER(adm.uid), ':', '')
        ORDER BY s2.id DESC
        " . $limitClause;

$res = $mysqli->query($sql);
if (!$res) {
    echo json_encode(['ok' => false, 'error' => $mysqli->error]);
    exit;
}

$rows = [];
while ($r = $res->fetch_assoc()) {
    $rows[] = $r;
}
$res->free();

echo json_encode(['ok' => true, 'data' => $rows]);
