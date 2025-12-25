<?php
// lib/Permissions.php

declare(strict_types=1);

function loadEffectivePermissions(PDO $pdo, array $user): array {
  // Superadmin: allow all
  if (($user['role_name'] ?? '') === 'Superadmin') return ['*' => true];

  $roleId = (int)($user['role_id'] ?? 0);
  $userId = (int)($user['user_id'] ?? 0);

  // 1) Role permissions
  $sql = "SELECT p.perm_key
          FROM role_permission rp
          JOIN permissions p ON p.permission_id = rp.permission_id
          WHERE rp.role_id = ?";
  $st = $pdo->prepare($sql);
  $st->execute([$roleId]);
  $perms = array_fill_keys(array_column($st->fetchAll(PDO::FETCH_ASSOC), 'perm_key'), true);

  // 2) User overrides (allow=1 adds; if you support deny, handle it here)
  $sql2 = "SELECT p.perm_key
           FROM user_permission up
           JOIN permissions p ON p.permission_id = up.permission_id
           WHERE up.user_id = ? AND up.allow = 1";
  $st2 = $pdo->prepare($sql2);
  $st2->execute([$userId]);
  foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $perms[$row['perm_key']] = true;
  }

  return $perms;
}

function can(PDO $pdo, array $user, string $perm): bool {
  if (($user['role_name'] ?? '') === 'Superadmin') return true;
  static $cache = [];
  $uid = (int)($user['user_id'] ?? 0);
  if (!isset($cache[$uid])) {
    $cache[$uid] = loadEffectivePermissions($pdo, $user);
  }
  $eff = $cache[$uid];
  if (!empty($eff['*'])) return true;
  return !empty($eff[$perm]);
}
