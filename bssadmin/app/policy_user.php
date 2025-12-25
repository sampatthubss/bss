<?php
// app/policy_user.php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../lib/Permissions.php';
require_once __DIR__ . '/security.php';

function same_org(array $a, array $b): bool {
  return (int)($a['organization_id'] ?? 0) === (int)($b['organization_id'] ?? 0);
}

function branch_intersection(PDO $pdo, int $userA, int $userB): bool {
  $sql = "SELECT 1
          FROM user_branch ua
          JOIN user_branch ub ON ua.branch_id = ub.branch_id
          WHERE ua.user_id = ? AND ub.user_id = ?
          LIMIT 1";
  $st = $pdo->prepare($sql);
  $st->execute([$userA, $userB]);
  return (bool)$st->fetchColumn();
}

/** Can actor add/create users? */
function can_add_user(PDO $pdo, array $actor): bool {
  if (($actor['role_name'] ?? '') === 'Superadmin') return true;
  return can($pdo, $actor, 'user.create');
}

/** Can actor edit the target user? (includes self-edit rule) */
function can_edit_user(PDO $pdo, array $actor, array $target): bool {
  // Cross-org never
  if (!same_org($actor, $target)) return false;

  // Superadmin: can edit anyone
  if (($actor['role_name'] ?? '') === 'Superadmin') return true;

  $isSelf = ((int)$actor['user_id'] === (int)$target['user_id']);

  // Self edit allowed if the user has user.self.edit
  if ($isSelf && can($pdo, $actor, 'user.self.edit')) return true;

  // Editing others requires user.create
  if (!can($pdo, $actor, 'user.create')) return false;

  // Admins cannot edit Admins/Superadmins
  if (($actor['role_name'] ?? '') === 'Admin') {
    if (in_array(($target['role_name'] ?? ''), ['Admin','Superadmin'], true)) return $isSelf; // own record only handled above
    // And only within overlapping branches
    return branch_intersection($pdo, (int)$actor['user_id'], (int)$target['user_id']);
  }

  // RM/Staff: no editing others
  return false;
}

/** Can actor delete/deactivate the target user? */
function can_delete_user(PDO $pdo, array $actor, array $target): bool {
  if (!same_org($actor, $target)) return false;

  // Superadmin can delete anyone (if you allow deletes)
  if (($actor['role_name'] ?? '') === 'Superadmin') return can($pdo, $actor, 'user.create');

  // Self deletion usually disallowed; edit profile instead
  if ((int)$actor['user_id'] === (int)$target['user_id']) return false;

  // Only creators (user.create) can delete others; Admin cannot delete Admin/Superadmin
  if (!can($pdo, $actor, 'user.create')) return false;

  if (($actor['role_name'] ?? '') === 'Admin') {
    if (in_array(($target['role_name'] ?? ''), ['Admin','Superadmin'], true)) return false;
    return branch_intersection($pdo, (int)$actor['user_id'], (int)$target['user_id']);
  }

  return false;
}
