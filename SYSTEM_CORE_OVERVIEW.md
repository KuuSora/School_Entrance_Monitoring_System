                                                                                                                                                                                                                                                      

# School Entrance Monitoring System — Core Source Code

This overview presents the main system flow and selected source-code excerpts for thesis documentation. The excerpts focus on core functions rather than reproducing complete source files; surrounding implementation is omitted.

## System overview

ESP32 RFID readers capture card scans and send the UID and direction to the PHP API. The API validates the request, checks registered people, and saves scan records in MySQL. The admin dashboard and public display retrieve scan data through other PHP endpoints. Configured SMS notifications can run alongside eligible scan events.

### Main components

| Component       | Main responsibility                                                                                   |
| --------------- | ----------------------------------------------------------------------------------------------------- |
| ESP32 firmware  | Reads RFID cards, determines scan direction, controls door relays, and communicates with server APIs. |
| PHP APIs        | Handle card scanning, registration, admin access, logs, reports, notifications, and device status.    |
| MySQL database  | Stores people, admins, scans, settings, dashboard alerts, and SMS jobs.                               |
| Admin dashboard | Provides live monitoring, registration, reports, logs, profiles, and settings.                        |
| Public display  | Shows the latest scan and card information without requiring an admin login.                          |

### Core source files

| Source file                                                                                                    | Purpose                                                                                                |
| -------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| `esp32_rc522_mysql/New folder/esp32_rc522_admin_registerssd/mainsystemwithhotspot/mainsystemwithhotspot.ino` | Main RFID firmware, including the card-scan handler, door controls, and network calls.                 |
| `esp32_rc522_mysql/portableversion/portableversion.ino`                                                      | Portable RFID reader firmware.                                                                         |
| `api/scans/log_scan.php`                                                                                     | Validates and records scan requests, looks up registered people, and handles configured notifications. |
| `api/users/register_user.php`                                                                                | Creates or updates role-specific card profiles.                                                        |
| `api/admin/admin_login.php`                                                                                  | Validates an admin card and establishes the dashboard session.                                         |
| `api/system/auth.php`                                                                                        | Shared admin-session and master-admin permission checks.                                               |
| `api/system/db.php`                                                                                          | Provides the MySQL connection used by the PHP APIs.                                                    |
| `api/scans/get_scans.php`, `api/scans/get_latest_scan.php`                                                 | Return recent and latest scan data to the dashboard and public display.                                |
| `sql/schema.sql`, `sql/notifications.sql`                                                                  | Define the main database tables and SMS queue.                                                         |
| `dashboard/index.php`, `dashboard/student_display.php`                                                     | Admin dashboard and public scan display.                                                               |

Use the firmware sketch that matches the installed hardware; the main and portable versions have different hardware and operating modes.

## Main processing flow

1. The RFID reader reads a card UID and determines the scan direction.
2. The device sends the UID and direction to `api/scans/log_scan.php`.
3. The API validates the input, finds the person's role and contact details, and stores the scan.
4. The dashboard and public display request updated scan data.
5. If enabled, notification logic can send email or enqueue SMS messages.

## Selected core source-code excerpts

### 1. RFID reader scan handler

Source: `esp32_rc522_mysql/New folder/esp32_rc522_admin_registerssd/mainsystemwithhotspot/mainsystemwithhotspot.ino` — `handleScan()`.

This function reads a card, checks whether it is an admin or registered person, reports unknown cards for registration, logs the scan, and unlocks the correct relay for a registered IN/OUT scan.

