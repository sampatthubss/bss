<?php
declare(strict_types=1);

/**
 * QUICK SANITY TEST (safe to delete after use)
 * - Verifies document root points to /public
 * - Checks asset visibility (assets/img/logo.png)
 * - Tries to include config from ../app (non-public)
 * - Attempts DB connection via PDO and runs SELECT 1
 *
 * HOW TO USE:
 * 1) Upload this file into your public/ folder (the subdomain's document root).
 * 2) Open https://<your-subdomain>/test.php
 * 3) Remove this file after testing.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

/* ---------- helpers ---------- */
function badge(bool $ok, string $msgOk, string $msgFail): string {
    $bg = $ok ? '#16a34a' : '#dc2626';
    $txt = $ok ? $msgOk : $msgFail;
    return '<span style="background:'.$bg.';color:#fff;padding:4px 8px;border-radius:6px;font:12px/1.2 system-ui">'.$txt.'</span>';
}
function pre($v): string {
    return '<pre style="background:#0b1020;color:#e6edf3;padding:12px;border-radius:8px;overflow:auto;font:12px/1.4 ui-monospace;">'
         . htmlspecialchars(print_r($v, true)) . '</pre>';
}

/* ---------- path checks ---------- */
$docRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
$dir     = __DIR__;
$expectEndsWithPublic = str_ends_with(str_replace('\\','/',$dir), '/public');

$assetPath = __DIR__ . '/assets/img/logo.png';
$assetExists = is_file($assetPath);

/* ---------- try to load app config from outside public ---------- */
$loadedConfigFrom = null;
$dbHost = $dbName = $dbUser = $dbPass = $dbCharset = null;

// Option A: load PHP config if you have one at ../app/config.php (adjust if needed)
if (is_file(__DIR__ . '/../app/config.php')) {
    $cfg = include __DIR__ . '/../app/config.php'; // Expect this file to return an array
    if (is_array($cfg)) {
        $dbHost   = $cfg['db']['host']   ?? null;
        $dbName   = $cfg['db']['name']   ?? null;
        $dbUser   = $cfg['db']['user']   ?? null;
        $dbPass   = $cfg['db']['pass']   ?? null;
        $dbCharset= $cfg['db']['charset']?? 'utf8mb4';
        $loadedConfigFrom = '../app/config.php';
    }
}

// Option B: load from a .env one level up (../.env or ../app/.env)
if (!$loadedConfigFrom) {
    $envCandidates = [__DIR__ . '/../.env', __DIR__ . '/../app/.env'];
    foreach ($envCandidates as $envFile) {
        if (is_file($envFile)) {
            $env = parse_ini_file($envFile, false, INI_SCANNER_RAW);
            if ($env) {
                $dbHost   = $env['DB_HOST']    ?? null;
                $dbName   = $env['DB_NAME']    ?? null;
                $dbUser   = $env['DB_USER']    ?? null;
                $dbPass   = $env['DB_PASS']    ?? null;
                $dbCharset= $env['DB_CHARSET'] ?? 'utf8mb4';
                $loadedConfigFrom = str_replace(__DIR__.'/', '', $envFile);
                break;
            }
        }
    }
}

// Option C: manual fallback (EDIT these temporarily if A/B not available)
if (!$loadedConfigFrom) {
    $dbHost = $dbHost ?: 'localhost';
    $dbName = $dbName ?: 'anakalitha';
    $dbUser = $dbUser ?: 'vlvv3629';
    $dbPass = $dbPass ?: 'VLvv@9263';
    $dbCharset = $dbCharset ?: 'utf8mb4';
}

