<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../system/db.php';
require_once __DIR__ . '/../system/auth.php';
require_once __DIR__ . '/../cache/cache.php';

require_admin_session();

// Cache stats for 30 seconds — they don't change every poll
$cachedStats = cache_get('dashboard_stats');
if ($cachedStats !== null) {
    echo json_encode(['ok' => true, 'stats' => $cachedStats, 'cached' => true]);
    exit;
}

if (!ensure_admin_roles($mysqli)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Unable to initialize admin roles']);
    exit;
}

$resetHour = 0;
$resSetting = $mysqli->query("SELECT setting_value FROM settings WHERE setting_key = 'daily_reset_hour' LIMIT 1");
if ($resSetting) {
    $settingRow = $resSetting->fetch_assoc();
    $resSetting->free();
    if ($settingRow && is_numeric($settingRow['setting_value'])) {
        $resetHour = (int)$settingRow['setting_value'];
    }
}

$now = new DateTime('now');
$currentHour = (int)$now->format('G');
if ($currentHour >= $resetHour) {
    $dayStart = clone $now;
    $dayStart->setTime($resetHour, 0, 0);
} else {
    $dayStart = clone $now;
    $dayStart->modify('-1 day')->setTime($resetHour, 0, 0);
}
$dayStartStr = $dayStart->format('Y-m-d H:i:s');
$dayEnd = clone $dayStart;
$dayEnd->modify('+1 day');
$dayEndStr = $dayEnd->format('Y-m-d H:i:s');

function fetchCount($mysqli, $sql) {
    $res = $mysqli->query($sql);
    if (!$res) {
        return 0;
    }
    $row = $res->fetch_assoc();
    $res->free();
    return $row ? (int)$row['c'] : 0;
}

function fetchStatsRow($mysqli, $sql) {
    $res = $mysqli->query($sql);
    if (!$res) {
        return ['total' => 0, 'in' => 0, 'out' => 0];
    }
    $row = $res->fetch_assoc();
    $res->free();
    if (!$row) {
        return ['total' => 0, 'in' => 0, 'out' => 0];
    }
    return [
        'total' => (int)$row['total'],
        'in' => (int)$row['in_count'],
        'out' => (int)$row['out_count']
    ];
}

$stats = [
    'today' => ['total' => 0, 'in' => 0, 'out' => 0],
    'week' => ['total' => 0, 'in' => 0, 'out' => 0, 'avg_per_day' => 0],
    'month' => ['total' => 0, 'in' => 0, 'out' => 0, 'best_day' => 0],
    'active_students_7d' => 0,
    'inside' => ['total' => 0, 'students' => 0, 'faculty' => 0],
    'peak_hours_today' => [],
    'alerts' => [
        'unregistered_cards' => 0,
        'scans_last_10_min' => 0,
        'unique_today' => 0,
        'consecutive_in' => 0,
        'consecutive_out' => 0
    ]
];

$stats['today'] = fetchStatsRow(
    $mysqli,
    "SELECT COUNT(*) AS total, SUM(direction = 'IN') AS in_count, SUM(direction = 'OUT') AS out_count
     FROM scans
     WHERE created_at >= '{$dayStartStr}' AND created_at < '{$dayEndStr}'"
);

$stats['week'] = fetchStatsRow(
    $mysqli,
    "SELECT COUNT(*) AS total, SUM(direction = 'IN') AS in_count, SUM(direction = 'OUT') AS out_count
     FROM scans
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)"
);
if ($stats['week']['total'] > 0) {
    $stats['week']['avg_per_day'] = (int)ceil($stats['week']['total'] / 7);
}

$stats['month'] = fetchStatsRow(
    $mysqli,
    "SELECT COUNT(*) AS total, SUM(direction = 'IN') AS in_count, SUM(direction = 'OUT') AS out_count
     FROM scans
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)"
);

$bestDayRes = $mysqli->query(
    "SELECT DATE(created_at) AS day, COUNT(*) AS c
     FROM scans
     WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
     GROUP BY day
     ORDER BY c DESC
     LIMIT 1"
);
if ($bestDayRes) {
    $bestDayRow = $bestDayRes->fetch_assoc();
    $bestDayRes->free();
    if ($bestDayRow) {
        $stats['month']['best_day'] = (int)$bestDayRow['c'];
    }
}

