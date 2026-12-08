<?php
require_once __DIR__ . '/../system/db.php';
require_once __DIR__ . '/../system/auth.php';
require_admin_session();
$signatureAdminName = trim((string) ($_SESSION['admin_name'] ?? ''));
if ($signatureAdminName === '') {
    $signatureAdminName = trim((string) ($_SESSION['admin_uid'] ?? ''));
}

// Ensure resolved column exists
// // @$mysqli->query("ALTER TABLE scans ADD COLUMN resolved TINYINT(1) NOT NULL DEFAULT 0");
// @$mysqli->query("ALTER TABLE scans ADD COLUMN resolved_at TIMESTAMP NULL DEFAULT NULL");

function get_reset_hour(mysqli $mysqli): int {
    $resetHour = 0;
    $resSetting = $mysqli->query("SELECT setting_value FROM settings WHERE setting_key = 'daily_reset_hour' LIMIT 1");
    if ($resSetting) {
        $settingRow = $resSetting->fetch_assoc();
        $resSetting->free();
        if ($settingRow && is_numeric($settingRow['setting_value'])) {
            $resetHour = (int) $settingRow['setting_value'];
        }
    }
    return $resetHour;
}

function resolve_daily_range(?string $dateValue, int $resetHour): array {
    $dateValue = is_string($dateValue) ? trim($dateValue) : '';
    $baseDate = $dateValue !== '' ? DateTime::createFromFormat('Y-m-d', $dateValue) : new DateTime('now');
    if (!$baseDate) {
        $baseDate = new DateTime('now');
    }

    $dayStart = clone $baseDate;
    $dayStart->setTime($resetHour, 0, 0);
    $dayEnd = clone $dayStart;
    $dayEnd->modify('+1 day');

    return [$dayStart, $dayEnd];
}

function format_datetime_for_report(string $value): string {
    $timestamp = strtotime($value);
    return $timestamp ? date('Y-m-d h:i A', $timestamp) : $value;
}

