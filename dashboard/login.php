<?php
session_start();
require_once __DIR__ . '/../api/system/db.php';

$branding = [
  'system_title' => 'School Entrance Monitoring System',
  'school_name' => 'CAPSU GATE',
  'login_logo' => '../image/Capiz_State_University.png',
  'login_title' => 'Secured RFID Gate Access',
  'login_intro' => 'Ensuring a safe, smart, and efficient entry experience for {school_name} students, faculty, and staff.',
  'login_background' => '../image/capsu_pilar_gate.jpg',
];
$mysqli->query("CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(64) PRIMARY KEY,
  setting_value TEXT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");
$resolvedCol = $mysqli->query("SHOW COLUMNS FROM scans LIKE 'resolved'");
if (!$resolvedCol || $resolvedCol->num_rows === 0) {
    $mysqli->query("ALTER TABLE scans ADD COLUMN resolved TINYINT(1) NOT NULL DEFAULT 0");
}
$resolvedAtCol = $mysqli->query("SHOW COLUMNS FROM scans LIKE 'resolved_at'");
if (!$resolvedAtCol || $resolvedAtCol->num_rows === 0) {
    $mysqli->query("ALTER TABLE scans ADD COLUMN resolved_at TIMESTAMP NULL DEFAULT NULL");
}
$brandingResult = $mysqli->query(
  "SELECT setting_key, setting_value FROM settings
   WHERE setting_key IN ('system_title', 'school_name', 'login_logo', 'login_title', 'login_intro', 'login_background')"
);
if ($brandingResult) {
  while ($brandingRow = $brandingResult->fetch_assoc()) {
    if ($brandingRow['setting_value'] !== null && trim($brandingRow['setting_value']) !== '') {
      $branding[$brandingRow['setting_key']] = trim($brandingRow['setting_value']);
    }
  }
  $brandingResult->free();
}
$systemTitle = htmlspecialchars($branding['system_title'], ENT_QUOTES, 'UTF-8');
$schoolName = htmlspecialchars($branding['school_name'], ENT_QUOTES, 'UTF-8');
$loginLogo = htmlspecialchars($branding['login_logo'], ENT_QUOTES, 'UTF-8');
$loginTitle = htmlspecialchars($branding['login_title'], ENT_QUOTES, 'UTF-8');
$loginIntro = str_replace('{school_name}', $schoolName, $branding['login_intro']);
$loginIntro = htmlspecialchars($loginIntro, ENT_QUOTES, 'UTF-8');
$loginBackground = htmlspecialchars($branding['login_background'], ENT_QUOTES, 'UTF-8');

function is_local_dev_request(): bool {
  $remote_addr = $_SERVER['REMOTE_ADDR'] ?? '';
  $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
  return in_array($remote_addr, ['127.0.0.1', '::1'], true)
    || $host === 'localhost'
    || $host === '127.0.0.1'
    || $host === '[::1]';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dev_login'])) {
  if (!is_local_dev_request()) {
    http_response_code(403);
    echo 'Local dev login is only available on localhost.';
    exit;
  }
  $_SESSION['admin_uid'] = 'LOCAL-DEV';
  $_SESSION['admin_name'] = 'Local Dev';
  $_SESSION['admin_role'] = 'master';
  header('Location: index.php');
  exit;
}
if (isset($_SESSION['admin_uid'])) {
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?php echo $systemTitle; ?> - Admin Access</title>
  <style>
@import url('https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;600;700;800&family=IBM+Plex+Sans:wght@400;500;600&display=swap');

:root {
  --ink: #0f172a;
  --ink-muted: #64748b;
  --accent: #2563eb;
  --accent-deep: #1d4ed8;
  --accent-light: rgba(37, 99, 235, 0.1);
  --card: #ffffff;
  --stroke: #e2e8f0;
  --shadow-sm: rgba(0, 0, 0, 0.04);
  --shadow-md: rgba(0, 0, 0, 0.08);
  --success: #059669;
  --danger: #dc2626;
}

* { box-sizing: border-box; }
html { scroll-behavior: smooth; }

body {
  margin: 0;
  font-family: "IBM Plex Sans", system-ui, sans-serif;
  color: var(--ink);
  background: url('<?php echo $loginBackground; ?>') center/cover no-repeat fixed;
  min-height: 100vh;
  position: relative;
}

body::before {
  content: '';
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.6);
  backdrop-filter: blur(8px);
  -webkit-backdrop-filter: blur(8px);
  z-index: 0;
}

.page {
  min-height: 100vh;
  position: relative;
  z-index: 1;
  padding-top: 0;
  overflow-x: hidden;
}

.top-nav {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  z-index: 100;
  padding: 16px 32px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  background: rgba(255, 255, 255, 0.7);
  backdrop-filter: blur(12px);
  border-bottom: 1px solid rgba(255, 255, 255, 0.3);
}
.top-nav .brand {
  display: flex;
  align-items: center;
  gap: 10px;
  font-family: "Space Grotesk", system-ui, sans-serif;
  font-weight: 700;
  letter-spacing: 0.6px;
  text-transform: uppercase;
  font-size: 16px;
  color: var(--ink);
  text-decoration: none;
}
.top-nav .brand img {
  height: 40px;
  width: auto;
}
.top-nav .nav-links {
  display: flex;
  gap: 24px;
}
.top-nav .nav-links a {
  font-family: "IBM Plex Sans", system-ui, sans-serif;
  font-size: 14px;
  font-weight: 500;
  color: var(--ink-muted);
  text-decoration: none;
  transition: color 0.2s;
}
.top-nav .nav-links a:hover {
  color: var(--accent);
}

.app-layout {
  display: flex;
  min-height: 100vh;
  position: relative;
  z-index: 1;
}

.hero-section {
  flex: 0 0 55%;
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  justify-content: center;
  align-items: flex-start;
  padding: 80px 40px 80px 40px;
  text-align: left;
  margin-right: 40px;
}

.hero-content {
  max-width: 800px;
  margin: 0;
  padding: 40px;
}

.hero-kicker {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  font-family: "Space Grotesk", system-ui, sans-serif;
  font-size: 14px;
  font-weight: 800;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  color: var(--accent);
  margin-bottom: 20px;
}
.hero-kicker::before {
  content: '';
  display: inline-block;
  width: 6px;
  height: 6px;
  background: var(--accent);
  border-radius: 50%;
}
.hero-title {
  font-family: "Space Grotesk", system-ui, sans-serif;
  font-size: clamp(44px, 7vw, 72px);
  font-weight: 800;
  line-height: 1.05;
  margin: 0 0 24px;
  color: #ffffff;
  letter-spacing: -0.02em;
  text-shadow: 0 2px 4px rgba(0, 0, 0, 0.5);
}
.hero-title span {
  color: var(--accent);
}
.hero-sub {
  font-size: 20px;
  line-height: 1.6;
  color: var(--ink-muted);
  margin: 0 0 36px;
  max-width: 700px;
  text-shadow: 0 1px 3px rgba(0, 0, 0, 0.6);
}
.hero-actions {
  display: flex;
  gap: 16px;
}
.btn-primary {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 16px 32px;
  font-family: "Space Grotesk", system-ui, sans-serif;
  font-size: 16px;
  font-weight: 700;
  color: #fff;
  background: var(--accent);
  border: none;
  border-radius: 12px;
  cursor: pointer;
  text-decoration: none;
  transition: all 0.2s ease;
}
.btn-primary:hover {
  background: var(--accent-deep);
  transform: translateY(-2px);
  box-shadow: 0 8px 24px rgba(37, 99, 235, 0.3);
}
.btn-ghost {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 16px 32px;
  font-family: "Space Grotesk", system-ui, sans-serif;
  font-size: 16px;
  font-weight: 700;
  color: var(--ink);
  background: rgba(255, 255, 255, 0.8);
  border: 1px solid rgba(255, 255, 255, 0.5);
  border-radius: 12px;
  cursor: pointer;
  text-decoration: none;
  transition: all 0.2s ease;
}
.btn-ghost:hover {
  background: rgba(255, 255, 255, 0.9);
  transform: translateY(-2px);
}

.login-section {
  position: relative;
  z-index: 1;
  padding: 160px 24px;
  max-width: 520px;
  height: 100vh;
  display: flex;
  flex-direction: column;
}

.login-card {
  background: var(--card);
  border: 1px solid var(--stroke);
  border-radius: 20px;
  box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
  padding: 60px 40px 40px;
  display: flex;
  flex-direction: column;
  gap: 24px;
  margin-bottom: 40px;
}

.card-title {
  font-family: "Space Grotesk", system-ui, sans-serif;
  font-size: 26px;
  font-weight: 800;
  margin: 0;
  color: var(--ink);
}
.card-sub {
  margin: 0;
  color: var(--ink-muted);
  font-size: 16px;
  line-height: 1.6;
}
.scan-panel {
  display: flex;
  flex-direction: column;
  gap: 16px;
  padding: 20px;
  border-radius: 16px;
  background: #f8fafc;
  border: 1px dashed var(--stroke);
}
.scan-header {
  display: flex;
  align-items: center;
  gap: 14px;
}
.scan-icon {
  width: 56px;
  height: 56px;
  border-radius: 14px;
  background: var(--accent-light);
  display: grid;
  place-items: center;
  font-weight: 700;
  color: var(--accent);
  font-family: "Space Grotesk", system-ui, sans-serif;
  letter-spacing: 1px;
}
.status {
  font-size: 14px;
  color: var(--ink-muted);
}
.status strong { color: var(--ink); }
.log {
  font-size: 12px;
  color: var(--ink-muted);
}
.pill {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  background: rgba(37, 99, 235, 0.08);
  color: var(--accent-deep);
  font-size: 12px;
  font-weight: 600;
  padding: 8px 16px;
  border-radius: 999px;
  border: 1px solid rgba(37, 99, 235, 0.3);
}
.pulse {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--accent);
  box-shadow: 0 0 12px var(--accent);
  animation: pulse 1.4s ease-in-out infinite;
}
@keyframes pulse {
  0%, 100% { transform: scale(0.85); opacity: 0.6; }
  50% { transform: scale(1); opacity: 1; }
}
.dev-login {
  margin-top: 8px;
}
.dev-login form { margin: 0; }
.dev-login-btn {
  appearance: none;
  border: 1px solid var(--accent);
  background: var(--accent);
  color: #fff;
  width: 100%;
  border-radius: 12px;
  padding: 12px 16px;
  font: inherit;
  font-weight: 600;
  letter-spacing: 0.2px;
  cursor: pointer;
  transition: all 0.2s ease;
}
.dev-login-btn:hover {
  background: var(--accent-deep);
}
.dev-login-note {
  margin: 8px 0 0;
  font-size: 12px;
  color: var(--ink-muted);
}

