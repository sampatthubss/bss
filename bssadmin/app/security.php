<?php
// app/security.php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../lib/Permissions.php';
require_once __DIR__ . '/auth.php';

if (!function_exists('start_secure_session')) {
  function start_secure_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
              || (($_SERVER['SERVER_PORT'] ?? null) == 443);
    $cookieParams = session_get_cookie_params();
    session_set_cookie_params([
      'lifetime' => 0,
      'path'     => $cookieParams['path'] ?? '/',
      'domain'   => $cookieParams['domain'] ?? '',
      'secure'   => $secure,
      'httponly' => true,
      'samesite' => 'Lax',
    ]);

    session_start();
  }
}

if (!function_exists('csrf_token')) {
  function csrf_token(): string {
    if (session_status() !== PHP_SESSION_ACTIVE) {
      session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
      $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
  }
}

if (!function_exists('csrf_validate')) {
  function csrf_validate(string $token): bool {
    if (session_status() !== PHP_SESSION_ACTIVE) {
      session_start();
    }
    $saved = $_SESSION['csrf_token'] ?? '';
    // optional: rotate after successful validation
    $ok = is_string($token) && $saved !== '' && hash_equals($saved, $token);
    if ($ok) {
      // Uncomment to rotate tokens per successful POST
      // unset($_SESSION['csrf_token']);
    }
    return $ok;
  }
}

function login_throttled(): bool {
    // basic, session-scoped
    $_SESSION['login_attempts'] = $_SESSION['login_attempts'] ?? [];
    $attempts = &$_SESSION['login_attempts'];

    $windowSeconds = 900; // 15 minutes
    $maxAttempts   = 5;

    $now = time();
    // prune old attempts
    $attempts = array_filter($attempts, fn($ts) => ($now - $ts) <= $windowSeconds);

    return count($attempts) >= $maxAttempts;
}

function note_login_attempt(): void {
    $_SESSION['login_attempts'] = $_SESSION['login_attempts'] ?? [];
    $_SESSION['login_attempts'][] = time();
}

/** Load + cache permissions for current user (roles + overrides). */
function current_user_permissions(): array {
    static $cache = null;
    if ($cache !== null) return $cache;

    $u = current_user(); // your existing helper
    if (!$u) return $cache = [];

    $roleId = (int)($u['role_id'] ?? 0);
    $userId = (int)($u['id'] ?? $u['user_id'] ?? 0);

    $pdo = db();

    // 1) role permissions
    $st = $pdo->prepare("
        SELECT p.perm_key
        FROM role_permission rp
        JOIN permissions p ON p.permission_id = rp.permission_id
        WHERE rp.role_id = ?
    ");
    $st->execute([$roleId]);
    $perms = array_column($st->fetchAll(), 'perm_key');
    $grants = array_fill_keys($perms, true);

    // 2) user overrides (allow/deny)
    $st = $pdo->prepare("
        SELECT p.perm_key, up.allow
        FROM user_permission up
        JOIN permissions p ON p.permission_id = up.permission_id
        WHERE up.user_id = ?
    ");
    $st->execute([$userId]);
    foreach ($st->fetchAll() as $row) {
        $grants[$row['perm_key']] = ((int)$row['allow'] === 1);
    }

    return $cache = $grants;
}

/** Check a permission key. */
function user_can(string $perm): bool {
    $pdo  = db();
    $user = current_user($pdo);

    // Superadmin allow-all (role-based, no hard-coded IDs)
    if (($user['role_name'] ?? '') === 'Superadmin') {
        return true;
    }

    return can($pdo, $user, $perm);
}

/** Enforce permission: 403 + friendly redirect */
function require_permission(string $perm): void {
    if (!user_can($perm)) {
        // Use your flash+redirect pattern
        require_once __DIR__ . '/flash.php';
        flash('danger','You do not have permission to perform this action.');
        header('Location: /'); // or a safe page (e.g., /donations.php)
        exit;
    }
}
function csrf_verify(string $token): bool {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function user_is_super_admin(): bool {
    $u = current_user();            // from app/auth.php
    return (($u['role_name'] ?? '') === 'Superadmin');
}

function require_super_admin(): void {
    if (!user_is_super_admin()) {
        http_response_code(403);
        exit('Forbidden: Superadmin only');
    }
}

// ---- CSRF helpers for JSON + form endpoints ----
if (!function_exists('csrf_input_json')) {
  /** Parse JSON body once and cache it. Returns array or [] */
  function csrf_input_json(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $raw = file_get_contents('php://input');
    if (!$raw) return $cache = [];
    $data = json_decode($raw, true);
    return $cache = (is_array($data) ? $data : []);
  }
}

if (!function_exists('csrf_extract_token')) {
  /** Look for token in header, JSON body, or form fields. */
  function csrf_extract_token(): ?string {
    // 1) Header
    $hdr = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if (is_string($hdr) && $hdr !== '') return $hdr;

    // 2) JSON body
    $json = csrf_input_json();
    if (isset($json['csrf']) && is_string($json['csrf']) && $json['csrf'] !== '') {
      return $json['csrf'];
    }
    if (isset($json['_csrf']) && is_string($json['_csrf']) && $json['_csrf'] !== '') {
      return $json['_csrf'];
    }

    // 3) Form POST fields
    if (isset($_POST['csrf']) && is_string($_POST['csrf']) && $_POST['csrf'] !== '') {
      return $_POST['csrf'];
    }
    if (isset($_POST['_csrf']) && is_string($_POST['_csrf']) && $_POST['_csrf'] !== '') {
      return $_POST['_csrf'];
    }

    return null;
  }
}

if (!function_exists('csrf_check')) {
  /**
   * Enforce CSRF token for state-changing endpoints.
   * Sends 403 JSON on failure and exits.
   */
  function csrf_check(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
      session_start();
    }
    $token = csrf_extract_token();
    $ok = ($token !== null) && csrf_validate($token);
    if (!$ok) {
      http_response_code(403);
      header('Content-Type: application/json');
      echo json_encode([
        'ok' => false,
        'message' => 'CSRF validation failed',
      ]);
      exit;
    }
  }
}
