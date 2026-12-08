<?php
session_start();
if (!isset($_SESSION['admin_uid'])) {
  header('Location: login.php');
  exit;
}
$isMasterAdmin = ($_SESSION['admin_role'] ?? 'admin') === 'master';
require_once __DIR__ . '/../api/system/db.php';
$dashboardBackground = '../image/capsu_pilar_gate.jpg';
$dashboardBackgroundResult = $mysqli->query(
  "SELECT setting_value FROM settings WHERE setting_key = 'login_background' LIMIT 1"
);
if ($dashboardBackgroundResult) {
  $dashboardBackgroundRow = $dashboardBackgroundResult->fetch_assoc();
  $backgroundSetting = $dashboardBackgroundRow['setting_value'] ?? '';
  if (is_string($backgroundSetting) && $backgroundSetting !== '') {
    if (preg_match('~^\.\./(?:image|uploads/branding)/[A-Za-z0-9_.-]+$~', $backgroundSetting) === 1) {
      $dashboardBackground = $backgroundSetting;
    } else {
      error_log('Invalid login_background setting; using the default dashboard background.');
    }
  }
  $dashboardBackgroundResult->free();
} else {
  error_log('Unable to load login_background setting: ' . $mysqli->error);
}
$dashboardBackground = htmlspecialchars($dashboardBackground, ENT_QUOTES, 'UTF-8');
$mysqli->query("CREATE TABLE IF NOT EXISTS departments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(128) NOT NULL UNIQUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
)");
$mysqli->query("CREATE TABLE IF NOT EXISTS sections (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(128) NOT NULL UNIQUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
)");
if (!$mysqli->query("ALTER TABLE visitors ADD COLUMN IF NOT EXISTS visitor_type VARCHAR(16) NOT NULL DEFAULT 'visitor'")) {
  error_log('Unable to add visitor_type column: ' . $mysqli->error);
  http_response_code(500);
  exit('Unable to initialize visitor and LGU registration data.');
}
$mysqli->query("INSERT IGNORE INTO sections (name) VALUES ('A'), ('B'), ('C')");
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>School Entrance Monitoring System</title>
  <link rel="stylesheet" href="style.css?v=18">
</head>
<body style="background: linear-gradient(rgba(15, 23, 42, 0.6), rgba(15, 23, 42, 0.6)), url('<?php echo $dashboardBackground; ?>') center / cover no-repeat fixed;">
  <header class="topbar">
    <div class="topbar-brand">
      <img id="dashboardLogoTop" src="../image/Capiz_State_University.png" alt="CAPSU" class="topbar-logo" />
      <div class="topbar-title" id="systemTitleText">School Entrance Monitoring System</div>
    </div>
    <div class="topbar-actions">
      <div class="theme-switcher" id="themeSwitcher" title="Toggle Theme">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path></svg>
      </div>
      <a class="student-display-link" href="student_display.php" target="_blank" rel="noopener" title="Open Student Display" aria-label="Open Student Display">
        <svg viewBox="0 0 24 24" aria-hidden="true">
          <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6z"></path>
          <circle cx="12" cy="12" r="2.8"></circle>
        </svg>
      </a>
      <div class="device-status-group" id="deviceStatusGroup" title="Device connection status" aria-label="Device connection status">
        <span class="device-status-item"><span class="device-status-dot" data-device-status="main_system"></span><span>Main</span></span>
        <span class="device-status-item"><span class="device-status-dot" data-device-status="portable"></span><span>Portable</span></span>
        <span class="device-status-item"><span class="device-status-dot" data-device-status="sms_module"></span><span>SMS</span></span>
      </div>
      <div class="notification-menu">
        <button type="button" class="notification-button" id="notificationButton" title="Notifications" aria-label="Notifications">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
          <span class="notification-count hidden" id="notificationCount">0</span>
        </button>
        <div class="notification-panel hidden" id="notificationPanel">
          <div class="notification-panel-header"><strong>Notifications</strong><button type="button" id="markNotificationsRead">Mark all read</button></div>
          <div id="notificationList"><div class="notification-empty">No notifications.</div></div>
        </div>
      </div>
      <div class="admin-name"><?php echo isset($_SESSION['admin_name']) ? htmlspecialchars($_SESSION['admin_name']) : ''; ?></div>
      <button id="logoutBtn" class="btn secondary" style="margin-left:12px;">Logout</button>
    </div>
  </header>
  <div class="layout">
    <nav class="sidebar">
      <div class="nav-brand">
        <span class="brand-dot"><img id="dashboardLogoSide" src="../image/Capiz_State_University.png" alt="CAPSU"></span>
        <span class="brand-text" id="schoolNameText">CAPSU GATE</span>
      </div>
      <button class="tab-btn active" data-tab="dashboardTab" title="Live Preview">
        <span class="tab-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" role="img" focusable="false">
            <path d="M4 13h6V4H4v9zm0 7h6v-5H4v5zm10 0h6v-9h-6v9zm0-16v5h6V4h-6z" />
          </svg>
        </span>
        <span class="tab-label">Live Preview</span>
      </button>
      <button class="tab-btn" data-tab="registerTab" title="Register">
        <span class="tab-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" role="img" focusable="false">
            <path d="M7 2a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8l-6-6H7zm6 1.5L18.5 9H13V3.5zM8 13h4a1 1 0 1 1 0 2H8a1 1 0 1 1 0-2zm0 4h8a1 1 0 1 1 0 2H8a1 1 0 1 1 0-2zm7-7h2a1 1 0 1 1 0 2h-2a1 1 0 1 1 0-2z" />
          </svg>
        </span>
        <span class="tab-label">Register</span>
      </button>
      <?php if ($isMasterAdmin): ?>
      <button class="tab-btn" data-tab="personalActivityTab" title="Profile View">
        <span class="tab-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" role="img" focusable="false">
            <path d="M12 2a5 5 0 0 1 5 5v1h1.5A2.5 2.5 0 0 1 21 10.5v8A2.5 2.5 0 0 1 18.5 21h-13A2.5 2.5 0 0 1 3 18.5v-8A2.5 2.5 0 0 1 5.5 8H7V7a5 5 0 0 1 5-5zm3 6V7a3 3 0 0 0-6 0v1h6zm-3 5a2 2 0 0 0-1 3.732V17a1 1 0 0 0 2 0v-.268A2 2 0 0 0 12 13z" />
          </svg>
        </span>
        <span class="tab-label">Profile View</span>
      </button>
      <?php endif; ?>
      <button class="tab-btn" data-tab="dailyLogsTab" title="Daily Logs">
        <span class="tab-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" role="img" focusable="false">
            <path d="M4 5a2 2 0 0 1 2-2h8l6 6v10a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5zm10-1.5V9h5.5L14 3.5zM8 13h8a1 1 0 1 1 0 2H8a1 1 0 1 1 0-2zM8 17h6a1 1 0 1 1 0 2H8a1 1 0 1 1 0-2z" />
          </svg>
        </span>
        <span class="tab-label">Daily Logs</span>
      </button>
      <?php if ($isMasterAdmin): ?>
      <button class="tab-btn" data-tab="reportsTab" title="Analytics">
        <span class="tab-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" role="img" focusable="false">
            <path d="M4 19a1 1 0 0 1 1-1h14a1 1 0 1 1 0 2H5a1 1 0 0 1-1-1zm2-3V9a1 1 0 1 1 2 0v7a1 1 0 1 1-2 0zm5 0V6a1 1 0 1 1 2 0v10a1 1 0 1 1-2 0zm5 0V11a1 1 0 1 1 2 0v5a1 1 0 1 1-2 0z" />
          </svg>
        </span>
        <span class="tab-label">Reports</span>
      </button>
      <?php endif; ?>
      <button class="tab-btn" data-tab="settingsTab" title="Settings">
        <span class="tab-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" role="img" focusable="false">
            <path d="M19.14 12.94c.04-.3.06-.61.06-.94 0-.32-.02-.64-.07-.94l2.03-1.58a.49.49 0 0 0 .12-.61l-1.92-3.32a.488.488 0 0 0-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54a.484.484 0 0 0-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96c-.22-.08-.47 0-.59.22L2.74 8.87c-.12.21-.08.47.12.61l2.03 1.58c-.05.3-.07.62-.07.94s.02.64.07.94l-2.03 1.58a.49.49 0 0 0-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .44-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32c.12-.22.07-.47-.12-.61l-2.01-1.58zM12 15.6c-1.98 0-3.6-1.62-3.6-3.6s1.62-3.6 3.6-3.6 3.6 1.62 3.6 3.6-1.62 3.6-3.6 3.6z" />
          </svg>
        </span>
        <span class="tab-label">Settings</span>
      </button>
    </nav>
    <main class="main">
      <!-- Visual ID Card Display -->
      <div id="dashboardTab" class="tab-content active">
        <section class="sectionlivedashboard">
          <div class="live-dashboard-container">
            <!-- Dashboard Header -->
            <div class="dashboard-header">
            <div class="dashboard-header-left">
              <h1 class="dashboard-title">LIVE S.E.M.S DASHBOARD</h1>
              <p class="dashboard-subtitle">Permanent view for IN/OUT scans</p>
            </div>
            <div class="dashboard-header-right">
              <button type="button" id="statsToggleBtn" class="stats-toggle-btn" title="Show Dashboard Statistics" aria-label="Show Dashboard Statistics">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14m0 0l-6-6m6 6l6-6"/></svg>
              </button>
              <div class="status" id="status">Loading...</div>
              <button type="button" class="dashboard-refresh-btn" id="dashboardRefreshBtn" title="Refresh live scans" aria-label="Refresh live scans">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 0 0-14.9-4M4 5v4h4M4 13a8 8 0 0 0 14.9 4M20 19v-4h-4"/></svg>
              </button>
            </div>
          </div>

          <!-- Two Column Layout -->
          <div class="dashboard-grid">
            <!-- Left Column: Recent Scans -->
            <div class="scans-panel">
              <div class="panel-header scans-header">
                <h2 class="panel-title">RECENT SCANS</h2>
              </div>
            <div class="panel-table">
                <table class="scans-table">
                  <thead>
                    <tr>
                      <th>User</th>
                      <th>Dir</th>
                      <th>Department</th>
                      <th>Admin</th>
                      <th>Time</th>
                      <th>Review</th>
                    </tr>
                  </thead>
                  <tbody id="rows" data-loaded="0">
                    <!-- Loading skeleton rows shown immediately on page load -->
                    <tr class="scan-skeleton" style="--i: 1;"><td colspan="6"><div class="skeleton-cell"><div class="skeleton-line"></div><div class="skeleton-line short"></div><div class="skeleton-line"></div><div class="skeleton-line short"></div><div class="skeleton-line"></div></div></td></tr>
                    <tr class="scan-skeleton" style="--i: 2;"><td colspan="6"><div class="skeleton-cell"><div class="skeleton-line"></div><div class="skeleton-line short"></div><div class="skeleton-line"></div><div class="skeleton-line short"></div><div class="skeleton-line"></div></div></td></tr>
                    <tr class="scan-skeleton" style="--i: 3;"><td colspan="6"><div class="skeleton-cell"><div class="skeleton-line"></div><div class="skeleton-line short"></div><div class="skeleton-line"></div><div class="skeleton-line short"></div><div class="skeleton-line"></div></div></td></tr>
                    <tr class="scan-skeleton" style="--i: 4;"><td colspan="6"><div class="skeleton-cell"><div class="skeleton-line"></div><div class="skeleton-line short"></div><div class="skeleton-line"></div><div class="skeleton-line short"></div><div class="skeleton-line"></div></div></td></tr>
                  </tbody>
                </table>
                <button type="button" class="btn secondary" id="viewAllLogsBtn">View All Logs <span aria-hidden="true">→</span></button>
              </div>
            </div>

            <!-- Right Column: ID Preview -->
            <div class="id-preview-panel">
              <div class="panel-header id-preview-header">
                <h2 class="panel-title">ID PREVIEW</h2>
              </div>
              <div class="id-preview-content">
                <div id="idCardDisplay" class="id-card-display">
                  <div class="id-card">
                    <div class="id-card-base"><img id="idCardTemplate" src="../image/idcardtem.png" alt="ID Card Template"></div>