function h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function grouped_report_rows(array $rows): array {
    $grouped = [];
    foreach ($rows as $row) {
        $uid = (string) ($row['uid'] ?? '');
        $key = $uid !== '' ? $uid : 'row-' . (string) ($row['id'] ?? count($grouped));
        if (!isset($grouped[$key])) {
            $grouped[$key] = [
                'name' => (string) ($row['name'] ?? 'New User'),
                'role' => (string) ($row['role'] ?? 'unknown'),
                'department' => (string) ($row['department'] ?? ''),
                'section' => (string) ($row['section'] ?? ''),
                'uid' => $uid,
                'in_times' => [],
                'out_times' => [],
                'events' => [],
                'in_count' => 0,
                'out_count' => 0,
                'suspicious' => false,
                'admins' => [],
            ];
        }

        $direction = strtoupper((string) ($row['direction'] ?? ''));
        $createdAt = (string) ($row['created_at'] ?? '');
        $time = format_datetime_for_report($createdAt);
        $grouped[$key]['events'][] = [
            'direction' => $direction,
            'time' => $time,
            'timestamp' => strtotime($createdAt) ?: null,
        ];
        if ($direction === 'IN') {
            $grouped[$key]['in_times'][] = $time;
            $grouped[$key]['in_count']++;
        } elseif ($direction === 'OUT') {
            $grouped[$key]['out_times'][] = $time;
            $grouped[$key]['out_count']++;
        }
        if ((int) ($row['suspicious'] ?? 0) === 1) {
            $grouped[$key]['suspicious'] = true;
        }

        $adminDisplay = (string) ($row['admin_name'] ?? '') !== ''
            ? (string) $row['admin_name']
            : (string) ($row['admin_uid'] ?? '');
        if ($adminDisplay !== '' && !in_array($adminDisplay, $grouped[$key]['admins'], true)) {
            $grouped[$key]['admins'][] = $adminDisplay;
        }
    }

    foreach ($grouped as &$person) {
        $openIn = null;
        $sessions = [];
        $totalSeconds = 0;
        foreach ($person['events'] as $event) {
            if ($event['direction'] === 'IN') {
                if ($openIn !== null) {
                    $sessions[] = $openIn['time'] . ' - No OUT recorded';
                }
                $openIn = $event;
            } elseif ($event['direction'] === 'OUT') {
                if ($openIn !== null) {
                    $duration = '';
                    if ($openIn['timestamp'] !== null && $event['timestamp'] !== null && $event['timestamp'] >= $openIn['timestamp']) {
                        $seconds = $event['timestamp'] - $openIn['timestamp'];
                        $totalSeconds += $seconds;
                        $duration = sprintf(' (%dh %02dm)', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
                    }
                    $sessions[] = $openIn['time'] . ' - ' . $event['time'] . $duration;
                    $openIn = null;
                } else {
                    $sessions[] = 'No IN recorded - ' . $event['time'];
                }
            }
        }
        if ($openIn !== null) {
            $sessions[] = $openIn['time'] . ' - No OUT recorded';
        }
        $person['first_in'] = $person['in_times'] !== [] ? $person['in_times'][0] : '';
        $person['last_out'] = $person['out_times'] !== [] ? $person['out_times'][count($person['out_times']) - 1] : '';
        $person['sessions'] = implode("\n", $sessions);
        $person['total_duration'] = sprintf('%dh %02dm', intdiv($totalSeconds, 3600), intdiv($totalSeconds % 3600, 60));
        $person['scan_count'] = $person['in_count'] + $person['out_count'];
        $person['in_times'] = implode("\n", $person['in_times']);
        $person['out_times'] = implode("\n", $person['out_times']);
        $person['admins'] = implode(', ', $person['admins']);
        $person['suspicious'] = $person['suspicious'] ? 'Yes' : 'No';
        unset($person['events']);
    }
    unset($person);
    return array_values($grouped);
}

function report_summary(array $rows): array {
    $summary = ['total' => count($rows), 'in' => 0, 'out' => 0, 'suspicious' => 0, 'unregistered' => 0];
    foreach ($rows as $row) {
        if (strtoupper((string) ($row['direction'] ?? '')) === 'IN') {
            $summary['in']++;
        } elseif (strtoupper((string) ($row['direction'] ?? '')) === 'OUT') {
            $summary['out']++;
        }
        if ((int) ($row['suspicious'] ?? 0) === 1) {
            $summary['suspicious']++;
        }
        if ((string) ($row['name'] ?? '') === 'New User') {
            $summary['unregistered']++;
        }
    }
    return $summary;
}

function xml_value(string $value): string {
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

$dateValue = isset($_GET['date']) ? trim($_GET['date']) : '';
$dateFromValue = isset($_GET['date_from']) ? trim($_GET['date_from']) : $dateValue;
$dateToValue = isset($_GET['date_to']) ? trim($_GET['date_to']) : $dateFromValue;
$format = isset($_GET['format']) ? strtolower(trim($_GET['format'])) : 'print';
$isPreview = isset($_GET['preview']) && (int) $_GET['preview'] === 1;
$sortByAdmin = isset($_GET['sort_by_admin']) && (int) $_GET['sort_by_admin'] === 1;
$allTime = $sortByAdmin && isset($_GET['all_time']) && (int) $_GET['all_time'] === 1;
if (!in_array($format, ['print', 'csv', 'xls'], true)) {
    $format = 'print';
}
$adminUidFilter = isset($_GET['admin_uid']) ? trim($_GET['admin_uid']) : '';
$departmentFilter = isset($_GET['department']) ? trim($_GET['department']) : '';
$sectionFilter = isset($_GET['section']) ? trim($_GET['section']) : '';
$roleFilter = isset($_GET['role']) ? strtolower(trim($_GET['role'])) : '';
$personNameFilter = isset($_GET['person_name']) ? trim($_GET['person_name']) : '';
$reviewFilter = isset($_GET['review'])
    ? strtolower(trim($_GET['review']))
    : ((isset($_GET['suspicious']) && (int) $_GET['suspicious'] === 1) ? 'suspicious' : 'all');
if (!in_array($reviewFilter, ['all', 'suspicious', 'pending', 'handled', 'handled_with_comment'], true)) {
    $reviewFilter = 'all';
}

$resetHour = get_reset_hour($mysqli);
$dateFrom = DateTime::createFromFormat('!Y-m-d', $dateFromValue ?: date('Y-m-d'));
$dateTo = DateTime::createFromFormat('!Y-m-d', $dateToValue ?: $dateFromValue);
if (!$dateFrom || !$dateTo) {
    http_response_code(400);
    exit('Invalid report date');
}
if ($dateTo < $dateFrom) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}
[$dayStart] = resolve_daily_range($dateFrom->format('Y-m-d'), $resetHour);
[, $rangeEnd] = resolve_daily_range($dateTo->format('Y-m-d'), $resetHour);
$dayStartStr = $dayStart->format('Y-m-d H:i:s');
$dayEndStr = $rangeEnd->format('Y-m-d H:i:s');
$reportLabel = $dateFrom->format('Y-m-d') === $dateTo->format('Y-m-d')
    ? $dateFrom->format('Y-m-d')
    : $dateFrom->format('Y-m-d') . ' to ' . $dateTo->format('Y-m-d');
if ($allTime) {
    $reportLabel = 'All available dates';
}

$whereParts = $allTime ? [] : ["s.created_at >= '{$dayStartStr}'", "s.created_at < '{$dayEndStr}'"];
if ($adminUidFilter !== '') {
    $adminUidNorm = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $adminUidFilter));
    $whereParts[] = $adminUidNorm !== ''
        ? "REPLACE(REPLACE(UPPER(s.admin_uid), ':', ''), '-', '') = '" . $mysqli->real_escape_string($adminUidNorm) . "'"
        : '1 = 0';
} elseif ($sortByAdmin) {
    $whereParts[] = '1 = 0';
}
if ($departmentFilter !== '') {
    $whereParts[] = "COALESCE(p.department, '') LIKE '%" . $mysqli->real_escape_string($departmentFilter) . "%'";
}
if ($sectionFilter !== '') {
    $whereParts[] = "COALESCE(p.section, '') = '" . $mysqli->real_escape_string($sectionFilter) . "'";
}
if (in_array($roleFilter, ['student', 'faculty', 'staff', 'visitor', 'lgu', 'admin'], true)) {
    $whereParts[] = "p.role = '" . $mysqli->real_escape_string($roleFilter) . "'";
}
if ($personNameFilter !== '') {
    $whereParts[] = "COALESCE(p.name, 'New User') LIKE '%" . $mysqli->real_escape_string($personNameFilter) . "%'";
}
if ($reviewFilter !== 'all') {
    $whereParts[] = 'ss.cur_id IS NOT NULL';
    if ($reviewFilter === 'pending') {
        $whereParts[] = 's.resolved = 0';
    } elseif ($reviewFilter === 'handled') {
        $whereParts[] = 's.resolved = 1';
    } elseif ($reviewFilter === 'handled_with_comment') {
        $whereParts[] = 's.resolved = 1';
        $whereParts[] = "TRIM(COALESCE(s.resolution_note, '')) <> ''";
    }
}
$whereClause = 'WHERE ' . implode(' AND ', $whereParts);