.section {
  padding: 100px 24px;
  position: relative;
  z-index: 1;
}
.section:nth-child(even) {
  background: rgba(255, 255, 255, 0.4);
}
.section-header {
  text-align: center;
  margin-bottom: 60px;
}
.section-kicker {
  font-family: "Space Grotesk", system-ui, sans-serif;
  font-size: 13px;
  font-weight: 800;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  color: var(--accent);
  margin-bottom: 16px;
}
.section-kicker::before {
  content: '';
  display: inline-block;
  width: 6px;
  height: 6px;
  background: var(--accent);
  border-radius: 50%;
  margin-right: 10px;
}
.section-title {
  font-family: "Space Grotesk", system-ui, sans-serif;
  font-size: clamp(34px, 5vw, 56px);
  font-weight: 800;
  line-height: 1.1;
  margin: 0 0 20px;
  color: var(--ink);
  letter-spacing: -0.02em;
}
.section-sub {
  font-size: 20px;
  line-height: 1.7;
  color: var(--ink-muted);
  margin: 0;
  max-width: 800px;
  margin-left: auto;
  margin-right: auto;
}
.features-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: 24px;
  max-width: 1100px;
  margin: 0 auto;
}
.feature-card {
  background: rgba(255, 255, 255, 0.7);
  border: 1px solid rgba(255, 255, 255, 0.4);
  border-radius: 16px;
  padding: 32px;
  backdrop-filter: blur(8px);
  transition: transform 0.3s ease, box-shadow 0.3s ease;
}
.feature-card:hover {
  transform: translateY(-8px);
  box-shadow: 0 20px 40px rgba(0, 0, 0, 0.08);
}
.feature-icon {
  width: 56px;
  height: 56px;
  border-radius: 16px;
  background: var(--accent-light);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 28px;
  color: var(--accent);
  margin-bottom: 20px;
}
.feature-title {
  font-family: "Space Grotesk", system-ui, sans-serif;
  font-size: 18px;
  font-weight: 700;
  margin: 0 0 12px;
  color: var(--ink);
}
.feature-text {
  font-size: 15px;
  line-height: 1.7;
  color: var(--ink-muted);
  margin: 0;
}
.how-to-section {
  position: relative;
  overflow: hidden;
}
.how-to-bg {
  position: absolute;
  inset: 0;
  background: linear-gradient(135deg, rgba(37, 99, 235, 0.95) 0%, rgba(29, 78, 216, 0.95) 100%);
  z-index: 1;
}
.how-to-content {
  position: relative;
  z-index: 2;
  max-width: 1100px;
  margin: 0 auto;
  text-align: center;
}
.how-to-steps {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
  gap: 32px;
  margin-top: 60px;
}
.how-to-step {
  padding: 40px 32px;
  border-radius: 24px;
  background: rgba(255, 255, 255, 0.1);
  border: 1px solid rgba(255, 255, 255, 0.2);
  backdrop-filter: blur(10px);
  transition: transform 0.3s ease;
}
.how-to-step:hover {
  transform: translateY(-12px);
}
.step-number {
  font-family: "Space Grotesk", system-ui, sans-serif;
  font-size: 48px;
  font-weight: 800;
  color: rgba(255, 255, 255, 0.2);
  margin-bottom: 16px;
}
.how-to-step h3 {
  font-family: "Space Grotesk", system-ui, sans-serif;
  font-size: 20px;
  font-weight: 700;
  color: #fff;
  margin: 0 0 12px;
}
.how-to-step p {
  font-size: 16px;
  line-height: 1.7;
  color: rgba(255, 255, 255, 0.8);
  margin: 0;
}
.step-icon {
  width: 48px;
  height: 48px;
  border-radius: 16px;
  background: rgba(255, 255, 255, 0.2);
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 24px;
  font-size: 24px;
}
.footer {
  padding: 60px 24px;
  border-top: 1px solid rgba(255, 255, 255, 0.2);
  background: rgba(0, 0, 0, 0.2);
  color: var(--ink-muted);
  font-size: 14px;
  text-align: center;
}
.footer-content {
  max-width: 1000px;
  margin: 0 auto;
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 24px;
}
.footer-links {
  display: flex;
  gap: 24px;
}
.footer-links a {
  color: var(--ink-muted);
  text-decoration: none;
  font-size: 14px;
}
.footer-links a:hover {
  color: var(--accent);
}
@media (max-width: 900px) {
  .app-layout {
    flex-direction: column;
  }
  .top-nav {
    padding: 16px 24px;
    flex-direction: column;
    gap: 16px;
    align-items: stretch;
  }
  .top-nav .nav-links {
    flex-wrap: wrap;
    justify-content: center;
  }
  .hero-section {
    padding: 80px 24px 60px;
    text-align: center;
  }
  .hero-title {
    font-size: clamp(36px, 8vw, 56px);
  }
  .login-section {
    min-height: auto;
    padding: 40px 24px;
  }
  .login-card {
    padding: 24px;
  }
  .section {
    padding: 80px 24px;
  }
  .features-grid {
    grid-template-columns: 1fr;
  }
  .how-to-steps {
    grid-template-columns: 1fr;
    gap: 24px;
  }
  .footer-content {
    flex-direction: column;
    text-align: center;
    gap: 20px;
  }
}
</style>
</head>
<body>
  <div class="page">
    <nav class="top-nav">
      <div class="brand">
        <img src="<?php echo $loginLogo; ?>" alt="CAPSU Logo" class="brand-mark">
        <?php echo $systemTitle; ?>
      </div>
      <div class="nav-links">
        <a href="#features">Features</a>
        <a href="#how-to-use">How to Use</a>
        <a href="#login" class="btn-primary" style="padding: 10px 24px; font-size: 14px;">Login</a>
      </div>
    </nav>

    <div class="app-layout">
      <section class="hero-section">
        <div class="hero-content">
          <div class="hero-kicker">
            Secure Campus Access
          </div>
          <h1 class="hero-title">
            Smart RFID Entrance Monitoring<br>
            for <?php echo $schoolName; ?>
          </h1>
          <p class="hero-sub">
            <?php echo $loginIntro; ?>
          </p>
          <div class="hero-actions">
            <a href="#login" class="btn-primary">Access Admin Terminal</a>
            <a href="#how-to-use" class="btn-ghost">How It Works</a>
          </div>
        </div>
      </section>

      <section class="login-section" id="login">
        <div class="login-card">
          <h2 class="card-title">Admin Login</h2>
          <p class="card-sub">Scan your admin RFID card or enter credentials below.</p>
          <div class="scan-panel">
            <div class="scan-header">
              <div class="scan-icon">RFID</div>
              <div>
                <div class="status" id="statusText">Waiting for scan...</div>
                <div class="log" id="scanLog">No scans yet.</div>
              </div>
            </div>
            <div class="pill" id="pillState"><span class="pulse"></span>Listening for RFID scans</div>
          </div>
          <p class="card-sub">Tip: keep the card steady on the reader for 1-2 seconds.</p>
          <?php if (is_local_dev_request()): ?>
            <div class="dev-login">
              <form method="post">
                <input type="hidden" name="dev_login" value="1">
                <button type="submit" class="dev-login-btn">Developer Login</button>
              </form>
              <p class="dev-login-note">Local development login is available on this computer only.</p>
            </div>
          <?php endif; ?>
        </div>
      </section>
    </div>

    <section class="section" id="features">
      <div class="section-header">
        <div class="section-kicker">Features</div>
        <h2 class="section-title">Smart Campus Access Control</h2>
        <p class="section-sub">
          A comprehensive RFID-based entrance monitoring system designed for educational institutions.
        </p>
      </div>
      <div class="features-grid">
        <div class="feature-card">
          <div class="feature-icon">🎓</div>
          <h3 class="feature-title">Student Management</h3>
          <p class="feature-text">Track student entry and exit with real-time RFID card scanning and instant notifications.</p>
        </div>
        <div class="feature-card">
          <div class="feature-icon">👨‍🏫</div>
          <h3 class="feature-title">Faculty Access</h3>
          <p class="feature-text">Faculty members can use their RFID cards for seamless campus entry and exit tracking.</p>
        </div>
        <div class="feature-card">
          <div class="feature-icon">👔</div>
          <h3 class="feature-title">Staff Monitoring</h3>
          <p class="feature-text">Monitor staff attendance and movement patterns across campus facilities.</p>
        </div>
        <div class="feature-card">
          <div class="feature-icon">🚨</div>
          <h3 class="feature-title">Suspicious Detection</h3>
          <p class="feature-text">Automatically detect consecutive IN/IN or OUT/OUT scans that require administrative review.</p>
        </div>
        <div class="feature-card">
          <div class="feature-icon">📊</div>
          <h3 class="feature-title">Analytics Dashboard</h3>
          <p class="feature-text">View real-time statistics, peak hours, and historical scan data for better campus management.</p>
        </div>
        <div class="feature-card">
          <div class="feature-icon">📱</div>
          <h3 class="feature-title">Live Alerts</h3>
          <p class="feature-text">Receive instant notifications for suspicious activities and important scan events.</p>
        </div>
      </div>
    </section>

    <section class="section how-to-section" id="how-to-use">
      <div class="how-to-bg"></div>
      <div class="how-to-content">
        <div class="section-header" style="text-align: center;">
          <div class="section-kicker">How It Works</div>
          <h2 class="section-title" style="color: #fff;">Simple. Secure. Fast.</h2>
          <p class="section-sub" style="color: rgba(255,255,255,0.8); max-width: 700px; margin: 0 auto;">
            Getting started with the School Entrance Monitoring System is quick and straightforward. Follow these simple steps to begin monitoring campus access.
          </p>
        </div>
        <div class="how-to-steps">
          <div class="how-to-step">
            <div class="step-number">01</div>
            <div class="step-icon">🆔</div>
            <h3>Scan Your Card</h3>
            <p>Hold your RFID card near the reader at the entrance gate for 1-2 seconds.</p>
          </div>
          <div class="how-to-step">
            <div class="step-number">02</div>
            <div class="step-icon">✅</div>
            <h3>System Verification</h3>
            <p>The system verifies your card against the authorized user database in real-time.</p>
          </div>
          <div class="how-to-step">
            <div class="step-number">03</div>
            <div class="step-icon">🚪</div>
            <h3>Gate Access Granted</h3>
            <p>Authorized cards are granted immediate entry. The system logs your entry time automatically.</p>
          </div>
          <div class="how-to-step">
            <div class="step-number">04</div>
            <div class="step-icon">📊</div>
            <h3>Admin Review</h3>
            <p>Administrators can view logs, detect suspicious activity, and generate reports from the dashboard.</p>
          </div>
        </div>
      </div>
    </section>

    <footer class="footer">
      <div class="footer-content">
        <div>
          <strong style="color: var(--ink);"><?php echo $systemTitle; ?></strong>
          <p style="margin: 4px 0 0; font-size: 13px;">Ensuring a safe, smart, and efficient entry experience for <?php echo $schoolName; ?>.</p>
        </div>
        <div class="footer-links">
          <a href="#features">Features</a>
          <a href="#how-to-use">How to Use</a>
          <a href="#login">Admin Login</a>
        </div>
      </div>
    </footer>
  </div>

  <script>
    const ui = {
      status: document.getElementById('statusText'),
      log: document.getElementById('scanLog'),
      pill: document.getElementById('pillState')
    };
    const loginUi = {
      status: document.getElementById('loginStatusText'),
      log: document.getElementById('loginScanLog'),
      pill: document.getElementById('loginPillState')
    };
    const endpoints = {
      adminSignal: '../api/admin/get_admin_scan_signal.php?consume=1',
      adminLogin: '../api/admin/admin_login.php',
      dashboard: 'index.php'
    };
    const copy = {
      notAuthorized: 'Scan detected but not authorized.',
      waiting: 'Waiting for admin or Master Card',
      waitingNew: 'Waiting for a new scan...',
      verifying: 'Admin card detected. Verifying...',
      verifyingPill: 'Verifying admin card',
      networkError: 'Network error. Retrying...',
      scannerError: 'Unable to read scanner. Retrying...'
    };
    const sessionStartMs = Date.now();
    const staleGraceMs = 5000;
    const pollIntervalMs = 1000;
    function setStatus({ status, statusHtml, pill, log }) {
      if (statusHtml !== undefined) {
        ui.status.innerHTML = statusHtml;
      } else if (status !== undefined) {
        ui.status.textContent = status;
      }
      if (pill !== undefined) {
        ui.pill.textContent = pill;
      }
      if (log !== undefined) {
        ui.log.textContent = log;
      }
    }
    function setLoginStatus({ status, statusHtml, pill, log }) {
      if (statusHtml !== undefined) {
        loginUi.status.innerHTML = statusHtml;
      } else if (status !== undefined) {
        loginUi.status.textContent = status;
      }
      if (pill !== undefined) {
        loginUi.pill.textContent = pill;
      }
      if (log !== undefined) {
        loginUi.log.textContent = log;
      }
    }
    function parseSignalTime(value) {
      if (!value) {
        return NaN;
      }
      const normalized = value.includes('T') ? value : value.replace(' ', 'T');
      const parsed = Date.parse(normalized);
      return Number.isNaN(parsed) ? NaN : parsed;
    }
    async function fetchJson(url, options) {
      const res = await fetch(url, options);
      return res.json();
    }
    async function attemptLogin(uid) {
      try {
        const data = await fetchJson(endpoints.adminLogin, {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ uid })
        });
        if (data.ok) {
          setStatus({
            statusHtml: `Access granted. Welcome, <strong>${data.name}</strong>.`,
            pill: 'Redirecting...'
          });
          setTimeout(() => {
            window.location.href = endpoints.dashboard;
          }, 600);
        } else {
          const errorMessage = data && data.error ? data.error : copy.notAuthorized;
          setLoginStatus({ status: errorMessage, pill: copy.waiting });
        }
      } catch (err) {
        setLoginStatus({ status: copy.networkError });
      }
    }
    async function pollAdminSignal() {
      try {
        const data = await fetchJson(endpoints.adminSignal);
        if (!data.ok || !data.data) {
          return;
        }
        const signal = data.data;
        const signalMs = signal.ts ? signal.ts * 1000 : parseSignalTime(signal.created_at || '');
        if (Number.isFinite(signalMs) && signalMs < sessionStartMs - staleGraceMs) {
          setLoginStatus({
            log: `Last admin UID: ${signal.uid} (${signal.created_at || 'unknown time'})`,
            status: copy.waitingNew,
            pill: copy.waiting
          });
          return;
        }
        setLoginStatus({
          log: `Last admin UID: ${signal.uid} (${signal.created_at || 'just now'})`,
          status: copy.verifying,
          pill: copy.verifyingPill
        });
        await attemptLogin(signal.uid);
      } catch (err) {
        setLoginStatus({ status: copy.scannerError });
      }
    }
    pollAdminSignal();
    setInterval(pollAdminSignal, pollIntervalMs);
  </script>
</body>
</html>