```cpp
bool handleScan(MFRC522& reader, const String& direction, unsigned long& lastScanTimeRef) {
  unsigned long now = millis();
  if (now - lastScanTimeRef < SCAN_COOLDOWN_MS) {
    return false;
  }

  if (!reader.PICC_IsNewCardPresent()) return false;
  bool cardRead = false;
  for (uint8_t attempt = 0; attempt < 2; attempt++) {
    if (reader.PICC_ReadCardSerial()) {
      cardRead = true;
      break;
    }
    delay(8);
  }
  if (!cardRead) {
    if (DEBUG_SERIAL) Serial.println("Card read failed");
    reader.PCD_StopCrypto1();
    return false;
  }

  String uid = uidToString(&reader.uid);
  Serial.print("UID ["); Serial.print(direction); Serial.print("]: "); Serial.println(uid);
  showStatus("Scanning...", "Please wait");
  lastScanTimeRef = now;

  String adminUid = "";
  bool cardIsRegistered = false;
  if (!networkReady()) {
    Serial.println("Network not ready (ESP32 not connected to desktop WiFi?)");
    debugPrintWifiInfo();
    showStatus("No Connection", "Check network");
  } else {
    bool isAdmin = checkAdminByApi(uid);
    if (isAdmin) {
      adminUid = uid;
      adminLoggedIn = true;
      prefs.begin("config", false);
      prefs.putBool(PREFS_ADMIN_KEY, true);
      prefs.end();
      postSignal(buildEndpointUrl(SUBFOLDER_ADMIN, "report_admin_scan.php"), uid);
      showStatus("Admin Access", "Open dashboard");
      triggerBuzzer();
      cardIsRegistered = true;
    } else {
      bool registered = checkRegisteredUser(uid);
      if (registered) {
        showStatus("Registered Card", "Access logged");
        triggerBuzzer();
        cardIsRegistered = true;
      } else {
        postSignal(buildEndpointUrl(SUBFOLDER_SIGNALS, "report_register_scan.php"), uid);
        showStatus("New Card", "Go Register");
      }
    }
  }

  logScan(uid, direction, adminUid);
  reader.PICC_HaltA();
  reader.PCD_StopCrypto1();

  if (cardIsRegistered) {
    if (direction == "OUT") {
      unlockOut();
      outUnlocked = true;
    } else if (direction == "IN") {
      unlockIn();
      inUnlocked = true;
    }
  } else {
    showStatus("No Unlock", "Card not registered");
  }
  showStatus("Ready to Scan", "");
  return true;
}
```

### 2. Scan request validation

Source: `api/scans/log_scan.php`.

The API maps the supported GPIO values to directions, rejects unsupported directions and malformed UIDs, and normalizes valid UIDs for database matching.

```php
$direction = strtoupper($_direction);
if ($direction === '') {
    if ($_gpio === '5') {
        $direction = 'OUT';
    } else if ($_gpio === '25') {
        $direction = 'IN';
    }
}

if ($direction !== 'IN' && $direction !== 'OUT' && $direction !== 'PORTABLE' && $direction !== 'ADMIN') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing or invalid direction (use IN/OUT/PORTABLE/ADMIN or gpio 5/25)']);
    exit;
}

if (!preg_match('/^[0-9A-Fa-f:]+$/', $uid)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid uid format']);
    exit;
}

$uid_norm = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $uid));
```

### 3. Finding a registered card

Source: `api/scans/log_scan.php`.

The API searches the admin, student, faculty, staff, and visitor tables using a normalized UID. A matching record supplies the person's role and contact information; unknown cards receive the registration workflow message.

```php
$stmt = $mysqli->prepare(
    "SELECT name, NULL AS phone, NULL AS email, 'admin' AS role FROM admins WHERE REPLACE(UPPER(uid), ':', '') = ?
     UNION ALL
    SELECT name, phone, email, 'student' AS role FROM students WHERE REPLACE(UPPER(uid), ':', '') = ?
     UNION ALL
    SELECT name, phone, email, 'faculty' AS role FROM faculty WHERE REPLACE(UPPER(uid), ':', '') = ?
     UNION ALL
    SELECT name, phone, email, 'staff' AS role FROM staff WHERE REPLACE(UPPER(uid), ':', '') = ?
     UNION ALL
    SELECT name, phone, email, COALESCE(visitor_type, 'visitor') AS role FROM visitors WHERE REPLACE(UPPER(uid), ':', '') = ?
     LIMIT 1"
);
$stmt->bind_param('sssss', $uid_norm, $uid_norm, $uid_norm, $uid_norm, $uid_norm);
$stmt->execute();
$res = $stmt->get_result();
$user = $res->fetch_assoc();
$stmt->close();

if ($user) {
    $name = $user['name'];
    $phone = isset($user['phone']) ? trim($user['phone']) : '';
    $email = isset($user['email']) ? trim($user['email']) : '';
    $message = "Access Granted: Welcome, " . $name;
} else {
    $name = 'New User';
    $message = "Unregistered card detected.";
}
```

