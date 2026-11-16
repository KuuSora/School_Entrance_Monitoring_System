<?php
session_start();

require_once __DIR__ . '/../api/system/db.php';

$branding = [
  'system_title' => 'School Entrance Monitoring System',
  'school_name' => 'CAPSU GATE',
  'login_logo' => '../image/Capiz_State_University.png',
  'login_title' => 'Secured RFID gate access',
  'login_intro' => 'Ensuring a safe, smart, and efficient entry experience for {school_name} students, faculty, and staff.',
  'login_background' => '../image/capsu_pilar_gate.jpg',
];
$mysqli->query("CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(64) PRIMARY KEY,
  setting_value TEXT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");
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
  <script>
    if ('scrollRestoration' in history) {
      history.scrollRestoration = 'manual';
    }
    window.scrollTo(0, 0);
  </script>
  <style>
/* Theme: professional (v2) */
@import url('https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;600;700&family=IBM+Plex+Sans:wght@400;500;600&display=swap');

:root {
  --bg: #071426;
  --ink: #f8fbff;
  --ink-muted: #b7c8dc;
  --accent: #69b8ff;
  --accent-deep: #2b74d6;
  --card: rgba(255, 255, 255, 0.97);
  --stroke: rgba(255, 255, 255, 0.2);
  --shadow-sm: rgba(3, 12, 28, 0.24);
  --shadow-md: rgba(3, 12, 28, 0.4);
}

* { box-sizing: border-box; }

html {
  scroll-behavior: smooth;
}

body {
  margin: 0;
  font-family: "IBM Plex Sans", system-ui, sans-serif;
  color: var(--ink);
  background: linear-gradient(120deg, rgba(4, 17, 36, .86), rgba(11, 64, 117, .55)), url('<?php echo $loginBackground; ?>') center/cover no-repeat fixed;
  min-height: 100vh;
  position: relative;
  overflow-x: hidden;
}

body.login-skeleton .layout {
  visibility: hidden;
}

body.login-skeleton .landing-guide {
  visibility: hidden;
}

body.login-skeleton .audience-section {
  visibility: hidden;
}

body.login-skeleton .section-nav {
  visibility: hidden;
}

body.login-skeleton .page::after {
  content: '';
  position: absolute;
  inset: 50% auto auto 50%;
  width: min(1180px, calc(100% - 48px));
  height: min(520px, calc(100vh - 80px));
  transform: translate(-50%, -50%);
  border-radius: 26px;
  background:
    linear-gradient(#dbe4ee 0 0) 7% 12% / 52px 52px no-repeat,
    linear-gradient(#dbe4ee 0 0) 7% 30% / min(46vw, 430px) 28px no-repeat,
    linear-gradient(#e5edf5 0 0) 7% 40% / min(40vw, 360px) 16px no-repeat,
    linear-gradient(#e5edf5 0 0) 7% 47% / min(44vw, 400px) 16px no-repeat,
    linear-gradient(#dbe4ee 0 0) 7% 62% / 118px 34px no-repeat,
    linear-gradient(#dbe4ee 0 0) 22% 62% / 132px 34px no-repeat,
    linear-gradient(#dbe4ee 0 0) 37% 62% / 112px 34px no-repeat,
    linear-gradient(#ffffff 0 0) 82% 50% / min(36vw, 390px) 390px no-repeat,
    linear-gradient(#dbe4ee 0 0) 70% 27% / 190px 18px no-repeat,
    linear-gradient(#e5edf5 0 0) 70% 36% / 250px 13px no-repeat,
    linear-gradient(#e5edf5 0 0) 70% 43% / 220px 13px no-repeat;
  box-shadow: 0 24px 70px rgba(3, 12, 28, .22);
  animation: skeletonPulse 1.5s ease-in-out infinite;
}

@keyframes skeletonPulse {
  0%, 100% { opacity: .72; }
  50% { opacity: 1; }
}

body::before {
  content: '';
  position: fixed;
  inset: 0;
  background: radial-gradient(circle at 18% 20%, rgba(105, 184, 255, .18), transparent 32%), linear-gradient(135deg, rgba(4, 17, 36, .12), rgba(4, 17, 36, .38));
  backdrop-filter: blur(3px);
  -webkit-backdrop-filter: blur(18px);
  z-index: 0;
}

.page {
  min-height: 100vh;
  display: block;
  padding: 0 24px 72px;
  position: relative;
  z-index: 1;
}

.section-nav {
  display: flex;
  justify-content: flex-end;
  width: min(1180px, 100%);
  margin: 0 auto;
  padding-top: 24px;
}

.section-nav-inner {
  display: inline-flex;
  align-items: center;
  gap: 24px;
}

.section-nav a {
  display: inline-flex;
  align-items: center;
  min-height: 36px;
  padding: 0 2px;
  color: #c6d9eb;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: .08em;
  text-decoration: none;
  text-transform: uppercase;
  transition: background .2s ease, color .2s ease, transform .2s ease;
}

.section-nav a:hover {
  color: #ffffff;
  transform: translateY(-1px);
}

.section-nav a:focus-visible {
  outline: 2px solid #8bd0ff;
  outline-offset: 3px;
}

.layout {
  width: min(1180px, 100%);
  min-height: calc(100vh - 60px);
  display: grid;
  grid-template-columns: minmax(0, 1.2fr) minmax(0, 0.9fr);
  gap: clamp(28px, 5vw, 72px);
  align-items: center;
  margin: 0 auto;
}

.landing-guide {
  width: min(1280px, calc(100% + 48px));
  margin: 0 auto;
  padding: clamp(78px, 10vw, 132px) clamp(24px, 7vw, 96px) 64px;
  border: 1px solid rgba(139, 208, 255, .18);
  border-radius: 38px;
  background:
    radial-gradient(circle at 88% 8%, rgba(105, 184, 255, .16), transparent 28%),
    linear-gradient(145deg, rgba(7, 33, 65, .95), rgba(3, 17, 36, .88));
  box-shadow: 0 28px 80px rgba(2, 12, 28, .34), inset 0 1px 0 rgba(255,255,255,.09);
  color: var(--ink);
}

.guide-heading {
  display: flex;
  align-items: end;
  justify-content: space-between;
  gap: 64px;
  margin-bottom: 64px;
  padding-bottom: 42px;
  border-bottom: 1px solid rgba(255,255,255,.13);
}

.guide-kicker {
  margin: 0 0 14px;
  color: #8bd0ff;
  font-size: 11px;
  font-weight: 800;
  letter-spacing: .2em;
  text-transform: uppercase;
}

.guide-heading h2 {
  margin: 0;
  color: #ffffff;
  font-family: "Space Grotesk", system-ui, sans-serif;
  font-size: clamp(36px, 5.5vw, 72px);
  line-height: .98;
  letter-spacing: -.03em;
}

.guide-heading p {
  max-width: 440px;
  margin: 0;
  color: var(--ink-muted);
  font-size: 16px;
  line-height: 1.8;
}

.guide-steps {
  display: grid;
  max-width: 980px;
  margin: 0 auto;
  gap: 24px;
}

.guide-step {
  display: grid;
  grid-template-columns: 116px minmax(0, 1fr);
  position: relative;
  align-items: center;
  min-height: 220px;
  padding: 42px 52px;
  border: 1px solid rgba(139, 208, 255, .2);
  border-radius: 26px;
  background: linear-gradient(160deg, rgba(17, 57, 98, .7), rgba(5, 26, 53, .58));
  box-shadow: inset 0 1px 0 rgba(255,255,255,.1);
  transition: transform .25s ease, border-color .25s ease, background .25s ease;
}

.guide-step:hover {
  transform: translateY(-6px);
  border-color: rgba(139, 208, 255, .55);
  background: linear-gradient(160deg, rgba(22, 72, 120, .82), rgba(5, 30, 60, .7));
}

.guide-step-number {
  display: grid;
  place-items: center;
  align-self: center;
  width: 76px;
  height: 76px;
  margin: 0;
  border: 1px solid rgba(255,255,255,.65);
  border-radius: 22px;
  background: #b9e2ff;
  color: #123d72;
  font-family: "Space Grotesk", sans-serif;
  font-size: 23px;
  font-weight: 700;
}

.guide-step h3 {
  margin: 0 0 12px;
  color: #ffffff;
  font-family: "Space Grotesk", sans-serif;
  font-size: clamp(24px, 3vw, 34px);
  letter-spacing: -.02em;
}

.guide-step-label {
  display: block;
  margin-bottom: 10px;
  color: #8bd0ff;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: .18em;
  text-transform: uppercase;
}

.guide-step p {
  margin: 0;
  color: #b7c8dc;
  font-size: 14px;
  line-height: 1.8;
}

.guide-step::after {
  content: '';
  position: absolute;
  top: auto;
  right: auto;
  bottom: -25px;
  left: 90px;
  width: 1px;
  height: 25px;
  background: #8bd0ff;
  z-index: 1;
}

.guide-step:last-child::after {
  display: none;
}

.guide-step::before {
  content: 'NEXT';
  position: absolute;
  right: 28px;
  bottom: 18px;
  color: rgba(139, 208, 255, .75);
  font-size: 9px;
  font-weight: 800;
  letter-spacing: .16em;
}

.guide-step:last-child::before {
  content: 'DONE';
  color: rgba(152, 235, 199, .8);
}

.guide-capabilities {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 16px;
  margin-top: 72px;
}

.capability {
  padding: 22px 24px;
  border-top: 2px solid rgba(139, 208, 255, .7);
  background: rgba(2, 15, 32, .35);
}

.capability strong {
  display: block;
  margin-bottom: 7px;
  color: #ffffff;
  font-family: "Space Grotesk", sans-serif;
  font-size: 15px;
}

.capability span {
  color: #9fb6cf;
  font-size: 12px;
  line-height: 1.6;
}

.landing-footer {
  display: flex;
  justify-content: space-between;
  gap: 20px;
  margin-top: 50px;
  padding: 24px 0 4px;
  border-top: 1px solid rgba(255,255,255,.16);
  color: #b7c8dc;
  font-size: 11px;
}

.landing-footer strong {
  color: #ffffff;
}

.audience-section {
  width: min(1280px, calc(100% + 48px));
  margin: 28px auto 0;
  padding: clamp(64px, 8vw, 112px) 0 84px;
  color: #10233d;
}

.audience-heading {
  display: flex;
  align-items: end;
  justify-content: space-between;
  gap: 40px;
  margin-bottom: 58px;
  padding: 0 clamp(24px, 7vw, 96px);
}

.audience-heading .guide-kicker {
  color: #8bd0ff;
}

.audience-heading h2 {
  max-width: 700px;
  margin: 0;
  color: #ffffff;
  font-family: "Space Grotesk", sans-serif;
  font-size: clamp(30px, 4vw, 52px);
  line-height: 1.05;
  letter-spacing: -.04em;
}

.audience-heading p {
  max-width: 390px;
  margin: 0;
  color: #b7c8dc;
  font-size: 14px;
  line-height: 1.75;
}

.audience-roles {
  display: grid;
  gap: 24px;
}

.role-card {
  display: grid;
  grid-template-columns: minmax(230px, .75fr) minmax(0, 1.25fr);
  gap: 52px;
  align-items: center;
  min-height: 330px;
  padding: 52px clamp(24px, 7vw, 96px);
  border-top: 1px solid rgba(38, 101, 157, .2);
  border-bottom: 1px solid rgba(38, 101, 157, .2);
  background: linear-gradient(110deg, rgba(236, 247, 255, .96), rgba(203, 229, 248, .7));
  box-shadow: inset 0 1px 0 rgba(255,255,255,.9);
}

.role-card:nth-child(2) {
  background: linear-gradient(110deg, #123f70, #0b2749 72%, #071a31);
}

.role-card:nth-child(3) {
  background: linear-gradient(110deg, rgba(255,255,255,.97), rgba(213, 234, 249, .82));
}

.role-card.featured {
  color: #ffffff;
  border-color: rgba(105, 184, 255, .5);
  box-shadow: 0 20px 46px rgba(12, 45, 80, .24);
}

.role-label {
  display: inline-flex;
  align-items: center;
  min-height: 28px;
  padding: 5px 10px;
  border-radius: 999px;
  background: rgba(46, 119, 181, .12);
  color: #2164a4;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: .14em;
  text-transform: uppercase;
}

.role-card.featured .role-label {
  background: rgba(139, 208, 255, .17);
  color: #bde5ff;
}

.role-card h3 {
  margin: 22px 0 12px;
  color: inherit;
  font-family: "Space Grotesk", sans-serif;
  font-size: clamp(28px, 3vw, 42px);
  line-height: 1.04;
  letter-spacing: -.03em;
}

.role-card > p {
  max-width: 430px;
  margin: 0;
  color: #56718c;
  font-size: 15px;
  line-height: 1.75;
}

.role-card.featured > p {
  color: #bad1e6;
}

.role-list {
  display: grid;
  gap: 18px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.role-list li {
  display: flex;
  gap: 10px;
  color: #284967;
  font-size: 14px;
  line-height: 1.5;
}

.role-card.featured .role-list li {
  color: #e2f1ff;
}

.role-list li::before {
  content: '✓';
  color: #2271b6;
  font-weight: 800;
}

.role-card.featured .role-list li::before {
  color: #8bd0ff;
}

.feature-strip {
  display: grid;
  grid-template-columns: 1.1fr repeat(3, 1fr);
  gap: 1px;
  margin: 72px clamp(24px, 7vw, 96px) 0;
  overflow: hidden;
  border: 1px solid rgba(38, 101, 157, .18);
  border-radius: 20px;
  background: rgba(38, 101, 157, .18);
}

.feature-intro,
.feature-item {
  padding: 26px 22px;
  background: rgba(238, 248, 255, .75);
}

.feature-intro {
  background: rgba(255,255,255,.74);
}

.feature-intro strong,
.feature-item strong {
  display: block;
  margin-bottom: 8px;
  color: #102f50;
  font-family: "Space Grotesk", sans-serif;
  font-size: 15px;
}

.feature-intro span,
.feature-item span {
  color: #5a748d;
  font-size: 12px;
  line-height: 1.55;
}

.site-footer {
  width: min(1280px, calc(100% + 48px));
  margin: 0 auto;
  padding: 58px clamp(24px, 7vw, 96px) 28px;
  border-top: 1px solid rgba(139, 208, 255, .2);
  color: #b7c8dc;
}

.site-footer-main {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 48px;
  padding-bottom: 42px;
}

.footer-brand {
  display: flex;
  align-items: center;
  gap: 14px;
  max-width: 360px;
}

.footer-brand img {
  width: 48px;
  height: 48px;
  object-fit: contain;
}

.footer-brand strong {
  display: block;
  margin-bottom: 6px;
  color: #ffffff;
  font-family: "Space Grotesk", sans-serif;
  font-size: 14px;
  letter-spacing: .04em;
  text-transform: uppercase;
}

.footer-brand span {
  color: #8fa9c1;
  font-size: 12px;
  line-height: 1.5;
}

.footer-links {
  display: flex;
  gap: 34px;
  align-items: flex-start;
}

.footer-links a {
  color: #c6d9eb;
  font-size: 12px;
  font-weight: 600;
  text-decoration: none;
}

.footer-links a:hover,
.footer-links a:focus-visible {
  color: #8bd0ff;
}

.footer-status {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  color: #a7e8c6;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: .08em;
  text-transform: uppercase;
}

.footer-status::before {
  content: '';
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #72e0a5;
  box-shadow: 0 0 12px rgba(114, 224, 165, .7);
}

.site-footer-bottom {
  display: flex;
  justify-content: space-between;
  gap: 20px;
  padding-top: 22px;
  border-top: 1px solid rgba(255,255,255,.1);
  color: #7892aa;
  font-size: 11px;
}

.site-footer-bottom strong {
  color: #b7c8dc;
}

.hero {
  display: grid;
  gap: 22px;
  align-content: center;
}

.brand {
  display: flex;
  align-items: center;
  gap: 12px;
  color: rgba(255, 255, 255, .88);
}

.brand .brand-mark {
  height: 70px;
  width: auto;
  vertical-align: middle;
}

.brand-name {
  max-width: 430px;
  color: #ffffff;
  font-family: "Space Grotesk", system-ui, sans-serif;
  font-size: clamp(18px, 2vw, 25px);
  font-weight: 700;
  line-height: 1.08;
  letter-spacing: .02em;
  text-transform: uppercase;
  text-shadow: 0 3px 20px rgba(0, 0, 0, .28);
}

.brand-name::after {
  content: 'OFFICIAL CAMPUS ACCESS SYSTEM';
  display: block;
  margin-top: 9px;
  color: #8bd0ff;
  font-size: 9px;
  font-weight: 700;
  letter-spacing: .18em;
}

.hero-title {
  font-family: "Space Grotesk", system-ui, sans-serif;
  font-size: clamp(32px, 4vw, 52px);
  font-weight: 700;
  line-height: 1.05;
  margin: 0;
  color: var(--ink);
  max-width: 650px;
  letter-spacing: -.04em;
}

.hero-title span { color: #8bd0ff; display: block; }

.hero-sub {
  margin: 0;
  color: var(--ink-muted);
  font-size: 16px;
  line-height: 1.7;
  max-width: 520px;
}

.hero-badges {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.badge {
  padding: 9px 12px;
  border-radius: 10px;
  border: 1px solid rgba(139, 208, 255, .3);
  background: rgba(255, 255, 255, .08);
  font-size: 12px;
  text-transform: uppercase;
  letter-spacing: 0.6px;
  color: #d7efff;
}

.hero-badges::before {
  content: 'SECURE CAMPUS ACCESS';
  width: 100%;
  color: #8bd0ff;
  font-size: 10px;
  font-weight: 700;
  letter-spacing: .16em;
}

.login-card {
  background: var(--card);
  border: 1px solid rgba(255, 255, 255, .65);
  border-radius: 26px;
  box-shadow: 0 24px 70px var(--shadow-md);
  padding: clamp(24px, 4vw, 38px);
  display: grid;
  gap: 22px;
  align-content: center;
}

.card-title {
  font-family: "Space Grotesk", system-ui, sans-serif;
  font-size: 23px;
  margin: 0;
  color: #10233d;
}

.card-sub {
  margin: 0;
  color: var(--ink-muted);
  font-size: 14px;
  line-height: 1.6;
}

.dev-login {
  display: grid;
  gap: 10px;
  margin-top: 16px;
  padding-top: 16px;
  border-top: 1px solid var(--stroke);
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
  cursor: pointer;
}

.dev-login-btn:hover {
  background: var(--accent-deep);
}

.dev-login-note {
  margin: 0;
  font-size: 12px;
  line-height: 1.5;
  color: var(--ink-muted);
}

.login-card > div:first-child::before {
  content: 'ADMIN CONSOLE';
  display: block;
  margin-bottom: 9px;
  color: var(--accent-deep);
  font-size: 10px;
  font-weight: 800;
  letter-spacing: .16em;
}

.scan-panel {
  display: grid;
  gap: 14px;
  padding: 20px;
  border-radius: 18px;
  border: 1px solid #dbeafe;
  background: linear-gradient(145deg, #f8fbff, #edf6ff);
  box-shadow: inset 0 1px 0 #fff;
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
  background: #dbeafe;
  display: grid;
  place-items: center;
  font-weight: 700;
  color: var(--accent);
  font-family: "Space Grotesk", system-ui, sans-serif;
  letter-spacing: 1px;
}

.status {
  font-size: 14px;
  color: #10233d;
  font-weight: 600;
}

.status strong { color: var(--ink); }

.log {
  font-size: 12px;
  color: #64748b;
}

.pill {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  background: #ffffff;
  color: var(--accent-deep);
  font-size: 12px;
  font-weight: 600;
  padding: 8px 12px;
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

@media (max-width: 900px) {
  .page { padding: 0 18px 48px; }
  .section-nav { justify-content: center; }
  .layout { grid-template-columns: 1fr; min-height: calc(100vh - 60px); max-width: 620px; }
  .hero { gap: 16px; }
  .hero-title { font-size: clamp(30px, 8vw, 44px); }
  .hero-sub { font-size: 14px; }
  .login-card { padding: 24px; }
  .landing-guide { padding: 72px 32px 44px; }
  .guide-heading { display: block; }
  .guide-heading p { margin-top: 18px; }
  .guide-steps { max-width: 720px; }
  .guide-step { padding: 34px 32px; }
  .guide-capabilities { grid-template-columns: 1fr; }
  .audience-section { padding: 64px 32px 48px; }
  .audience-heading { display: block; }
  .audience-heading p { margin-top: 18px; }
  .audience-roles { grid-template-columns: 1fr; }
  .role-card {
    grid-template-columns: 1fr;
    gap: 30px;
    min-height: 0;
  }
  .feature-strip { grid-template-columns: 1fr 1fr; }
  .feature-intro { grid-column: 1 / -1; }
  .site-footer { padding: 48px 32px 24px; }
  .site-footer-main { display: grid; gap: 28px; }
}

@media (max-width: 480px) {
  .page { padding: 0 14px 32px; }
  .brand .brand-mark { height: 48px; }
  .brand-name { font-size: 17px; }
  .hero-badges { display: grid; grid-template-columns: 1fr; }
  .badge { width: fit-content; }
  .login-card { border-radius: 20px; padding: 20px; }
  .scan-header { align-items: flex-start; }
  .landing-guide { border-radius: 24px; padding: 58px 20px 32px; }
  .guide-heading h2 { font-size: 38px; }
  .guide-steps { grid-template-columns: 1fr; }
  .guide-step {
    grid-template-columns: 62px minmax(0, 1fr);
    min-height: 0;
    padding: 32px 22px 42px;
  }
  .guide-step-number { width: 48px; height: 48px; border-radius: 15px; font-size: 16px; }
  .guide-step h3 { font-size: 21px; }
  .guide-step::after { left: 45px; }
  .guide-step::before { right: 20px; bottom: 16px; }
  .audience-section { padding: 52px 0 32px; }
  .audience-heading h2 { font-size: 34px; }
  .role-card { padding: 40px 20px; }
  .feature-strip { grid-template-columns: 1fr; }
  .feature-intro { grid-column: auto; }
  .site-footer { padding: 42px 20px 22px; }
  .footer-links { flex-wrap: wrap; gap: 18px 24px; }
  .site-footer-bottom { flex-direction: column; gap: 8px; }
  .landing-footer { flex-direction: column; gap: 8px; }
}

@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after {
    animation-duration: .01ms !important;
    transition-duration: .01ms !important;
  }
}
</style>
</head>
<body class="login-skeleton">
  <div class="page">
    <nav class="section-nav" aria-label="Landing page sections">
      <div class="section-nav-inner">
        <a href="#guideSection">How to Use</a>
        <a href="#rolesSection">Roles</a>
      </div>
    </nav>
    <div class="layout">
      <section class="hero">
        <div class="brand">
          <img src="<?php echo $loginLogo; ?>" alt="CAPSU Logo" class="brand-mark">
          <div class="brand-name"><?php echo $systemTitle; ?></div>
        </div>
        <h1 class="hero-title"><?php echo $loginTitle; ?> <span><?php echo $schoolName; ?></span></h1>
        <p class="hero-sub">
          <?php echo $loginIntro; ?>
        </p>
        <div class="hero-badges">
          <div class="badge">Admin Card Verified</div>
          <div class="badge">Master Card Accepted</div>
          <div class="badge">Live Scan Status</div>
        </div>
      </section>

      <aside class="login-card">
        <div>
          <h2 class="card-title">Access Terminal</h2>
          <p class="card-sub">Scan at the reader. Authorized cards are granted immediate entry.</p>
        </div>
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
      </aside>
    </div>

    <section class="landing-guide" id="guideSection" aria-labelledby="guideTitle">
      <div class="guide-heading">
        <div>
          <p class="guide-kicker">Simple four-step workflow</p>
          <h2 id="guideTitle">How to use the entrance system</h2>
        </div>
        <p>Follow the secure process below to manage authorized entry and keep the campus movement record accurate.</p>
      </div>
      <div class="guide-steps">
        <article class="guide-step">
          <div class="guide-step-number">01</div>
          <div>
            <span class="guide-step-label">Step 1 &middot; Start here</span>
            <h3>Scan an admin card</h3>
            <p>Place an authorized Admin or Master Card on the RFID reader and keep it steady for one to two seconds.</p>
          </div>
        </article>
        <article class="guide-step">
          <div class="guide-step-number">02</div>
          <div>
            <span class="guide-step-label">Step 2 &middot; Verify</span>
            <h3>Wait for verification</h3>
            <p>The system checks the card securely and opens the correct dashboard only when access is approved.</p>
          </div>
        </article>
        <article class="guide-step">
          <div class="guide-step-number">03</div>
          <div>
            <span class="guide-step-label">Step 3 &middot; Monitor</span>
            <h3>Monitor live scans</h3>
            <p>Use Live Preview to see entries, exits, active users, suspicious activity, and device status in real time.</p>
          </div>
        </article>
        <article class="guide-step">
          <div class="guide-step-number">04</div>
          <div>
            <span class="guide-step-label">Step 4 &middot; Complete</span>
            <h3>Review and export</h3>
            <p>Master Admins can review profiles and history, then filter, print, or download Daily Logs for reporting.</p>
          </div>
        </article>
      </div>
      <div class="guide-capabilities" aria-label="System capabilities">
        <div class="capability">
          <strong>Live visibility</strong>
          <span>See verified entry activity and reader status as it happens.</span>
        </div>
        <div class="capability">
          <strong>Role-based access</strong>
          <span>Keep profile history and sensitive actions available to the right administrator.</span>
        </div>
        <div class="capability">
          <strong>Audit-ready records</strong>
          <span>Filter, print, and export reliable daily logs whenever reporting is required.</span>
        </div>
      </div>
      <footer class="landing-footer">
        <span><strong><?php echo $schoolName; ?></strong> &middot; Secure campus access management</span>
        <span>RFID verified &middot; Live monitoring &middot; Audit-ready reports</span>
      </footer>
    </section>

    <section class="audience-section" id="rolesSection" aria-labelledby="audienceTitle">
      <div class="audience-heading">
        <div>
          <p class="guide-kicker">Built for every campus role</p>
          <h2 id="audienceTitle">One connected system. Clear actions for everyone.</h2>
        </div>
        <p>From the person entering the gate to the team reviewing reports, every user gets a simple and secure experience.</p>
      </div>

      <div class="audience-roles">
        <article class="role-card">
          <div class="role-card-copy">
            <span class="role-label">Students, faculty & staff</span>
            <h3>Use your RFID card</h3>
            <p>Move through the gate quickly while the system keeps a reliable record of your visit.</p>
          </div>
          <ul class="role-list">
            <li>Present your registered card at the reader</li>
            <li>Receive instant scan confirmation</li>
            <li>Let the system record entry and exit time</li>
          </ul>
        </article>
        <article class="role-card featured">
          <div class="role-card-copy">
            <span class="role-label">Regular admin</span>
            <h3>Keep the gate moving</h3>
            <p>Monitor activity from the dashboard and respond quickly when a scan needs attention.</p>
          </div>
          <ul class="role-list">
            <li>Watch Live Preview and recent scans</li>
            <li>Check active users and gate status</li>
            <li>Identify unauthorized or suspicious scans</li>
          </ul>
        </article>
        <article class="role-card">
          <div class="role-card-copy">
            <span class="role-label">Master Admin</span>
            <h3>Manage the full picture</h3>
            <p>Use elevated tools to understand user history, maintain records, and prepare reports.</p>
          </div>
          <ul class="role-list">
            <li>View profiles and personal scan history</li>
            <li>Review and filter Daily Logs</li>
            <li>Print or export operational reports</li>
          </ul>
        </article>
      </div>

      <div class="feature-strip" aria-label="System features">
        <div class="feature-intro">
          <strong>Everything in one place</strong>
          <span>A complete view of campus entrance activity.</span>
        </div>
        <div class="feature-item">
          <strong>Live monitoring</strong>
          <span>Real-time scan feed and status indicators.</span>
        </div>
        <div class="feature-item">
          <strong>Secure access</strong>
          <span>RFID verification with role-based permissions.</span>
        </div>
        <div class="feature-item">
          <strong>Reports</strong>
          <span>Search, sort, print, and download daily records.</span>
        </div>
      </div>
    </section>

    <footer class="site-footer">
      <div class="site-footer-main">
        <div class="footer-brand">
          <img src="<?php echo $loginLogo; ?>" alt="<?php echo $schoolName; ?> logo">
          <div>
            <strong><?php echo $schoolName; ?></strong>
            <span>Secure entrance monitoring for a safer, more connected campus.</span>
          </div>
        </div>
        <nav class="footer-links" aria-label="Footer navigation">
          <a href="#guideSection">How to Use</a>
          <a href="#rolesSection">Roles</a>
          <span class="footer-status">System ready</span>
        </nav>
      </div>
      <div class="site-footer-bottom">
        <span><strong><?php echo $systemTitle; ?></strong> &middot; Authorized access only</span>
        <span>&copy; <?php echo date('Y'); ?> <?php echo $schoolName; ?>. All rights reserved.</span>
      </div>
    </footer>
  </div>

  <script>
    window.addEventListener('DOMContentLoaded', () => {
      window.scrollTo(0, 0);
      document.body.classList.remove('login-skeleton');
    }, { once: true });

    const ui = {
      status: document.getElementById('statusText'),
      log: document.getElementById('scanLog'),
      pill: document.getElementById('pillState')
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
          setStatus({ status: errorMessage, pill: copy.waiting });
        }
      } catch (err) {
        setStatus({ status: copy.networkError });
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
          setStatus({
            log: `Last admin UID: ${signal.uid} (${signal.created_at || 'unknown time'})`,
            status: copy.waitingNew,
            pill: copy.waiting
          });
          return;
        }
        setStatus({
          log: `Last admin UID: ${signal.uid} (${signal.created_at || 'just now'})`,
          status: copy.verifying,
          pill: copy.verifyingPill
        });
        await attemptLogin(signal.uid);
      } catch (err) {
        setStatus({ status: copy.scannerError });
      }
    }

    pollAdminSignal();
    setInterval(pollAdminSignal, pollIntervalMs);
  </script>
</body>
</html>