/* ---------- DB test (PDO) ---------- */
$dbOk = false;
$dbMsg = '';
try {
    if ($dbHost && $dbName && $dbUser !== null) {
        $dsn = "mysql:host={$dbHost};dbname={$dbName};charset={$dbCharset}";
        $pdo = new PDO($dsn, $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT            => 5,
        ]);
        // Simple round-trip query
        $stmt = $pdo->query('SELECT 1 AS ok, NOW() AS server_time');
        $row  = $stmt->fetch();
        $dbOk = (bool)($row['ok'] ?? 0);
        $dbMsg = 'Connected and query OK. Server time: ' . ($row['server_time'] ?? 'n/a');
    } else {
        $dbMsg = 'DB credentials missing. Check config loading.';
    }
} catch (Throwable $e) {
    $dbMsg = 'DB error: ' . $e->getMessage();
}

/* ---------- render ---------- */
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>BSS Admin — Deployment Sanity Test</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  body{font:14px/1.5 system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif; background:#0b1020; color:#e6edf3; padding:24px;}
  .card{background:#11162a; border:1px solid #1f2a44; border-radius:12px; padding:16px 18px; margin:14px 0;}
  h1{font-size:20px; margin:0 0 8px}
  h2{font-size:16px; margin:0 0 12px; color:#b9c4e2;}
  .row{display:grid; grid-template-columns: 220px 1fr; gap:10px; margin:8px 0; align-items:center;}
  .muted{color:#93a2c8;}
  code{background:#0b1226; border:1px solid #1f2a44; padding:2px 6px; border-radius:6px;}
  .ok {color:#4ade80;}
  .bad{color:#f87171;}
</style>
</head>
<body>

<h1>🚀 BSS Admin — Deployment Sanity Test</h1>

<div class="card">
  <h2>1) Document Root & Paths</h2>
  <div class="row"><div>__DIR__:</div><div><?= pre($dir) ?></div></div>
  <div class="row"><div>DOCUMENT_ROOT:</div><div><?= pre($docRoot) ?></div></div>
  <div class="row">
    <div>Subdomain points to <code>/public</code>?</div>
    <div><?= badge($expectEndsWithPublic, 'Yes', 'No / Check subdomain document root') ?></div>
  </div>
</div>

<div class="card">
  <h2>2) Asset Visibility (public/assets/...)</h2>
  <div class="row"><div>File exists:</div><div><?= badge($assetExists, 'assets/img/logo.png found', 'assets/img/logo.png not found') ?></div></div>
  <div class="row"><div>Inline preview:</div>
    <div>
      <img src="assets/img/logo.png" alt="logo preview" style="height:48px;border-radius:8px;vertical-align:middle;border:1px solid #1f2a44;padding:4px;background:#0b1226">
      <div class="muted">If the image above doesn’t show, check the <code>assets/</code> path and file permissions.</div>
    </div>
  </div>
</div>

<div class="card">
  <h2>3) Config Loading (outside public)</h2>
  <div class="row"><div>Loaded from:</div><div><?= pre($loadedConfigFrom) ?></div></div>
  <div class="row"><div>DB Host / Name:</div><div><?= pre(($dbHost ?? 'n/a') . '  /  ' . ($dbName ?? 'n/a')) ?></div></div>
  <div class="row"><div>DB User:</div><div><?= pre($dbUser ?? 'n/a') ?></div></div>
  <div class="muted">Tip: Prefer storing secrets in <code>../app/config.php</code> or <code>../.env</code> so they’re not web-accessible.</div>
</div>

<div class="card">
  <h2>4) Database Connectivity (PDO MySQL)</h2>
  <div class="row"><div>Status:</div><div><?= badge($dbOk, 'Connected & SELECT 1 OK', 'Failed') ?></div></div>
  <div class="row"><div>Details:</div><div><?= pre($dbMsg) ?></div></div>
  <?php if (!$dbOk): ?>
  <div class="muted">If you see a failure, check: DB host, user, pass, database name, and allowlist (if any). On Hostinger, host is often <code>localhost</code>.</div>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Cleanup</h2>
  <div>✅ Once everything looks good, <strong>delete <code>test.php</code></strong> from <code>/public</code>.</div>
</div>

</body>
</html>