### 4. Recording a scan

Source: `api/scans/log_scan.php`.

After identifying the person, the API stores the UID and direction, adding admin attribution when available. It invalidates the latest-scan cache so displays can fetch the new record.

```php
if ($admin_uid !== null) {
    $stmt = $mysqli->prepare('INSERT INTO scans (uid, direction, admin_uid) VALUES (?, ?, ?)');
    $stmt->bind_param('sss', $uid, $direction, $admin_uid);
} else {
    $stmt = $mysqli->prepare('INSERT INTO scans (uid, direction) VALUES (?, ?)');
    $stmt->bind_param('ss', $uid, $direction);
}
$ok = $stmt->execute();
$stmt->close();

cache_delete('latest_scan');

if (!$ok) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Log failed']);
    exit;
}
```

### 5. Registration permission check

Source: `api/users/register_user.php`.

The API prevents changing a card's role and limits regular admins to registering or editing visitor and LGU records.

```php
if ($existingRole !== null && $role !== $existingRole) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'This card is already registered as ' . $existingRole . '. Keep the original card type when editing.'
    ]);
    exit;
}

if (!$isMasterAdmin && (!in_array($role, ['visitor', 'lgu'], true) || ($existingRole !== null && $existingRole !== $role))) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Regular admins can only register or edit visitor and LGU cards']);
    exit;
}
```

Visitor and LGU profiles share the `visitors` table; the `visitor_type` column distinguishes the record type.

### 6. Saving visitor and LGU profiles

Source: `api/users/register_user.php`.

This branch stores visitor/LGU purpose and validity data in the shared table, along with optional contact and photo fields when those columns are available.

```php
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
    if ($hasPhoto) $baseColumns[] = 'photo';
    $updatableColumns = array_values(array_intersect(['name', 'purpose', 'valid_until', 'visitor_type'], $baseColumns));
    if ($hasEmail) $updatableColumns[] = 'email';
    if ($hasPhone) $updatableColumns[] = 'phone';
    if ($hasNotes) $updatableColumns[] = 'notes';
    if ($hasPhoto) $updatableColumns[] = 'photo';
    $ok = insertOrUpdateRole($mysqli, 'visitors', $baseColumns, $baseValues, $updatableColumns);
}
```

### 7. Admin API access control

Source: `api/system/auth.php`.

Protected endpoints use these shared functions to require a signed-in admin or master admin.

```php
function start_admin_session(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}

function require_admin_session(): void {
    start_admin_session();
    if (!isset($_SESSION['admin_uid'])) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
        exit;
    }
    session_write_close();
}

function is_master_admin(): bool {
    return ($_SESSION['admin_role'] ?? 'admin') === 'master';
}

function require_master_admin(): void {
    require_admin_session();
    if (!is_master_admin()) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Master card required']);
        exit;
    }
}
```

### 8. Scan database table

Source: `sql/schema.sql`.

The `scans` table stores direction and time, optional admin attribution, and the fields used to track review decisions.

```sql
CREATE TABLE IF NOT EXISTS scans (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  uid VARCHAR(64) NOT NULL,
  direction VARCHAR(8) NOT NULL,
  admin_uid VARCHAR(64) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved TINYINT(1) NOT NULL DEFAULT 0,
  resolved_at TIMESTAMP NULL DEFAULT NULL,
  resolution_note TEXT NULL,
  PRIMARY KEY (id),
  INDEX idx_scans_created_at_uid (created_at, uid),
  INDEX idx_scans_uid_id (uid, id),
  INDEX idx_scans_admin_uid_id (admin_uid, id)
);
```