<div class="id-card-content">
                <div class="id-card-photo">
                  <img id="idCardPhoto" src="../image/nophoto_s.png" alt="Student Photo">
                </div>
                <div id="idCardName" class="id-card-name"></div>
                <div id="idCardDepartment" class="id-card-department"></div>
                <div class="id-card-signature">
                  <div id="idCardRole" class="id-card-signature-label"></div>
                  <span id="idCardSection" class="id-card-section hidden"></span>
                </div>
                <div id="idCardId" class="id-card-id">
                  <span id="idCardNumber"></span>
                </div>
              </div>
                  </div>
                </div>
                <div id="idCardPlaceholder" class="id-card-placeholder hidden">Waiting for next scan...</div>
              </div>
            </div>
          </div>

          <!-- Statistics Cards (Collapsible) -->
          <div class="stats-section" id="statsSection" data-collapsed="1">
            <div class="stats-row">
            <div class="stat-item stat-inside" data-tab="dashboardTab" role="button" tabindex="0">
              <span class="stat-label">Inside Now</span>
              <span class="stat-value" id="insideTotal">-</span>
              <span class="stat-meta" id="insideMeta">Students: - | Faculty: -</span>
            </div>
            <div class="stat-item stat-item-alert stat-suspicious" data-tab="reportsTab" role="button" tabindex="0">
              <span class="stat-label">Suspicious Records</span>
              <span class="stat-value" id="suspiciousCount">-</span>
              <span class="stat-meta" id="suspiciousMeta">Needs Review</span>
            </div>
            <div class="overview-card card-week" data-tab="reportsTab" role="button" tabindex="0">
              <h3>Weekly Scans</h3>
              <div class="value" id="weekTotal">-</div>
              <div class="meta" id="weekMeta">Avg/day: -</div>
            </div>
            <div class="overview-card card-month" data-tab="reportsTab" role="button" tabindex="0">
              <h3>Monthly Scans</h3>
              <div class="value" id="monthTotal">-</div>
              <div class="meta" id="monthMeta">Best day: -</div>
            </div>
            <?php if ($isMasterAdmin): ?>
            <div class="overview-card card-active" data-tab="personalActivityTab" role="button" tabindex="0">
              <h3>Active</h3>
              <div class="value" id="activeStudents">-</div>
              <div class="meta">7d</div>
            </div>
            <?php endif; ?>
          </div>
        </div>
        </div>
        </section>
      </div>

      <?php if ($isMasterAdmin): ?>
      <div id="reportsTab" class="tab-content">
        <section class="section">
          <h1>Reports</h1>
          <p class="sub">Operational alerts, peak scan windows, and admin activity.</p>
        </section>

        <section class="section">
          <h1>Historical Charts</h1>
          <p class="sub">Full history of student scans. Hover the line to see student, faculty, and staff counts.</p>
          <div class="chart-grid">
            <div class="chart-card wide">
              <div class="chart-header">
                <div class="chart-title-row">
                  <h3>Student In vs Out (All Time)</h3>
                  <div class="chart-controls">
                    <label for="historyMode">View</label>
                    <select id="historyMode">
                      <option value="day" selected>Date</option>
                      <option value="hour">Time</option>
                    </select>
                  </div>
                </div>
                <span class="chart-sub">Hover a point to see IN/OUT counts by role</span>
              </div>
              <div class="chart-canvas chart-tall">
                <canvas id="historyChart"></canvas>
              </div>
            </div>
            <div class="chart-card">
              <div class="chart-header">
                <h3>Role Share (All Time)</h3>
                <span class="chart-sub">Total scans by role</span>
              </div>
              <div class="chart-canvas">
                <canvas id="roleChart"></canvas>
              </div>
            </div>
            <div class="chart-card">
              <div class="chart-header">
                <h3>In vs Out (All Time)</h3>
                <span class="chart-sub">Overall totals</span>
              </div>
              <div class="chart-canvas">
                <canvas id="directionChart"></canvas>
              </div>
            </div>
            <div class="chart-card">
              <div class="chart-header">
                <h3>Peak Hours Today</h3>
                <span class="chart-sub">Busiest scan hours</span>
              </div>
              <div class="chart-canvas chart-tall">
                <canvas id="peakHoursChart"></canvas>
              </div>
            </div>
            <div class="chart-card">
              <div class="chart-header">
                <h3>Weekly Activity</h3>
                <span class="chart-sub">Daily scan trend (last 7 days)</span>
              </div>
              <div class="chart-canvas">
                <canvas id="weeklyChart"></canvas>
              </div>
            </div>
            <div class="chart-card">
              <div class="chart-header">
                <h3>Suspicious Scans</h3>
                <span class="chart-sub">Consecutive IN/OUT alerts</span>
              </div>
              <div class="chart-canvas">
                <canvas id="suspiciousChart"></canvas>
              </div>
            </div>
          </div>
          <div class="status" id="chartStatus">Loading charts...</div>
        </section>

        <section class="section">
          <div class="storage-heading">
            <div>
              <h1>Database Storage</h1>
              <p class="sub">Monitor the space consumed by database tables, including data and indexes.</p>
            </div>
            <button type="button" class="btn secondary compact" id="refreshStorageBtn">Refresh</button>
          </div>

          <div class="storage-summary-grid">
            <div class="storage-summary-card">
              <span class="storage-summary-label">Total Used</span>
              <strong class="storage-summary-value" id="storageTotalBytes">-</strong>
              <span class="storage-summary-meta" id="storageTotalMeta">Loading...</span>
            </div>
            <div class="storage-summary-card">
              <span class="storage-summary-label">Data</span>
              <strong class="storage-summary-value storage-data-value" id="storageDataBytes">-</strong>
              <span class="storage-summary-meta" id="storageDataMeta">-</span>
            </div>
            <div class="storage-summary-card">
              <span class="storage-summary-label">Indexes</span>
              <strong class="storage-summary-value storage-index-value" id="storageIndexBytes">-</strong>
              <span class="storage-summary-meta" id="storageIndexMeta">-</span>
            </div>
            <div class="storage-summary-card">
              <span class="storage-summary-label">Tables</span>
              <strong class="storage-summary-value" id="storageTableCount">-</strong>
              <span class="storage-summary-meta" id="storageRowsMeta">-</span>
            </div>
          </div>

          <div class="storage-layout">
            <div class="chart-card storage-chart-card">
              <div class="chart-header">
                <h3>Storage by Table</h3>
                <span class="chart-sub">Data and indexes</span>
              </div>
              <div class="chart-canvas storage-chart-canvas">
                <canvas id="storageChart"></canvas>
              </div>
              <div class="status storage-status" id="storageChartStatus">Loading storage...</div>
            </div>

            <div class="chart-card storage-table-card">
              <div class="chart-header">
                <h3>Table Details</h3>
                <span class="chart-sub">Largest tables first</span>
              </div>
              <div class="storage-table-wrap">
                <table>
                  <thead>
                    <tr>
                      <th>Table</th>
                      <th>Rows</th>
                      <th>Data</th>
                      <th>Indexes</th>
                      <th>Total</th>
                      <th>Share</th>
                    </tr>
                  </thead>
                  <tbody id="storageRows">
                    <tr><td colspan="6">Loading table storage...</td></tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </section>

        <section class="section">
          <div style="margin-bottom:16px;">
            <label for="reportAdminFilter" style="font-size:13px; color:var(--muted); margin-right:6px;">Admin:</label>
            <select id="reportAdminFilter" style="padding:8px 10px; border-radius:8px; border:1px solid var(--border-color); background:var(--card-bg); color:var(--text-color);">
              <option value="">All Admins</option>
            </select>
          </div>
          <div class="grid" id="adminStatsGrid">
            <div class="card">
              <h3>Loading Admin Stats...</h3>
              <div class="value">-</div>
            </div>
          </div>
          <div class="split">
            <div class="card">
              <h3>Peak Hours Today</h3>
              <ul class="list" id="peakTimes"></ul>
            </div>
            <div class="card alert-card">
              <h3>Alert Summary</h3>
              <ul class="list" id="alertList"></ul>
            </div>
          </div>
        </section>

        <section class="section">
          <h1>Suspicious Scans</h1>
          <p class="sub">Scans are grouped by person and sorted by the most recent suspicious activity. Select a name or scan to review details.</p>
          <div class="panel-table">
            <table class="suspicious-groups-table">
              <thead>
                <tr>
                  <th>Person and suspicious scan history</th>
                </tr>
              </thead>
              <tbody id="suspiciousRows">
                <tr><td colspan="8">Loading suspicious activity...</td></tr>
              </tbody>
            </table>
          </div>
        </section>
      </div>

      <?php endif; ?>

      <div id="registerTab" class="tab-content">
        <section class="section">
          <h1>Register Card</h1>
          <p class="sub">Scan a card first to view or register details.</p>
          <div class="register-mode-tabs" role="tablist" aria-label="Card registration actions">
            <button type="button" class="register-mode-tab active" data-register-mode="register" role="tab" aria-selected="true">Register New Card</button>
            <button type="button" class="register-mode-tab" data-register-mode="edit" role="tab" aria-selected="false">Edit Card</button>
          </div>
          <div id="scanPrompt" class="card scan-prompt">
            <div class="scan-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" role="img" focusable="false">
                <path d="M4 7a3 3 0 0 1 3-3h10a3 3 0 0 1 3 3v10a3 3 0 0 1-3 3H7a3 3 0 0 1-3-3V7zm3-1a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h10a1 1 0 0 0 1-1V7a1 1 0 0 0-1-1H7zm2.5 3.5h5a1 1 0 1 1 0 2h-5a1 1 0 1 1 0-2zm0 4h3a1 1 0 1 1 0 2h-3a1 1 0 1 1 0-2z" />
              </svg>
            </div>
            <div class="scan-text">
              <h3 id="scanPromptTitle">Scan an RFID Card</h3>
              <p id="scanPromptText">Hold the card near the reader to load person details.</p>
              <button type="button" class="btn secondary compact hidden" id="editScanBtn">Scan Card to Edit</button>
            </div>
          </div>

          <div id="registeredView" class="card hidden readonly" style="margin-top: 16px;">
            <h3 id="registeredViewTitle">Registered Person</h3>
            <div class="form-grid">
              <div class="field">
                <label>UID</label>
                <input id="viewUid" disabled />
              </div>
              <div class="field">
                <label>Name</label>
                <input id="viewName" disabled />
              </div>
              <div class="field">
                <label>Photo</label>
                <img id="viewPhoto" src="../image/nophoto_s.png" alt="User Photo" style="width:100px;height:100px;object-fit:cover;border-radius:8px;border:2px solid #e0e0e0;" />
              </div>
              <div class="field role-field role-student">
                <label>Student ID</label>
                <input id="viewStudentId" disabled />
              </div>
              <div class="field role-field role-student">
                <label>Department</label>
                <input id="viewStudentDepartment" disabled />
              </div>
              <div class="field role-field role-student">
                <label>School Year</label>
                <input id="viewSchoolYear" disabled />
              </div>
              <div class="field role-field role-student">
                <label>Section</label>
                <input id="viewSection" disabled />
              </div>
              <div class="field role-field role-faculty">
                <label>Faculty ID</label>
                <input id="viewFacultyId" disabled />
              </div>
              <div class="field role-field role-staff">
                <label>Staff ID</label>
                <input id="viewStaffId" disabled />
              </div>
              <div class="field role-field role-faculty role-staff role-admin">
                <label>Department</label>
                <input id="viewDepartment" disabled />
              </div>
              <div class="field role-field role-visitor role-lgu">
                <label>Purpose</label>
                <input id="viewPurpose" disabled />
              </div>
              <div class="field role-field role-visitor role-lgu">
                <label>Valid Until</label>
                <input id="viewValidUntil" disabled />
              </div>
              <div class="field">
                <label>Phone</label>
                <input id="viewPhone" disabled />
              </div>
              <div class="field">
                <label>Email</label>
                <input id="viewEmail" disabled />
              </div>
              <div class="field">
                <label>Role</label>
                <input id="viewRole" disabled />
              </div>
            </div>
            <div class="form-actions">
              <button class="btn secondary" type="button" id="editRegistered">Edit Details</button>
            </div>
          </div>

          <div id="registerFormWrap" class="hidden" style="margin-top: 16px;">
            <form id="registerForm" enctype="multipart/form-data">
              <div class="form-grid">
                <div class="field">
                  <label for="regUid">UID</label>
                  <input id="regUid" name="uid" placeholder="Scan a card to autofill" />
                </div>
                <div class="field">
                  <label for="regName">Name</label>
                  <input id="regName" name="name" required />
                </div>
                <div class="field role-field role-student">
                  <label for="regStudentId">Student ID</label>
                  <input id="regStudentId" name="student_id" />
                </div>
                <div class="field role-field role-student">
                  <label for="regSchoolYear">School Year</label>
                  <input id="regSchoolYear" name="school_year" />
                </div>
                <div class="field role-field role-student">
                  <label for="regSection">Section</label>
                  <select id="regSection" name="section" required>
                    <option value="">Select section</option>
                  </select>
                </div>
                <div class="field role-field role-faculty">
                  <label for="regFacultyId">Faculty ID</label>
                  <input id="regFacultyId" name="faculty_id" />
                </div>
                <div class="field role-field role-staff">
                  <label for="regStaffId">Staff ID</label>
                  <input id="regStaffId" name="staff_id" />
                </div>
                <div class="field role-field role-student role-faculty role-staff role-admin">
                  <label for="regDepartment">Department</label>
                  <select id="regDepartment" name="department">
                    <option value="">Select department</option>
                  </select>
                </div>
                <div class="field role-field role-visitor role-lgu">
                  <label for="regPurpose">Purpose</label>
                  <input id="regPurpose" name="purpose" />
                </div>
                <div class="field role-field role-visitor role-lgu">
                  <label for="regValidUntil">Valid Until</label>
                  <input id="regValidUntil" name="valid_until" placeholder="YYYY-MM-DD" />
                </div>
                <div class="field">
                  <label for="regPhone">Phone</label>
                  <input id="regPhone" name="phone" />
                </div>
                <div class="field">
                  <label for="regEmail">Email</label>
                  <input id="regEmail" name="email" type="email" />
                </div>
                <div class="field">
                  <label for="regRole">Role</label>
                  <select id="regRole" name="role">
                    <?php if ($isMasterAdmin): ?>
                    <option value="student">Student</option>
                    <option value="faculty">Faculty</option>
                    <option value="staff">Staff</option>
                    <?php endif; ?>
                    <option value="visitor">Visitor</option>
                    <option value="lgu">LGU</option>
                    <?php if ($isMasterAdmin): ?>
                    <option value="admin">Admin</option>
                    <?php endif; ?>
                  </select>
                </div>
                <div class="field">
                  <label for="regPhoto">Photo</label>
                  <input id="regPhoto" name="photo" type="file" accept="image/*" />
                  <img id="regPhotoPreview" src="../image/nophoto_s.png" alt="Preview" style="width:80px;height:80px;object-fit:cover;border-radius:6px;border:1px solid #e0e0e0;margin-top:6px;display:block;" />
                </div>
              </div>
              <div class="form-actions">
                <button class="btn" type="submit">Save Registration</button>
                <button class="btn secondary" type="button" id="clearRegistrationFields">Clear</button>
                <span class="status-pill" id="registerStatus"></span>
              </div>
            </form>
          </div>
        </section>

        
      </div>

      <?php if ($isMasterAdmin): ?>
      <div id="personalActivityTab" class="tab-content">
        <section class="section">
          <h1>Profile View</h1>
          <p class="sub">Search registered users and preview their profile details and scan history.</p>
        </section>
      </div>

      <?php endif; ?>

      <div id="dailyLogsTab" class="tab-content">
        <section class="section">
          <div class="daily-log-heading">
            <div>
              <h1>Daily Logs</h1>
              <p class="sub">Filters combine, so you can narrow results by date, admin, department, role, section, and individual together.</p>
            </div>
            <span class="daily-log-badge">Attendance reports</span>
          </div>

          <div class="daily-report-tools">
            <div class="daily-tools-heading">
              <div>
                <div class="daily-tools-kicker">Report builder</div>
                <h2>Attendance report</h2>
                <p>Choose a date range and refine the results before exporting.</p>
              </div>
              <div class="daily-range-badge"><span></span><strong id="dailyRangeLabel">Today</strong></div>
            </div>
            <div class="daily-report-filters">
              <div class="daily-filter-card daily-card-date sort-method-card sort-method-active" data-method="date">
                <label class="sort-method-toggle">
                  <input type="checkbox" id="sortMethodDate" checked />
                  <span class="sort-method-checkmark"></span>
                  <span class="sort-method-label">Sort by Date</span>
                </label>
                <div class="daily-filter">
                  <label for="dailyReportFrom">From</label>
                  <input id="dailyReportFrom" class="daily-report-date" type="date" />
                </div>
                <div class="daily-filter">
                  <label for="dailyReportTo">To</label>
                  <input id="dailyReportTo" class="daily-report-date" type="date" />
                </div>
                <div class="daily-filter daily-filter-quick">
                  <button type="button" class="btn secondary compact" id="dailyTodayBtn">Today</button>
                  <button type="button" class="btn secondary compact" id="dailyThisWeekBtn">This week</button>
                </div>
              </div>
              <div class="daily-filter-card daily-card-role sort-method-card" data-method="role">
                <label class="sort-method-toggle">
                  <input type="checkbox" id="sortMethodRole" />
                  <span class="sort-method-checkmark"></span>
                  <span class="sort-method-label">Sort by Role</span>
                </label>
                <div class="daily-filter">
                  <label for="dailyDepartmentFilter">Department</label>
                  <select id="dailyDepartmentFilter">
                    <option value="">All departments</option>
                  </select>
                </div>
                <div class="daily-filter">
                  <label for="dailyRoleFilter">Role</label>
                  <select id="dailyRoleFilter">
                    <option value="">All roles</option>
                    <option value="student">Student</option>
                    <option value="faculty">Faculty</option>
                    <option value="staff">Staff</option>
                    <option value="visitor">Visitor</option>
                    <option value="lgu">LGU</option>
                    <option value="admin">Admin</option>
                  </select>
                </div>
                <div class="daily-filter">
                  <label for="dailySectionFilter">Student section</label>
                  <select id="dailySectionFilter">
                    <option value="">All sections</option>
                  </select>
                </div>
              </div>
              <div class="daily-filter-card daily-card-individual sort-method-card" data-method="individual">
                <label class="sort-method-toggle">
                  <input type="checkbox" id="sortMethodIndividual" />
                  <span class="sort-method-checkmark"></span>
                  <span class="sort-method-label">Sort by Individual</span>
                </label>
                <div class="daily-filter">
                  <label for="dailyPersonFilter">Search name</label>
                  <input id="dailyPersonFilter" type="search" placeholder="Search name..." autocomplete="off" />
                </div>
                <div class="daily-filter">
                  <label for="dailyReviewFilter">Suspicious scan status</label>
                  <select id="dailyReviewFilter">
                    <option value="all">All scans</option>
                    <option value="suspicious">Suspicious</option>
                    <option value="pending">Needs review</option>
                    <option value="handled">Handled</option>
                    <option value="handled_with_comment">Handled with comments</option>
                  </select>
                </div>
                <p class="card-hint">Filter by review status or handling comment and optionally search for an individual.</p>
              </div>
              <div class="daily-filter-card daily-card-admin sort-method-card" data-method="admin">
                <label class="sort-method-toggle">
                  <input type="checkbox" id="sortMethodAdmin" />
                  <span class="sort-method-checkmark"></span>
                  <span class="sort-method-label">Sort by Admin</span>
                </label>
                <div class="daily-filter">
                  <label for="dailyAdminFilter">Admin</label>
                  <select id="dailyAdminFilter" data-default-uid="<?php echo htmlspecialchars((string) ($_SESSION['admin_uid'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                    <option value="">Select an admin</option>
                  </select>
                </div>
                <p class="card-hint">Combine this admin with the active date, department, role, section, and individual filters. Uncheck Sort by Date to include all history.</p>
              </div>
            </div>
            <div class="daily-report-toolbar-footer">
              <div class="daily-export-panel">
                <div class="daily-export-copy">
                  <strong>Ready to export?</strong>
                  <span>Preview the selected scans below, then print from Daily Logs.</span>
                </div>
                <div class="daily-report-actions">
                  <button type="button" class="btn secondary compact" id="dailyPrintBtn">Print</button>
                  <button type="button" class="btn secondary compact" id="dailyCsvBtn">CSV</button>
                  <button type="button" class="btn compact daily-excel-btn" id="dailyXlsBtn">Export report</button>
                </div>
              </div>
            </div>
          </div>
          <div class="daily-preview-card">
            <div class="daily-preview-header">
              <div>
                <strong>Report preview</strong>
                <span id="dailyPreviewRange">Selected date range</span>
              </div>
              <span class="daily-preview-live"><i></i>Live preview</span>
            </div>
            <div class="panel-table daily-preview-table">
              <iframe id="dailyPreviewFrame" title="Daily logs print preview" style="width:100%; height:100%; border:0; background:#fff;"></iframe>
            </div>
          </div>
        </section>
      </div>

      <div id="settingsTab" class="tab-content">
        <section class="section">
          <div class="settings-page-header">
            <div>
              <div class="settings-eyebrow">Workspace preferences</div>
              <h1>Settings</h1>
              <p class="sub">Manage your system identity, display preferences, live updates, and notifications.</p>
            </div>
            <div class="settings-header-mark" aria-hidden="true">
              <svg viewBox="0 0 24 24"><path d="M12 2a2 2 0 0 1 2 2v.35a7.86 7.86 0 0 1 1.73.72l.25-.25a2 2 0 1 1 2.83 2.83l-.25.25c.3.54.54 1.12.72 1.73H19a2 2 0 1 1 0 4h-.35a7.86 7.86 0 0 1-.72 1.73l.25.25a2 2 0 1 1-2.83 2.83l-.25-.25a7.86 7.86 0 0 1-1.73.72V20a2 2 0 1 1-4 0v-.35a7.86 7.86 0 0 1-1.73-.72l-.25.25a2 2 0 1 1-2.83-2.83l.25-.25a7.86 7.86 0 0 1-.72-1.73H4a2 2 0 1 1 0-4h.35c.18-.61.42-1.19.72-1.73l-.25-.25A2 2 0 1 1 7.65 5.56l.25.25a7.86 7.86 0 0 1 1.73-.72V4a2 2 0 0 1 2-2Zm0 7a3 3 0 1 0 0 6 3 3 0 0 0 0-6Z"/></svg>
            </div>
          </div>
          <form id="settingsForm" class="settings-list">
            <div class="settings-item settings-item-wide">
              <div class="settings-item-main">
                <div class="settings-item-title">System Branding</div>
                <div class="settings-item-desc">Customize the title shown in the dashboard top bar, sidebar, browser tab, and login page.</div>
              </div>
              <div class="settings-item-control settings-branding-control">
                <label for="settingSystemTitle">System title</label>
                <input id="settingSystemTitle" name="system_title" type="text" maxlength="120" class="settings-input" placeholder="School Entrance Monitoring System" />
                <label for="settingSchoolName">School or portal name</label>
                <input id="settingSchoolName" name="school_name" type="text" maxlength="80" class="settings-input" placeholder="CAPSU GATE" />
                <label for="settingLoginTitle">Login page title</label>
                <input id="settingLoginTitle" name="login_title" type="text" maxlength="160" class="settings-input" placeholder="Secured RFID gate access" />
                <label for="settingLoginIntro">Login page introduction</label>
                <textarea id="settingLoginIntro" name="login_intro" rows="3" maxlength="500" class="settings-textarea" placeholder="Use {school_name} where the portal name should appear."></textarea>
                <label for="settingDashboardLogo">Dashboard logo</label>
                <input id="settingDashboardLogo" type="file" accept="image/jpeg,image/png,image/gif,image/webp" class="settings-input" />
                <label for="settingLoginLogo">Login logo</label>
                <input id="settingLoginLogo" type="file" accept="image/jpeg,image/png,image/gif,image/webp" class="settings-input" />
                <label for="settingLoginBackground">Login background</label>
                <input id="settingLoginBackground" type="file" accept="image/jpeg,image/png,image/gif,image/webp" class="settings-input" />
              </div>
            </div>
            <div class="settings-item">
              <div class="settings-item-main">
                <div class="settings-item-title">Theme</div>
                <div class="settings-item-desc">Switch between light and dark mode</div>
              </div>
              <div class="settings-item-control">
                <label class="toggle-switch">
                  <input type="checkbox" id="settingTheme" name="theme" value="dark" />
                  <span class="toggle-slider"></span>
                </label>
              </div>
            </div>
            <div class="settings-item">
              <div class="settings-item-main">
                <div class="settings-item-title">Font Size</div>
                <div class="settings-item-desc">Adjust the dashboard text size</div>
              </div>
              <div class="settings-item-control">
                <select id="settingFontSize" name="font_size" class="settings-select">
                  <option value="small">Small</option>
                  <option value="medium" selected>Medium</option>
                  <option value="large">Large</option>
                </select>
              </div>
            </div>
            <div class="settings-item">
              <div class="settings-item-main">
                <div class="settings-item-title">Day Reset Hour</div>
                <div class="settings-item-desc">When daily scan counts should reset</div>
              </div>
              <div class="settings-item-control">
                <select id="settingDailyResetHour" name="daily_reset_hour" class="settings-select">
                  <option value="0">12:00 AM</option>
                  <option value="1">1:00 AM</option>
                  <option value="2">2:00 AM</option>
                  <option value="3">3:00 AM</option>
                  <option value="4">4:00 AM</option>
                  <option value="5">5:00 AM</option>
                  <option value="6">6:00 AM</option>
                  <option value="7">7:00 AM</option>
                  <option value="8">8:00 AM</option>
                  <option value="9">9:00 AM</option>
                  <option value="10">10:00 AM</option>
                  <option value="11">11:00 AM</option>
                  <option value="12">12:00 PM</option>
                  <option value="13">1:00 PM</option>
                  <option value="14">2:00 PM</option>
                  <option value="15">3:00 PM</option>
                  <option value="16">4:00 PM</option>
                  <option value="17">5:00 PM</option>
                  <option value="18">6:00 PM</option>
                  <option value="19">7:00 PM</option>
                  <option value="20">8:00 PM</option>
                  <option value="21">9:00 PM</option>
                  <option value="22">10:00 PM</option>
                  <option value="23">11:00 PM</option>
                </select>
              </div>
            </div>
            <div class="settings-item">
              <div class="settings-item-main">
                <div class="settings-item-title">Today's Scan Refresh</div>
                <div class="settings-item-desc">How often to refresh today's scan data (seconds)</div>
              </div>
              <div class="settings-item-control">
                <input id="settingRefreshToday" name="refresh_today_scan" type="number" min="1" max="300" class="settings-input" />
              </div>
            </div>
            <div class="settings-item">
              <div class="settings-item-main">
                <div class="settings-item-title">Inside Now Refresh</div>
                <div class="settings-item-desc">How often to refresh inside-now data (seconds)</div>
              </div>
              <div class="settings-item-control">
                <input id="settingRefreshInside" name="refresh_inside_now" type="number" min="1" max="300" class="settings-input" />
              </div>
            </div>
            <div class="settings-item">
              <div class="settings-item-main">
                <div class="settings-item-title">Suspicious Alerts Refresh</div>
                <div class="settings-item-desc">How often to refresh suspicious alerts (seconds)</div>
              </div>
              <div class="settings-item-control">
                <input id="settingRefreshSuspicious" name="refresh_suspicious_alerts" type="number" min="1" max="300" class="settings-input" />
              </div>
            </div>
            <div class="settings-item settings-item-wide">
              <div class="settings-item-main">
                <div class="settings-item-title">Departments &amp; Sections</div>
                <div class="settings-item-desc">Manage department and section lists used in Register and Daily Logs filters. Master admin only.</div>
              </div>
              <div class="settings-item-control settings-dept-section-control">
                <div class="dept-section-group">
                  <div class="dept-section-half">
                    <div class="dept-section-title">Departments</div>
                    <div class="dept-input-group">
                      <input id="settingDeptName" type="text" class="settings-input" placeholder="New department name" maxlength="128" />
                      <button type="button" class="btn secondary compact" id="settingDeptAddBtn">Add</button>
                    </div>
                    <div class="dept-list" id="settingDeptList">
                      <div class="dept-empty">Loading departments...</div>
                    </div>
                    <span class="status-pill" id="settingDeptStatus"></span>
                  </div>
                  <div class="dept-section-half">
                    <div class="dept-section-title">Sections</div>
                    <div class="dept-input-group">
                      <input id="settingSectionName" type="text" class="settings-input" placeholder="New section name" maxlength="128" />
                      <button type="button" class="btn secondary compact" id="settingSectionAddBtn">Add</button>
                    </div>
                    <div class="dept-list" id="settingSectionList">
                      <div class="dept-empty">Loading sections...</div>
                    </div>
                    <span class="status-pill" id="settingSectionStatus"></span>
                  </div>
                </div>
              </div>
            </div>
            <div class="settings-item settings-item-wide">
              <div class="settings-item-main">
                <div class="settings-item-title">SMS Notifications</div>
                <div class="settings-item-desc">Send one first-IN and one OUT notification per student per day. Templates support {name}, {direction}, {uid}, and {time}.</div>
              </div>
              <div class="settings-item-control settings-sms-control">
                <label><input type="checkbox" id="settingSmsFirstIn" /> First IN</label>
                <textarea id="settingSmsFirstInTemplate" class="settings-textarea" rows="2" placeholder="Hello {name}, your first IN scan today was recorded at {time}."></textarea>
                <label><input type="checkbox" id="settingSmsLastOut" /> Last OUT</label>
                <textarea id="settingSmsLastOutTemplate" class="settings-textarea" rows="2" placeholder="Hello {name}, your OUT scan was recorded at {time}."></textarea>
              </div>
            </div>
            <div class="form-actions">
              <div>
                <strong class="settings-save-title">Ready to save changes?</strong>
                <span class="settings-save-hint">Your preferences apply to this dashboard immediately.</span>
              </div>
              <button type="button" class="btn" id="saveSettingsBtn">Save changes</button>
              <span class="status-pill" id="settingsStatus"></span>
            </div>
          </form>
          <div class="live-message-panel">
            <div class="live-message-heading">
              <div>
                <h2>Live Message</h2>
                <p class="sub">Contact a student about a suspicious scan by SMS. This message is sent immediately and is not saved in Settings.</p>
              </div>
              <span class="status-pill" id="liveMessageStatus"></span>
            </div>
            <div class="live-message-controls">
              <select id="settingSmsStudent" class="settings-select">
                <option value="">Select a student</option>
              </select>
              <textarea id="settingSmsCustomTemplate" class="settings-textarea" rows="3" placeholder="Example: Hello {name}, please contact the school office."></textarea>
              <button type="button" class="btn secondary compact" id="sendStudentSmsBtn">Send SMS Now</button>
            </div>
          </div>
        </section>
      </div>
    </main>

    <?php if ($isMasterAdmin): ?>
    <div id="userProfileModal" class="profile-modal" role="region" aria-labelledby="profileName">
      <div class="profile-backdrop" data-close-profile></div>
      <div class="profile-panel">
        <div class="profile-search-section">
          <h3>Find a Profile</h3>
          <div class="search-bar">
            <div class="search-input-wrap">
              <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
              <input id="dailyLogSearchInput" type="search" placeholder="Search by name, UID, Student ID, Faculty ID..." autocomplete="off" />
            </div>
            <select id="dailyLogSearchRole" aria-label="Profile role">
              <option value="">All Types</option>
              <option value="student">Student</option>
              <option value="faculty">Faculty</option>
              <option value="staff">Staff</option>
              <option value="visitor">Visitor</option>
              <option value="lgu">LGU</option>
              <option value="admin">Admin</option>
            </select>
            <button type="button" class="btn secondary compact" id="dailyLogSearchBtn">Search</button>
          </div>
          <div id="dailyLogSearchResults" class="search-results hidden"></div>
        </div>
        <div class="profile-loading hidden" id="profileLoading">Loading profile...</div>
        <div id="profileContent" class="hidden">
          <div class="profile-header">
            <div class="profile-avatar">
              <img id="profilePhoto" src="../image/nophoto_s.png" alt="Profile photo" />
            </div>
            <div class="profile-heading">
              <span id="profileRole" class="role-badge role-unknown">Unknown</span>
              <h2 id="profileName">Profile</h2>
              <div id="profileIdentifier" class="profile-identifier">-</div>
            </div>
          </div>
          <div id="profileDetails" class="profile-details"></div>
          <div class="profile-activity-chart-section">
            <div class="profile-history-heading">
              <h3>Activity Over Time</h3>
              <span id="profileActivitySummary" class="chart-sub">-</span>
            </div>
            <div class="profile-activity-chart-wrap">
              <canvas id="profileActivityChart"></canvas>
            </div>
          </div>
          <div class="profile-history-heading">
            <h3>Scan History</h3>
            <span id="profileHistoryCount" class="chart-sub">-</span>
          </div>
          <div class="profile-history-filters">
            <div class="field">
              <label for="profileHistoryFrom">From</label>
              <input id="profileHistoryFrom" type="date" />
            </div>
            <div class="field">
              <label for="profileHistoryTo">To</label>
              <input id="profileHistoryTo" type="date" />
            </div>
            <button type="button" class="btn secondary compact" id="profileHistoryApplyBtn">Apply Dates</button>
            <button type="button" class="btn secondary compact" id="profileHistoryClearBtn">Clear</button>
          </div>
          <div class="profile-history-wrap">
            <table>
              <thead>
                <tr>
                  <th scope="col">ID</th>
                  <th scope="col">Direction</th>
                  <th scope="col">Admin</th>
                  <th scope="col">Status</th>
                  <th scope="col">Time</th>
                </tr>
              </thead>
              <tbody id="profileHistoryRows"></tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
    <?php endif; ?>

  </div>

  <!-- Suspicious Scan Profile Popup -->
  <div id="suspiciousProfileModal" class="profile-modal hidden" role="dialog" aria-modal="true" aria-labelledby="suspiciousProfileTitle">
    <div class="profile-backdrop" data-close-suspicious-profile></div>
    <div class="profile-panel">
      <div class="profile-header">
        <div class="suspicious-profile-heading">
          <span class="suspicious-profile-eyebrow">Safety review</span>
          <h3 id="suspiciousProfileTitle">Suspicious scan profile</h3>
          <p>Review the person's details, scan activity, and handling status.</p>
        </div>
        <button type="button" class="profile-close-btn" data-close-suspicious-profile aria-label="Close profile">&times;</button>
      </div>
      <div class="profile-body">
        <div class="profile-avatar-section">
          <div class="profile-avatar" id="suspiciousProfileAvatar">
            <img id="suspiciousProfilePhoto" class="suspicious-profile-photo hidden" src="../image/nophoto_s.png" alt="Profile photo">
            <span id="suspiciousProfileInitials">?</span>
          </div>
          <div class="profile-info">
            <h3 id="suspiciousProfileName">-</h3>
            <div class="profile-meta">
              <span class="profile-badge" id="suspiciousProfileRole">-</span>
              <span id="suspiciousProfileUid">-</span>
            </div>
          </div>
        </div>
        <div class="profile-details-grid suspicious-person-details">
          <div class="profile-detail-item">
            <label>Contact</label>
            <span id="suspiciousProfileContact" class="detail-value">-</span>
          </div>
          <div class="profile-detail-item">
            <label>Email</label>
            <span id="suspiciousProfileEmail" class="detail-value">-</span>
          </div>
          <div class="profile-detail-item">
            <label>Student / Staff ID</label>
            <span id="suspiciousProfileIdentifier" class="detail-value">-</span>
          </div>
          <div class="profile-detail-item">
            <label>Course / Department</label>
            <span id="suspiciousProfileDepartment" class="detail-value">-</span>
          </div>
        </div>
        <div class="profile-details-grid">
          <div class="profile-detail-item">
            <label>Direction</label>
            <span id="suspiciousProfileDirection" class="detail-value">-</span>
          </div>
          <div class="profile-detail-item">
            <label>Scan Time</label>
            <span id="suspiciousProfileTime" class="detail-value">-</span>
          </div>
          <div class="profile-detail-item">
            <label>Previous Scan</label>
            <span id="suspiciousProfilePrevTime" class="detail-value">-</span>
          </div>
          <div class="profile-detail-item">
            <label>Recorded By</label>
            <span id="suspiciousProfileAdmin" class="detail-value">-</span>
          </div>
          <div class="profile-detail-item">
            <label>Issue</label>
            <span id="suspiciousProfileIssue" class="detail-value">-</span>
          </div>
          <div class="profile-detail-item">
            <label>Status</label>
            <span id="suspiciousProfileStatus" class="detail-value status-badge pending">Pending</span>
          </div>
        </div>
        <div class="suspicious-history-section">
          <h4>Suspicious records for this person</h4>
          <div class="suspicious-history-table-wrap">
            <table class="suspicious-history-table">
              <thead>
                <tr><th>Scan</th><th>Direction</th><th>Time</th><th>Previous</th><th>Recorded by</th><th>Resolution note</th><th>Handling</th></tr>
              </thead>
              <tbody id="suspiciousProfileHistory">
                <tr><td colspan="7">Loading records...</td></tr>
              </tbody>
            </table>
          </div>
        </div>
        <div class="profile-actions">
          <button type="button" class="btn secondary" data-close-suspicious-profile>Close</button>
          <button type="button" class="btn" id="suspiciousResolveBtn" data-resolve-btn>Mark as Handled</button>
        </div>
        <span class="status-pill" id="suspiciousProfileStatusMsg"></span>
      </div>
    </div>
  </div>

  <div id="suspiciousResolutionModal" class="profile-modal hidden" role="dialog" aria-modal="true" aria-labelledby="suspiciousResolutionTitle">
    <div class="profile-backdrop" data-close-suspicious-resolution></div>
    <div class="profile-panel suspicious-resolution-panel">
      <div class="profile-header">
        <div class="suspicious-profile-heading">
          <span class="suspicious-profile-eyebrow">Case handling</span>
          <h3 id="suspiciousResolutionTitle">How was this scan handled?</h3>
          <p>Add a short note describing the reason or action taken.</p>
        </div>
        <button type="button" class="profile-close-btn" data-close-suspicious-resolution aria-label="Close handling form">&times;</button>
      </div>
      <form id="suspiciousResolutionForm">
        <label class="suspicious-resolution-label" for="suspiciousResolutionNote">
          Resolution note <span>Required</span>
        </label>
        <textarea id="suspiciousResolutionNote" name="resolution_note" rows="4" maxlength="500" required
          placeholder="Example: Contacted the person and confirmed the scan was caused by..."></textarea>
        <div class="suspicious-resolution-meta">
          <span id="suspiciousResolutionStatus" role="status" aria-live="polite"></span>
          <span><span id="suspiciousResolutionCount">0</span>/500</span>
        </div>
        <div class="suspicious-resolution-actions">
          <button type="button" class="btn secondary" data-close-suspicious-resolution>Cancel</button>
          <button type="submit" class="btn" id="suspiciousResolutionSubmit">Save and mark handled</button>
        </div>
      </form>
    </div>
  </div>

  <script src="vendor/chart.umd.min.js"></script>
  <script>
    const rowsEl = document.getElementById('rows');
    const statusEl = document.getElementById('status');
    const adminFilterEl = document.getElementById('adminFilter');
    const weekTotalEl = document.getElementById('weekTotal');
    const weekMetaEl = document.getElementById('weekMeta');
    const monthTotalEl = document.getElementById('monthTotal');
    const monthMetaEl = document.getElementById('monthMeta');
    const activeStudentsEl = document.getElementById('activeStudents');
    const insideTotalEl = document.getElementById('insideTotal');
    const insideMetaEl = document.getElementById('insideMeta');
    const suspiciousCountEl = document.getElementById('suspiciousCount');
    const suspiciousMetaEl = document.getElementById('suspiciousMeta');
    const suspiciousProfileModalEl = document.getElementById('suspiciousProfileModal');
    const suspiciousProfileBackdropEl = document.querySelector('#suspiciousProfileModal [data-close-suspicious-profile]');
    const suspiciousProfileCloseBtnEl = document.querySelector('#suspiciousProfileModal .profile-close-btn');
    const suspiciousProfileResolveBtnEl = document.getElementById('suspiciousResolveBtn');
    const suspiciousProfileStatusMsgEl = document.getElementById('suspiciousProfileStatusMsg');
    const suspiciousProfilePhotoEl = document.getElementById('suspiciousProfilePhoto');
    const suspiciousProfileInitialsEl = document.getElementById('suspiciousProfileInitials');
    const suspiciousResolutionModalEl = document.getElementById('suspiciousResolutionModal');
    const suspiciousResolutionFormEl = document.getElementById('suspiciousResolutionForm');
    const suspiciousResolutionNoteEl = document.getElementById('suspiciousResolutionNote');
    const suspiciousResolutionCountEl = document.getElementById('suspiciousResolutionCount');
    const suspiciousResolutionStatusEl = document.getElementById('suspiciousResolutionStatus');
    const suspiciousResolutionSubmitEl = document.getElementById('suspiciousResolutionSubmit');
    let suspiciousResolutionTriggerEl = null;
    if (suspiciousProfilePhotoEl) {
      suspiciousProfilePhotoEl.onerror = function() {
        this.classList.add('hidden');
        if (suspiciousProfileInitialsEl) suspiciousProfileInitialsEl.classList.remove('hidden');
      };
    }
    const chartStatusEl = document.getElementById('chartStatus');
    const profileActivityChartEl = document.getElementById('profileActivityChart');
    const profileActivitySummaryEl = document.getElementById('profileActivitySummary');
    const historyChartEl = document.getElementById('historyChart');
    const roleChartEl = document.getElementById('roleChart');
    const directionChartEl = document.getElementById('directionChart');
    const historyModeEl = document.getElementById('historyMode');
    const storageChartEl = document.getElementById('storageChart');
    const storageChartStatusEl = document.getElementById('storageChartStatus');
    const storageTotalBytesEl = document.getElementById('storageTotalBytes');
    const storageTotalMetaEl = document.getElementById('storageTotalMeta');
    const storageDataBytesEl = document.getElementById('storageDataBytes');
    const storageDataMetaEl = document.getElementById('storageDataMeta');
    const storageIndexBytesEl = document.getElementById('storageIndexBytes');
    const storageIndexMetaEl = document.getElementById('storageIndexMeta');
    const storageTableCountEl = document.getElementById('storageTableCount');
    const storageRowsMetaEl = document.getElementById('storageRowsMeta');
    const storageRowsEl = document.getElementById('storageRows');
    const refreshStorageBtn = document.getElementById('refreshStorageBtn');
    const peakTimesEl = document.getElementById('peakTimes');
    const alertListEl = document.getElementById('alertList');
    const reportAdminFilterEl = document.getElementById('reportAdminFilter');
    const adminStatsGridEl = document.getElementById('adminStatsGrid');
    const tabButtons = document.querySelectorAll('.tab-btn');
    const tabContents = document.querySelectorAll('.tab-content');
    const isMasterAdmin = <?php echo $isMasterAdmin ? 'true' : 'false'; ?>;
    const allowedTabs = new Set(['dashboardTab', 'registerTab', 'dailyLogsTab', 'settingsTab']);
    const personalAdminFilterEl = document.getElementById('personalAdminFilter');
    const personalUserSelectEl = document.getElementById('personalUserSelect');
    const personalUserLogsEl = document.getElementById('personalUserLogs');
    const personalUserAdminTagsEl = document.getElementById('personalUserAdminTags');
    const registerFormEl = document.getElementById('registerForm');
    const registerStatusEl = document.getElementById('registerStatus');
    const scanPromptEl = document.getElementById('scanPrompt');
    const scanPromptTitleEl = document.getElementById('scanPromptTitle');
    const scanPromptTextEl = document.getElementById('scanPromptText');
    const editScanBtnEl = document.getElementById('editScanBtn');
    const registeredViewTitleEl = document.getElementById('registeredViewTitle');
    const registerModeTabs = document.querySelectorAll('.register-mode-tab');
    let registerMode = 'register';
    let editScanWaiting = false;
    let editScanStartId = 0;
    const registeredViewEl = document.getElementById('registeredView');
    const registerFormWrapEl = document.getElementById('registerFormWrap');
    const editRegisteredEl = document.getElementById('editRegistered');
    const regUidEl = document.getElementById('regUid');
    const regStudentIdEl = document.getElementById('regStudentId');
    const regFacultyIdEl = document.getElementById('regFacultyId');
    const regStaffIdEl = document.getElementById('regStaffId');
    const regPhotoEl = document.getElementById('regPhoto');
    const regPhotoPreviewEl = document.getElementById('regPhotoPreview');
    const clearRegistrationFieldsEl = document.getElementById('clearRegistrationFields');
    const viewUidEl = document.getElementById('viewUid');
    const viewNameEl = document.getElementById('viewName');
    const viewStudentIdEl = document.getElementById('viewStudentId');
    const viewStudentDepartmentEl = document.getElementById('viewStudentDepartment');
    const viewSchoolYearEl = document.getElementById('viewSchoolYear');
    const viewSectionEl = document.getElementById('viewSection');
    const viewPhoneEl = document.getElementById('viewPhone');
    const viewEmailEl = document.getElementById('viewEmail');
    const viewRoleEl = document.getElementById('viewRole');
    const viewFacultyIdEl = document.getElementById('viewFacultyId');
    const viewStaffIdEl = document.getElementById('viewStaffId');
    const viewDepartmentEl = document.getElementById('viewDepartment');
    const viewPurposeEl = document.getElementById('viewPurpose');
    const viewValidUntilEl = document.getElementById('viewValidUntil');
    const viewPhotoEl = document.getElementById('viewPhoto');
    if (viewPhotoEl) {
      viewPhotoEl.onerror = function() {
        this.onerror = null;
        this.src = '../image/nophoto_s.png';
      };
    }
    const idCardDisplayEl = document.getElementById('idCardDisplay');
    const idCardTemplateEl = document.getElementById('idCardTemplate');
    const idCardPhotoEl = document.getElementById('idCardPhoto');
    if (idCardPhotoEl) {
      idCardPhotoEl.onerror = function() {
        this.onerror = null;
        this.src = '../image/nophoto_s.png?t=' + Date.now();
      };
    }
    const idCardNameEl = document.getElementById('idCardName');
    const idCardDepartmentEl = document.getElementById('idCardDepartment');
    const idCardRoleEl = document.getElementById('idCardRole');
    const idCardNumberEl = document.getElementById('idCardNumber');
    const idCardSectionEl = document.getElementById('idCardSection');
    const idCardPlaceholderEl = document.getElementById('idCardPlaceholder');
    const userProfileModalEl = document.getElementById('userProfileModal');
    const profileLoadingEl = document.getElementById('profileLoading');
    const profileContentEl = document.getElementById('profileContent');
    const profilePhotoEl = document.getElementById('profilePhoto');
    if (profilePhotoEl) {
      profilePhotoEl.onerror = function() {
        this.onerror = null;
        this.src = '../image/nophoto_s.png';
      };
    }
    const profileRoleEl = document.getElementById('profileRole');
    const profileNameEl = document.getElementById('profileName');
    const profileIdentifierEl = document.getElementById('profileIdentifier');
    const profileDetailsEl = document.getElementById('profileDetails');
    const profileHistoryCountEl = document.getElementById('profileHistoryCount');
    const profileHistoryRowsEl = document.getElementById('profileHistoryRows');
    const profileHistoryFromEl = document.getElementById('profileHistoryFrom');
    const profileHistoryToEl = document.getElementById('profileHistoryTo');
    const profileHistoryApplyBtnEl = document.getElementById('profileHistoryApplyBtn');
    const profileHistoryClearBtnEl = document.getElementById('profileHistoryClearBtn');
    const profileViewTabEl = document.getElementById('personalActivityTab');
    if (profileViewTabEl && userProfileModalEl) {
      profileViewTabEl.appendChild(userProfileModalEl);
    }
    const settingsFormEl = document.getElementById('settingsForm');
    const settingsStatusEl = document.getElementById('settingsStatus');
    const settingThemeEl = document.getElementById('settingTheme');
    const settingSystemTitleEl = document.getElementById('settingSystemTitle');
    const settingSchoolNameEl = document.getElementById('settingSchoolName');
    const settingLoginTitleEl = document.getElementById('settingLoginTitle');
    const settingLoginIntroEl = document.getElementById('settingLoginIntro');
    const settingDashboardLogoEl = document.getElementById('settingDashboardLogo');
    const settingLoginLogoEl = document.getElementById('settingLoginLogo');
    const settingLoginBackgroundEl = document.getElementById('settingLoginBackground');
    const settingFontSizeEl = document.getElementById('settingFontSize');
    const settingRefreshTodayEl = document.getElementById('settingRefreshToday');
    const settingRefreshInsideEl = document.getElementById('settingRefreshInside');
    const settingRefreshSuspiciousEl = document.getElementById('settingRefreshSuspicious');
    const settingDailyResetHourEl = document.getElementById('settingDailyResetHour');
    const settingSmsFirstInEl = document.getElementById('settingSmsFirstIn');
    const settingSmsFirstInTemplateEl = document.getElementById('settingSmsFirstInTemplate');
    const settingSmsLastOutEl = document.getElementById('settingSmsLastOut');
    const settingSmsLastOutTemplateEl = document.getElementById('settingSmsLastOutTemplate');
    const settingSmsStudentEl = document.getElementById('settingSmsStudent');
    const settingSmsCustomTemplateEl = document.getElementById('settingSmsCustomTemplate');
    const sendStudentSmsBtnEl = document.getElementById('sendStudentSmsBtn');
    const settingDeptNameEl = document.getElementById('settingDeptName');
    const settingDeptAddBtnEl = document.getElementById('settingDeptAddBtn');
    const settingDeptListEl = document.getElementById('settingDeptList');
    const settingDeptStatusEl = document.getElementById('settingDeptStatus');
    const settingSectionNameEl = document.getElementById('settingSectionName');
    const settingSectionAddBtnEl = document.getElementById('settingSectionAddBtn');
    const settingSectionListEl = document.getElementById('settingSectionList');
    const settingSectionStatusEl = document.getElementById('settingSectionStatus');
    const saveSettingsBtn = document.getElementById('saveSettingsBtn');
    const deviceStatusGroupEl = document.getElementById('deviceStatusGroup');
    const dailyReportFromEl = document.getElementById('dailyReportFrom');
    const dailyReportToEl = document.getElementById('dailyReportTo');
    const dailyTodayBtnEl = document.getElementById('dailyTodayBtn');
    const dailyThisWeekBtnEl = document.getElementById('dailyThisWeekBtn');
    const dailyAdminFilterEl = document.getElementById('dailyAdminFilter');
    const dailyDepartmentFilterEl = document.getElementById('dailyDepartmentFilter');
    const dailyRoleFilterEl = document.getElementById('dailyRoleFilter');
    const dailySectionFilterEl = document.getElementById('dailySectionFilter');
    const dailyPersonFilterEl = document.getElementById('dailyPersonFilter');
    const dailySortMethodDateEl = document.getElementById('sortMethodDate');
    const dailySortMethodRoleEl = document.getElementById('sortMethodRole');
    const dailySortMethodIndividualEl = document.getElementById('sortMethodIndividual');
    const dailySortMethodAdminEl = document.getElementById('sortMethodAdmin');
    const dailyReviewFilterEl = document.getElementById('dailyReviewFilter');
    const dailyPreviewFrameEl = document.getElementById('dailyPreviewFrame');
    const dailyRangeLabelEl = document.getElementById('dailyRangeLabel');
    const dailyPreviewRangeEl = document.getElementById('dailyPreviewRange');
    const dailyPrintBtn = document.getElementById('dailyPrintBtn');
    const dailyCsvBtn = document.getElementById('dailyCsvBtn');
    const dailyXlsBtn = document.getElementById('dailyXlsBtn');
    let idCardTimeout = null;
    let idCardRequestToken = 0;
    const registerSignalStartMs = Date.now();
    let lastScanId = 0;
    let lastScanTableId = 0;
    let lastDisplayedScanId = 0;
    let scanListRequestVersion = 0;
    let latestScanPollInitialized = false;
    let latestScanPollBusy = false;
    const themeSwitcher = document.getElementById('themeSwitcher');
    let currentRegisteredUser = null;
    let adminTagsByUid = {};
    let historyChart = null;
    let roleChart = null;
    let directionChart = null;
    let profileActivityChart = null;
    let storageChart = null;
    let peakHoursChart = null;
    let weeklyChart = null;
    let suspiciousChart = null;
    let chartHistoryData = [];
    let profileRequestToken = 0;
    let activeProfileUid = '';
    let resizedPhotoBlob = null;
    const chartColors = {
      studentIn: '#1d4ed8',
      studentOut: '#dc2626',
      roleStudent: '#1d4ed8',
      roleFaculty: '#0f766e',
      roleStaff: '#f59e0b',
      roleVisitor: '#0ea5e9',
      roleLgu: '#7c3aed',
      roleUnknown: '#94a3b8',
      inTotal: '#1d4ed8',
      outTotal: '#dc2626'
    };

    function resizePhotoTo360(file, callback) {
      const reader = new FileReader();
      reader.onerror = () => callback(null);
      reader.onload = function(e) {
        const img = new Image();
        img.onload = function() {
          const canvas = document.createElement('canvas');
          const ctx = canvas.getContext('2d');
          if (!ctx) {
            callback(null);
            return;
          }
          canvas.width = 360;
          canvas.height = 360;
          ctx.drawImage(img, 0, 0, 360, 360);
          canvas.toBlob(function(blob) {
            callback(blob);
          }, 'image/jpeg', 0.9);
        };
        img.onerror = () => callback(null);
        img.src = e.target.result;
      };
      reader.readAsDataURL(file);
    }

    if (window.Chart) {
      Chart.defaults.font.family = '"Space Grotesk", "Segoe UI", sans-serif';
      Chart.defaults.color = '#475569';
    }

    function parseSignalTime(value) {
      if (!value) {
        return NaN;
      }
      const normalized = value.includes('T') ? value : value.replace(' ', 'T');
      const parsed = Date.parse(normalized);
      return Number.isNaN(parsed) ? NaN : parsed;
    }

    function formatHourRange(hour) {
      const start = hour % 24;
      const end = (hour + 1) % 24;
      const format = (h) => {
        const suffix = h >= 12 ? 'PM' : 'AM';
        const hour12 = h % 12 === 0 ? 12 : h % 12;
        return `${hour12}:00 ${suffix}`;
      };
      return `${format(start)} - ${format(end)}`;
    }

    function focusScanLogPanel() {
      const panel = document.getElementById('scanLogPanel');
      if (!panel) {
        return;
      }
      panel.classList.remove('panel-focus');
      // Restart highlight animation for repeated clicks.
      void panel.offsetWidth;
      panel.classList.add('panel-focus');
      panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function formatLocalDateInput(date) {
      const year = date.getFullYear();
      const month = String(date.getMonth() + 1).padStart(2, '0');
      const day = String(date.getDate()).padStart(2, '0');
      return `${year}-${month}-${day}`;
    }

    function getDailyReportRange() {
      const today = formatLocalDateInput(new Date());
      const from = dailyReportFromEl && dailyReportFromEl.value ? dailyReportFromEl.value : today;
      const to = dailyReportToEl && dailyReportToEl.value ? dailyReportToEl.value : from;
      return { from, to };
    }

    function updateDailyRangeLabels() {
      const range = getDailyReportRange();
      const allAdminHistory = dailySortMethodAdminEl
        && dailySortMethodAdminEl.checked
        && dailySortMethodDateEl
        && !dailySortMethodDateEl.checked;
      const label = allAdminHistory
        ? 'All available dates'
        : range.from === range.to ? range.from : `${range.from} to ${range.to}`;
      if (dailyRangeLabelEl) dailyRangeLabelEl.textContent = label;
      if (dailyPreviewRangeEl) dailyPreviewRangeEl.textContent = label;
    }

    function setThisWeekRange() {
      const today = new Date();
      const day = today.getDay();
      const monday = new Date(today);
      monday.setDate(today.getDate() - (day === 0 ? 6 : day - 1));
      const sunday = new Date(monday);
      sunday.setDate(monday.getDate() + 6);
      if (dailyReportFromEl) dailyReportFromEl.value = formatLocalDateInput(monday);
      if (dailyReportToEl) dailyReportToEl.value = formatLocalDateInput(sunday);
      refreshDailyPreview();
    }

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

    function refreshDailyPreview() {
      if (!dailyPreviewFrameEl) {
        return;
      }
      const url = new URL('../api/scans/daily_report.php', window.location.href);
      const range = getDailyReportRange();
      url.searchParams.set('date_from', range.from);
      url.searchParams.set('date_to', range.to);
      url.searchParams.set('format', 'print');
      url.searchParams.set('preview', '1');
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
      if (dailyPrintBtn) dailyPrintBtn.disabled = true;
      dailyPreviewFrameEl.src = url.toString();
      updateDailyRangeLabels();
    }

    function setStats(stats) {
      if (!stats) {
        return;
      }

      if (weekTotalEl) weekTotalEl.textContent = stats.week.total;
      if (weekMetaEl) weekMetaEl.textContent = `Avg/day: ${stats.week.avg_per_day}`;

      if (monthTotalEl) monthTotalEl.textContent = stats.month.total;
      if (monthMetaEl) monthMetaEl.textContent = `Best day: ${stats.month.best_day}`;

      if (activeStudentsEl) activeStudentsEl.textContent = stats.active_students_7d;
      if (insideTotalEl) insideTotalEl.textContent = stats.inside.total;
      if (insideMetaEl) insideMetaEl.textContent = `Students: ${stats.inside.students} | Faculty: ${stats.inside.faculty}`;

      if (peakTimesEl) {
        let peakHtml = '';
        if (stats.peak_hours_today.length === 0) {
          peakHtml = '<li><span>No scans today</span><span class="badge">0</span></li>';
        } else {
          stats.peak_hours_today.forEach(item => {
            peakHtml += `<li><span>${formatHourRange(item.hour)}</span><span class="badge">${item.count}</span></li>`;
          });
        }
        peakTimesEl.innerHTML = peakHtml;
      }

      const alerts = stats.alerts || {
        unregistered_cards: 0,
        scans_last_10_min: 0,
        unique_today: 0,
        consecutive_in: 0,
        consecutive_out: 0
      };
      if (alertListEl) {
        alertListEl.innerHTML = `
          <li><span>Unregistered cards</span><span class="badge">${alerts.unregistered_cards}</span></li>
          <li><span>Scans last 10 min</span><span class="badge">${alerts.scans_last_10_min}</span></li>
          <li><span>Unique today</span><span class="badge">${alerts.unique_today}</span></li>
          <li><span>Consecutive IN</span><span class="badge">${alerts.consecutive_in}</span></li>
          <li><span>Consecutive OUT</span><span class="badge">${alerts.consecutive_out}</span></li>
        `;
      }

      if (suspiciousCountEl) {
        suspiciousCountEl.textContent = alerts.consecutive_in + alerts.consecutive_out;
      }
      if (suspiciousMetaEl) {
        suspiciousMetaEl.textContent = 'Last 24 hours';
      }
    }

    function setChartStatus(message) {
      if (!chartStatusEl) {
        return;
      }
      chartStatusEl.textContent = message || '';
      chartStatusEl.style.display = message ? 'block' : 'none';
    }

    function formatCount(value) {
      return Number(value || 0).toLocaleString();
    }

    function formatBytes(value) {
      const bytes = Number(value || 0);
      if (bytes === 0) {
        return '0 B';
      }
      const units = ['B', 'KB', 'MB', 'GB', 'TB'];
      const unitIndex = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
      const unitValue = bytes / Math.pow(1024, unitIndex);
      return `${unitValue.toFixed(unitValue >= 10 || unitIndex === 0 ? 1 : 2)} ${units[unitIndex]}`;
    }

    function escapeHtml(value) {
      return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
    }

    function renderStorageChart(tables, totalBytes) {
      if (!storageChartEl || !window.Chart) {
        return;
      }
      const labels = tables.map(table => table.table_name);
      const dataValues = tables.map(table => Number(table.data_bytes) || 0);
      const indexValues = tables.map(table => Number(table.index_bytes) || 0);
      const data = {
        labels,
        datasets: [
          {
            label: 'Data',
            data: dataValues,
            backgroundColor: '#1d4ed8',
            borderColor: '#1d4ed8',
            borderWidth: 0,
            stack: 'storage'
          },
          {
            label: 'Indexes',
            data: indexValues,
            backgroundColor: '#f59e0b',
            borderColor: '#f59e0b',
            borderWidth: 0,
            stack: 'storage'
          }
        ]
      };
      const options = {
        indexAxis: 'y',
        maintainAspectRatio: false,
        plugins: {
          legend: {
            position: 'bottom',
            labels: { boxWidth: 10, boxHeight: 10 }
          },
          tooltip: {
            callbacks: {
              label: (context) => `${context.dataset.label}: ${formatBytes(context.parsed.x)}`,
              afterBody: (items) => {
                if (!items.length) {
                  return '';
                }
                const index = items[0].dataIndex;
                const total = (dataValues[index] || 0) + (indexValues[index] || 0);
                const share = totalBytes > 0 ? ((total / totalBytes) * 100).toFixed(1) : '0.0';
                return [`Total: ${formatBytes(total)}`, `Share: ${share}%`];
              }
            }
          }
        },
        scales: {
          x: {
            beginAtZero: true,
            stacked: true,
            grid: { color: 'rgba(148, 163, 184, 0.25)' },
            border: { display: false },
            ticks: {
              precision: 0,
              callback: (value) => formatBytes(value)
            }
          },
          y: {
            stacked: true,
            grid: { display: false },
            border: { display: false },
            ticks: {
              autoSkip: false,
              font: { size: 11 }
            }
          }
        }
      };

      if (storageChart) {
        storageChart.data = data;
        storageChart.options = options;
        storageChart.update();
        return;
      }
      storageChart = new Chart(storageChartEl, { type: 'bar', data, options });
    }

    function renderStorageTable(tables, totalBytes) {
      if (!storageRowsEl) {
        return;
      }
      if (!tables.length) {
        storageRowsEl.innerHTML = '<tr><td colspan="6">No database tables found</td></tr>';
        return;
      }
      storageRowsEl.innerHTML = tables.map(table => {
        const total = Number(table.total_bytes) || 0;
        const share = totalBytes > 0 ? ((total / totalBytes) * 100).toFixed(1) : '0.0';
        const rowEstimate = table.rows_are_estimated ? ' title="InnoDB row counts are approximate"' : '';
        return `<tr>
          <td><strong>${escapeHtml(table.table_name)}</strong><span class="storage-engine">${escapeHtml(table.engine)}</span></td>
          <td${rowEstimate}>${formatCount(table.rows)}</td>
          <td>${formatBytes(table.data_bytes)}</td>
          <td>${formatBytes(table.index_bytes)}</td>
          <td><strong>${formatBytes(total)}</strong></td>
          <td>${share}%</td>
        </tr>`;
      }).join('');
    }

    async function loadStorageStats() {
      if (!storageChartStatusEl) {
        return;
      }
      storageChartStatusEl.textContent = 'Loading database storage...';
      try {
        const url = new URL('../api/system/get_database_storage.php', window.location.href);
        const res = await fetch(url.toString());
        if (!res.ok) {
          throw new Error(`Storage request failed with HTTP ${res.status}`);
        }
        const data = await res.json();
        if (!data.ok) {
          throw new Error(data.error || 'Storage data unavailable');
        }
        const tables = Array.isArray(data.tables) ? data.tables : [];
        const totalBytes = Number(data.total_bytes) || 0;
        const dataBytes = Number(data.data_bytes) || 0;
        const indexBytes = Number(data.index_bytes) || 0;
        const totalRows = Number(data.total_rows) || 0;
        const tableCount = Number(data.table_count) || 0;

        if (storageTotalBytesEl) storageTotalBytesEl.textContent = formatBytes(totalBytes);
        if (storageDataBytesEl) storageDataBytesEl.textContent = formatBytes(dataBytes);
        if (storageIndexBytesEl) storageIndexBytesEl.textContent = formatBytes(indexBytes);
        if (storageTableCountEl) storageTableCountEl.textContent = formatCount(tableCount);
        if (storageTotalMetaEl) storageTotalMetaEl.textContent = `${data.database_name || 'Database'} Â· ${formatCount(totalRows)} rows`;
        if (storageDataMetaEl) storageDataMetaEl.textContent = totalBytes > 0 ? `${((dataBytes / totalBytes) * 100).toFixed(1)}% of total` : '-';
        if (storageIndexMetaEl) storageIndexMetaEl.textContent = totalBytes > 0 ? `${((indexBytes / totalBytes) * 100).toFixed(1)}% of total` : '-';
        if (storageRowsMetaEl) storageRowsMetaEl.textContent = tableCount === 1 ? '1 table' : `${formatCount(tableCount)} tables`;

        renderStorageChart(tables, totalBytes);
        renderStorageTable(tables, totalBytes);
        storageChartStatusEl.textContent = `Updated ${new Date(data.generated_at || Date.now()).toLocaleString()}`;
      } catch (err) {
        storageChartStatusEl.textContent = 'Unable to load database storage';
        if (storageTotalBytesEl) storageTotalBytesEl.textContent = '-';
        if (storageDataBytesEl) storageDataBytesEl.textContent = '-';
        if (storageIndexBytesEl) storageIndexBytesEl.textContent = '-';
        if (storageTableCountEl) storageTableCountEl.textContent = '-';
        if (storageTotalMetaEl) storageTotalMetaEl.textContent = 'Unavailable';
        if (storageDataMetaEl) storageDataMetaEl.textContent = '-';
        if (storageIndexMetaEl) storageIndexMetaEl.textContent = '-';
        if (storageRowsMetaEl) storageRowsMetaEl.textContent = '-';
        if (storageRowsEl) storageRowsEl.innerHTML = '<tr><td colspan="6">Storage data unavailable</td></tr>';
        console.error('Failed to load database storage:', err);
      }
    }

    function parseBucket(value, mode) {
      if (!value) {
        return null;
      }
      if (mode === 'hour') {
        const parts = value.split(' ');
        if (parts.length < 2) {
          return null;
        }
        const dateParts = parts[0].split('-').map(Number);
        const timeParts = parts[1].split(':').map(Number);
        if (dateParts.length !== 3 || timeParts.length < 1) {
          return null;
        }
        return new Date(dateParts[0], dateParts[1] - 1, dateParts[2], timeParts[0]);
      }
      const parts = value.split('-').map(Number);
      if (parts.length !== 3) {
        return null;
      }
      return new Date(parts[0], parts[1] - 1, parts[2]);
    }

    function formatBucket(date, mode) {
      const year = date.getFullYear();
      const month = String(date.getMonth() + 1).padStart(2, '0');
      const day = String(date.getDate()).padStart(2, '0');
      if (mode === 'hour') {
        const hour = String(date.getHours()).padStart(2, '0');
        return `${year}-${month}-${day} ${hour}:00`;
      }
      return `${year}-${month}-${day}`;
    }

    function createEmptyHistoryRow(day) {
      return {
        day,
        total_in: 0,
        total_out: 0,
        student_in: 0,
        student_out: 0,
        faculty_in: 0,
        faculty_out: 0,
        staff_in: 0,
        staff_out: 0,
        visitor_in: 0,
        visitor_out: 0,
        lgu_in: 0,
        lgu_out: 0,
        unknown_in: 0,
        unknown_out: 0
      };
    }

    function normalizeHistoryRow(row) {
      return {
        day: row.day,
        total_in: Number(row.total_in) || 0,
        total_out: Number(row.total_out) || 0,
        student_in: Number(row.student_in) || 0,
        student_out: Number(row.student_out) || 0,
        faculty_in: Number(row.faculty_in) || 0,
        faculty_out: Number(row.faculty_out) || 0,
        staff_in: Number(row.staff_in) || 0,
        staff_out: Number(row.staff_out) || 0,
        visitor_in: Number(row.visitor_in) || 0,
        visitor_out: Number(row.visitor_out) || 0,
        lgu_in: Number(row.lgu_in) || 0,
        lgu_out: Number(row.lgu_out) || 0,
        unknown_in: Number(row.unknown_in) || 0,
        unknown_out: Number(row.unknown_out) || 0
      };
    }

    function fillHistory(history, mode) {
      const normalized = history.map(normalizeHistoryRow);
      if (normalized.length === 0) {
        return [];
      }
      const map = new Map(normalized.map(row => [row.day, row]));
      const start = parseBucket(normalized[0].day, mode);
      const end = parseBucket(normalized[normalized.length - 1].day, mode);
      if (!start || !end) {
        return normalized;
      }
      const filled = [];
      const stepMs = mode === 'hour' ? 60 * 60 * 1000 : 24 * 60 * 60 * 1000;
      let current = new Date(start.getTime());
      while (current <= end) {
        const key = formatBucket(current, mode);
        filled.push(map.get(key) || createEmptyHistoryRow(key));
        current = new Date(current.getTime() + stepMs);
      }
      return filled;
    }

    function renderHistoryChart(history, mode) {
      if (!historyChartEl || !window.Chart) {
        return;
      }
      chartHistoryData = history;
      const isHour = mode === 'hour';
      const labels = history.map(row => row.day);
      const studentIn = history.map(row => row.student_in);
      const studentOut = history.map(row => row.student_out);
      const tickStep = Math.max(1, Math.ceil(labels.length / (isHour ? 12 : 10)));

      const data = {
        labels,
        datasets: [
          {
            label: 'Students IN',
            data: studentIn,
            borderColor: chartColors.studentIn,
            backgroundColor: 'rgba(29, 78, 216, 0.12)',
            borderWidth: 2,
            tension: 0.32,
            pointRadius: 0,
            pointHoverRadius: 4,
            fill: false,
            spanGaps: true
          },
          {
            label: 'Students OUT',
            data: studentOut,
            borderColor: chartColors.studentOut,
            backgroundColor: 'rgba(220, 38, 38, 0.12)',
            borderWidth: 2,
            tension: 0.32,
            pointRadius: 0,
            pointHoverRadius: 4,
            fill: false,
            spanGaps: true
          }
        ]
      };

      const options = {
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: {
            position: 'bottom',
            labels: { boxWidth: 10, boxHeight: 10 }
          },
          tooltip: {
            callbacks: {
              title: (items) => {
                if (!items.length) {
                  return '';
                }
                const row = chartHistoryData[items[0].dataIndex];
                if (!row) {
                  return '';
                }
                return isHour ? `Time: ${row.day}` : `Date: ${row.day}`;
              },
              label: (context) => `${context.dataset.label}: ${formatCount(context.parsed.y)}`,
              afterBody: (items) => {
                if (!items.length) {
                  return '';
                }
                const row = chartHistoryData[items[0].dataIndex];
                if (!row) {
                  return '';
                }
                const otherIn = (row.visitor_in || 0) + (row.unknown_in || 0);
                const otherOut = (row.visitor_out || 0) + (row.unknown_out || 0);
                const lines = [
                  'In by role',
                  `Students: ${formatCount(row.student_in)}`,
                  `Faculty: ${formatCount(row.faculty_in)}`,
                  `Staff: ${formatCount(row.staff_in)}`
                ];
                if (row.lgu_in > 0) {
                  lines.push(`LGU: ${formatCount(row.lgu_in)}`);
                }
                if (otherIn > 0) {
                  lines.push(`Other: ${formatCount(otherIn)}`);
                }
                lines.push(
                  'Out by role',
                  `Students: ${formatCount(row.student_out)}`,
                  `Faculty: ${formatCount(row.faculty_out)}`,
                  `Staff: ${formatCount(row.staff_out)}`
                );
                if (row.lgu_out > 0) {
                  lines.push(`LGU: ${formatCount(row.lgu_out)}`);
                }
                if (otherOut > 0) {
                  lines.push(`Other: ${formatCount(otherOut)}`);
                }
                return lines;
              }
            }
          }
        },
        scales: {
          x: {
            grid: { display: false },
            ticks: {
              callback: (value, index) => (index % tickStep === 0 ? labels[index] : '')
            },
            border: { display: false }
          },
          y: {
            beginAtZero: true,
            ticks: { precision: 0 },
            grid: { color: 'rgba(148, 163, 184, 0.25)' },
            border: { display: false }
          }
        }
      };

      if (historyChart) {
        historyChart.data = data;
        historyChart.options = options;
        historyChart.update();
        return;
      }
      historyChart = new Chart(historyChartEl, { type: 'line', data, options });
    }

    function renderRoleChart(roleTotals) {
      if (!roleChartEl || !window.Chart) {
        return;
      }
      const roleOrder = ['student', 'faculty', 'staff', 'visitor', 'lgu', 'unknown'];
      const roleLabels = {
        student: 'Students',
        faculty: 'Faculty',
        staff: 'Staff',
        visitor: 'Visitors',
        lgu: 'LGU',
        unknown: 'Unregistered'
      };
      const roleColors = {
        student: chartColors.roleStudent,
        faculty: chartColors.roleFaculty,
        staff: chartColors.roleStaff,
        visitor: chartColors.roleVisitor,
        lgu: chartColors.roleLgu,
        unknown: chartColors.roleUnknown
      };
      const labels = [];
      const values = [];
      const colors = [];
      roleOrder.forEach(role => {
        labels.push(roleLabels[role]);
        values.push(Number(roleTotals[role] || 0));
        colors.push(roleColors[role]);
      });

      const data = {
        labels,
        datasets: [
          {
            data: values,
            backgroundColor: colors,
            borderWidth: 0
          }
        ]
      };

      const options = {
        maintainAspectRatio: false,
        plugins: {
          legend: {
            position: 'bottom',
            labels: { boxWidth: 10, boxHeight: 10 }
          },
          tooltip: {
            callbacks: {
              label: (context) => `${context.label}: ${formatCount(context.parsed)}`
            }
          }
        },
        cutout: '62%'
      };

      if (roleChart) {
        roleChart.data = data;
        roleChart.options = options;
        roleChart.update();
        return;
      }
      roleChart = new Chart(roleChartEl, { type: 'doughnut', data, options });
    }

    function renderDirectionChart(directionTotals) {
      if (!directionChartEl || !window.Chart) {
        return;
      }
      const inTotal = Number(directionTotals.in || 0);
      const outTotal = Number(directionTotals.out || 0);

      const data = {
        labels: ['IN', 'OUT'],
        datasets: [
          {
            data: [inTotal, outTotal],
            backgroundColor: [chartColors.inTotal, chartColors.outTotal],
            borderWidth: 0
          }
        ]
      };

      const options = {
        maintainAspectRatio: false,
        plugins: {
          legend: {
            position: 'bottom',
            labels: { boxWidth: 10, boxHeight: 10 }
          },
          tooltip: {
            callbacks: {
              label: (context) => `${context.label}: ${formatCount(context.parsed)}`
            }
          }
        },
        cutout: '62%'
      };

      if (directionChart) {
        directionChart.data = data;
        directionChart.options = options;
        directionChart.update();
        return;
      }
      directionChart = new Chart(directionChartEl, { type: 'doughnut', data, options });
    }

    function renderPeakHoursChart(peakHours) {
      const peakHoursEl = document.getElementById('peakHoursChart');
      if (!peakHoursEl || !window.Chart) {
        return;
      }
      if (peakHoursChart) {
        peakHoursChart.destroy();
        peakHoursChart = null;
      }

      if (!peakHours || peakHours.length === 0) {
        peakHoursEl.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;height:100%;color:var(--ink-muted);font-size:11px;">No peak hours</div>';
        return;
      }

      const labels = peakHours.map(item => {
        const h = item.hour;
        const suffix = h >= 12 ? 'PM' : 'AM';
        const h12 = h % 12 === 0 ? 12 : h % 12;
        return `${h12}:00 ${suffix}`;
      });
      const data = peakHours.map(item => item.count);
      const colors = ['#1d4ed8', '#2563eb', '#3b82f6', '#60a5fa', '#93c5fd'];

      const chartData = {
        labels,
        datasets: [
          {
            label: 'Scans',
            data,
            backgroundColor: colors.slice(0, labels.length),
            borderWidth: 0
          }
        ]
      };

      const options = {
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'bottom', labels: { boxWidth: 10, boxHeight: 10 } },
          tooltip: {
            callbacks: {
              label: (context) => `${context.label}: ${formatCount(context.parsed)} scans`
            }
          }
        },
        cutout: '62%'
      };

      peakHoursChart = new Chart(peakHoursEl, { type: 'doughnut', data: chartData, options });
    }

    function renderWeeklyChart(history) {
      const weeklyChartEl = document.getElementById('weeklyChart');
      if (!weeklyChartEl || !window.Chart) {
        return;
      }
      if (weeklyChart) {
        weeklyChart.destroy();
        weeklyChart = null;
      }

      const last7 = history.slice(-7);
      const totalIn = last7.reduce((sum, row) => sum + (row.total_in || 0), 0);
      const totalOut = last7.reduce((sum, row) => sum + (row.total_out || 0), 0);

      const chartData = {
        labels: ['Weekly IN', 'Weekly OUT'],
        datasets: [
          {
            data: [totalIn, totalOut],
            backgroundColor: ['#1d4ed8', '#dc2626'],
            borderWidth: 0
          }
        ]
      };

      const options = {
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'bottom', labels: { boxWidth: 10, boxHeight: 10 } },
          tooltip: {
            callbacks: {
              label: (context) => `${context.label}: ${formatCount(context.parsed)}`
            }
          }
        },
        cutout: '62%'
      };

      weeklyChart = new Chart(weeklyChartEl, { type: 'doughnut', data: chartData, options });
    }

    function renderSuspiciousChart(stats) {
      const suspiciousChartEl = document.getElementById('suspiciousChart');
      if (!suspiciousChartEl || !window.Chart) {
        return;
      }
      if (suspiciousChart) {
        suspiciousChart.destroy();
        suspiciousChart = null;
      }

      const consecutiveIn = Number(stats.alerts?.consecutive_in || 0);
      const consecutiveOut = Number(stats.alerts?.consecutive_out || 0);

      const chartData = {
        labels: ['Consecutive IN', 'Consecutive OUT'],
        datasets: [
          {
            data: [consecutiveIn, consecutiveOut],
            backgroundColor: ['#ea580c', '#dc2626'],
            borderWidth: 0
          }
        ]
      };

      const options = {
        maintainAspectRatio: false,
        plugins: {
          legend: { position: 'bottom', labels: { boxWidth: 10, boxHeight: 10 } },
          tooltip: {
            callbacks: {
              label: (context) => `${context.label}: ${formatCount(context.parsed)}`
            }
          }
        },
        cutout: '62%'
      };

      suspiciousChart = new Chart(suspiciousChartEl, { type: 'doughnut', data: chartData, options });
    }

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

    function setActiveTab(tabId) {
      if (!isMasterAdmin && !allowedTabs.has(tabId)) {
        return;
      }
      tabContents.forEach(tab => tab.classList.remove('active'));
      tabButtons.forEach(btn => btn.classList.remove('active'));
      const activeTab = document.getElementById(tabId);
      if (activeTab) {
        activeTab.classList.add('active');
      }
      tabButtons.forEach(btn => {
        if (btn.dataset.tab === tabId) {
          btn.classList.add('active');
        }
      });
      if (activeTab) {
        activeTab.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
      if (tabId === 'dailyLogsTab') {
        refreshDailyPreview();
      } else if (tabId === 'reportsTab') {
        loadCharts();
        loadStorageStats();
      }
    }

    function getAdminFilterValue() {
      return adminFilterEl ? adminFilterEl.value : '';
    }

    function getPersonalAdminFilterValue() {
      return personalAdminFilterEl ? personalAdminFilterEl.value : '';
    }

    function getReportAdminFilterValue() {
      return reportAdminFilterEl ? reportAdminFilterEl.value : '';
    }

    function syncAdminFilters(value) {
      if (adminFilterEl && adminFilterEl.value !== value) {
        adminFilterEl.value = value;
      }
    }

    function renderUserAdminTags(tags) {
      if (!personalUserAdminTagsEl) {
        return;
      }
      personalUserAdminTagsEl.innerHTML = '';
      if (!tags || tags.length === 0) {
        const emptyTag = document.createElement('span');
        emptyTag.className = 'tag muted';
        emptyTag.textContent = 'No admin tags';
        personalUserAdminTagsEl.appendChild(emptyTag);
        return;
      }
      tags.forEach(tag => {
        const span = document.createElement('span');
        span.className = 'tag';
        span.textContent = tag;
        personalUserAdminTagsEl.appendChild(span);
      });
    }

    function openRegister(uid, scannedAt) {
      showUnregistered(uid, scannedAt);
    }

    function setRegisterMode(mode) {
      registerMode = mode === 'edit' ? 'edit' : 'register';
      editScanWaiting = false;
      registerModeTabs.forEach(tab => {
        const isActive = tab.dataset.registerMode === registerMode;
        tab.classList.toggle('active', isActive);
        tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
      });
      if (scanPromptTitleEl) {
        scanPromptTitleEl.textContent = registerMode === 'edit'
          ? 'Scan a Registered RFID Card'
          : 'Scan an RFID Card';
      }
      if (scanPromptTextEl) {
        scanPromptTextEl.textContent = registerMode === 'edit'
          ? 'Hold a registered card near the reader to load its details for editing.'
          : 'Hold the card near the reader to load person details.';
      }
      if (registeredViewTitleEl) {
        registeredViewTitleEl.textContent = registerMode === 'edit'
          ? 'Card Details'
          : 'Registered Person';
      }
      if (editScanBtnEl) {
        editScanBtnEl.classList.toggle('hidden', registerMode !== 'edit');
        editScanBtnEl.textContent = 'Scan Card to Edit';
      }
      showPrompt();
    }

    function showPrompt() {
      scanPromptEl.classList.remove('hidden');
      registeredViewEl.classList.add('hidden');
      registerFormWrapEl.classList.add('hidden');
      registerStatusEl.textContent = '';
    }

    function showRegistered(user) {
      scanPromptEl.classList.add('hidden');
      registeredViewEl.classList.remove('hidden');
      registerFormWrapEl.classList.add('hidden');
      currentRegisteredUser = user;
      updateRoleFields(user.role || 'student');
      viewUidEl.value = user.uid || '';
      viewNameEl.value = user.name || '';
      viewStudentIdEl.value = user.student_id || '';
      viewStudentDepartmentEl.value = user.department || user.course || '';
      viewSchoolYearEl.value = user.school_year || '';
      viewSectionEl.value = user.section || '';
      viewFacultyIdEl.value = user.faculty_id || '';
      viewStaffIdEl.value = user.staff_id || '';
      viewDepartmentEl.value = user.department || '';
      viewPurposeEl.value = user.purpose || '';
      viewValidUntilEl.value = user.valid_until || '';
      viewPhoneEl.value = user.phone || '';
      viewEmailEl.value = user.email || '';
      viewRoleEl.value = user.role || '';
      viewPhotoEl.src = getProfilePhotoSrc(user.photo);
      editRegisteredEl.disabled = !isMasterAdmin && !['visitor', 'lgu'].includes(user.role);
      editRegisteredEl.textContent = editRegisteredEl.disabled
        ? 'Only visitor and LGU cards can be edited'
        : 'Edit Details';
      registerStatusEl.textContent = '';
    }

    function showUnregistered(uid, scannedAt) {
      scanPromptEl.classList.add('hidden');
      registeredViewEl.classList.add('hidden');
      if (registerMode === 'edit') {
        scanPromptEl.classList.remove('hidden');
        registerStatusEl.textContent = 'This card is not registered yet. Use Register New Card to add it.';
        return;
      }
      registerFormWrapEl.classList.remove('hidden');
      currentRegisteredUser = null;
      const roleEl = document.getElementById('regRole');
      const role = isMasterAdmin ? (roleEl.value || 'student') : 'visitor';
      registerFormEl.reset();
      roleEl.value = role;
      regUidEl.value = uid || '';
      regUidEl.readOnly = true;
      regPhotoPreviewEl.src = '../image/nophoto_s.png';
      updateRoleFields(role);
      registerStatusEl.textContent = '';
      setActiveTab('registerTab');
    }

    function showEditFormFromUser(user) {
      if (!user) {
        return;
      }
      if (!isMasterAdmin && !['visitor', 'lgu'].includes(user.role)) {
        registerStatusEl.textContent = 'Regular admins can only edit visitor and LGU cards';
        return;
      }
      scanPromptEl.classList.add('hidden');
      registeredViewEl.classList.add('hidden');
      registerFormWrapEl.classList.remove('hidden');
      regUidEl.value = user.uid || '';
      regUidEl.readOnly = true;
      document.getElementById('regName').value = user.name || '';
      document.getElementById('regStudentId').value = user.student_id || '';
      document.getElementById('regSchoolYear').value = user.school_year || '';
      document.getElementById('regSection').value = user.section || '';
      document.getElementById('regFacultyId').value = user.faculty_id || '';
      document.getElementById('regStaffId').value = user.staff_id || '';
      setDepartmentValue(user.department || user.course || '');
      document.getElementById('regPurpose').value = user.purpose || '';
      document.getElementById('regValidUntil').value = user.valid_until || '';
      document.getElementById('regPhone').value = user.phone || '';
      document.getElementById('regEmail').value = user.email || '';
      document.getElementById('regRole').value = user.role || 'student';
      updateRoleFields(user.role || 'student');
      registerStatusEl.textContent = `Editing registered ${user.role} card`;
      regPhotoPreviewEl.src = getProfilePhotoSrc(user.photo);
      setActiveTab('registerTab');
    }

    function setDepartmentValue(value) {
      const departmentEl = document.getElementById('regDepartment');
      const department = String(value || '').trim();
      if (!departmentEl) return;
      if (department && !Array.from(departmentEl.options).some(option => option.value === department)) {
        const option = document.createElement('option');
        option.value = department;
        option.textContent = department;
        departmentEl.appendChild(option);
      }
      departmentEl.value = department;
    }

    function updateRoleFields(role) {
      if (!isMasterAdmin && !['visitor', 'lgu'].includes(role)) {
        role = 'visitor';
        document.getElementById('regRole').value = role;
      }
      const roles = ['student', 'faculty', 'staff', 'visitor', 'lgu', 'admin'];
      roles.forEach(item => {
        document.querySelectorAll(`.role-${item}`).forEach(el => {
          el.classList.add('hidden');
        });
      });
      document.querySelectorAll(`.role-${role}`).forEach(el => {
        el.classList.remove('hidden');
      });
      regStudentIdEl.required = role === 'student';
      document.getElementById('regSection').required = role === 'student';
      regFacultyIdEl.required = role === 'faculty';
      regStaffIdEl.required = role === 'staff';
    }

    async function loadUserDetails(uid, showEdit = false) {
      if (!uid) {
        return;
      }
      try {
        const res = await fetch(`../api/users/get_user.php?uid=${encodeURIComponent(uid)}`);
        const data = await res.json();
        if (data.ok && data.data) {
          if (showEdit) {
            showEditFormFromUser(data.data);
          } else {
            showRegistered(data.data);
          }
        } else {
          showUnregistered(uid, '');
        }
      } catch (err) {
        showUnregistered(uid, '');
      }
    }

    async function loadUsers() {
      if (!personalUserSelectEl || !personalUserLogsEl) {
        return;
      }
      try {
        const adminUid = getPersonalAdminFilterValue();
        const usersUrl = new URL('../api/users/get_users.php', window.location.href);
        if (adminUid) usersUrl.searchParams.set('admin_uid', adminUid);

        const adminUsersUrl = new URL('../api/admin/get_admin_users.php', window.location.href);
        if (adminUid) adminUsersUrl.searchParams.set('admin_uid', adminUid);

        const [usersRes, adminUsersRes] = await Promise.all([
          fetch(usersUrl.toString()),
          fetch(adminUsersUrl.toString())
        ]);

        if (!usersRes.ok || !adminUsersRes.ok) {
          throw new Error('Failed to load user lists');
        }

        const data = await usersRes.json();
        const adminUsersData = await adminUsersRes.json();
        if (!data.ok) {
          return;
        }

        adminTagsByUid = {};
        if (adminUsersData.ok && Array.isArray(adminUsersData.data)) {
          adminUsersData.data.forEach(row => {
            if (!row.uid) {
              return;
            }
            if (!adminTagsByUid[row.uid]) {
              adminTagsByUid[row.uid] = new Set();
            }
            const adminLabel = row.admin_name ? row.admin_name : (row.admin_uid ? row.admin_uid : '');
            if (adminLabel) {
              adminTagsByUid[row.uid].add(adminLabel);
            }
          });
        }

        personalUserSelectEl.innerHTML = '';
        data.data.forEach(user => {
          let idLabel = '';
          if (user.role === 'student' && user.student_id) {
            idLabel = user.student_id;
          } else if (user.role === 'faculty' && user.faculty_id) {
            idLabel = user.faculty_id;
          } else if (user.role === 'staff' && user.staff_id) {
            idLabel = user.staff_id;
          } else if (['visitor', 'lgu'].includes(user.role) && user.purpose) {
            idLabel = user.purpose;
          }
          let label = idLabel ? `${user.name} (${idLabel})` : user.name;
          if (adminTagsByUid[user.uid]) {
            const tags = Array.from(adminTagsByUid[user.uid]);
            if (tags.length > 0) {
              label += ` â€” ${tags.join(' Â· ')}`;
            }
          }
          const option = document.createElement('option');
          option.value = user.uid;
          option.textContent = label;
          personalUserSelectEl.appendChild(option);
        });
        if (data.data.length > 0) {
          loadUserLogs(personalUserSelectEl.value);
        } else {
          personalUserLogsEl.innerHTML = '<tr><td colspan="3">No registered people</td></tr>';
          renderUserAdminTags([]);
        }
      } catch (err) {
        personalUserLogsEl.innerHTML = '<tr><td colspan="3">Unable to load users</td></tr>';
        renderUserAdminTags([]);
      }
    }

    async function loadUserLogs(uid) {
      if (!personalUserLogsEl) {
        return;
      }
      if (!uid) {
        return;
      }
      try {
        const adminUid = getPersonalAdminFilterValue();
        const url = new URL('../api/users/get_personal_activity.php', window.location.href);
        url.searchParams.set('uid', uid);
        url.searchParams.set('limit', '50');
        if (adminUid) {
          url.searchParams.set('admin_uid', adminUid);
        }
        const res = await fetch(url.toString());
        if (!res.ok) {
          personalUserLogsEl.innerHTML = '<tr><td colspan="4">Server error</td></tr>';
          console.error('get_personal_activity.php returned HTTP', res.status, await res.text());
          renderUserAdminTags([]);
          return;
        }
        let data;
        try {
          data = await res.json();
        } catch (e) {
          personalUserLogsEl.innerHTML = '<tr><td colspan="4">Invalid server response</td></tr>';
          console.error('Failed to parse JSON from get_personal_activity.php:', e, await res.text());
          renderUserAdminTags([]);
          return;
        }
        if (!data.ok) {
          personalUserLogsEl.innerHTML = '<tr><td colspan="4">No logs found</td></tr>';
          renderUserAdminTags([]);
          return;
        }
        if (data.data.length === 0) {
          personalUserLogsEl.innerHTML = '<tr><td colspan="4">No logs found</td></tr>';
          renderUserAdminTags([]);
          return;
        }
        let html = '';
        const adminSet = new Set();
        data.data.forEach(row => {
          const adminDisplay = row.admin_name ? row.admin_name : (row.admin_uid ? row.admin_uid : '');
          if (adminDisplay) {
            adminSet.add(adminDisplay);
          }
          html += `<tr>
            <td>${row.id}</td>
            <td>${row.direction}</td>
            <td>${adminDisplay}</td>
            <td>${row.created_at}</td>
          </tr>`;
        });
        personalUserLogsEl.innerHTML = html;
        renderUserAdminTags(Array.from(adminSet));
      } catch (err) {
        personalUserLogsEl.innerHTML = '<tr><td colspan="4">Unable to load logs</td></tr>';
        renderUserAdminTags([]);
      }
    }

    function hideIdCard() {
      idCardRequestToken += 1;
      if (idCardDisplayEl) {
        idCardDisplayEl.classList.add('hidden');
        idCardDisplayEl.querySelector('.id-card').classList.remove('highlight');
      }
      if (idCardPlaceholderEl) {
        idCardPlaceholderEl.classList.remove('hidden');
      }
    }

    async function showIdCardForUser(uid) {
      if (!idCardDisplayEl || !idCardPlaceholderEl) return;

      const requestToken = ++idCardRequestToken;
      const scannedUid = normalizeScanUid(uid);
      try {
        const res = await fetch(`../api/users/get_user.php?uid=${encodeURIComponent(uid)}`);
        const data = await res.json();

        if (requestToken !== idCardRequestToken) {
          return;
        }

        if (data.ok && data.data && normalizeScanUid(data.data.uid) === scannedUid) {
          const user = data.data;
          if (idCardTemplateEl) {
            idCardTemplateEl.src = user.role === 'student'
              ? '../image/idcardtem.png'
              : '../image/idcardnotstudent.png';
          }
          
          // Clear cached src first to force re-fetch of new photo
          idCardPhotoEl.src = '';
          idCardPhotoEl.src = getProfilePhotoSrc(user.photo);
          
          idCardNameEl.textContent = (user.name || 'Unknown').toUpperCase();
          if (idCardDepartmentEl) {
            idCardDepartmentEl.textContent = user.department || (user.role === 'student' ? user.course || '' : '');
          }
          if (idCardRoleEl) {
            idCardRoleEl.textContent = String(user.role || 'unknown').replace(/[_-]+/g, ' ').toUpperCase();
          }

          let idString = '';
          if (user.role === 'student') idString = `ID NO.: ${user.student_id || 'N/A'}`;
          else if (user.role === 'faculty') idString = `ID NO.: ${user.faculty_id || 'N/A'}`;
          else if (user.role === 'staff') idString = `ID NO.: ${user.staff_id || 'N/A'}`;
          idCardNumberEl.textContent = idString;
          const schoolYear = user.role === 'student' ? String(user.school_year || '').trim() : '';
          const section = user.role === 'student' ? String(user.section || '').trim() : '';
          const yearAndSection = [schoolYear, section].filter(Boolean).join('-');
          idCardSectionEl.textContent = yearAndSection ? `Yr&sec: ${yearAndSection}` : '';
          idCardSectionEl.classList.toggle('hidden', user.role !== 'student' || !yearAndSection);

          idCardPlaceholderEl.classList.add('hidden');
          idCardDisplayEl.classList.remove('hidden');
          const cardEl = idCardDisplayEl.querySelector('.id-card');
          cardEl.classList.add('highlight');

          cardEl.classList.remove('id-card-popup');
          void cardEl.offsetWidth;
          cardEl.classList.add('id-card-popup');
          cardEl.addEventListener('animationend', () => {
            cardEl.classList.remove('id-card-popup');
          }, { once: true });

          // TEMPORARY: disable auto-hide for layout editing
          // if (idCardTimeout) clearTimeout(idCardTimeout);
          // setTimeout(() => cardEl.classList.remove('highlight'), 4000);
          // idCardTimeout = setTimeout(hideIdCard, 12000);
        } else if (requestToken === idCardRequestToken) {
          // TEMPORARY: disable auto-hide for layout editing
          // hideIdCard();
        }
      } catch (err) {
        if (requestToken !== idCardRequestToken) {
          return;
        }
        console.error("Failed to fetch user for ID card", err);
        // TEMPORARY: disable auto-hide for layout editing
        // hideIdCard();
      }
    }

    function normalizeScanUid(uid) {
      return String(uid || '').replace(/[^0-9a-f]/gi, '').toUpperCase();
    }

    function closeUserProfile() {
      if (!userProfileModalEl) {
        return;
      }
      profileRequestToken += 1;
      userProfileModalEl.classList.add('hidden');
    }

    function getProfilePhotoSrc(photo) {
      if (!photo || !/^[A-Za-z0-9_\-\.]+\.(jpg|jpeg|png|gif|webp)$/i.test(photo)) {
        return '../image/nophoto_s.png?t=' + Date.now();
      }
      return '../uploads/' + encodeURIComponent(photo) + '?t=' + Date.now();
    }

    function renderProfileDetails(user) {
      if (!profileDetailsEl) {
        return;
      }
      const role = String(user.role || 'unknown').toLowerCase();
      const details = [
        ['UID', user.uid],
        ['Name', user.name],
        ['Role', role],
      ];
      if (role === 'student') {
        details.push(['Student ID', user.student_id]);
        details.push(['Department', user.department || user.course]);
        details.push(['School Year', user.school_year]);
        details.push(['Section', user.section]);
      } else if (role === 'faculty') {
        details.push(['Faculty ID', user.faculty_id]);
        details.push(['Department', user.department]);
      } else if (role === 'staff') {
        details.push(['Staff ID', user.staff_id]);
        details.push(['Department', user.department]);
      } else if (role === 'visitor' || role === 'lgu') {
        details.push(['Purpose', user.purpose]);
        details.push(['Valid Until', user.valid_until]);
      }
      details.push(['Phone', user.phone]);
      details.push(['Email', user.email]);
      details.push(['Notes', user.notes]);

      profileDetailsEl.innerHTML = '';
      details.forEach(([label, value]) => {
        if (!value) {
          return;
        }
        const item = document.createElement('div');
        item.className = 'profile-detail';
        const labelEl = document.createElement('span');
        labelEl.textContent = label;
        const valueEl = document.createElement('strong');
        valueEl.textContent = value;
        item.appendChild(labelEl);
        item.appendChild(valueEl);
        profileDetailsEl.appendChild(item);
      });
    }

    function renderProfileActivityChart(historyRows) {
      if (!profileActivityChartEl || typeof Chart === 'undefined') {
        return;
      }
      if (profileActivityChart) {
        profileActivityChart.destroy();
        profileActivityChart = null;
      }

      const byDate = {};
      historyRows.forEach(row => {
        const date = String(row.created_at || '').slice(0, 10);
        if (!date) return;
        if (!byDate[date]) byDate[date] = { in: 0, out: 0, suspicious: 0 };
        const direction = String(row.direction || '').toUpperCase();
        if (direction === 'IN') byDate[date].in += 1;
        if (direction === 'OUT') byDate[date].out += 1;
        if (row.suspicious == 1) byDate[date].suspicious += 1;
      });

      const labels = Object.keys(byDate).sort();
      profileActivityChart = new Chart(profileActivityChartEl, {
        type: 'line',
        data: {
          labels,
          datasets: [
            { label: 'IN', data: labels.map(date => byDate[date].in), borderColor: '#2563eb', backgroundColor: 'rgba(37, 99, 235, 0.12)', tension: 0.3, fill: false },
            { label: 'OUT', data: labels.map(date => byDate[date].out), borderColor: '#dc2626', backgroundColor: 'rgba(220, 38, 38, 0.12)', tension: 0.3, fill: false },
            { label: 'Suspicious', data: labels.map(date => byDate[date].suspicious), borderColor: '#d97706', backgroundColor: 'rgba(217, 119, 6, 0.12)', tension: 0.3, fill: false }
          ]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          interaction: { mode: 'index', intersect: false },
          scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
          plugins: { legend: { position: 'bottom' } }
        }
      });
      if (profileActivitySummaryEl) {
        profileActivitySummaryEl.textContent = labels.length ? `${labels.length} active days` : 'No activity in range';
      }
    }

    function renderProfileHistory(rows, historyError = false) {
      if (!profileHistoryRowsEl) {
        return;
      }
      const historyRows = Array.isArray(rows) ? rows : [];
      renderProfileActivityChart(historyRows);
      if (profileHistoryCountEl) {
        profileHistoryCountEl.textContent = historyError ? 'History unavailable' : `${formatCount(historyRows.length)} scans`;
      }

      profileHistoryRowsEl.innerHTML = '';
      if (historyRows.length === 0) {
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = 5;
        cell.textContent = historyError ? 'Unable to load scan history' : 'No scan history found';
        row.appendChild(cell);
        profileHistoryRowsEl.appendChild(row);
        return;
      }

      historyRows.forEach(row => {
        const tr = document.createElement('tr');
        const idCell = document.createElement('td');
        idCell.textContent = row.id || '-';
        const directionCell = document.createElement('td');
        const direction = String(row.direction || '-').toUpperCase();
        directionCell.textContent = direction;
        directionCell.className = direction === 'IN' ? 'profile-direction-in' : direction === 'OUT' ? 'profile-direction-out' : '';
        const adminCell = document.createElement('td');
        adminCell.textContent = row.admin_name || row.admin_uid || '-';
        const statusCell = document.createElement('td');
        const status = document.createElement('span');
        status.className = row.suspicious == 1 ? 'badge danger' : 'badge info';
        status.textContent = row.suspicious == 1 ? 'Suspicious' : 'Normal';
        statusCell.appendChild(status);
        const timeCell = document.createElement('td');
        timeCell.textContent = row.created_at || '-';
        tr.appendChild(idCell);
        tr.appendChild(directionCell);
        tr.appendChild(adminCell);
        tr.appendChild(statusCell);
        tr.appendChild(timeCell);
        profileHistoryRowsEl.appendChild(tr);
      });
    }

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

    async function displayNewScan(scan) {
      const scanId = Number(scan.id);
      if (!Number.isFinite(scanId) || scanId <= lastDisplayedScanId) return;
      lastDisplayedScanId = scanId;

      if (editScanWaiting && Number(scan.id) > editScanStartId) {
        editScanWaiting = false;
        if (editScanBtnEl) {
          editScanBtnEl.textContent = 'Scan Card to Edit';
        }
        registerStatusEl.textContent = `Loading card ${scan.uid}...`;
        await loadUserDetails(scan.uid, true);
      }

      if (scan.name === 'New User' || !scan.name) {
        hideIdCard();
        setTimeout(() => showUnregistered(scan.uid, scan.created_at), 100);
      } else {
        await showIdCardForUser(scan.uid);
      }
    }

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

    async function loadStats() {
      try {
        const res = await fetch('../api/scans/get_stats.php', { cache: 'no-store' });
        if (!res.ok) return;
        const data = await res.json();
        if (!data.ok) {
          const el = document.getElementById('suspiciousRows');
          if (el) el.innerHTML = '<tr><td colspan="7">Error loading suspicious scans</td></tr>';
          console.error('loadSuspicious: API error: ' + (data.error || 'unknown'));
          return;
        }
        setStats(data.stats);
      } catch (err) {
        // ignore — stats will retry on next cycle
      }
    }

    async function loadScans(refreshAll = false) {
      const requestVersion = refreshAll ? ++scanListRequestVersion : scanListRequestVersion;
      const adminUid = getAdminFilterValue();
      const sinceId = refreshAll ? 0 : lastScanTableId;
      try {
        const url = new URL('../api/scans/get_scans.php', window.location.href);
        url.searchParams.set('limit', '30');
        url.searchParams.set('since_id', sinceId);
        if (adminUid) url.searchParams.set('admin_uid', adminUid);
        const res = await fetch(url.toString());
        if (requestVersion !== scanListRequestVersion) return;
        if (!res.ok) {
          statusEl.textContent = `Server error ${res.status}`;
          console.error('get_scans.php returned HTTP', res.status, await res.text());
          return;
        }
        let data;
        try {
          data = await res.json();
        } catch (e) {
          statusEl.textContent = 'Invalid response from server';
          console.error('Failed to parse JSON from get_scans.php:', e, await res.text());
          return;
        }
        if (requestVersion !== scanListRequestVersion) return;
        if (!data.ok) {
          statusEl.textContent = 'Error loading data';
          console.error('get_scans.php responded with ok=false', data);
          return;
        }

        let newHtml = '';
        let newestScan = null;
        data.data.forEach(row => {
          const name = row.name ? row.name : 'Unknown';
          const dir = row.direction ? row.direction : '-';
          if (!refreshAll && lastScanTableId > 0 && Number(row.id) > lastScanTableId && !newestScan) {
            newestScan = row;
          }
          const uid = row.uid || '';
          const createdAt = row.created_at || '';
          const adminDisplay = row.admin_name ? row.admin_name : (row.admin_uid ? row.admin_uid : '');
          const deptDisplay = row.department ? row.department : '';
          const roleClass = row.role === 'admin' && row.admin_role === 'master'
            ? 'scan-role-master'
            : `scan-role-${String(row.role || 'unknown').toLowerCase()}`;
          const rowClasses = [roleClass];
          if (row.suspicious == 1) rowClasses.push('suspicious-row');
          const trClass = `class="${rowClasses.join(' ')}"`;
          const profileAttribute = name !== 'New User' && uid ? ` data-profile-uid="${escapeHtml(uid)}"` : '';
          let userDisplay = name === 'New User'
            ? `<button type="button" class="scan-register-btn" data-register-uid="${escapeHtml(uid)}" data-register-time="${escapeHtml(createdAt)}">Register</button>`
            : `<button type="button" class="scan-user-btn"${profileAttribute} title="View profile and history" aria-label="View ${escapeHtml(name)} profile">${escapeHtml(name)}</button>`;
          const isSuspicious = Number(row.suspicious) === 1;
          const isHandled = Number(row.resolved) === 1;
          const resolutionNote = String(row.resolution_note || '').trim();
          let reviewDisplay = '<span class="scan-review-empty">—</span>';
          if (isSuspicious) {
            const reviewStatus = isHandled ? 'Handled' : 'Needs review';
            const statusClass = isHandled ? 'handled' : 'pending';
            reviewDisplay = `<button type="button" class="scan-review-link ${statusClass}" data-suspicious-scan-id="${escapeHtml(row.id)}" aria-label="Open suspicious scan ${escapeHtml(row.id)} details">${reviewStatus}</button>`;
            if (resolutionNote) {
              reviewDisplay += `<span class="scan-review-note" title="${escapeHtml(resolutionNote)}">${escapeHtml(resolutionNote)}</span>`;
            }
          }

          // add data attributes so we can target the newest scan row for animation
          newHtml += `<tr ${trClass}${profileAttribute} data-scan-id="${escapeHtml(row.id)}" data-direction="${escapeHtml(dir)}">
            <td>${userDisplay}</td>
            <td>${escapeHtml(dir)}</td>
            <td>${escapeHtml(deptDisplay)}</td>
            <td>${escapeHtml(adminDisplay)}</td>
            <td>${escapeHtml(createdAt)}</td>
            <td class="scan-review-cell">${reviewDisplay}</td>
          </tr>`;
        });

        if (data.data.length === 0) {
          newHtml = '<tr><td class="scan-empty" colspan="6">No scans found</td></tr>';
        }

        let hasNewData = false;
        if (data.data.length > 0) {
          const maxId = Math.max(...data.data.map(r => Number(r.id) || 0));
          if (maxId > lastScanId) {
            lastScanId = maxId;
          }
          if (maxId > lastScanTableId) {
            lastScanTableId = maxId;
            hasNewData = true;
          }
        }
        lastScanTableId = Math.max(lastScanTableId, lastScanId);

        const isFirstLoad = rowsEl.getAttribute('data-loaded') === '0';

        // Keep the recent history visible while adding only newly returned scans.
        if (isFirstLoad || hasNewData || refreshAll) {
          // Fade out before replacing
          rowsEl.style.opacity = '0';
          await new Promise(r => setTimeout(r, 150));

          if (isFirstLoad || refreshAll) {
            rowsEl.innerHTML = newHtml;
          } else {
            const incomingRowsContainer = document.createElement('tbody');
            incomingRowsContainer.innerHTML = newHtml;
            const existingIds = new Set(
              Array.from(rowsEl.querySelectorAll('tr[data-scan-id]'), row => row.dataset.scanId)
            );
            rowsEl.querySelectorAll('tr:not([data-scan-id])').forEach(row => row.remove());
            Array.from(incomingRowsContainer.querySelectorAll('tr[data-scan-id]')).reverse().forEach(row => {
              if (existingIds.has(row.dataset.scanId)) return;
              rowsEl.insertBefore(row, rowsEl.firstChild);
              existingIds.add(row.dataset.scanId);
            });
            while (rowsEl.querySelectorAll('tr[data-scan-id]').length > 30) {
              rowsEl.lastElementChild.remove();
            }
          }
          rowsEl.setAttribute('data-loaded', '1');

          // Fade in new content
          rowsEl.style.opacity = '1';
        }

        statusEl.textContent = `Last update: ${new Date().toLocaleTimeString()}`;

        // highlight the newest scan row with a glow animation
        if (newestScan) {
          await displayNewScan(newestScan);

          // animate the corresponding table row after DOM update
          setTimeout(() => {
            try {
              const selector = `tr[data-scan-id="${newestScan.id}"]`;
              const el = rowsEl.querySelector(selector);
              if (el) {
                const dir = (newestScan.direction || '').toLowerCase();
                const cls = dir === 'in' ? 'scan-highlight-in' : 'scan-highlight-out';
                el.classList.add(cls);
                // ensure the row is visible in the panel
                el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                el.addEventListener('animationend', () => el.classList.remove(cls), { once: true });
              }
            } catch (e) {
              // ignore
            }
          }, 80);
        }
      } catch (err) {
        statusEl.textContent = 'Network error';
      }
    }
    async function loadAdmins() {
      if (!adminFilterEl && !dailyAdminFilterEl) return;
      try {
        const res = await fetch('../api/admin/get_admins.php');
        if (!res.ok) {
          if (dailyAdminFilterEl) {
            dailyAdminFilterEl.innerHTML = '<option value="">Unable to load admins</option>';
            dailyAdminFilterEl.disabled = true;
          }
          console.error('loadAdmins: HTTP ' + res.status);
          return;
        }
        const data = await res.json();
        if (!data.ok) {
          if (dailyAdminFilterEl) {
            dailyAdminFilterEl.innerHTML = '<option value="">Unable to load admins</option>';
            dailyAdminFilterEl.disabled = true;
          }
          console.error('loadAdmins: API error: ' + (data.error || 'unknown'));
          return;
        }
        const currentValue = adminFilterEl ? adminFilterEl.value : '';
        const currentDailyValue = dailyAdminFilterEl ? dailyAdminFilterEl.value : '';

        if (adminFilterEl) {
          adminFilterEl.innerHTML = '<option value="">All Admins</option>';
        }
        if (dailyAdminFilterEl) {
          dailyAdminFilterEl.innerHTML = '<option value="">Select an admin</option>';
          dailyAdminFilterEl.disabled = false;
        }

        data.data.forEach(a => {
          if (adminFilterEl) {
            const opt = document.createElement('option');
            opt.value = a.uid;
            opt.textContent = a.name;
            adminFilterEl.appendChild(opt);
          }
          if (dailyAdminFilterEl) {
            const optDaily = document.createElement('option');
            optDaily.value = a.uid;
            optDaily.textContent = a.name;
            dailyAdminFilterEl.appendChild(optDaily);
          }
        });

        if (currentValue) {
          syncAdminFilters(currentValue);
        }
        if (dailyAdminFilterEl) {
          const preferredValues = [currentDailyValue, currentValue, dailyAdminFilterEl.dataset.defaultUid];
          const preferredDailyValue = preferredValues.find(value =>
            value && Array.from(dailyAdminFilterEl.options).some(option => option.value === value)
          );
          dailyAdminFilterEl.value = preferredDailyValue || '';
        }
        refreshDailyPreview();
      } catch (err) {
        if (dailyAdminFilterEl) {
          dailyAdminFilterEl.innerHTML = '<option value="">Unable to load admins</option>';
          dailyAdminFilterEl.disabled = true;
        }
        console.error('loadAdmins error:', err);
      }
    }

    async function loadSuspicious() {
      try {
        const adminUid = getReportAdminFilterValue();
        const url = new URL('../api/scans/get_suspicious.php', window.location.href);
        url.searchParams.set('all', '1');
        if (adminUid) url.searchParams.set('admin_uid', adminUid);
        const res = await fetch(url.toString());
        if (!res.ok) {
          const el = document.getElementById('suspiciousRows');
          if (el) el.innerHTML = '<tr><td colspan="8">Error loading suspicious scans</td></tr>';
          console.error('loadSuspicious: HTTP ' + res.status);
          return;
        }
        const data = await res.json();
        if (!data.ok) {
          const el = document.getElementById('suspiciousRows');
          if (el) el.innerHTML = '<tr><td colspan="8">Error loading suspicious scans</td></tr>';
          console.error('loadSuspicious: API error: ' + (data.error || 'unknown'));
          return;
        }
        if (suspiciousCountEl) {
          const pendingCount = data.data.filter(row => Number(row.resolved) !== 1).length;
          suspiciousCountEl.textContent = pendingCount;
          if (suspiciousMetaEl) {
            suspiciousMetaEl.textContent = pendingCount > 0 ? 'Needs review' : 'All clear';
          }
        }
        const el = document.getElementById('suspiciousRows');
        if (!el) return;
        if (data.data.length === 0) {
          el.innerHTML = '<tr><td colspan="8">No suspicious activity</td></tr>';
          return;
        }
        const groupsByUid = new Map();
        data.data.forEach(row => {
          const uid = String(row.uid || '').replace(/:/g, '').toUpperCase();
          const key = uid || `scan-${row.id}`;
          if (!groupsByUid.has(key)) {
            groupsByUid.set(key, {
              name: row.name || 'Unknown',
              role: row.role || 'unknown',
              uid: row.uid || '',
              rows: []
            });
          }
          groupsByUid.get(key).rows.push(row);
        });
        const groups = Array.from(groupsByUid.values());
        groups.forEach(group => group.rows.sort((a, b) => Number(b.id) - Number(a.id)));
        groups.sort((a, b) => Number(b.rows[0].id) - Number(a.rows[0].id));
        el.innerHTML = groups.map(group => {
          const role = group.role.charAt(0).toUpperCase() + group.role.slice(1);
          const pendingCount = group.rows.filter(row => Number(row.resolved) !== 1).length;
          const scanRows = group.rows.map(row => {
            const resolved = Number(row.resolved) === 1;
            const adminDisplay = row.admin_name || row.admin_uid || '-';
            const direction = row.direction || '-';
            return `<div class="suspicious-event">
              <div class="suspicious-event-main">
                <div class="suspicious-event-heading">
                  <span class="suspicious-direction">${escapeHtml(direction)}</span>
                  <strong>${escapeHtml(row.created_at || '-')}</strong>
                </div>
                <span class="suspicious-event-previous">Previous: ${escapeHtml(row.prev_created_at || '-')} · Scan #${escapeHtml(row.id)}</span>
              </div>
              <div class="suspicious-event-actions">
                <span class="suspicious-event-admin">${escapeHtml(adminDisplay)}</span>
                <span class="suspicious-status-badge ${resolved ? 'resolved' : 'pending'}">${resolved ? 'Handled' : 'Pending'}</span>
                <button type="button" class="btn secondary compact suspicious-person-link" data-scan-id="${escapeHtml(row.id)}">Details</button>
              </div>
            </div>`;
          }).join('');
          return `<tr><td>
            <details class="suspicious-person-card">
              <summary class="suspicious-person-header">
                <div class="suspicious-person-identity">
                  <span class="suspicious-person-name">${escapeHtml(group.name)}</span>
                  <div class="suspicious-person-meta">
                    <span class="role-badge role-${escapeHtml(group.role.toLowerCase())}">${escapeHtml(role)}</span>
                    <span>UID: ${escapeHtml(group.uid || '-')}</span>
                  </div>
                </div>
                <div class="suspicious-person-count">
                  <strong>${group.rows.length}</strong>
                  <span>Suspicious scans</span>
                  <small>${pendingCount} pending</small>
                </div>
                <span class="suspicious-person-toggle" aria-hidden="true"></span>
              </summary>
              <div class="suspicious-event-list">${scanRows}</div>
            </details>
          </td></tr>`;
        }).join('');
        el.querySelectorAll('.suspicious-person-link').forEach(button => {
          button.addEventListener('click', () => {
            const scanId = button.dataset.scanId;
            if (scanId) openSuspiciousProfile(scanId);
          });
        });
      } catch (err) {
        const el = document.getElementById('suspiciousRows');
        if (el) el.innerHTML = '<tr><td colspan="8">Error loading suspicious scans</td></tr>';
        console.error('loadSuspicious error:', err);
      }
    }

    async function openSuspiciousProfile(scanId) {
      if (!suspiciousProfileModalEl) return;
      try {
        const res = await fetch(`../api/scans/get_suspicious_detail.php?id=${scanId}`, { cache: 'no-store' });
        if (!res.ok) {
          throw new Error(`Scan detail request failed (HTTP ${res.status})`);
        }
        const data = await res.json();
        if (!data.ok || !data.data) {
          if (suspiciousProfileStatusMsgEl) suspiciousProfileStatusMsgEl.textContent = 'Unable to load scan details';
          return;
        }
        const row = data.data;
        const profile = row.profile || {};
        const history = Array.isArray(row.history) ? row.history : [];
        // Populate modal fields
        const nameEl = document.getElementById('suspiciousProfileName');
        const roleEl = document.getElementById('suspiciousProfileRole');
        const uidEl = document.getElementById('suspiciousProfileUid');
        const avatarEl = document.getElementById('suspiciousProfileAvatar');
        const dirEl = document.getElementById('suspiciousProfileDirection');
        const timeEl = document.getElementById('suspiciousProfileTime');
        const prevEl = document.getElementById('suspiciousProfilePrevTime');
        const adminEl = document.getElementById('suspiciousProfileAdmin');
        const issueEl = document.getElementById('suspiciousProfileIssue');
        const statusEl = document.getElementById('suspiciousProfileStatus');
        const resolveBtn = document.getElementById('suspiciousResolveBtn');
        const statusMsgEl = document.getElementById('suspiciousProfileStatusMsg');

        const role = String(row.role || 'unknown');
        const roleLabel = role.charAt(0).toUpperCase() + role.slice(1);
        const initials = row.name ? row.name.split(' ').map(p => p[0]).join('').substring(0, 2).toUpperCase() : '?';

        if (nameEl) nameEl.textContent = row.name || 'Unknown';
        if (roleEl) { roleEl.textContent = roleLabel; roleEl.className = 'profile-badge role-' + role; }
        if (uidEl) uidEl.textContent = row.uid || '-';
        if (suspiciousProfileInitialsEl) suspiciousProfileInitialsEl.textContent = initials;
        if (suspiciousProfilePhotoEl) {
          if (profile.photo) {
            suspiciousProfilePhotoEl.classList.remove('hidden');
            if (suspiciousProfileInitialsEl) suspiciousProfileInitialsEl.classList.add('hidden');
            suspiciousProfilePhotoEl.src = getProfilePhotoSrc(profile.photo);
          } else {
            suspiciousProfilePhotoEl.classList.add('hidden');
            if (suspiciousProfileInitialsEl) suspiciousProfileInitialsEl.classList.remove('hidden');
          }
        } else if (avatarEl) {
          avatarEl.textContent = initials;
        }
        const contactEl = document.getElementById('suspiciousProfileContact');
        const emailEl = document.getElementById('suspiciousProfileEmail');
        const identifierEl = document.getElementById('suspiciousProfileIdentifier');
        const departmentEl = document.getElementById('suspiciousProfileDepartment');
        if (contactEl) {
          contactEl.innerHTML = profile.phone
            ? `<a href="tel:${escapeHtml(profile.phone)}">${escapeHtml(profile.phone)}</a>`
            : '-';
        }
        if (emailEl) {
          emailEl.innerHTML = profile.email
            ? `<a href="mailto:${escapeHtml(profile.email)}">${escapeHtml(profile.email)}</a>`
            : '-';
        }
        const identifier = profile.student_id || profile.faculty_id || profile.staff_id || profile.purpose || '-';
        if (identifierEl) identifierEl.textContent = identifier;
        if (departmentEl) departmentEl.textContent = profile.course || profile.department || profile.section || '-';
        if (dirEl) dirEl.textContent = row.direction || '-';
        if (timeEl) timeEl.textContent = row.created_at || '-';
        if (prevEl) prevEl.textContent = row.prev_created_at || 'N/A';
        if (adminEl) adminEl.textContent = row.admin_name || row.admin_uid || '-';
        if (issueEl) {
          const dir = String(row.direction || '').toUpperCase();
          issueEl.textContent = dir === 'IN' ? 'Consecutive IN (no matching OUT)' : 'Consecutive OUT (no matching IN)';
        }
        if (statusEl) {
          statusEl.textContent = row.resolved == 1 ? 'Handled' : 'Pending review';
          statusEl.className = 'detail-value status-badge ' + (row.resolved == 1 ? 'resolved' : 'pending');
        }
        if (resolveBtn) {
          resolveBtn.disabled = row.resolved == 1;
          resolveBtn.textContent = row.resolved == 1 ? 'Already Handled' : 'Mark as Handled';
          resolveBtn.dataset.scanId = row.id;
        }
        const historyEl = document.getElementById('suspiciousProfileHistory');
        if (historyEl) {
          if (history.length === 0) {
            historyEl.innerHTML = '<tr><td colspan="7">No suspicious records found</td></tr>';
          } else {
            historyEl.innerHTML = history.map(record => {
              const handled = Number(record.resolved) === 1;
              const resolutionNote = record.resolution_note
                ? escapeHtml(record.resolution_note).replace(/\r?\n/g, '<br>')
                : handled ? 'No note recorded' : '-';
              const action = handled
                ? `<span class="suspicious-status-badge resolved">Handled${record.resolved_at ? ` · ${escapeHtml(record.resolved_at)}` : ''}</span>`
                : `<button type="button" class="btn secondary compact suspicious-handle-btn" data-scan-id="${escapeHtml(record.id)}">Mark handled</button>`;
              return `<tr>
                <td>${escapeHtml(record.id)}</td>
                <td>${escapeHtml(record.direction || '-')}</td>
                <td>${escapeHtml(record.created_at || '-')}</td>
                <td>${escapeHtml(record.prev_created_at || '-')}</td>
                <td>${escapeHtml(record.admin_name || record.admin_uid || '-')}</td>
                <td class="suspicious-resolution-note">${handled ? resolutionNote : '-'}</td>
                <td>${action}</td>
              </tr>`;
            }).join('');
            historyEl.querySelectorAll('.suspicious-handle-btn').forEach(button => {
              button.addEventListener('click', () => resolveSuspiciousScan(button.dataset.scanId));
            });
          }
        }
        if (statusMsgEl) statusMsgEl.textContent = '';

        suspiciousProfileModalEl.classList.remove('hidden');
      } catch (err) {
        console.error('Failed to open suspicious profile:', err);
        if (suspiciousProfileStatusMsgEl) {
          suspiciousProfileStatusMsgEl.textContent = err instanceof Error ? err.message : 'Error loading scan details';
        }
      }
    }

    function closeSuspiciousProfile() {
      if (!suspiciousProfileModalEl) return;
      if (suspiciousResolutionModalEl && !suspiciousResolutionModalEl.classList.contains('hidden')) {
        closeSuspiciousResolutionModal(false);
      }
      suspiciousProfileModalEl.classList.add('hidden');
      suspiciousProfileModalEl.removeAttribute('aria-hidden');
      if (suspiciousProfileStatusMsgEl) suspiciousProfileStatusMsgEl.textContent = '';
    }

    function openSuspiciousResolutionModal(scanId) {
      if (!suspiciousResolutionModalEl || !suspiciousResolutionNoteEl || !scanId) return;
      suspiciousResolutionTriggerEl = document.activeElement;
      suspiciousResolutionModalEl.dataset.scanId = String(scanId);
      suspiciousResolutionNoteEl.value = '';
      if (suspiciousResolutionCountEl) suspiciousResolutionCountEl.textContent = '0';
      if (suspiciousResolutionStatusEl) suspiciousResolutionStatusEl.textContent = '';
      if (suspiciousProfileModalEl) suspiciousProfileModalEl.setAttribute('aria-hidden', 'true');
      suspiciousResolutionModalEl.classList.remove('hidden');
      suspiciousResolutionNoteEl.focus();
    }

    function closeSuspiciousResolutionModal(restoreFocus = true) {
      if (!suspiciousResolutionModalEl) return;
      suspiciousResolutionModalEl.classList.add('hidden');
      if (suspiciousProfileModalEl) suspiciousProfileModalEl.removeAttribute('aria-hidden');
      if (suspiciousResolutionNoteEl) suspiciousResolutionNoteEl.value = '';
      if (suspiciousResolutionCountEl) suspiciousResolutionCountEl.textContent = '0';
      if (suspiciousResolutionStatusEl) suspiciousResolutionStatusEl.textContent = '';
      const trigger = suspiciousResolutionTriggerEl;
      suspiciousResolutionTriggerEl = null;
      if (restoreFocus && trigger && document.contains(trigger) && typeof trigger.focus === 'function') {
        trigger.focus();
      }
    }

    function resolveSuspiciousScan(scanId) {
      openSuspiciousResolutionModal(scanId);
    }

    async function submitSuspiciousResolution(event) {
      event.preventDefault();
      if (!suspiciousResolutionModalEl || !suspiciousResolutionNoteEl || !suspiciousResolutionSubmitEl) return;
      const scanId = Number(suspiciousResolutionModalEl.dataset.scanId);
      const resolutionNote = suspiciousResolutionNoteEl.value.trim();
      if (!resolutionNote) {
        if (suspiciousResolutionStatusEl) suspiciousResolutionStatusEl.textContent = 'Enter a note before marking this scan handled.';
        suspiciousResolutionNoteEl.focus();
        return;
      }
      if (!scanId) {
        if (suspiciousResolutionStatusEl) suspiciousResolutionStatusEl.textContent = 'The scan record could not be identified.';
        return;
      }

      suspiciousResolutionSubmitEl.disabled = true;
      suspiciousResolutionSubmitEl.textContent = 'Saving...';
      if (suspiciousResolutionStatusEl) suspiciousResolutionStatusEl.textContent = 'Saving handling note...';
      try {
        const res = await fetch('../api/scans/resolve_suspicious.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ scan_id: scanId, resolution_note: resolutionNote })
        });
        const data = await res.json();
        if (res.ok && data.ok) {
          closeSuspiciousResolutionModal(false);
          await openSuspiciousProfile(scanId);
          if (suspiciousProfileStatusMsgEl) suspiciousProfileStatusMsgEl.textContent = 'Scan marked as handled';
          await loadSuspicious();
          loadStats();
          loadSuspiciousChart();
        } else {
          if (suspiciousResolutionStatusEl) {
            suspiciousResolutionStatusEl.textContent = data.error || 'Unable to save handling note.';
          }
        }
      } catch (err) {
        console.error('Failed to save suspicious scan handling note:', err);
        if (suspiciousResolutionStatusEl) {
          suspiciousResolutionStatusEl.textContent = 'Unable to save the note. Check your connection and try again.';
        }
      } finally {
        suspiciousResolutionSubmitEl.disabled = false;
        suspiciousResolutionSubmitEl.textContent = 'Save and mark handled';
      }
    }

    async function loadSuspiciousChart() {
      try {
        const res = await fetch('../api/scans/get_stats.php', { cache: 'no-store' });
        if (res.ok) {
          const data = await res.json();
          if (data.ok && data.stats) {
            renderSuspiciousChart(data.stats);
          }
        }
      } catch (err) {
        const el = document.getElementById('suspiciousRows');
        if (el) el.innerHTML = '<tr><td colspan="8">Error loading suspicious scans</td></tr>';
        console.error('loadSuspicious error:', err);
      }
    }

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

    async function pollAdminSignal() {
      try {
        const res = await fetch('../api/admin/get_admin_scan_signal.php?consume=1');
        const data = await res.json();
        if (!data.ok || !data.data || !data.data.uid) {
          return;
        }
        const signal = data.data;
        const signalMs = signal.ts ? signal.ts * 1000 : parseSignalTime(signal.created_at || '');
        if (Number.isFinite(signalMs) && signalMs < Date.now() - 10000) {
          return;
        }
        statusEl.textContent = `Admin scan detected: ${signal.name || signal.uid}`;
        setTimeout(() => { if (statusEl) statusEl.textContent = ''; }, 4000);
        loadScans();
        if (signal.edit_mode && registerMode === 'edit' && editScanWaiting) {
          editScanWaiting = false;
          if (editScanBtnEl) {
            editScanBtnEl.textContent = 'Scan Card to Edit';
          }
          loadUserDetails(signal.uid, true);
        }
      } catch (err) {
        const el = document.getElementById('suspiciousRows');
        if (el) el.innerHTML = '<tr><td colspan="7">Error loading suspicious scans</td></tr>';
        console.error('loadSuspicious error:', err);
      }
    }

    const navControls = document.querySelectorAll('[data-tab], [data-action], [data-href]');
    navControls.forEach(btn => {
      btn.addEventListener('click', () => {
        if (btn.dataset.href) {
          window.location.href = btn.dataset.href;
          return;
        }
        if (btn.dataset.action === 'scanLog') {
          focusScanLogPanel();
          return;
        }
        if (btn.dataset.tab) {
          setActiveTab(btn.dataset.tab);
        }
      });
    });

    if (rowsEl) {
      rowsEl.addEventListener('click', (event) => {
        const suspiciousButton = event.target.closest('[data-suspicious-scan-id]');
        if (suspiciousButton) {
          openSuspiciousProfile(suspiciousButton.dataset.suspiciousScanId);
          return;
        }
        const profileButton = event.target.closest('[data-profile-uid]');
        if (profileButton) {
          openUserProfile(profileButton.dataset.profileUid);
          return;
        }
        const registerButton = event.target.closest('[data-register-uid]');
        if (registerButton) {
          openRegister(registerButton.dataset.registerUid, registerButton.dataset.registerTime);
        }
      });
    }

    document.querySelectorAll('[data-close-profile]').forEach(el => {
      el.addEventListener('click', closeUserProfile);
    });
    if (profileHistoryApplyBtnEl) {
      profileHistoryApplyBtnEl.addEventListener('click', () => {
        const fromDate = profileHistoryFromEl ? profileHistoryFromEl.value : '';
        const toDate = profileHistoryToEl ? profileHistoryToEl.value : '';
        if (fromDate && toDate && fromDate > toDate) {
          if (profileHistoryCountEl) profileHistoryCountEl.textContent = 'From date must be before To date';
          return;
        }
        if (activeProfileUid) openUserProfile(activeProfileUid);
      });
    }
    if (profileHistoryClearBtnEl) {
      profileHistoryClearBtnEl.addEventListener('click', () => {
        if (profileHistoryFromEl) profileHistoryFromEl.value = '';
        if (profileHistoryToEl) profileHistoryToEl.value = '';
        if (activeProfileUid) openUserProfile(activeProfileUid);
      });
    }
    document.addEventListener('keydown', (event) => {
      if ((event.key === 'Enter' || event.key === ' ') && event.target.matches('[data-tab][role="button"]')) {
        event.preventDefault();
        setActiveTab(event.target.dataset.tab);
      }
    });

    if (personalUserSelectEl) {
      personalUserSelectEl.addEventListener('change', () => {
        loadUserLogs(personalUserSelectEl.value);
      });
    }

    if (refreshStorageBtn) {
      refreshStorageBtn.addEventListener('click', loadStorageStats);
    }
    if (historyModeEl) {
      historyModeEl.addEventListener('change', () => {
        loadCharts();
      });
    }

    registerFormEl.addEventListener('submit', async (event) => {
      event.preventDefault();
      registerStatusEl.textContent = 'Saving...';

      const formData = new FormData(registerFormEl);
      const photoFile = formData.get('photo');
      if (photoFile && photoFile.size > 0) {
        resizePhotoTo360(photoFile, function(blob) {
          if (!blob) {
            registerStatusEl.textContent = 'Unable to process the selected photo';
            return;
          }
          const resizedFile = new File([blob], 'photo.jpg', { type: 'image/jpeg' });
          formData.set('photo', resizedFile);
          submitRegistration(formData);
        });
      } else {
        formData.delete('photo');
        submitRegistration(formData);
      }
    });

    clearRegistrationFieldsEl.addEventListener('click', () => {
      const uid = regUidEl.value;
      const uidLocked = regUidEl.readOnly;
      const roleEl = document.getElementById('regRole');
      const role = roleEl.value;
      registerFormEl.reset();
      if (uidLocked) {
        regUidEl.value = uid;
        regUidEl.readOnly = true;
      }
      roleEl.value = role;
      updateRoleFields(role);
      regPhotoPreviewEl.src = '../image/nophoto_s.png';
      registerStatusEl.textContent = '';
    });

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

    document.getElementById('regRole').addEventListener('change', (event) => {
      if (!isMasterAdmin && !['visitor', 'lgu'].includes(event.target.value)) {
        event.target.value = 'visitor';
      }
      updateRoleFields(event.target.value);
    });

    if (regPhotoEl && regPhotoPreviewEl) {
      regPhotoEl.addEventListener('change', (event) => {
        const file = event.target.files[0];
        if (file) {
          resizePhotoTo360(file, function(blob) {
            if (!blob) {
              registerStatusEl.textContent = 'Unable to process the selected photo';
              regPhotoPreviewEl.src = '../image/nophoto_s.png';
              return;
            }
            const url = URL.createObjectURL(blob);
            regPhotoPreviewEl.src = url;
          });
        } else {
          regPhotoPreviewEl.src = '../image/nophoto_s.png';
        }
      });
    }

    editRegisteredEl.addEventListener('click', () => {
      showEditFormFromUser(currentRegisteredUser);
    });

    registerModeTabs.forEach(tab => {
      tab.addEventListener('click', () => {
        setRegisterMode(tab.dataset.registerMode);
      });
    });

    if (editScanBtnEl) {
      editScanBtnEl.addEventListener('click', () => {
        editScanWaiting = true;
        editScanStartId = lastScanId;
        editScanBtnEl.textContent = 'Waiting for card...';
        registerStatusEl.textContent = 'Waiting for a registered card scan.';
      });
    }

    async function loadPersonalAdmins() {
      if (!personalAdminFilterEl) {
        return;
      }
      try {
        const res = await fetch('../api/admin/get_admins.php');
        const data = await res.json();
        if (!data.ok) {
          return;
        }
        const currentValue = personalAdminFilterEl.value;
        personalAdminFilterEl.innerHTML = '<option value="">All Admins</option>';
        data.data.forEach(admin => {
          const option = document.createElement('option');
          option.value = admin.uid;
          option.textContent = admin.name;
          personalAdminFilterEl.appendChild(option);
        });
        if (currentValue) {
          personalAdminFilterEl.value = currentValue;
        }
      } catch (err) {
        const el = document.getElementById('suspiciousRows');
        if (el) el.innerHTML = '<tr><td colspan="7">Error loading suspicious scans</td></tr>';
        console.error('loadSuspicious error:', err);
      }
    }

    async function loadReportAdmins() {
      if (!reportAdminFilterEl) {
        return;
      }
      try {
        const res = await fetch('../api/admin/get_admins.php');
        const data = await res.json();
        if (!data.ok) {
          return;
        }
        const currentValue = reportAdminFilterEl.value;
        reportAdminFilterEl.innerHTML = '<option value="">All Admins</option>';
        data.data.forEach(admin => {
          const option = document.createElement('option');
          option.value = admin.uid;
          option.textContent = admin.name;
          reportAdminFilterEl.appendChild(option);
        });
        if (currentValue) {
          reportAdminFilterEl.value = currentValue;
        }
      } catch (err) {
        const el = document.getElementById('suspiciousRows');
        if (el) el.innerHTML = '<tr><td colspan="7">Error loading suspicious scans</td></tr>';
        console.error('loadSuspicious error:', err);
      }
    }

    async function loadAdminStats() {
      if (!adminStatsGridEl) {
        return;
      }
      try {
        const adminUid = getReportAdminFilterValue();
        const url = new URL('../api/admin/get_admin_stats.php', window.location.href);
        if (adminUid) {
          url.searchParams.set('admin_uid', adminUid);
        }
        const res = await fetch(url.toString());
        if (!res.ok) {
          adminStatsGridEl.innerHTML = '<div class="card"><h3>Stats Unavailable</h3></div>';
          return;
        }
        const data = await res.json();
        if (!data.ok) {
          adminStatsGridEl.innerHTML = '<div class="card"><h3>Stats Unavailable</h3></div>';
          return;
        }
        if (!data.data || data.data.length === 0) {
          adminStatsGridEl.innerHTML = '<div class="card"><h3>No Admin Activity</h3><p class="sub">No scans recorded yet.</p></div>';
          return;
        }
        let html = '';
        data.data.forEach(admin => {
          const total = Number(admin.total_scans || 0);
          const inCount = Number(admin.in_count || 0);
          const outCount = Number(admin.out_count || 0);
          const unique = Number(admin.unique_users || 0);
          const suspicious = Number(admin.suspicious_count || 0);
          html += `
            <div class="card">
              <h3>${admin.admin_name || 'Unknown'}</h3>
              <div class="value">${total}</div>
              <div class="meta">Total Scans</div>
              <div class="meta" style="margin-top:4px;">In: ${inCount} | Out: ${outCount}</div>
              <div class="meta">Unique Users: ${unique}</div>
              <div class="meta" style="color: var(--danger-color);">Suspicious: ${suspicious}</div>
            </div>`;
        });
        adminStatsGridEl.innerHTML = html;
      } catch (err) {
        adminStatsGridEl.innerHTML = '<div class="card"><h3>Stats Error</h3></div>';
      }
    }

     // Initial load
    if (personalUserSelectEl && personalUserLogsEl) {
      loadUsers();
    }
    loadPersonalAdmins();
    loadAdmins();
    loadReportAdmins();
    if (isMasterAdmin) {
      loadAdminStats();
      loadStorageStats();
    }
    loadScans();
    loadSuspicious();
    showPrompt();
    pollRegisterSignal();
    if (dailyReportFromEl && dailyReportToEl) {
      dailyReportFromEl.value = formatLocalDateInput(new Date());
      dailyReportToEl.value = formatLocalDateInput(new Date());
      dailyReportFromEl.addEventListener('change', refreshDailyPreview);
      dailyReportToEl.addEventListener('change', refreshDailyPreview);
    }
    if (dailyThisWeekBtnEl) {
      dailyThisWeekBtnEl.addEventListener('click', setThisWeekRange);
    }
    if (dailyAdminFilterEl) {
      dailyAdminFilterEl.addEventListener('change', () => {
        if (dailySortMethodAdminEl && !dailySortMethodAdminEl.checked) {
          dailySortMethodAdminEl.checked = true;
          const adminCard = dailySortMethodAdminEl.closest('.sort-method-card');
          if (adminCard) adminCard.classList.add('sort-method-active');
        }
        refreshDailyPreview();
      });
    }
    [dailyDepartmentFilterEl, dailyRoleFilterEl, dailySectionFilterEl, dailyPersonFilterEl].forEach(element => {
      if (!element) return;
      element.addEventListener('input', refreshDailyPreview);
      element.addEventListener('change', refreshDailyPreview);
    });
    [dailySortMethodDateEl, dailySortMethodRoleEl, dailySortMethodIndividualEl, dailySortMethodAdminEl].forEach(el => {
      if (!el) return;
      const card = el.closest('.sort-method-card');

      // Auto-check when clicking anywhere inside the card (except the toggle itself)
      card.addEventListener('click', (event) => {
        const toggle = event.target.closest('.sort-method-toggle');
        if (!toggle) {
          el.checked = true;
          card.classList.add('sort-method-active');
          refreshDailyPreview();
        }
      });

      // Sync glow state when checkbox changes (click or programmatic)
      el.addEventListener('change', () => {
        card.classList.toggle('sort-method-active', el.checked);
        refreshDailyPreview();
      });
    });
    if (dailyReviewFilterEl) {
      dailyReviewFilterEl.addEventListener('change', () => {
        if (dailySortMethodIndividualEl && !dailySortMethodIndividualEl.checked) {
          dailySortMethodIndividualEl.checked = true;
          const individualCard = dailySortMethodIndividualEl.closest('.sort-method-card');
          if (individualCard) individualCard.classList.add('sort-method-active');
        }
        refreshDailyPreview();
      });
    }
    if (dailyTodayBtnEl) {
      dailyTodayBtnEl.addEventListener('click', () => {
        const today = formatLocalDateInput(new Date());
        dailyReportFromEl.value = today;
        dailyReportToEl.value = today;
        refreshDailyPreview();
      });
    }
    if (adminFilterEl) {
      adminFilterEl.addEventListener('change', () => {
        syncAdminFilters(adminFilterEl.value);
        loadScans(true);
        loadSuspicious();
        loadCharts();
      });
    }
    if (personalAdminFilterEl) {
      personalAdminFilterEl.addEventListener('change', () => {
        loadUsers();
        loadUserLogs(personalUserSelectEl ? personalUserSelectEl.value : '');
      });
    }
    if (reportAdminFilterEl) {
      reportAdminFilterEl.addEventListener('change', () => {
        loadAdminStats();
        loadSuspicious();
      });
    }
    if (dailyPrintBtn) {
      dailyPrintBtn.addEventListener('click', () => openDailyReport('print'));
    }
    if (dailyPreviewFrameEl) {
      dailyPreviewFrameEl.addEventListener('load', () => {
        if (dailyPrintBtn) dailyPrintBtn.disabled = false;
      });
    }
    if (dailyCsvBtn) {
      dailyCsvBtn.addEventListener('click', () => openDailyReport('csv'));
    }
    if (dailyXlsBtn) {
      dailyXlsBtn.addEventListener('click', () => openDailyReport('xls'));
    }
    refreshDailyPreview();

    const dailyLogSearchInputEl = document.getElementById('dailyLogSearchInput');
    const dailyLogSearchRoleEl = document.getElementById('dailyLogSearchRole');
    const dailyLogSearchBtnEl = document.getElementById('dailyLogSearchBtn');
    const dailyLogSearchResultsEl = document.getElementById('dailyLogSearchResults');
    const personPreviewPanelEl = document.getElementById('personPreviewPanel');
    const previewCloseBtnEl = document.getElementById('previewCloseBtn');
    let searchDebounceTimer = null;

    function getInitials(name) {
      if (!name) return '?';
      const parts = name.trim().split(/\s+/);
      if (parts.length === 1) return parts[0].charAt(0).toUpperCase();
      return (parts[0].charAt(0) + parts[parts.length - 1].charAt(0)).toUpperCase();
    }

    function getRoleLabel(role) {
      const labels = { student: 'Student', faculty: 'Faculty', staff: 'Staff', visitor: 'Visitor', lgu: 'LGU', admin: 'Admin' };
      return labels[role] || role || '-';
    }

    function getRoleBadgeClass(role) {
      return `role-badge role-${role || 'unknown'}`;
    }

    function highlightMatch(text, query) {
      if (!query || !text) return escapeHtml(text);
      const escaped = escapeHtml(text);
      const qEscaped = query.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      const regex = new RegExp(`(${qEscaped})`, 'gi');
      return escaped.replace(regex, '<span class="search-highlight">$1</span>');
    }

    async function performDailyLogSearch() {
      const query = dailyLogSearchInputEl ? dailyLogSearchInputEl.value.trim() : '';
      const role = dailyLogSearchRoleEl ? dailyLogSearchRoleEl.value : '';

      if (!query) {
        dailyLogSearchResultsEl.classList.add('hidden');
        dailyLogSearchResultsEl.innerHTML = '';
        return;
      }

      dailyLogSearchResultsEl.classList.remove('hidden');
      dailyLogSearchResultsEl.innerHTML = '<div class="search-loading">Searching...</div>';

      try {
        const url = new URL('../api/users/search_users.php', window.location.href);
        url.searchParams.set('q', query);
        if (role) url.searchParams.set('role', role);
        const res = await fetch(url.toString());
        if (!res.ok) {
          dailyLogSearchResultsEl.innerHTML = '<div class="search-no-results">Search failed</div>';
          return;
        }
        const data = await res.json();
        if (!data.ok || !Array.isArray(data.data)) {
          dailyLogSearchResultsEl.innerHTML = '<div class="search-no-results">No results</div>';
          return;
        }
        if (data.data.length === 0) {
          dailyLogSearchResultsEl.innerHTML = '<div class="search-no-results">No matching records found</div>';
          return;
        }

        let html = '';
        data.data.forEach(user => {
          let metaText = '';
          if (user.role === 'student') {
            if (user.identifier) metaText = `Student ID: ${user.identifier}`;
            if (user.department || user.course) metaText += (metaText ? ' | ' : '') + `Department: ${user.department || user.course}`;
          } else if (user.role === 'faculty') {
            if (user.identifier) metaText = `Faculty ID: ${user.identifier}`;
            if (user.department) metaText += (metaText ? ' | ' : '') + user.department;
          } else if (user.role === 'staff') {
            if (user.identifier) metaText = `Staff ID: ${user.identifier}`;
            if (user.department) metaText += (metaText ? ' | ' : '') + user.department;
          } else if (user.role === 'visitor' || user.role === 'lgu') {
            if (user.purpose) metaText = `Purpose: ${user.purpose}`;
            if (user.email) metaText += (metaText ? ' | ' : '') + user.email;
          }
          if (!metaText && user.email) metaText = user.email;
          if (!metaText && user.phone) metaText = user.phone;

          const photoHtml = user.photo && /^[A-Za-z0-9_\-\.]+\.(jpg|jpeg|png|gif|webp)$/i.test(user.photo)
            ? `<img src="../uploads/${encodeURIComponent(user.photo)}" alt="" onerror="this.parentElement.innerHTML='${getInitials(user.name)}'" />`
            : getInitials(user.name);

          html += `<div class="search-result-item" data-uid="${escapeHtml(user.uid)}" data-role="${escapeHtml(user.role || '')}">
            <div class="search-result-avatar">${photoHtml}</div>
            <div class="search-result-info">
              <div class="search-result-name">${highlightMatch(user.name, query)}</div>
              <div class="search-result-meta">${escapeHtml(metaText || '')}</div>
            </div>
            <span class="search-result-badge ${getRoleBadgeClass(user.role)}">${getRoleLabel(user.role)}</span>
          </div>`;
        });
        dailyLogSearchResultsEl.innerHTML = html;

        dailyLogSearchResultsEl.querySelectorAll('.search-result-item').forEach(item => {
          item.addEventListener('click', () => {
            openUserProfile(item.dataset.uid);
            dailyLogSearchResultsEl.classList.add('hidden');
          });
        });
      } catch (err) {
        dailyLogSearchResultsEl.innerHTML = '<div class="search-no-results">Search error</div>';
      }
    }

    if (dailyLogSearchInputEl) {
      dailyLogSearchInputEl.addEventListener('input', () => {
        if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
        searchDebounceTimer = setTimeout(performDailyLogSearch, 300);
      });
      dailyLogSearchInputEl.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
          if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
          performDailyLogSearch();
        }
      });
    }

    if (dailyLogSearchBtnEl) {
      dailyLogSearchBtnEl.addEventListener('click', performDailyLogSearch);
    }

    if (dailyLogSearchRoleEl) {
      dailyLogSearchRoleEl.addEventListener('change', () => {
        const query = dailyLogSearchInputEl ? dailyLogSearchInputEl.value.trim() : '';
        if (query.length >= 2) performDailyLogSearch();
      });
    }

    async function openPersonPreview(uid) {
      if (!personPreviewPanelEl) return;
      personPreviewPanelEl.classList.remove('hidden');

      const previewPhotoEl = document.getElementById('previewPhoto');
      const previewNameEl = document.getElementById('previewName');
      const previewUidEl = document.getElementById('previewUid');
      const previewRoleEl = document.getElementById('previewRole');
      const previewIdDetailEl = document.getElementById('previewIdDetail');
      const previewExtraDetailsEl = document.getElementById('previewExtraDetails');
      const previewHistoryRowsEl = document.getElementById('previewHistoryRows');

      if (previewPhotoEl) previewPhotoEl.src = '../image/nophoto_s.png';
      if (previewNameEl) previewNameEl.textContent = 'Loading...';
      if (previewUidEl) previewUidEl.textContent = uid;
      if (previewRoleEl) previewRoleEl.textContent = '';
      if (previewIdDetailEl) previewIdDetailEl.textContent = '';
      if (previewExtraDetailsEl) previewExtraDetailsEl.innerHTML = '';
      if (previewHistoryRowsEl) previewHistoryRowsEl.innerHTML = '<tr><td colspan="5">Loading...</td></tr>';

      try {
        const userRes = await fetch(`../api/users/get_user.php?uid=${encodeURIComponent(uid)}`);
        if (!userRes.ok) throw new Error('User fetch failed');
        const userData = await userRes.json();
        if (!userData.ok || !userData.data) throw new Error('User not found');

        const user = userData.data;
        const role = user.role || 'unknown';
        const roleLabel = getRoleLabel(role);

        if (previewPhotoEl) {
          previewPhotoEl.src = getProfilePhotoSrc(user.photo);
          previewPhotoEl.onerror = function() {
            this.onerror = null;
            this.src = '../image/nophoto_s.png';
          };
        }
        if (previewNameEl) previewNameEl.textContent = user.name || 'Unknown';
        if (previewRoleEl) {
          previewRoleEl.className = getRoleBadgeClass(role);
          previewRoleEl.textContent = roleLabel;
        }
        if (previewUidEl) previewUidEl.textContent = user.uid || '-';

        let idLine = '';
        if (role === 'student' && user.student_id) idLine = `Student ID: ${user.student_id}`;
        else if (role === 'faculty' && user.faculty_id) idLine = `Faculty ID: ${user.faculty_id}`;
        else if (role === 'staff' && user.staff_id) idLine = `Staff ID: ${user.staff_id}`;
        if (idLine && previewIdDetailEl) previewIdDetailEl.innerHTML = `<span class="detail-item"><strong>ID:</strong> ${escapeHtml(idLine)}</span>`;

        let extraHtml = '';
        if (role === 'student') {
          if (user.department || user.course) extraHtml += `<span class="detail-item"><strong>Department:</strong> ${escapeHtml(user.department || user.course)}</span>`;
          if (user.school_year) extraHtml += `<span class="detail-item"><strong>SY:</strong> ${escapeHtml(user.school_year)}</span>`;
          if (user.section) extraHtml += `<span class="detail-item"><strong>Section:</strong> ${escapeHtml(user.section)}</span>`;
        } else if (role === 'faculty' || role === 'staff') {
          if (user.department) extraHtml += `<span class="detail-item"><strong>Dept:</strong> ${escapeHtml(user.department)}</span>`;
        } else if (role === 'visitor' || role === 'lgu') {
          if (user.purpose) extraHtml += `<span class="detail-item"><strong>Purpose:</strong> ${escapeHtml(user.purpose)}</span>`;
          if (user.valid_until) extraHtml += `<span class="detail-item"><strong>Valid Until:</strong> ${escapeHtml(user.valid_until)}</span>`;
        }
        if (user.email) extraHtml += `<span class="detail-item"><strong>Email:</strong> ${escapeHtml(user.email)}</span>`;
        if (user.phone) extraHtml += `<span class="detail-item"><strong>Phone:</strong> ${escapeHtml(user.phone)}</span>`;
        if (previewExtraDetailsEl) previewExtraDetailsEl.innerHTML = extraHtml;

        try {
          const historyRes = await fetch(`../api/users/get_personal_activity.php?uid=${encodeURIComponent(uid)}&limit=50`);
          if (!historyRes.ok) throw new Error('History fetch failed');
          const historyData = await historyRes.json();
          if (!historyData.ok || !Array.isArray(historyData.data)) {
            if (previewHistoryRowsEl) previewHistoryRowsEl.innerHTML = '<tr><td colspan="5">Unable to load history</td></tr>';
          } else if (historyData.data.length === 0) {
            if (previewHistoryRowsEl) previewHistoryRowsEl.innerHTML = '<tr><td colspan="5">No scan history found</td></tr>';
          } else {
            let hHtml = '';
            historyData.data.forEach(row => {
              const direction = String(row.direction || '-').toUpperCase();
              const adminDisplay = row.admin_name || row.admin_uid || '-';
              const status = row.suspicious == 1 ? '<span class="badge danger">Suspicious</span>' : '<span class="badge info">Normal</span>';
              hHtml += `<tr>
                <td>${row.id || '-'}</td>
                <td style="font-weight:700; ${direction === 'IN' ? 'color:var(--accent)' : 'color:var(--danger)'}">${direction}</td>
                <td>${escapeHtml(adminDisplay)}</td>
                <td>${status}</td>
                <td>${row.created_at || '-'}</td>
              </tr>`;
            });
            if (previewHistoryRowsEl) previewHistoryRowsEl.innerHTML = hHtml;
          }
        } catch (err) {
          if (previewHistoryRowsEl) previewHistoryRowsEl.innerHTML = '<tr><td colspan="5">History unavailable</td></tr>';
        }
      } catch (err) {
        if (previewNameEl) previewNameEl.textContent = 'Unable to load user';
        if (previewHistoryRowsEl) previewHistoryRowsEl.innerHTML = '<tr><td colspan="5">User data unavailable</td></tr>';
      }
    }

    if (previewCloseBtnEl) {
      previewCloseBtnEl.addEventListener('click', () => {
        if (personPreviewPanelEl) personPreviewPanelEl.classList.add('hidden');
      });
    }

    let scanPollInterval = null;
    let statsPollInterval = null;
    let suspiciousPollInterval = null;
    let suspiciousNotifPollInterval = null;
    let latestScanPollInterval = null;
    let registerPollInterval = null;
    let adminPollInterval = null;

    // Scan log panel references
    const scanLogPanel = document.getElementById('scanLogPanel');

    const sidebar = document.querySelector('.sidebar');
    if (sidebar && scanLogPanel) {
      const updatePanelPosition = () => {
        const isHovered = sidebar.matches(':hover') || document.activeElement && sidebar.contains(document.activeElement);
        if (isHovered) {
          document.body.classList.add('sidebar-hovered');
        } else {
          document.body.classList.remove('sidebar-hovered');
        }
      };
      sidebar.addEventListener('mouseenter', updatePanelPosition);
      sidebar.addEventListener('mouseleave', updatePanelPosition);
      sidebar.addEventListener('focusin', updatePanelPosition);
      sidebar.addEventListener('focusout', updatePanelPosition);
      updatePanelPosition();
    }

    const notificationButtonEl = document.getElementById('notificationButton');
    const notificationPanelEl = document.getElementById('notificationPanel');
    const notificationListEl = document.getElementById('notificationList');
    const notificationCountEl = document.getElementById('notificationCount');
    const collapsedNotificationGroups = new Set();

    function getNotificationDate(createdAt) {
      const value = String(createdAt || '').trim();
      if (!value) return null;
      const date = new Date(value.includes('T') ? value : value.replace(' ', 'T'));
      return Number.isNaN(date.getTime()) ? null : date;
    }

    async function loadNotifications() {
      try {
        const response = await fetch('../api/admin/get_notifications.php');
        const result = await response.json();
        if (!result.ok) return;
        const rows = Array.isArray(result.data) ? result.data : [];
        const unread = rows.filter(row => String(row.is_read) === '0').length;
        if (notificationCountEl) {
          notificationCountEl.textContent = unread;
          notificationCountEl.classList.toggle('hidden', unread === 0);
        }
        if (notificationListEl) {
          const groupNames = ['Today', 'Yesterday', 'Last 2-7 days', 'Long time ago'];
          const groups = new Map(groupNames.map(name => [name, []]));
          const today = new Date();
          const todayNumber = Date.UTC(today.getFullYear(), today.getMonth(), today.getDate());
          const orderedRows = rows.map(row => ({ row, date: getNotificationDate(row.created_at) }))
            .sort((left, right) => (right.date ? right.date.getTime() : 0) - (left.date ? left.date.getTime() : 0));

          orderedRows.forEach(({ row, date }) => {
            let groupName = 'Long time ago';
            if (date) {
              const dateNumber = Date.UTC(date.getFullYear(), date.getMonth(), date.getDate());
              const daysAgo = Math.max(0, Math.floor((todayNumber - dateNumber) / 86400000));
              if (daysAgo === 0) groupName = 'Today';
              else if (daysAgo === 1) groupName = 'Yesterday';
              else if (daysAgo <= 7) groupName = 'Last 2-7 days';
            }
            groups.get(groupName).push(row);
          });

          notificationListEl.innerHTML = rows.length ? groupNames
            .filter(name => groups.get(name).length > 0)
            .map((name, index) => {
              const isCollapsed = collapsedNotificationGroups.has(name);
              const groupId = `notification-group-items-${index}`;
              return `<section class="notification-group">
                <button type="button" class="notification-group-heading" data-notification-group="${escapeHtml(name)}" aria-expanded="${!isCollapsed}" aria-controls="${groupId}">
                  <span>${escapeHtml(name)}</span>
                  <span class="notification-group-chevron" aria-hidden="true">${isCollapsed ? '+' : '-'}</span>
                </button>
                <div id="${groupId}" class="notification-group-items${isCollapsed ? ' hidden' : ''}">
                  ${groups.get(name).map(row =>
                    `<div class="notification-row ${String(row.is_read) === '0' ? 'unread' : ''}" data-notification-id="${escapeHtml(row.id)}" data-notification-type="${escapeHtml(row.type || '')}" data-notification-ref="${escapeHtml(row.reference_id || '')}" tabindex="0" role="button">
                      <strong>${escapeHtml(row.title || 'Notification')}</strong>
                      <div>${escapeHtml(row.message || '')}</div>
                      <small>${escapeHtml(row.created_at || '')}</small>
                    </div>`).join('')}
                </div>
              </section>`;
            }).join('') : '<div class="notification-empty">No notifications.</div>';
        }
      } catch (error) {
        return;
      }
    }
    if (notificationButtonEl) {
      notificationButtonEl.addEventListener('click', () => {
        notificationPanelEl.classList.toggle('hidden');
        if (!notificationPanelEl.classList.contains('hidden')) loadNotifications();
      });
    }
    async function markNotificationRead(notificationId) {
      const response = await fetch('../api/admin/mark_notifications_read.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ notification_id: notificationId })
      });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.error || 'Unable to mark notification as read');
      await loadNotifications();
    }
    function markNotificationRowAsRead(row) {
      if (!row || !row.classList.contains('unread')) return;
      row.classList.remove('unread');
      if (notificationCountEl) {
        const unread = Math.max(0, Number(notificationCountEl.textContent || 0) - 1);
        notificationCountEl.textContent = unread;
        notificationCountEl.classList.toggle('hidden', unread === 0);
      }
      markNotificationRead(row.dataset.notificationId).catch(error => {
        console.error(error);
        loadNotifications();
      });
    }
    if (notificationListEl) {
      notificationListEl.addEventListener('click', event => {
        const groupToggle = event.target.closest('.notification-group-heading');
        if (groupToggle) {
          const groupName = groupToggle.dataset.notificationGroup;
          const groupItems = document.getElementById(groupToggle.getAttribute('aria-controls'));
          if (!groupName || !groupItems) return;
          const shouldCollapse = groupToggle.getAttribute('aria-expanded') === 'true';
          groupToggle.setAttribute('aria-expanded', String(!shouldCollapse));
          groupItems.classList.toggle('hidden', shouldCollapse);
          groupToggle.querySelector('.notification-group-chevron').textContent = shouldCollapse ? '+' : '-';
          if (shouldCollapse) collapsedNotificationGroups.add(groupName);
          else collapsedNotificationGroups.delete(groupName);
          return;
        }
        const row = event.target.closest('.notification-row');
        if (!row) return;
        const notifType = row.dataset.notificationType || '';
        const notifRef = row.dataset.notificationRef || '';
        // If it's a suspicious scan notification, open profile popup
        if (notifType === 'suspicious_scan' && notifRef) {
          openSuspiciousProfile(notifRef);
        }
        markNotificationRowAsRead(row);
      });
      notificationListEl.addEventListener('keydown', event => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        const row = event.target.closest('.notification-row');
        if (!row || !row.classList.contains('unread')) return;
        event.preventDefault();
        markNotificationRowAsRead(row);
      });
    }
    const markNotificationsReadEl = document.getElementById('markNotificationsRead');
    if (markNotificationsReadEl) markNotificationsReadEl.addEventListener('click', async () => {
      await fetch('../api/admin/mark_notifications_read.php', { method: 'POST' });
      loadNotifications();
    });
    loadNotifications();
    setInterval(loadNotifications, 30000);

    // Suspicious profile modal event listeners
    if (suspiciousProfileBackdropEl) {
      suspiciousProfileBackdropEl.addEventListener('click', closeSuspiciousProfile);
    }
    if (suspiciousProfileCloseBtnEl) {
      suspiciousProfileCloseBtnEl.addEventListener('click', closeSuspiciousProfile);
    }
    if (suspiciousProfileResolveBtnEl) {
      suspiciousProfileResolveBtnEl.addEventListener('click', () => {
        const scanId = suspiciousProfileResolveBtnEl.dataset.scanId;
        if (scanId) resolveSuspiciousScan(scanId);
      });
    }
    document.querySelectorAll('#suspiciousResolutionModal [data-close-suspicious-resolution]').forEach(button => {
      button.addEventListener('click', () => closeSuspiciousResolutionModal());
    });
    if (suspiciousResolutionFormEl) {
      suspiciousResolutionFormEl.addEventListener('submit', submitSuspiciousResolution);
    }
    if (suspiciousResolutionNoteEl && suspiciousResolutionCountEl) {
      suspiciousResolutionNoteEl.addEventListener('input', () => {
        suspiciousResolutionCountEl.textContent = String(suspiciousResolutionNoteEl.value.length);
      });
    }
    // Close on Escape key
    document.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape') return;
      if (suspiciousResolutionModalEl && !suspiciousResolutionModalEl.classList.contains('hidden')) {
        closeSuspiciousResolutionModal();
      } else if (suspiciousProfileModalEl && !suspiciousProfileModalEl.classList.contains('hidden')) {
        closeSuspiciousProfile();
      }
    });

    // Logout handler
    const logoutBtn = document.getElementById('logoutBtn');
    if (logoutBtn) {
      logoutBtn.addEventListener('click', async () => {
        try {
          await fetch('../api/admin/admin_logout.php', { method: 'POST' });
        } catch (err) {
          // ignore
        }

        window.location.href = 'login.php';
      });
    }

    // Settings logic
    let settingsData = {
      system_title: 'School Entrance Monitoring System',
      school_name: 'CAPSU GATE',
      theme: 'light',
      font_size: 'medium',
      refresh_today_scan: 5,
      refresh_inside_now: 5,
      refresh_suspicious_alerts: 10,
      daily_reset_hour: 0,
      sms_first_in_enabled: '1',
      sms_first_in_template: 'Hello {name}, your first IN scan today was recorded at {time}.',
      sms_last_out_enabled: '1',
      sms_last_out_template: 'Hello {name}, your OUT scan was recorded at {time}.'
    };

    function normalizeSmsUid(uid) {
      return String(uid || '').replace(/[^0-9a-f]/gi, '').toUpperCase();
    }

    async function loadSmsStudents() {
      if (!settingSmsStudentEl) return;
      try {
        const res = await fetch('../api/users/get_users.php');
        const data = await res.json();
        if (!data.ok || !Array.isArray(data.data)) return;
        settingSmsStudentEl.innerHTML = '<option value="">Select a student</option>' +
          data.data.filter(user => user.role === 'student').map(user =>
            `<option value="${escapeHtml(normalizeSmsUid(user.uid))}">${escapeHtml(user.name || user.uid)} (${escapeHtml(user.uid)})</option>`
          ).join('');
      } catch (err) {
        if (settingsStatusEl) settingsStatusEl.textContent = 'Unable to load students';
      }
    }

    async function loadDepartments() {
      if (!settingDeptListEl) return;
      try {
        const res = await fetch('../api/system/departments.php');
        const data = await res.json();
        if (!data.ok || !Array.isArray(data.data)) {
          const msg = data && data.error ? data.error : 'Unable to load departments';
          settingDeptListEl.innerHTML = `<div class="dept-empty">${escapeHtml(msg)}</div>`;
          return;
        }
        if (data.data.length === 0) {
          settingDeptListEl.innerHTML = '<div class="dept-empty">No departments yet</div>';
          return;
        }
        settingDeptListEl.innerHTML = data.data.map(dept => `
          <div class="dept-item">
            <span class="dept-name">${escapeHtml(dept.name)}</span>
            <button type="button" class="dept-delete" data-dept-id="${dept.id}" title="Delete">×</button>
          </div>
        `).join('');
        settingDeptListEl.querySelectorAll('.dept-delete').forEach(btn => {
          btn.addEventListener('click', async () => {
            const id = btn.dataset.deptId;
            if (!confirm('Delete this department?')) return;
            try {
              const res = await fetch(`../api/system/departments.php?id=${id}`, { method: 'DELETE' });
              const result = await res.json();
              if (result.ok) {
                loadDepartments();
                populateDropdowns();
                if (settingDeptStatusEl) settingDeptStatusEl.textContent = 'Department deleted';
                setTimeout(() => { if (settingDeptStatusEl) settingDeptStatusEl.textContent = ''; }, 3000);
              } else {
                if (settingDeptStatusEl) settingDeptStatusEl.textContent = result.error || 'Delete failed';
              }
            } catch (err) {
              if (settingDeptStatusEl) settingDeptStatusEl.textContent = 'Delete failed';
            }
          });
        });
        populateDropdowns();
      } catch (err) {
        if (settingDeptListEl) settingDeptListEl.innerHTML = '<div class="dept-empty">Unable to load departments</div>';
        console.error('Departments load error:', err);
      }
    }

    async function addDepartment() {
      if (!settingDeptNameEl || !settingDeptStatusEl) return;
      const name = settingDeptNameEl.value.trim();
      if (!name) {
        settingDeptStatusEl.textContent = 'Enter a department name';
        return;
      }
      settingDeptStatusEl.textContent = 'Adding...';
      try {
        const res = await fetch('../api/system/departments.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ name })
        });
        const data = await res.json();
        if (data.ok) {
          settingDeptNameEl.value = '';
          settingDeptStatusEl.textContent = 'Department added';
          setTimeout(() => { settingDeptStatusEl.textContent = ''; }, 3000);
          loadDepartments();
          populateDropdowns();
        } else {
          settingDeptStatusEl.textContent = data.error || 'Add failed';
        }
      } catch (err) {
        settingDeptStatusEl.textContent = 'Add failed';
      }
    }

    async function populateDropdowns() {
      try {
        const res = await fetch('../api/system/departments.php');
        const data = await res.json();
        if (!data.ok || !Array.isArray(data.data)) return;
        const options = data.data.map(dept => `<option value="${escapeHtml(dept.name)}">${escapeHtml(dept.name)}</option>`).join('');
        if (dailyDepartmentFilterEl) {
          dailyDepartmentFilterEl.innerHTML = '<option value="">All departments</option>' + options;
        }
        const regDeptEl = document.getElementById('regDepartment');
        if (regDeptEl) {
          const currentValue = regDeptEl.value;
          regDeptEl.innerHTML = '<option value="">Select department</option>' + options;
          setDepartmentValue(currentValue);
        }
      } catch (err) {
        const el = document.getElementById('suspiciousRows');
        if (el) el.innerHTML = '<tr><td colspan="7">Error loading suspicious scans</td></tr>';
        console.error('loadSuspicious error:', err);
      }

      try {
        const res = await fetch('../api/system/sections.php');
        const data = await res.json();
        if (!data.ok || !Array.isArray(data.data)) return;
        const options = data.data.map(section => `<option value="${escapeHtml(section.name)}">${escapeHtml(section.name)}</option>`).join('');
        const dailySectionValue = dailySectionFilterEl ? dailySectionFilterEl.value : '';
        if (dailySectionFilterEl) {
          dailySectionFilterEl.innerHTML = '<option value="">All sections</option>' + options;
          if (dailySectionValue && Array.from(dailySectionFilterEl.options).some(opt => opt.value === dailySectionValue)) {
            dailySectionFilterEl.value = dailySectionValue;
          }
        }
        const regSectionEl = document.getElementById('regSection');
        if (regSectionEl) {
          const currentValue = regSectionEl.value;
          regSectionEl.innerHTML = '<option value="">Select section</option>' + options;
          if (currentValue && Array.from(regSectionEl.options).some(opt => opt.value === currentValue)) {
            regSectionEl.value = currentValue;
          }
        }
      } catch (err) {
        const el = document.getElementById('suspiciousRows');
        if (el) el.innerHTML = '<tr><td colspan="7">Error loading suspicious scans</td></tr>';
        console.error('loadSuspicious error:', err);
      }
    }

    async function loadSections() {
      if (!settingSectionListEl) return;
      try {
        const res = await fetch('../api/system/sections.php');
        const data = await res.json();
        if (!data.ok || !Array.isArray(data.data)) {
          const msg = data && data.error ? data.error : 'Unable to load sections';
          settingSectionListEl.innerHTML = `<div class="dept-empty">${escapeHtml(msg)}</div>`;
          return;
        }
        if (data.data.length === 0) {
          settingSectionListEl.innerHTML = '<div class="dept-empty">No sections yet</div>';
          return;
        }
        settingSectionListEl.innerHTML = data.data.map(section => `
          <div class="dept-item">
            <span class="dept-name">${escapeHtml(section.name)}</span>
            <button type="button" class="dept-delete" data-section-id="${section.id}" title="Delete">×</button>
          </div>
        `).join('');
        settingSectionListEl.querySelectorAll('.dept-delete').forEach(btn => {
          btn.addEventListener('click', async () => {
            const id = btn.dataset.sectionId;
            if (!confirm('Delete this section?')) return;
            try {
              const res = await fetch(`../api/system/sections.php?id=${id}`, { method: 'DELETE' });
              const result = await res.json();
              if (result.ok) {
                loadSections();
                populateDropdowns();
                if (settingSectionStatusEl) settingSectionStatusEl.textContent = 'Section deleted';
                setTimeout(() => { if (settingSectionStatusEl) settingSectionStatusEl.textContent = ''; }, 3000);
              } else {
                if (settingSectionStatusEl) settingSectionStatusEl.textContent = result.error || 'Delete failed';
              }
            } catch (err) {
              if (settingSectionStatusEl) settingSectionStatusEl.textContent = 'Delete failed';
            }
          });
        });
        populateDropdowns();
      } catch (err) {
        if (settingSectionListEl) settingSectionListEl.innerHTML = '<div class="dept-empty">Unable to load sections</div>';
      }
    }

    async function addSection() {
      if (!settingSectionNameEl || !settingSectionStatusEl) return;
      const name = settingSectionNameEl.value.trim();
      if (!name) {
        settingSectionStatusEl.textContent = 'Enter a section name';
        return;
      }
      settingSectionStatusEl.textContent = 'Adding...';
      try {
        const res = await fetch('../api/system/sections.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ name })
        });
        const data = await res.json();
        if (data.ok) {
          settingSectionNameEl.value = '';
          settingSectionStatusEl.textContent = 'Section added';
          setTimeout(() => { settingSectionStatusEl.textContent = ''; }, 3000);
          loadSections();
          populateDropdowns();
        } else {
          settingSectionStatusEl.textContent = data.error || 'Add failed';
        }
      } catch (err) {
        settingSectionStatusEl.textContent = 'Add failed';
      }
    }

    function applySettings(settings) {
      if (!settings) return;
      settingsData = { ...settingsData, ...settings };

      const systemTitle = String(settingsData.system_title || 'School Entrance Monitoring System').trim();
      const schoolName = String(settingsData.school_name || 'CAPSU GATE').trim();
      const loginTitle = String(settingsData.login_title || 'Secured RFID gate access').trim();
      const loginIntro = String(settingsData.login_intro || '').trim();
      if (settingSystemTitleEl) settingSystemTitleEl.value = systemTitle;
      if (settingSchoolNameEl) settingSchoolNameEl.value = schoolName;
      if (settingLoginTitleEl) settingLoginTitleEl.value = loginTitle;
      if (settingLoginIntroEl) settingLoginIntroEl.value = loginIntro;
      const systemTitleTextEl = document.getElementById('systemTitleText');
      const schoolNameTextEl = document.getElementById('schoolNameText');
      if (systemTitleTextEl) systemTitleTextEl.textContent = systemTitle;
      if (schoolNameTextEl) schoolNameTextEl.textContent = schoolName;
      document.querySelectorAll('#dashboardLogoTop, #dashboardLogoSide').forEach((logo) => {
        if (settingsData.dashboard_logo) logo.src = settingsData.dashboard_logo;
      });
      document.title = systemTitle;
      if (settingThemeEl) settingThemeEl.checked = settingsData.theme === 'dark';
      if (settingFontSizeEl) settingFontSizeEl.value = settingsData.font_size || 'medium';
      if (settingRefreshTodayEl) settingRefreshTodayEl.value = settingsData.refresh_today_scan || 5;
      if (settingRefreshInsideEl) settingRefreshInsideEl.value = settingsData.refresh_inside_now || 5;
      if (settingRefreshSuspiciousEl) settingRefreshSuspiciousEl.value = settingsData.refresh_suspicious_alerts || 10;
      if (settingDailyResetHourEl) settingDailyResetHourEl.value = settingsData.daily_reset_hour ?? 0;
      if (settingSmsFirstInEl) settingSmsFirstInEl.checked = settingsData.sms_first_in_enabled !== '0';
      if (settingSmsFirstInTemplateEl) settingSmsFirstInTemplateEl.value = settingsData.sms_first_in_template || '';
      if (settingSmsLastOutEl) settingSmsLastOutEl.checked = settingsData.sms_last_out_enabled !== '0';
      if (settingSmsLastOutTemplateEl) settingSmsLastOutTemplateEl.value = settingsData.sms_last_out_template || '';
      document.body.classList.remove('dark-mode');
      document.body.classList.remove('font-size-small', 'font-size-medium', 'font-size-large');
      if (settingsData.theme === 'dark') {
        document.body.classList.add('dark-mode');
      }
      const fsClass = 'font-size-' + (settingsData.font_size || 'medium');
      document.body.classList.add(fsClass);
    }

    async function loadSettings() {
      try {
        const res = await fetch('../api/system/get_settings.php');
        if (!res.ok) return;
        const data = await res.json();
        if (data.ok && data.data) {
          applySettings(data.data);
        }

      } catch (e) {
        // ignore
      }
    }

    async function loadDeviceStatus() {
      try {
        const res = await fetch('../api/system/get_device_status.php', { cache: 'no-store' });
        const data = await res.json();
        if (!data.ok || !data.data) return;
        document.querySelectorAll('[data-device-status]').forEach(dot => {
          const device = dot.dataset.deviceStatus;
          const online = data.data[device] && data.data[device].online;
          dot.classList.toggle('online', Boolean(online));
          dot.classList.toggle('offline', !online);
          dot.title = online ? `${device} online` : `${device} offline`;
        });
      } catch (err) {
        if (deviceStatusGroupEl) deviceStatusGroupEl.title = 'Device status unavailable';
      }
    }

    if (saveSettingsBtn) {
      saveSettingsBtn.addEventListener('click', async () => {
        if (settingsStatusEl) settingsStatusEl.textContent = 'Saving...';
        const uploadAsset = async (input, kind) => {
          if (!input || !input.files || !input.files[0]) return settingsData[kind] || '';
          const formData = new FormData();
          formData.append('asset', input.files[0]);
          formData.append('kind', kind);
          const uploadResponse = await fetch('../api/system/upload_branding.php', { method: 'POST', body: formData });
          const uploadData = await uploadResponse.json();
          if (!uploadResponse.ok || !uploadData.ok || !uploadData.url) {
            throw new Error(uploadData.error || 'Image upload failed');
          }
          return uploadData.url;
        };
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
        try {
          payload.dashboard_logo = await uploadAsset(settingDashboardLogoEl, 'dashboard_logo');
          payload.login_logo = await uploadAsset(settingLoginLogoEl, 'login_logo');
          payload.login_background = await uploadAsset(settingLoginBackgroundEl, 'login_background');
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
        } catch (err) {
          if (settingsStatusEl) settingsStatusEl.textContent = err.message || 'Save failed';
        }
      });
    }

    if (settingDeptAddBtnEl) {
      settingDeptAddBtnEl.addEventListener('click', addDepartment);
    }
    if (settingDeptNameEl) {
      settingDeptNameEl.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
          e.preventDefault();
          addDepartment();
        }
      });
    }

    if (settingSectionAddBtnEl) {
      settingSectionAddBtnEl.addEventListener('click', addSection);
    }
    if (settingSectionNameEl) {
      settingSectionNameEl.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
          e.preventDefault();
          addSection();
        }
      });
    }

    if (sendStudentSmsBtnEl) {
      sendStudentSmsBtnEl.addEventListener('click', async () => {
        const liveMessageStatusEl = document.getElementById('liveMessageStatus');
        const uid = settingSmsStudentEl ? settingSmsStudentEl.value : '';
        const message = settingSmsCustomTemplateEl ? settingSmsCustomTemplateEl.value.trim() : '';
        if (!uid) {
          if (liveMessageStatusEl) liveMessageStatusEl.textContent = 'Select a student first';
          return;
        }
        if (!message) {
          if (liveMessageStatusEl) liveMessageStatusEl.textContent = 'Enter a message first';
          return;
        }
        sendStudentSmsBtnEl.disabled = true;
        if (liveMessageStatusEl) liveMessageStatusEl.textContent = 'Sending...';
        try {
          const res = await fetch('../api/admin/send_student_sms.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ uid, message })
          });
          const data = await res.json();
          if (!res.ok || !data.ok) {
            if (liveMessageStatusEl) liveMessageStatusEl.textContent =
              data.error || 'SMS failed';
            return;
          }
          if (liveMessageStatusEl) liveMessageStatusEl.textContent =
            data.action === 'queued_for_sim900a' ? 'Queued for SIM900A' : 'SMS queued';
          if (settingSmsCustomTemplateEl) settingSmsCustomTemplateEl.value = '';
        } catch (err) {
          if (liveMessageStatusEl) liveMessageStatusEl.textContent = 'Network error';
        } finally {
          sendStudentSmsBtnEl.disabled = false;
        }
      });
    }

    if (settingThemeEl) {
      settingThemeEl.addEventListener('change', () => {
        const theme = settingThemeEl.checked ? 'dark' : 'light';
        document.body.classList.toggle('dark-mode', theme === 'dark');
        localStorage.setItem('theme', theme);
      });
    }

    let notificationAudioContext = null;
    let pendingSuspiciousAlert = false;

    function playSuspiciousNotificationSound() {
      if (!notificationAudioContext || notificationAudioContext.state !== 'running') {
        pendingSuspiciousAlert = true;
        return;
      }

      const startAt = notificationAudioContext.currentTime;
      const oscillator = notificationAudioContext.createOscillator();
      const volume = notificationAudioContext.createGain();
      oscillator.type = 'sine';
      oscillator.frequency.setValueAtTime(880, startAt);
      oscillator.frequency.setValueAtTime(660, startAt + 0.2);
      volume.gain.setValueAtTime(0.0001, startAt);
      volume.gain.linearRampToValueAtTime(0.16, startAt + 0.02);
      volume.gain.linearRampToValueAtTime(0.0001, startAt + 0.14);
      volume.gain.setValueAtTime(0.0001, startAt + 0.2);
      volume.gain.linearRampToValueAtTime(0.16, startAt + 0.22);
      volume.gain.linearRampToValueAtTime(0.0001, startAt + 0.36);
      oscillator.connect(volume);
      volume.connect(notificationAudioContext.destination);
      oscillator.start(startAt);
      oscillator.stop(startAt + 0.37);
    }

    async function unlockNotificationAudio() {
      try {
        const AudioContextConstructor = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextConstructor) return;
        if (!notificationAudioContext) {
          notificationAudioContext = new AudioContextConstructor();
        }
        if (notificationAudioContext.state === 'suspended') {
          await notificationAudioContext.resume();
        }
        if (pendingSuspiciousAlert && notificationAudioContext.state === 'running') {
          pendingSuspiciousAlert = false;
          playSuspiciousNotificationSound();
        }
      } catch (error) {
        console.error('Unable to enable dashboard notification sound:', error);
      }
    }

    document.addEventListener('pointerdown', unlockNotificationAudio, { once: true });
    document.addEventListener('keydown', unlockNotificationAudio, { once: true });

    async function checkSuspiciousNotifications() {
      try {
        const res = await fetch('../api/admin/check_suspicious_notifications.php', { cache: 'no-store' });
        const data = await res.json();
        if (data.ok && data.new_notifications > 0) {
          playSuspiciousNotificationSound();
          loadNotifications();
        }
      } catch (err) {
        // ignore — will retry on next cycle
      }
    }

    function clearPollingIntervals() {
      if (scanPollInterval) clearInterval(scanPollInterval);
      if (statsPollInterval) clearInterval(statsPollInterval);
      if (suspiciousPollInterval) clearInterval(suspiciousPollInterval);
      if (suspiciousNotifPollInterval) clearInterval(suspiciousNotifPollInterval);
      if (latestScanPollInterval) clearInterval(latestScanPollInterval);
      if (registerPollInterval) clearInterval(registerPollInterval);
      if (adminPollInterval) clearInterval(adminPollInterval);
      scanPollInterval = null;
      statsPollInterval = null;
      suspiciousPollInterval = null;
      suspiciousNotifPollInterval = null;
      latestScanPollInterval = null;
      registerPollInterval = null;
      adminPollInterval = null;
    }

    function restartPollingIntervals() {
      clearPollingIntervals();
      const scanMs = Math.max(1000, (parseInt(settingsData.refresh_today_scan || 5, 10) * 1000));
      const suspiciousMs = Math.max(1000, (parseInt(settingsData.refresh_suspicious_alerts || 10, 10) * 1000));
      const statsMs = 30000; // stats cached 30s server-side, refresh every 30s
      scanPollInterval = setInterval(loadScans, scanMs);
      statsPollInterval = setInterval(loadStats, statsMs);
      suspiciousPollInterval = setInterval(loadSuspicious, suspiciousMs);
      suspiciousNotifPollInterval = setInterval(checkSuspiciousNotifications, suspiciousMs);
      pollLatestScan();
      latestScanPollInterval = setInterval(pollLatestScan, 1000);
      registerPollInterval = setInterval(pollRegisterSignal, 1500);
      adminPollInterval = setInterval(pollAdminSignal, 1500);
      // initial loads
      loadStats();
      loadScans();
      checkSuspiciousNotifications();
    }

    // Theme switcher logic
    if (themeSwitcher) {
      const currentTheme = localStorage.getItem('theme') || 'light';
      if (currentTheme === 'dark') {
        document.body.classList.add('dark-mode');
      }
      themeSwitcher.addEventListener('click', () => {
        document.body.classList.toggle('dark-mode');
        let theme = 'light';
        if (document.body.classList.contains('dark-mode')) {
          theme = 'dark';
        }
        localStorage.setItem('theme', theme);
        if (settingThemeEl) settingThemeEl.checked = theme === 'dark';
      });
    }

    loadSettings();
    loadSmsStudents();
    loadDepartments();
    loadSections();
    loadDeviceStatus();
    setInterval(loadDeviceStatus, 15000);
    restartPollingIntervals();

    // Statistics cards collapsible toggle
    (function() {
      const toggleBtn = document.getElementById('statsToggleBtn');
      const statsSection = document.getElementById('statsSection');
      if (!toggleBtn || !statsSection) return;

      const plusIcon = '<path d="M12 5v14m0 0l-6-6m6 6l6-6"/>';
      const minusIcon = '<path d="M5 12h14"/>';

      function setCollapsed(collapsed) {
        statsSection.setAttribute('data-collapsed', collapsed ? '1' : '0');
        toggleBtn.setAttribute('title', collapsed ? 'Show Dashboard Statistics' : 'Hide Dashboard Statistics');
        toggleBtn.setAttribute('aria-label', collapsed ? 'Show Dashboard Statistics' : 'Hide Dashboard Statistics');
        toggleBtn.innerHTML = collapsed ? '<svg viewBox="0 0 24 24" aria-hidden="true">' + plusIcon + '</svg>' : '<svg viewBox="0 0 24 24" aria-hidden="true">' + minusIcon + '</svg>';
        localStorage.setItem('statsCollapsed', collapsed ? '1' : '0');
      }

      // Restore saved state
      const saved = localStorage.getItem('statsCollapsed');
      const isCollapsed = saved === null ? true : saved === '1';
      setCollapsed(isCollapsed);

      toggleBtn.addEventListener('click', function() {
        const currentlyCollapsed = statsSection.getAttribute('data-collapsed') === '1';
        setCollapsed(!currentlyCollapsed);
      });
    })();
  </script>

</body>
</html>