$sql = "SELECT s.id, s.uid, s.direction, s.created_at, s.admin_uid,
               COALESCE(s.resolution_note, '') AS resolution_note,
               COALESCE(p.name, 'New User') AS name,
               COALESCE(p.role, 'unknown') AS role,
               COALESCE(p.department, '') AS department,
               COALESCE(p.section, '') AS section,
               COALESCE(a.name, '') AS admin_name,
               CASE WHEN ss.cur_id IS NULL THEN 0 ELSE 1 END AS suspicious
        FROM scans s
        LEFT JOIN (
            SELECT uid, name, 'student' AS role, course AS department, section FROM students
            UNION ALL SELECT uid, name, 'faculty' AS role, department, NULL AS section FROM faculty
            UNION ALL SELECT uid, name, 'staff' AS role, department, NULL AS section FROM staff
            UNION ALL SELECT uid, name, COALESCE(visitor_type, 'visitor') AS role, NULL AS department, NULL AS section FROM visitors
            UNION ALL SELECT uid, name, 'admin' AS role, NULL AS department, NULL AS section FROM admins
        ) p ON s.uid = p.uid
        LEFT JOIN admins a ON REPLACE(REPLACE(UPPER(s.admin_uid), ':', ''), '-', '') = REPLACE(REPLACE(UPPER(a.uid), ':', ''), '-', '')
        LEFT JOIN (
            SELECT s2.id AS cur_id
            FROM scans s1
            JOIN scans s2 ON s2.uid = s1.uid AND s2.id = (
                SELECT MIN(x.id) FROM scans x WHERE x.uid = s1.uid AND x.id > s1.id
            )
            WHERE s1.direction = s2.direction AND s1.direction IN ('IN', 'OUT')
              AND NOT EXISTS (
                  SELECT 1 FROM admins admin_card
                  WHERE REPLACE(UPPER(admin_card.uid), ':', '') = REPLACE(UPPER(s2.uid), ':', '')
              )
        ) ss ON ss.cur_id = s.id
        {$whereClause}";
$sql .= " ORDER BY s.created_at DESC, s.id DESC";

$result = $mysqli->query($sql);
$rows = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $result->free();
}

$adminReportLabel = $adminUidFilter;
if ($sortByAdmin && $adminUidFilter !== '') {
    foreach ($rows as $row) {
        if ($row['admin_name'] !== '') {
            $adminReportLabel = (string) $row['admin_name'];
            break;
        }
    }
}

$summary = report_summary($rows);
$downloadNameBase = $allTime
    ? 'admin_scan_history'
    : 'daily_scan_log_' . $dateFrom->format('Y-m-d') . '_to_' . $dateTo->format('Y-m-d');
$groupedRows = grouped_report_rows($rows);

$rowsByDay = [];
if (!$allTime) {
    $cursor = clone $dateFrom;
    while ($cursor <= $dateTo) {
        $rowsByDay[$cursor->format('Y-m-d')] = [];
        $cursor->modify('+1 day');
    }
}
foreach ($rows as $row) {
    $timestamp = strtotime((string) ($row['created_at'] ?? ''));
    if (!$timestamp) {
        continue;
    }
    $reportDay = new DateTime('@' . $timestamp);
    $reportDay->setTimezone(new DateTimeZone(date_default_timezone_get()));
    if ($resetHour > 0 && (int) $reportDay->format('H') < $resetHour) {
        $reportDay->modify('-1 day');
    }
    $dayKey = $reportDay->format('Y-m-d');
    if ($allTime && !isset($rowsByDay[$dayKey])) {
        $rowsByDay[$dayKey] = [];
    }
    if (isset($rowsByDay[$dayKey])) {
        $rowsByDay[$dayKey][] = $row;
    }
}
if ($allTime && $rowsByDay === []) {
    $rowsByDay['No records'] = [];
}
ksort($rowsByDay);

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $downloadNameBase . '.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Report Date', $reportLabel]);
    fputcsv($output, ['Total Scans', $summary['total']]);
    fputcsv($output, ['IN', $summary['in']]);
    fputcsv($output, ['OUT', $summary['out']]);
    fputcsv($output, ['Suspicious', $summary['suspicious']]);
    fputcsv($output, ['Unregistered', $summary['unregistered']]);
    fputcsv($output, []);
    fputcsv($output, ['Name', 'Role', 'Department', 'Section', 'UID', 'First IN', 'Last OUT', 'Sessions (IN - OUT)', 'Total Time Inside', 'IN Count', 'OUT Count', 'Total Scans', 'Suspicious', 'Admin(s)']);
    foreach ($groupedRows as $row) {
        fputcsv($output, [
            $row['name'],
            $row['role'],
            $row['department'],
            $row['section'],
            $row['uid'],
            $row['first_in'],
            $row['last_out'],
            $row['sessions'],
            $row['total_duration'],
            $row['in_count'],
            $row['out_count'],
            $row['scan_count'],
            $row['suspicious'],
            $row['admins']
        ]);
    }
    fclose($output);
    exit;
}