### 9. Suspicious scan detection

Source: `api/scans/get_suspicious.php`.

The API compares each scan with the immediately previous scan for the same normalized card UID. A repeated direction (IN/IN or OUT/OUT) is returned as suspicious; an optional admin filter can narrow the results.

```php
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
if ($limit <= 0 || $limit > 500) $limit = 50;
$loadAll = isset($_GET['all']) && $_GET['all'] === '1';
$limitClause = $loadAll ? '' : ' LIMIT ' . (int)$limit;

$admin_uid_filter = isset($_GET['admin_uid']) ? trim($_GET['admin_uid']) : null;
if ($admin_uid_filter === '') {
    $admin_uid_filter = null;
}

$whereParts = ["s1.direction = s2.direction"];
if ($admin_uid_filter) {
    $admin_uid_safe = $mysqli->real_escape_string($admin_uid_filter);
    $whereParts[] = "s2.admin_uid = '" . $admin_uid_safe . "'";
}
$whereClause = implode(' AND ', $whereParts);

$sql = "SELECT s2.id, s2.uid, s2.direction, s2.created_at,
               s1.id AS prev_id, s1.created_at AS prev_created_at, s2.admin_uid,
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
```

### Admin card sign-in

Source: `api/admin/admin_login.php`.

After validating and normalizing the scanned UID, the API prevents a different admin from taking over an active session, looks up the card, and establishes the PHP session.

```php
$uid_norm = normalize_uid_value($uid);
$active_admin = load_active_admin($active_admin_file);

if ($active_admin && !is_same_admin($uid_norm, $active_admin)) {
    http_response_code(409);
    echo json_encode(['ok' => false, 'error' => 'Another admin is already active. Please logout first.']);
    exit;
}

$stmt = $mysqli->prepare("SELECT uid, name, admin_role FROM admins WHERE REPLACE(UPPER(uid), ':', '') = ? LIMIT 1");
$stmt->bind_param('s', $uid_norm);
$stmt->execute();
$res = $stmt->get_result();
$admin = $res->fetch_assoc();
$stmt->close();

if (!$admin) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Not authorized']);
    exit;
}

session_start();
$_SESSION['admin_uid'] = $admin['uid'];
$_SESSION['admin_name'] = $admin['name'];
$_SESSION['admin_role'] = $admin['admin_role'] === 'master' ? 'master' : 'admin';
save_active_admin($active_admin_file, $admin['uid'], $admin['name']);

echo json_encode([
    'ok' => true,
    'name' => $admin['name'],
    'role' => $_SESSION['admin_role']
]);
```

### Dashboard live-scan polling

Source: `dashboard/index.php` — `pollLatestScan()`.

The dashboard checks the latest-scan API without using a cached response. It ignores the initial result and only updates the preview and scan list when a newer scan ID appears.

```javascript
async function pollLatestScan() {
  if (latestScanPollBusy) return;
  latestScanPollBusy = true;
  try {
    const res = await fetch('../api/scans/get_latest_scan.php', { cache: 'no-store' });
    if (!res.ok) return;
    const result = await res.json();
    const scan = result.ok ? result.data : null;
    if (!scan) return;

    const scanId = Number(scan.id);
    if (!latestScanPollInitialized) {
      latestScanPollInitialized = true;
      lastScanId = Math.max(lastScanId, scanId);
      return;
    }
    if (scanId <= lastScanId) return;

    lastScanId = scanId;
    await displayNewScan(scan);
    loadScans();
  } catch (err) {
    console.error('Failed to poll latest scan:', err);
  } finally {
    latestScanPollBusy = false;
  }
}
```

### Scan notifications

Source: `api/scans/log_scan.php`.

Notification handling uses the scan direction and stored settings to choose the event type. It suppresses a duplicate first-IN or last-OUT SMS for the same card on the same day, then builds the configured message and calls the SMS helper.