$stats['active_students_7d'] = fetchCount(
    $mysqli,
    "SELECT COUNT(DISTINCT s.uid) AS c
     FROM scans s
     JOIN students st ON s.uid = st.uid
     WHERE s.created_at >= DATE_SUB('{$dayStartStr}', INTERVAL 6 DAY)"
);

$peakRes = $mysqli->query(
    "SELECT HOUR(created_at) AS hour, COUNT(*) AS c
     FROM scans
     WHERE created_at >= '{$dayStartStr}' AND created_at < '{$dayEndStr}'
     GROUP BY hour
     ORDER BY c DESC
     LIMIT 3"
);
if ($peakRes) {
    while ($row = $peakRes->fetch_assoc()) {
        $stats['peak_hours_today'][] = [
            'hour' => (int)$row['hour'],
            'count' => (int)$row['c']
        ];
    }
    $peakRes->free();
}

$stats['alerts']['unregistered_cards'] = fetchCount(
    $mysqli,
    "SELECT COUNT(DISTINCT s.uid) AS c
     FROM scans s
     LEFT JOIN (
         SELECT uid FROM students
         UNION ALL SELECT uid FROM faculty
         UNION ALL SELECT uid FROM staff
         UNION ALL SELECT uid FROM visitors
     ) p ON s.uid = p.uid
     WHERE p.uid IS NULL"
);
$stats['alerts']['scans_last_10_min'] = fetchCount(
    $mysqli,
    "SELECT COUNT(*) AS c FROM scans WHERE created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)"
);
$stats['alerts']['unique_today'] = fetchCount(
    $mysqli,
    "SELECT COUNT(DISTINCT uid) AS c FROM scans WHERE created_at >= '{$dayStartStr}' AND created_at < '{$dayEndStr}'"
);

$insideRes = $mysqli->query(
    "SELECT
            SUM(s.direction = 'IN') AS total,
            SUM(s.direction = 'IN' AND p.role = 'student') AS students,
            SUM(s.direction = 'IN' AND p.role = 'faculty') AS faculty
     FROM scans s
     JOIN (SELECT uid, MAX(id) AS max_id FROM scans WHERE created_at >= '{$dayStartStr}' AND created_at < '{$dayEndStr}' GROUP BY uid) last
         ON s.uid = last.uid AND s.id = last.max_id
     LEFT JOIN (
         SELECT uid, 'student' AS role FROM students
         UNION ALL SELECT uid, 'faculty' AS role FROM faculty
         UNION ALL SELECT uid, 'staff' AS role FROM staff
         UNION ALL SELECT uid, COALESCE(visitor_type, 'visitor') AS role FROM visitors
     ) p ON s.uid = p.uid"
);
if ($insideRes) {
    $insideRow = $insideRes->fetch_assoc();
    $insideRes->free();
    if ($insideRow) {
        $stats['inside']['total'] = (int)$insideRow['total'];
        $stats['inside']['students'] = (int)$insideRow['students'];
        $stats['inside']['faculty'] = (int)$insideRow['faculty'];
    }
}

$consecutiveRes = $mysqli->query(
    "SELECT
        SUM(CASE WHEN s1.direction = 'IN' AND s2.direction = 'IN' THEN 1 ELSE 0 END) AS consecutive_in,
        SUM(CASE WHEN s1.direction = 'OUT' AND s2.direction = 'OUT' THEN 1 ELSE 0 END) AS consecutive_out
     FROM scans s1
     JOIN (SELECT uid, MAX(id) AS max_id FROM scans GROUP BY uid) last
       ON s1.uid = last.uid AND s1.id = last.max_id
     LEFT JOIN scans s2
       ON s2.uid = s1.uid
      AND s2.id = (SELECT MAX(id) FROM scans s3 WHERE s3.uid = s1.uid AND s3.id < s1.id)
     WHERE s1.created_at >= '{$dayStartStr}'"
);
if ($consecutiveRes) {
    $consecutiveRow = $consecutiveRes->fetch_assoc();
    $consecutiveRes->free();
    if ($consecutiveRow) {
        $stats['alerts']['consecutive_in'] = (int)$consecutiveRow['consecutive_in'];
        $stats['alerts']['consecutive_out'] = (int)$consecutiveRow['consecutive_out'];
    }
}

// Cache for 30 seconds
cache_set('dashboard_stats', $stats, 30);

echo json_encode(['ok' => true, 'stats' => $stats]);