if ($format === 'xls') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $downloadNameBase . '.xls"');
    echo '<?xml version="1.0"?><?mso-application progid="Excel.Sheet"?>';
    echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">';
    echo '<Styles>';
    echo '<Style ss:ID="Title"><Font ss:Bold="1" ss:Size="14"/><Alignment ss:Horizontal="Center"/></Style>';
    echo '<Style ss:ID="Header"><Font ss:Bold="1"/><Interior ss:Color="#D9EAF7" ss:Pattern="Solid"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#7F8C8D"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#7F8C8D"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#7F8C8D"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#7F8C8D"/></Borders><Alignment ss:Vertical="Top" ss:WrapText="1"/></Style>';
    echo '<Style ss:ID="Cell"><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#B7C3CC"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#B7C3CC"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#B7C3CC"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#B7C3CC"/></Borders><Alignment ss:Vertical="Top"/></Style>';
    echo '<Style ss:ID="Wrap"><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#B7C3CC"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#B7C3CC"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#B7C3CC"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#B7C3CC"/></Borders><Alignment ss:Vertical="Top" ss:WrapText="1"/></Style>';
    echo '<Style ss:ID="SummaryLabel"><Font ss:Bold="1"/><Interior ss:Color="#F2F6F8" ss:Pattern="Solid"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#B7C3CC"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#B7C3CC"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#B7C3CC"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#B7C3CC"/></Borders></Style>';
    echo '<Style ss:ID="SummaryValue"><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#B7C3CC"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#B7C3CC"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#B7C3CC"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#B7C3CC"/></Borders></Style>';
    echo '<Style ss:ID="DocHeader"><Font ss:Bold="1"/><Interior ss:Color="#F2F6F8" ss:Pattern="Solid"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#7F8C8D"/><Border ss:Position="Left" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#7F8C8D"/><Border ss:Position="Right" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#7F8C8D"/><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#7F8C8D"/></Borders><Alignment ss:Vertical="Center" ss:WrapText="1"/></Style>';
    echo '<Style ss:ID="SignatureSpace"><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#7F8C8D"/></Borders></Style>';
    echo '</Styles>';
    $sheetNumber = 0;
    foreach ($rowsByDay as $dayKey => $dayRows) {
        $sheetNumber++;
        $daySummary = report_summary($dayRows);
        $dayGroupedRows = grouped_report_rows($dayRows);
        echo '<Worksheet ss:Name="' . xml_value(substr($dayKey, 0, 31)) . '"><Table ss:ExpandedColumnCount="14" ss:DefaultRowHeight="18">';
        foreach ([150, 70, 120, 105, 130, 130, 260, 110, 70, 70, 80, 85, 150, 90] as $width) {
            echo '<Column ss:Width="' . $width . '"/>';
        }
        echo '<Row><Cell ss:MergeAcross="6" ss:StyleID="DocHeader"><Data ss:Type="String">Document Type: FORM</Data></Cell><Cell ss:MergeAcross="6" ss:StyleID="DocHeader"><Data ss:Type="String">Document Code: INS-F11</Data></Cell></Row>';
        echo '<Row><Cell ss:MergeAcross="6" ss:StyleID="DocHeader"><Data ss:Type="String">CAPIZ STATE UNIVERSITY - ISO 9001:2015</Data></Cell><Cell ss:MergeAcross="6" ss:StyleID="DocHeader"><Data ss:Type="String">Revision No: 01</Data></Cell></Row>';
        echo '<Row><Cell ss:MergeAcross="6" ss:StyleID="DocHeader"><Data ss:Type="String">Document Title: DAILY SCAN LOG</Data></Cell><Cell ss:MergeAcross="6" ss:StyleID="DocHeader"><Data ss:Type="String">Effective Date: August 5, 2024</Data></Cell></Row>';
        echo '<Row><Cell ss:MergeAcross="13" ss:StyleID="DocHeader"><Data ss:Type="String">Page: Worksheet ' . $sheetNumber . ' of ' . count($rowsByDay) . '</Data></Cell></Row>';
        echo '<Row ss:AutoFitHeight="0" ss:Height="24"><Cell ss:MergeAcross="13" ss:StyleID="Title"><Data ss:Type="String">Daily Attendance Summary - ' . xml_value($dayKey) . '</Data></Cell></Row>';
        echo '<Row><Cell ss:StyleID="SummaryLabel"><Data ss:Type="String">Total scans</Data></Cell><Cell ss:StyleID="SummaryValue"><Data ss:Type="Number">' . $daySummary['total'] . '</Data></Cell><Cell ss:StyleID="SummaryLabel"><Data ss:Type="String">Overall IN</Data></Cell><Cell ss:StyleID="SummaryValue"><Data ss:Type="Number">' . $daySummary['in'] . '</Data></Cell><Cell ss:StyleID="SummaryLabel"><Data ss:Type="String">Overall OUT</Data></Cell><Cell ss:StyleID="SummaryValue"><Data ss:Type="Number">' . $daySummary['out'] . '</Data></Cell><Cell ss:StyleID="SummaryLabel"><Data ss:Type="String">People</Data></Cell><Cell ss:StyleID="SummaryValue"><Data ss:Type="Number">' . count($dayGroupedRows) . '</Data></Cell><Cell ss:StyleID="SummaryLabel"><Data ss:Type="String">Suspicious</Data></Cell><Cell ss:StyleID="SummaryValue"><Data ss:Type="Number">' . $daySummary['suspicious'] . '</Data></Cell><Cell ss:StyleID="SummaryLabel"><Data ss:Type="String">Unregistered</Data></Cell><Cell ss:StyleID="SummaryValue"><Data ss:Type="Number">' . $daySummary['unregistered'] . '</Data></Cell><Cell ss:StyleID="SummaryLabel"><Data ss:Type="String">Reset hour</Data></Cell><Cell ss:StyleID="SummaryValue"><Data ss:Type="String">' . (int) $resetHour . ':00</Data></Cell></Row>';
        echo '<Row><Cell ss:MergeAcross="13" ss:StyleID="Wrap"><Data ss:Type="String">One row per person. Sessions are paired in chronological order; unmatched scans are identified.</Data></Cell></Row>';
        echo '<Row ss:StyleID="Header">';
        foreach (['Name', 'Role', 'Department', 'Section', 'UID', 'First IN', 'Last OUT', 'Sessions (IN - OUT)', 'Total Time Inside', 'IN Count', 'OUT Count', 'Total Scans', 'Suspicious', 'Admin(s)'] as $heading) {
            echo '<Cell><Data ss:Type="String">' . xml_value($heading) . '</Data></Cell>';
        }
        echo '</Row>';
        foreach ($dayGroupedRows as $row) {
            echo '<Row>';
            foreach ([(string) $row['name'], (string) $row['role'], (string) $row['department'], (string) $row['section'], (string) $row['uid'], (string) $row['first_in'], (string) $row['last_out'], (string) $row['sessions'], (string) $row['total_duration']] as $value) {
                echo '<Cell ss:StyleID="Wrap"><Data ss:Type="String">' . xml_value($value) . '</Data></Cell>';
            }
            foreach ([(int) $row['in_count'], (int) $row['out_count'], (int) $row['scan_count']] as $value) {
                echo '<Cell ss:StyleID="Cell"><Data ss:Type="Number">' . $value . '</Data></Cell>';
            }
            echo '<Cell ss:StyleID="Cell"><Data ss:Type="String">' . xml_value((string) $row['suspicious']) . '</Data></Cell><Cell ss:StyleID="Wrap"><Data ss:Type="String">' . xml_value((string) $row['admins']) . '</Data></Cell></Row>';
        }
        echo '<Row><Cell ss:MergeAcross="13" ss:StyleID="DocHeader"><Data ss:Type="String">APPROVAL AND SIGNATURES</Data></Cell></Row>';
        echo '<Row><Cell ss:MergeAcross="6" ss:StyleID="Wrap"><Data ss:Type="String">Logged-in Admin: ' . xml_value($signatureAdminName) . '</Data></Cell><Cell ss:MergeAcross="6" ss:StyleID="Wrap"><Data ss:Type="String">Head of Security Name: ______________________________</Data></Cell></Row>';
        echo '<Row ss:AutoFitHeight="0" ss:Height="30"><Cell ss:MergeAcross="6" ss:StyleID="SignatureSpace"><Data ss:Type="String"></Data></Cell><Cell ss:MergeAcross="6" ss:StyleID="SignatureSpace"><Data ss:Type="String"></Data></Cell></Row>';
        echo '<Row><Cell ss:MergeAcross="6" ss:StyleID="Wrap"><Data ss:Type="String">Admin Signature and Date</Data></Cell><Cell ss:MergeAcross="6" ss:StyleID="Wrap"><Data ss:Type="String">Head of Security Signature and Date</Data></Cell></Row>';
        echo '</Table><WorksheetOptions xmlns="urn:schemas-microsoft-com:office:excel"><FreezePanes/><FrozenNoSplit/><SplitHorizontal>8</SplitHorizontal><TopRowBottomPane>8</TopRowBottomPane></WorksheetOptions></Worksheet>';
    }
    echo '</Workbook>';
    exit;
}

