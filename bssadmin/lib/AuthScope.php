<?php
// lib/AuthScope.php
function buildScopeClause(array $ctx, string $tableAlias = 't'): array {
  // $ctx: ['is_platform_superadmin', 'organization_id', 'role_name', 'user_id', 'admin_branch_id']
  $w = [];
  $p = [];

  if (empty($ctx['is_platform_superadmin'])) {
    $w[] = "$tableAlias.organization_id = ?";
    $p[] = (int)$ctx['organization_id'];
  }

  switch ($ctx['role_name']) {
    case 'Admin':
      // admin is single-branch
      $w[] = "$tableAlias.branch_id = ?";
      $p[] = (int)$ctx['admin_branch_id'];
      break;

    case 'Regional Manager':
      // donors assigned to RM (current assignments)
      $w[] = "$tableAlias.donor_id IN (
        SELECT dra.donor_id
        FROM donor_rm dra
        WHERE dra.rm_user_id = ?
      )";
      $p[] = (int)$ctx['user_id'];
      break;

    case 'Staff':
      // staff can belong to multiple branches
      $w[] = "$tableAlias.branch_id IN (
        SELECT ub.branch_id
        FROM user_branch ub
        WHERE ub.user_id = ?
      )";
      $p[] = (int)$ctx['user_id'];
      break;

    // superadmin or org-superuser: no extra branch/RM constraints here,
    // org filter already applied above (unless platform superadmin).
  }

  $sql = $w ? (' WHERE '.implode(' AND ', $w)) : '';
  return [$sql, $p];
}