```php
$firstInEnabled = ($settings['sms_first_in_enabled'] ?? '1') === '1';
$lastOutEnabled = ($settings['sms_last_out_enabled'] ?? '1') === '1';
$eventType = $direction === 'IN' ? 'first_in' : ($direction === 'OUT' ? 'last_out' : '');
$enabled = $direction === 'IN' ? $firstInEnabled : ($direction === 'OUT' ? $lastOutEnabled : false);

if ($phone !== '') {
    $customMessages = json_decode((string)($settings['sms_custom_messages'] ?? '{}'), true);
    $customTemplate = is_array($customMessages)
        ? ($customMessages[$uid_norm] ?? null)
        : null;
    $template = $customTemplate ?: ($direction === 'IN'
        ? ($settings['sms_first_in_template'] ?? 'Hello {name}, your first IN scan today was recorded at {time}.')
        : ($settings['sms_last_out_template'] ?? 'Hello {name}, your OUT scan was recorded at {time}.'));
    $alreadySent = false;

    if ($enabled && $eventType !== '') {
        $stmt_sms_count = $mysqli->prepare(
            "SELECT COUNT(*) AS cnt FROM notifications
             WHERE uid = ? AND event_type = ? AND status IN ('queued', 'sent')
             AND DATE(created_at) = CURDATE()"
        );
        if ($stmt_sms_count) {
            $stmt_sms_count->bind_param('ss', $uid_norm, $eventType);
            $stmt_sms_count->execute();
            $countRow = $stmt_sms_count->get_result()->fetch_assoc();
            $alreadySent = (int)($countRow['cnt'] ?? 0) > 0;
            $stmt_sms_count->close();
        }
    }

    if ($enabled && $eventType !== '' && !$alreadySent) {
        $message = strtr((string)$template, [
            '{name}' => $name !== '' ? $name : 'there',
            '{direction}' => $direction,
            '{uid}' => $uid,
            '{time}' => $scanTime,
        ]);
        $smsResult = send_scan_sms($mysqli, $phone, $name, $direction, $uid_norm, $scanTime, $message, $eventType);
    }
}
```

## Other important functions

- **Suspicious scan review:** `api/scans/get_suspicious.php` identifies consecutive repeated IN/OUT directions; `api/scans/resolve_suspicious.php` saves an admin's resolution and note.
- **Dashboard data:** `api/scans/get_scans.php`, `api/scans/get_latest_scan.php`, and `api/scans/get_stats.php` provide scan records and monitoring data.
- **Device status:** `api/admin/device_heartbeat.php` records device heartbeats; `api/system/get_device_status.php` reports online/offline state.
- **SMS notifications:** `api/admin/get_pending_sms.php` supplies queued work; `api/admin/report_sms_result.php` records delivery results.
- **Database definitions:** `sql/schema.sql` defines people, admin, scan, settings, and dashboard notification tables. `sql/notifications.sql` defines the SMS queue.

## Dashboard tab source-code highlights

The dashboard tabs are implemented in `dashboard/index.php`. These are the important source areas for each page. The Reports and Profile View tabs are available to master admins.

| Dashboard tab | Main source area                                                                       |
| ------------- | -------------------------------------------------------------------------------------- |
| Live Preview  | `pollLatestScan()` — shown in the Dashboard live-scan polling excerpt above.        |
| Register      | `pollRegisterSignal()` receives card scans; `submitRegistration()` saves the form. |
| Profile View  | `openUserProfile()` loads the person's details and scan history.                     |
| Daily Logs    | `openDailyReport()` applies filters and opens the selected report/export.            |
| Reports       | `loadCharts()` requests scan history and prepares chart data.                        |
| Settings      | The save handler sends dashboard settings to the system API.                           |

### Register tab — card scan and form submission

`pollRegisterSignal()` receives a recently scanned card UID. `submitRegistration()` posts the registration form to the PHP API and refreshes the dashboard after a successful save.