header('Content-Type: text/html; charset=utf-8');
$rowsPerPage = 30;
$reportPages = $rows === [] ? [[]] : array_chunk($rows, $rowsPerPage);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Daily Scan Log - <?php echo h($reportLabel); ?></title>
  <style>
    @page { size: A4 portrait; margin: 9mm; }
    :root {
      color-scheme: light;
      --bg: #f8fbff;
      --card: #ffffff;
      --ink: #0f172a;
      --muted: #64748b;
      --stroke: #dbe5f0;
      --accent: #1d4ed8;
      --success: #059669;
      --danger: #dc2626;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: "Segoe UI", Arial, sans-serif;
      background: var(--bg);
      color: var(--ink);
      padding: 18px;
    }
    .report {
      max-width: 1280px;
      margin: 0 auto;
    }
    .report-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 12px;
      margin-bottom: 14px;
      flex-wrap: wrap;
    }
    .report-title {
      margin: 0;
      font-size: 24px;
      line-height: 1.2;
    }
    .report-subtitle {
      margin-top: 5px;
      color: var(--muted);
      font-size: 12px;
    }
    .report-actions {
      display: flex;
      gap: 6px;
      flex-wrap: wrap;
    }
    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      border: 1px solid var(--stroke);
      border-radius: 7px;
      padding: 7px 10px;
      color: var(--ink);
      background: #ffffff;
      cursor: pointer;
      text-decoration: none;
      font-size: 11px;
      font-weight: 600;
    }
    .btn.primary {
      background: var(--accent);
      border-color: transparent;
    }
    .meta-grid {
      display: grid;
      grid-template-columns: repeat(5, minmax(120px, 1fr));
      gap: 8px;
      margin-bottom: 12px;
    }
    .meta-card, .table-card {
      background: var(--card);
      border: 1px solid var(--stroke);
      border-radius: 10px;
      box-shadow: 0 5px 14px rgba(15, 23, 42, 0.07);
    }
    .meta-card {
      padding: 10px 12px;
    }
    .meta-label {
      font-size: 12px;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      color: var(--muted);
      margin-bottom: 3px;
    }
    .meta-value {
      font-size: 20px;
      font-weight: 700;
    }
    .print-page {
      width: 100%;
      max-width: 190mm;
      min-height: 277mm;
      margin: 16px auto;
      padding: 7mm;
      background: #fff;
      border: 1px solid var(--stroke);
      box-shadow: 0 5px 18px rgba(15, 23, 42, 0.1);
    }
    .document-header {
      display: grid;
      grid-template-columns: 20mm minmax(0, 1fr) 48mm;
      min-height: 24mm;
      margin-bottom: 3mm;
      border: 1px solid #111;
      color: #111;
      font-size: 7.5pt;
    }
    .document-logo {
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 1mm;
      border-right: 1px solid #111;
    }
    .document-logo img {
      display: block;
      max-width: 18mm;
      max-height: 21mm;
      object-fit: contain;
    }
    .document-center {
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      border-right: 1px solid #111;
      text-align: center;
    }
    .document-type-row,
    .document-title-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      min-height: 5mm;
      padding: 0 1.5mm;
      text-align: left;
    }
    .document-type-row { border-bottom: 1px solid #bbb; }
    .document-title-row { border-top: 1px solid #111; }
    .document-brand {
      font-size: 9pt;
      font-weight: 700;
    }
    .document-standard { font-size: 7pt; }
    .document-control {
      display: grid;
      grid-template-rows: repeat(4, 1fr);
    }
    .document-control div {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 1mm;
      padding: 0 1mm;
      border-bottom: 1px solid #bbb;
    }
    .document-control div:last-child { border-bottom: 0; }
    .sheet-title {
      display: none;
      margin: 0 0 3mm;
      text-align: center;
      font-size: 16pt;
      line-height: 1.15;
    }
    .sheet-meta {
      display: none;
      margin: 0 0 3mm;
      color: var(--muted);
      font-size: 9pt;
      text-align: center;
    }
    .sheet-counts {
      display: none;
      justify-content: center;
      gap: 5mm;
      margin-bottom: 3mm;
      font-size: 8pt;
      font-weight: 600;
    }
    .empty-note {
      display: block;
      text-align: center;
    }
    .table-card { overflow: hidden; }
    .screen-preview-table {
      margin-bottom: 16px;
      overflow: auto;
    }
    .screen-preview-table table {
      width: 100%;
      min-width: 1050px;
      border-collapse: collapse;
    }
    .screen-preview-table th,
    .screen-preview-table td {
      padding: 8px 10px;
      border-bottom: 1px solid var(--stroke);
      text-align: left;
      vertical-align: top;
      font-size: 12px;
    }
    .screen-preview-table th {
      position: sticky;
      top: 0;
      z-index: 1;
      color: var(--muted);
      background: #f8fbff;
      font-size: 10px;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      white-space: nowrap;
    }
    .screen-preview-table tr:hover td { background: #eff6ff; }
    .screen-preview-table .resolution-note-cell {
      min-width: 240px;
      white-space: normal;
      overflow-wrap: anywhere;
    }
    .report-empty {
      padding: 24px !important;
      color: var(--muted);
      text-align: center;
    }
    .print-pages { display: none; }
    .records-table {
      width: 100%;
      table-layout: fixed;
      border-collapse: collapse;
    }
    .records-table th,
    .records-table td {
      height: 6.35mm;
      padding: 1mm 1.2mm;
      border: 1px solid #aeb8c2;
      text-align: left;
      vertical-align: middle;
      font-size: 8pt;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }
    .records-table th {
      height: 7mm;
      font-size: 7.5pt;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      color: #1f2937;
      background: #eaf0f5;
    }
    .signature-block {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 12mm;
      margin-top: 4mm;
      break-inside: avoid;
      page-break-inside: avoid;
    }
    .signature-entry {
      color: #111;
      font-size: 8pt;
    }
    .signature-name {
      min-height: 6mm;
      white-space: nowrap;
    }
    .signature-space { height: 8mm; }
    .signature-rule { border-bottom: 1px solid #111; }
    .signature-caption,
    .signature-date {
      margin-top: 1mm;
      font-size: 7pt;
    }
    .chip {
      display: inline-flex;
      align-items: center;
      padding: 1px 5px;
      border-radius: 999px;
      font-size: 7.5pt;
      font-weight: 700;
      background: #d1fae5;
      color: var(--success);
    }
    .chip.out {
      background: #fee2e2;
      color: var(--danger);
    }
    @media (max-width: 760px) {
      .meta-grid { grid-template-columns: repeat(2, minmax(120px, 1fr)); }
      .report-title { font-size: 21px; }
      .print-page { padding: 4mm; }
    }
    @media print {
      body { background: #fff; color: #000; padding: 0; }
      .report { max-width: none; }
      .report-header, .meta-grid { display: none !important; }
      .screen-preview-table { display: none !important; }
      .print-pages { display: block; }
      .print-page {
        width: 100%;
        max-width: none;
        min-height: 0;
        margin: 0;
        padding: 0;
        border: 0;
        box-shadow: none;
        break-after: page;
        page-break-after: always;
      }
      .print-page:last-child {
        break-after: auto;
        page-break-after: auto;
      }
      .sheet-title { display: block; }
      .sheet-meta { display: block; color: #333; }
      .sheet-counts { display: flex; }
      .table-card { overflow: visible; }
      .records-table { page-break-inside: avoid; }
      .records-table thead { display: table-header-group; }
      .records-table tr { page-break-inside: avoid; }
      .records-table th, .records-table td { print-color-adjust: exact; }
      .chip { border: 0; color: #000 !important; background: transparent !important; padding: 0; }
    }
  </style>
</head>
<body>
  <div class="report">
    <div class="report-header">
      <div>
        <h1 class="report-title"><?php echo $sortByAdmin ? 'Admin Scan History' : 'Daily Scan Log'; ?></h1>
        <div class="report-subtitle">
          Date: <?php echo h($reportLabel); ?> &middot; Reset hour: <?php echo (int) $resetHour; ?>:00
          <?php if ($sortByAdmin): ?> &middot; Admin: <?php echo h($adminReportLabel !== '' ? $adminReportLabel : 'Select an admin'); ?><?php endif; ?>
        </div>
      </div>
      <?php if (!$isPreview): ?>
      <div class="report-actions">
        <button class="btn primary" onclick="window.print()">Print</button>
        <a class="btn" href="?date_from=<?php echo urlencode($dateFrom->format('Y-m-d')); ?>&date_to=<?php echo urlencode($dateTo->format('Y-m-d')); ?>&format=csv<?php echo $adminUidFilter !== '' ? '&admin_uid=' . urlencode($adminUidFilter) : ''; ?><?php echo $sortByAdmin ? '&sort_by_admin=1' : ''; ?><?php echo $allTime ? '&all_time=1' : ''; ?><?php echo $departmentFilter !== '' ? '&department=' . urlencode($departmentFilter) : ''; ?><?php echo $roleFilter !== '' ? '&role=' . urlencode($roleFilter) : ''; ?><?php echo $sectionFilter !== '' ? '&section=' . urlencode($sectionFilter) : ''; ?><?php echo $personNameFilter !== '' ? '&person_name=' . urlencode($personNameFilter) : ''; ?><?php echo $reviewFilter !== 'all' ? '&review=' . urlencode($reviewFilter) : ''; ?>">Download CSV</a>
        <a class="btn" href="?date_from=<?php echo urlencode($dateFrom->format('Y-m-d')); ?>&date_to=<?php echo urlencode($dateTo->format('Y-m-d')); ?>&format=xls<?php echo $adminUidFilter !== '' ? '&admin_uid=' . urlencode($adminUidFilter) : ''; ?><?php echo $sortByAdmin ? '&sort_by_admin=1' : ''; ?><?php echo $allTime ? '&all_time=1' : ''; ?><?php echo $departmentFilter !== '' ? '&department=' . urlencode($departmentFilter) : ''; ?><?php echo $roleFilter !== '' ? '&role=' . urlencode($roleFilter) : ''; ?><?php echo $sectionFilter !== '' ? '&section=' . urlencode($sectionFilter) : ''; ?><?php echo $personNameFilter !== '' ? '&person_name=' . urlencode($personNameFilter) : ''; ?><?php echo $reviewFilter !== 'all' ? '&review=' . urlencode($reviewFilter) : ''; ?>">Download Excel</a>
      </div>
      <?php endif; ?>
    </div>

    <div class="meta-grid">
      <div class="meta-card"><div class="meta-label">Total Scans</div><div class="meta-value"><?php echo (int) $summary['total']; ?></div></div>
      <div class="meta-card"><div class="meta-label">IN</div><div class="meta-value" style="color:var(--success);"><?php echo (int) $summary['in']; ?></div></div>
      <div class="meta-card"><div class="meta-label">OUT</div><div class="meta-value" style="color:var(--danger);"><?php echo (int) $summary['out']; ?></div></div>
      <div class="meta-card"><div class="meta-label">Suspicious</div><div class="meta-value" style="color:#ffbf5f;"><?php echo (int) $summary['suspicious']; ?></div></div>
      <div class="meta-card"><div class="meta-label">Unregistered</div><div class="meta-value"><?php echo (int) $summary['unregistered']; ?></div></div>
    </div>

    <div class="table-card screen-preview-table">
      <table>
        <thead>
          <tr>
            <th>ID</th>
            <th>Name</th>
            <th>Role</th>
            <th>Section</th>
            <th>Direction</th>
            <th>UID</th>
            <th>Admin</th>
            <th>Time</th>
            <th>Suspicious</th>
            <th>Handling comment</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($rows === []): ?>
            <tr><td colspan="10" class="report-empty"><?php echo $sortByAdmin && $adminUidFilter === '' ? 'Select an admin in the Sort by Admin card to view its scan history.' : 'No scan entries match the selected filters.'; ?></td></tr>
          <?php else: ?>
            <?php foreach ($rows as $row): ?>
              <?php $adminDisplay = $row['admin_name'] !== '' ? $row['admin_name'] : ($row['admin_uid'] ?: ''); ?>
              <tr>
                <td><?php echo h((string) $row['id']); ?></td>
                <td><?php echo h((string) $row['name']); ?></td>
                <td><?php echo h((string) $row['role']); ?></td>
                <td><?php echo h((string) $row['section']); ?></td>
                <td><span class="chip <?php echo strtoupper((string) $row['direction']) === 'OUT' ? 'out' : ''; ?>"><?php echo h((string) $row['direction']); ?></span></td>
                <td><?php echo h((string) $row['uid']); ?></td>
                <td><?php echo h((string) $adminDisplay); ?></td>
                <td><?php echo h(format_datetime_for_report((string) $row['created_at'])); ?></td>
                <td><?php echo (int) $row['suspicious'] === 1 ? 'Yes' : 'No'; ?></td>
                <td class="resolution-note-cell"><?php echo h((string) $row['resolution_note']); ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="print-pages">
    <?php foreach ($reportPages as $pageIndex => $pageRows): ?>
      <section class="print-page">
        <div class="document-header">
          <div class="document-logo">
            <img src="../../image/Capiz_State_University.png" alt="Capiz State University logo">
          </div>
          <div class="document-center">
            <div class="document-type-row"><span>Document Type:</span><strong>FORM</strong></div>
            <div class="document-brand">CAPIZ STATE UNIVERSITY</div>
            <div class="document-standard">ISO 9001:2015</div>
            <div class="document-title-row"><span>Document Title:</span><strong>DAILY SCAN LOG</strong></div>
          </div>
          <div class="document-control">
            <div><span>Document Code:</span><strong>INS-F11</strong></div>
            <div><span>Revision No:</span><strong>01</strong></div>
            <div><span>Effective Date:</span><strong>August 5, 2024</strong></div>
            <div><span>Page:</span><strong><?php echo $pageIndex + 1; ?> of <?php echo count($reportPages); ?></strong></div>
          </div>
        </div>
        <h2 class="sheet-title"><?php echo $sortByAdmin ? 'Admin Scan History' : 'Daily Scan Log'; ?></h2>
        <p class="sheet-meta">
          Date: <?php echo h($reportLabel); ?> &middot; Reset hour: <?php echo (int) $resetHour; ?>:00
          <?php if ($sortByAdmin): ?> &middot; Admin: <?php echo h($adminReportLabel !== '' ? $adminReportLabel : 'Select an admin'); ?><?php endif; ?>
          &middot; Page <?php echo $pageIndex + 1; ?> of <?php echo count($reportPages); ?>
        </p>
        <div class="sheet-counts">
          <span>Total: <?php echo (int) $summary['total']; ?></span>
          <span>IN: <?php echo (int) $summary['in']; ?></span>
          <span>OUT: <?php echo (int) $summary['out']; ?></span>
          <span>Suspicious: <?php echo (int) $summary['suspicious']; ?></span>
          <span>Unregistered: <?php echo (int) $summary['unregistered']; ?></span>
        </div>
        <div class="table-card">
          <table class="records-table">
            <colgroup>
              <col style="width:6%">
              <col style="width:21%">
              <col style="width:14%">
              <col style="width:15%">
              <col style="width:9%">
              <col style="width:15%">
              <col style="width:13%">
              <col style="width:7%">
            </colgroup>
            <thead>
              <tr>
                <th>No.</th>
                <th>Name</th>
                <th>Role / Section</th>
                <th>UID</th>
                <th>Direction</th>
                <th>Scan time</th>
                <th>Admin</th>
                <th>Susp.</th>
              </tr>
            </thead>
            <tbody>
              <?php for ($slotIndex = 0; $slotIndex < $rowsPerPage; $slotIndex++): ?>
                <?php
                  $row = $pageRows[$slotIndex] ?? null;
                  $rowNumber = $pageIndex * $rowsPerPage + $slotIndex + 1;
                  $adminDisplay = '';
                  $roleSection = $row !== null ? (string) $row['role'] : '';
                  if ($row !== null) {
                      $adminDisplay = $row['admin_name'] !== '' ? $row['admin_name'] : (string) $row['admin_uid'];
                  }
                  if ($row !== null && (string) $row['section'] !== '') {
                      $roleSection .= ($roleSection !== '' ? ' / ' : '') . (string) $row['section'];
                  }
                ?>
                <tr>
                  <td><?php echo $rowNumber; ?></td>
                  <td><?php echo $row !== null ? h((string) $row['name']) : ''; ?></td>
                  <td><?php echo h($roleSection); ?></td>
                  <td><?php echo $row !== null ? h((string) $row['uid']) : ''; ?></td>
                  <td>
                    <?php if ($row !== null): ?>
                      <span class="chip <?php echo strtoupper((string) $row['direction']) === 'OUT' ? 'out' : ''; ?>"><?php echo h((string) $row['direction']); ?></span>
                    <?php endif; ?>
                  </td>
                  <td><?php echo $row !== null ? h(format_datetime_for_report((string) $row['created_at'])) : ''; ?></td>
                  <td><?php echo h((string) $adminDisplay); ?></td>
                  <td><?php echo $row !== null && (int) $row['suspicious'] === 1 ? 'Yes' : ''; ?></td>
                </tr>
              <?php endfor; ?>
            </tbody>
          </table>
        </div>
        <?php if ($rows === []): ?>
          <p class="sheet-meta empty-note"><?php echo $sortByAdmin && $adminUidFilter === '' ? 'Select an admin in the Sort by Admin card to view its scan history.' : 'No scan entries match the selected filters.'; ?></p>
        <?php endif; ?>
        <?php if ($pageIndex === count($reportPages) - 1): ?>
          <div class="signature-block">
            <div class="signature-entry">
              <div class="signature-name"><strong>Logged-in Admin:</strong> <?php echo h($signatureAdminName); ?></div>
              <div class="signature-space"></div>
              <div class="signature-rule"></div>
              <div class="signature-caption">Admin signature</div>
              <div class="signature-date">Date: ____________________</div>
            </div>
            <div class="signature-entry">
              <div class="signature-name"><strong>Head of Security Name:</strong> ____________________</div>
              <div class="signature-space"></div>
              <div class="signature-rule"></div>
              <div class="signature-caption">Head of Security signature</div>
              <div class="signature-date">Date: ____________________</div>
            </div>
          </div>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
    </div>
  </div>
</body>
</html>
