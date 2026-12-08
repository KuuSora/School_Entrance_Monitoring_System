<?php
require_once 'api/system/db.php';
require_once 'api/system/auth.php';

try {
    require_admin_session();
    echo "Session OK\n";
} catch (Exception $e) {
    echo "Session error: " . $e->getMessage() . "\n";
}

$scanId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
echo "scanId: " . $scanId . "\n";

$sql = "SELECT s2.id, s2.uid, s2.direction, s2.created_at, s1.id AS prev_id, s1.created_at AS prev_created_at, s2.admin_uid,
               COALESCE(a.name, '') AS admin_name,
               COALESCE(p.name, 'New User') AS name, COALESCE(p.role, 'unknown') AS role
        FROM scans s1
        INNER JOIN scans s2 ON s2.uid = s1.uid AND s2.id > s1.id
        LEFT JOIN scans x ON x.uid = s1.uid AND x.id > s1.id AND x.id < s2.id
        LEFT JOIN admins a ON s2.admin_uid = a.uid
        LEFT JOIN (
            SELECT uid, name, 'student' AS role FROM students
            UNION ALL SELECT uid, name FROM faculty
            UNION ALL SELECT uid, name FROM staff
            UNION ALL SELECT uid, name FROM visitors
            UNION ALL SELECT uid, name FROM admins
        ) p ON s2.uid = p.uid
        WHERE x.id IS NULL
        AND s1.direction = s2.direction
        AND s1.direction IN ('IN', 'OUT')
        AND NOT EXISTS (
            SELECT 1 FROM admins admin_card
            WHERE REPLACE(UPPER(admin_card.uid), ':', '') = REPLACE(UPPER(s2.uid), ':', '')
        )
        ORDER BY s2.id DESC
        LIMIT 50";

echo "SQL: " . $sql . "\n\n";

$res = $mysqli->query($sql);
if (!$res) {
    echo "SQL Error: " . $mysqli->error . "\n";
    exit;
}

echo "Found " . $res->num_rows . " suspicious scans\n";
while ($r = $res->fetch_assoc()) {
    echo "  ID: " . $r['id'] . ", Name: " . $r['name'] . ", Dir: " . $r['direction'] . "\n";
}
$res->free();
