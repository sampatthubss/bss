<?php
// app/auth.php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
  session_start();
}

require_once __DIR__ . '/db.php';

/**
 * Returns true if a user id is in session.
 */
function is_logged_in(): bool {
  return !empty($_SESSION['uid']);
}

/**
 * Loads the current user from DB (by session uid), caches in $GLOBALS['currentUser'],
 * and returns it as an associative array. Returns null if not logged in or user not found.
 */
function current_user(?PDO $pdo = null): ?array {
  if (isset($GLOBALS['currentUser']) && is_array($GLOBALS['currentUser'])) {
    return $GLOBALS['currentUser'];
  }
  if (!is_logged_in()) return null;

  $pdo = $pdo ?: db();
  $st = $pdo->prepare("
    SELECT u.user_id,
           u.organization_id,
           u.branch_id,
           u.role_id, 
           r.role_name,
           u.email,
           u.name,
           u.phone,
           u.address,
           u.avatar_url,
           u.is_user_active
    FROM users u
    JOIN roles r ON r.role_id = u.role_id
    WHERE u.user_id = ?
    LIMIT 1
  ");
  $st->execute([ (int)$_SESSION['uid'] ]);
  $user = $st->fetch(PDO::FETCH_ASSOC) ?: null;

  if ($user) {
    $GLOBALS['currentUser'] = $user;
  }
  return $user;
}

/**
 * Ensures a user is logged in and active. If not, redirect or 401/403.
 * Call this at the top of every protected page.
 */
function require_login(): void {
  $pdo = db();
  $u = current_user($pdo);
  if (!$u) {
    // Not logged in
    if (php_sapi_name() !== 'cli') {
      header('Location: /login.php'); // adjust if your login path differs
    }
    http_response_code(302);
    exit;
  }
  if (empty($u['is_user_active'])) {
    // Logged in but disabled
    session_unset();
    session_destroy();
    http_response_code(403);
    exit('Account is inactive. Please contact your administrator.');
  }
}

/**
 * Convenience: call on successful login to set the session.
 * Use this in your login handler after verifying password.
 */
function establish_session_for_user(int $userId): void {
  $_SESSION['uid'] = $userId;
  // Optional: regenerate session id to prevent fixation
  if (function_exists('session_regenerate_id')) {
    session_regenerate_id(true);
  }
  // Clear any cached currentUser
  unset($GLOBALS['currentUser']);
}

/**
 * Log out helper.
 */
function logout(): void {
  session_unset();
  session_destroy();
}
/**
 * Authenticate by email + password.
 * Returns ['user_id' => int] on success, or false on failure.
 * (Does NOT start the session; your login.php calls establish_session_for_user().)
 */
function login_user(string $email, string $password) {
  $pdo = db();

  // Normalize email
  $email = trim(mb_strtolower($email));

  // If your system allows the same email in multiple orgs,
  // you'd also collect org at login. For now we assume emails are globally unique.
  $st = $pdo->prepare("
    SELECT u.user_id, u.password_hash, u.is_user_active
    FROM users u
    WHERE u.email = ?
    LIMIT 1
  ");
  $st->execute([$email]);
  $row = $st->fetch(PDO::FETCH_ASSOC);

  if (!$row) return false;                          // no such user
  if (empty($row['is_user_active'])) return false;  // disabled account

  if (!password_verify($password, (string)$row['password_hash'])) {
    return false;                                    // invalid password
  }

  // Optional: rehash if algorithm changed
  if (password_needs_rehash((string)$row['password_hash'], PASSWORD_DEFAULT)) {
    $newHash = password_hash($password, PASSWORD_DEFAULT);
    $upd = $pdo->prepare("UPDATE users SET password_hash=? WHERE user_id=?");
    $upd->execute([$newHash, (int)$row['user_id']]);
  }

  return ['user_id' => (int)$row['user_id']];
}

function user_is_admin(array $user): bool {
  // adapt to your role model – simplest:
  return (int)$user['role_id'] === 1 || strcasecmp($user['role_name'] ?? '', 'Admin') === 0;
}

function reset_password_by_email(PDO $pdo, string $email, string $newPassword): bool {
    $email = trim($email);
    if ($email === '' || $newPassword === '') return false;

    // hash the new password
    $hash = password_hash($newPassword, PASSWORD_DEFAULT);

    // Only reset for active users (optional: drop this clause if you want)
    $sql = "UPDATE users
            SET password_hash = :hash, updated_at = NOW()
            WHERE email = :email AND COALESCE(is_user_active,1) = 1
            LIMIT 1";
    $st = $pdo->prepare($sql);
    $st->bindValue(':hash',  $hash);
    $st->bindValue(':email', $email);
    $st->execute();
    return $st->rowCount() === 1;
}

/** Optional: throttle forgot-password attempts (per session) */
function forgot_throttled(): bool {
    if (!isset($_SESSION)) session_start();
    $key = 'forgot_pw_attempts';
    $windowSecs = 120;   // 2 minutes window
    $maxTries   = 5;     // max tries per window
    $now = time();

    $_SESSION[$key] = array_filter($_SESSION[$key] ?? [], fn($t) => ($now - $t) < $windowSecs);
    if (count($_SESSION[$key]) >= $maxTries) return true;

    return false;
}
function note_forgot_attempt(): void {
    if (!isset($_SESSION)) session_start();
    $_SESSION['forgot_pw_attempts'][] = time();
}