```javascript
async function pollRegisterSignal() {
  try {
    const res = await fetch('../api/signals/get_register_signal.php?consume=1');
    const data = await res.json();
    if (!data.ok || !data.data || !data.data.uid) {
      return;
    }
    const signal = data.data;
    const signalMs = signal.ts ? signal.ts * 1000 : parseSignalTime(signal.created_at || '');
    if (Number.isFinite(signalMs) && signalMs < registerSignalStartMs - 5000) {
      return;
    }
    if (registerMode === 'edit') {
      if (!editScanWaiting) {
        return;
      }
      editScanWaiting = false;
      if (editScanBtnEl) {
        editScanBtnEl.textContent = 'Scan Card to Edit';
      }
      await loadUserDetails(signal.uid, true);
    } else {
      showUnregistered(signal.uid, signal.created_at || '');
    }
  } catch (err) {
    const el = document.getElementById('suspiciousRows');
    if (el) el.innerHTML = '<tr><td colspan="7">Error loading suspicious scans</td></tr>';
    console.error('loadSuspicious error:', err);
  }
}

function submitRegistration(formData) {
  fetch('../api/users/register_user.php', {
    method: 'POST',
    body: formData
  })
  .then(res => res.json())
  .then(data => {
    if (data.ok) {
      registerStatusEl.textContent = 'Saved';
      const savedUid = regUidEl.value;
      registerFormEl.reset();
      regPhotoPreviewEl.src = '../image/nophoto_s.png';
      regUidEl.readOnly = false;
      loadUsers();
      loadScans();
      loadUserDetails(savedUid);
    } else {
      registerStatusEl.textContent = data.error || 'Save failed';
    }
  })
  .catch(err => {
    registerStatusEl.textContent = 'Network error';
  });
}
```

### Profile View tab — profile and history

The profile view fetches a user's profile and activity history, then renders role-specific identifying information. A request token prevents an older response from replacing a newer profile selection.

```javascript
async function openUserProfile(uid) {
      if (!uid || !userProfileModalEl || !profileLoadingEl || !profileContentEl) {
        return;
      }
      activeProfileUid = uid;
      const requestToken = ++profileRequestToken;
      userProfileModalEl.classList.remove('hidden');
      profileContentEl.classList.add('hidden');
      profileLoadingEl.classList.remove('hidden');
      profileLoadingEl.textContent = 'Loading profile...';
      try {
        const userRes = await fetch(`../api/users/get_user.php?uid=${encodeURIComponent(uid)}`);
        if (requestToken !== profileRequestToken) {
          return;
        }
        if (!userRes.ok) {
          throw new Error(`User request failed with HTTP ${userRes.status}`);
        }
        const userData = await userRes.json();
        if (requestToken !== profileRequestToken) {
          return;
        }
        if (!userData.ok || !userData.data) {
          throw new Error(userData.error || 'User not found');
        }

        const user = userData.data;
        let historyRows = [];
        let historyError = false;
        try {
          const historyUrl = new URL('../api/users/get_personal_activity.php', window.location.href);
          historyUrl.searchParams.set('uid', uid);
          historyUrl.searchParams.set('limit', '500');
          if (profileHistoryFromEl && profileHistoryFromEl.value) {
            historyUrl.searchParams.set('from', profileHistoryFromEl.value);
          }
          if (profileHistoryToEl && profileHistoryToEl.value) {
            historyUrl.searchParams.set('to', profileHistoryToEl.value);
          }
          const historyRes = await fetch(historyUrl.toString());
          if (historyRes.ok) {
            const historyData = await historyRes.json();
            if (historyData.ok && Array.isArray(historyData.data)) {
              historyRows = historyData.data;
            } else {
              historyError = true;
            }
          } else {
            historyError = true;
          }
        } catch (err) {
          historyError = true;
          console.error('Failed to load profile history:', err);
        }
        if (requestToken !== profileRequestToken) {
          return;
        }
        const role = String(user.role || 'unknown').toLowerCase();
        const roleLabel = role === 'lgu' ? 'LGU' : role.charAt(0).toUpperCase() + role.slice(1);
        const roleClass = ['student', 'faculty', 'staff', 'visitor', 'lgu', 'admin'].includes(role) ? role : 'unknown';
        const identifier = role === 'admin'
          ? `Admin UID: ${user.uid || '-'}`
          : role === 'student' && user.student_id
          ? `Student ID: ${user.student_id}`
          : role === 'faculty' && user.faculty_id
            ? `Faculty ID: ${user.faculty_id}`
            : role === 'staff' && user.staff_id
              ? `Staff ID: ${user.staff_id}`
              : ['visitor', 'lgu'].includes(role) && user.purpose
                ? user.purpose
                : `UID: ${user.uid || '-'}`;

        profilePhotoEl.src = getProfilePhotoSrc(user.photo);
        profilePhotoEl.alt = `${user.name || 'User'} profile photo`;
        profileRoleEl.className = `role-badge role-${roleClass}`;
        profileRoleEl.textContent = roleLabel;
        profileNameEl.textContent = user.name || 'Unknown';
        profileIdentifierEl.textContent = identifier;
        renderProfileDetails(user);
        renderProfileHistory(historyRows, historyError);
        profileLoadingEl.classList.add('hidden');
        profileContentEl.classList.remove('hidden');
      } catch (err) {
        if (requestToken !== profileRequestToken) {
          return;
        }
        profileLoadingEl.textContent = 'Unable to load profile';
        profileContentEl.classList.add('hidden');
        console.error('Failed to load user profile:', err);
      }
}
```

