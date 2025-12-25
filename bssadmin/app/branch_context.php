<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

/**
 * Validate a branch is visible to the user (incl. Superadmin rules).
 */
function user_can_use_branch(PDO $pdo, array $user, int $branchId): bool {
  $roleName  = (string)($user['role_name'] ?? '');
  $orgId     = (int)($user['organization_id'] ?? 0);

  if ($branchId <= 0) return false;

  // Superadmin: any active branch within their org
  if (strcasecmp($roleName, 'Superadmin') === 0) {
    $st = $pdo->prepare("SELECT COUNT(*) FROM branch WHERE branch_id=? AND organization_id=? AND is_active=1");
    $st->execute([$branchId, $orgId]);
    return (int)$st->fetchColumn() > 0;
  }

  // Others: must be mapped via user_branch and branch is active
  $st = $pdo->prepare("
    SELECT COUNT(*)
    FROM user_branch ub
    JOIN branch b ON b.branch_id = ub.branch_id
    WHERE ub.user_id = ? AND ub.branch_id = ? AND b.organization_id = ? AND b.is_active = 1
  ");
  $st->execute([(int)$user['user_id'], $branchId, $orgId]);
  return (int)$st->fetchColumn() > 0;
}

/** Set active branch in session (after validating). */
function set_active_branch(PDO $pdo, array $user, int $branchId): bool {
  if (user_can_use_branch($pdo, $user, $branchId)) {
    $_SESSION['active_branch_id'] = $branchId;
    return true;
  }
  return false;
}

/** Get active branch; if missing/invalid, choose a sensible default. */
function get_active_branch(PDO $pdo, array $user): int {
  $stored = (int)($_SESSION['active_branch_id'] ?? 0);
  if ($stored > 0 && user_can_use_branch($pdo, $user, $stored)) {
    return $stored;
  }

  // Default = first visible branch
  $roleName = (string)($user['role_name'] ?? '');
  $orgId    = (int)($user['organization_id'] ?? 0);

  if (strcasecmp($roleName, 'Superadmin') === 0) {
    $st = $pdo->prepare("SELECT branch_id FROM branch WHERE organization_id=? AND is_active=1 ORDER BY branch_name LIMIT 1");
    $st->execute([$orgId]);
  } else {
    $st = $pdo->prepare("
      SELECT b.branch_id
      FROM user_branch ub
      JOIN branch b ON b.branch_id = ub.branch_id AND b.is_active=1
      WHERE ub.user_id=? AND b.organization_id=?
      ORDER BY b.branch_name
      LIMIT 1
    ");
    $st->execute([(int)$user['user_id'], $orgId]);
  }

  $fallback = (int)$st->fetchColumn();
  $_SESSION['active_branch_id'] = $fallback ?: 0;
  return (int)$_SESSION['active_branch_id'];
}