### Daily Logs tab — report filters and export

The report builder sends the chosen date range, role, department, person, review, or admin filters to `daily_report.php`. It supports print, CSV, and spreadsheet formats.

```javascript
function openDailyReport(format) {
  if (format === 'print') {
    const previewWindow = dailyPreviewFrameEl ? dailyPreviewFrameEl.contentWindow : null;
    if (!previewWindow) return;
    previewWindow.focus();
    previewWindow.print();
    return;
  }

  const url = new URL('../api/scans/daily_report.php', window.location.href);
  const range = getDailyReportRange();
  url.searchParams.set('date_from', range.from);
  url.searchParams.set('date_to', range.to);
  url.searchParams.set('format', format);
  if (dailySortMethodDateEl && dailySortMethodDateEl.checked) {
    const from = dailyReportFromEl ? dailyReportFromEl.value : '';
    const to = dailyReportToEl ? dailyReportToEl.value : '';
    if (from) url.searchParams.set('date_from', from);
    if (to) url.searchParams.set('date_to', to);
  }
  if (dailySortMethodRoleEl && dailySortMethodRoleEl.checked) {
    const department = dailyDepartmentFilterEl ? dailyDepartmentFilterEl.value.trim() : '';
    const role = dailyRoleFilterEl ? dailyRoleFilterEl.value : '';
    const section = dailySectionFilterEl ? dailySectionFilterEl.value : '';
    if (department) url.searchParams.set('department', department);
    if (role) url.searchParams.set('role', role);
    if (section) url.searchParams.set('section', section);
  }
  if (dailySortMethodIndividualEl && dailySortMethodIndividualEl.checked) {
    const personName = dailyPersonFilterEl ? dailyPersonFilterEl.value.trim() : '';
    if (personName) url.searchParams.set('person_name', personName);
    const reviewFilter = dailyReviewFilterEl ? dailyReviewFilterEl.value : 'all';
    if (reviewFilter !== 'all') url.searchParams.set('review', reviewFilter);
  }
  if (dailySortMethodAdminEl && dailySortMethodAdminEl.checked) {
    const adminUid = dailyAdminFilterEl ? dailyAdminFilterEl.value : '';
    url.searchParams.set('sort_by_admin', '1');
    if (adminUid) url.searchParams.set('admin_uid', adminUid);
    if (dailySortMethodDateEl && !dailySortMethodDateEl.checked) {
      url.searchParams.set('all_time', '1');
    }
  }

  window.location.href = url.toString();
}
```

### Reports tab — analytics charts

The analytics tab requests scan history in hourly or daily mode, optionally filters by admin, then renders the history, role, direction, peak-hour, weekly, and suspicious-scan charts.

```javascript
async function loadCharts() {
      if (!historyChartEl) {
        return;
      }
      if (!window.Chart) {
        setChartStatus('Chart library failed to load');
        return;
      }
      setChartStatus('Loading charts...');
      try {
        const mode = historyModeEl && historyModeEl.value === 'hour' ? 'hour' : 'day';
        const adminUid = getAdminFilterValue();
        const url = new URL('../api/scans/get_scan_history.php', window.location.href);
        url.searchParams.set('mode', mode);
        if (adminUid) {
          url.searchParams.set('admin_uid', adminUid);
        }
        const res = await fetch(url.toString());
        if (!res.ok) {
          setChartStatus('Unable to load chart data');
          return;
        }
        const data = await res.json();
        if (!data.ok) {
          setChartStatus('Unable to load chart data');
          return;
        }
        const filledHistory = fillHistory(Array.isArray(data.history) ? data.history : [], mode);
        if (filledHistory.length === 0) {
          setChartStatus('No scan history yet');
          return;
        }
        setChartStatus('');
        renderHistoryChart(filledHistory, mode);
        renderRoleChart(data.role_totals || {});
        renderDirectionChart(data.direction_totals || {});

        try {
          const statsRes = await fetch('../api/scans/get_stats.php', { cache: 'no-store' });
          if (statsRes.ok) {
            const statsData = await statsRes.json();
            if (statsData.ok && statsData.stats) {
              const stats = statsData.stats;
              renderPeakHoursChart(stats.peak_hours_today || []);
              renderWeeklyChart(filledHistory);
              renderSuspiciousChart(stats);
            }
          }
        } catch (err) {
          console.error('Failed to load stats for charts:', err);
        }
      } catch (err) {
        setChartStatus('Unable to load chart data');
      }
}
```

### Settings tab — save configuration

The settings page collects the system labels, theme, reporting schedule, refresh intervals, and SMS options, then sends them to `save_settings.php`.

```javascript
const payload = {
  system_title: settingSystemTitleEl ? settingSystemTitleEl.value.trim() : 'School Entrance Monitoring System',
  school_name: settingSchoolNameEl ? settingSchoolNameEl.value.trim() : 'CAPSU GATE',
  login_title: settingLoginTitleEl ? settingLoginTitleEl.value.trim() : 'Secured RFID gate access',
  login_intro: settingLoginIntroEl ? settingLoginIntroEl.value.trim() : '',
  theme: settingThemeEl && settingThemeEl.checked ? 'dark' : 'light',
  font_size: settingFontSizeEl ? settingFontSizeEl.value : 'medium',
  refresh_today_scan: settingRefreshTodayEl ? settingRefreshTodayEl.value : 5,
  refresh_inside_now: settingRefreshInsideEl ? settingRefreshInsideEl.value : 5,
  refresh_suspicious_alerts: settingRefreshSuspiciousEl ? settingRefreshSuspiciousEl.value : 10,
  daily_reset_hour: settingDailyResetHourEl ? settingDailyResetHourEl.value : 0,
  sms_first_in_enabled: settingSmsFirstInEl && settingSmsFirstInEl.checked ? '1' : '0',
  sms_first_in_template: settingSmsFirstInTemplateEl ? settingSmsFirstInTemplateEl.value : '',
  sms_last_out_enabled: settingSmsLastOutEl && settingSmsLastOutEl.checked ? '1' : '0',
  sms_last_out_template: settingSmsLastOutTemplateEl ? settingSmsLastOutTemplateEl.value : ''
};

const res = await fetch('../api/system/save_settings.php', {
  method: 'POST',
  headers: { 'Content-Type': 'application/json' },
  body: JSON.stringify(payload)
});
const data = await res.json();
if (data.ok) {
  if (settingsStatusEl) settingsStatusEl.textContent = 'Saved';
  applySettings(payload);
  restartPollingIntervals();
} else {
  if (settingsStatusEl) settingsStatusEl.textContent = data.error || 'Save failed';
}
```

For complete implementation details, consult each source file. Configuration credentials and private provider values are intentionally not reproduced here.
