<?php
declare(strict_types=1);

function pdo_in_clause(array $values): array {
    $values = array_values(array_unique(array_map('intval', $values)));
    if (empty($values)) return ['sql' => '(NULL)', 'params' => []]; // always false
    $placeholders = implode(',', array_fill(0, count($values), '?'));
    return ['sql' => "($placeholders)", 'params' => $values];
}

/**
 * Returns rows:
 *   user_id, name, email, phone, is_user_active,
 *   branches_csv (CSV of the RM's branches within scope),
 *   assigned_count (distinct donors assigned to the RM who donated in the scoped branches)
 *
 * Scope rules:
 * - Visibility: RM must share >=1 branch with the viewing admin (via user_branch ∩ visibleBranchIds).
 * - Branch "scope" for counts/labels = selectedBranchId (if within visible set) else all visibleBranchIds.
 * - Donor count uses donations.branch_id for scoping because donors don’t carry branch_id.
 */
function get_rm_users_visible(PDO $pdo, int $orgId, array $visibleBranchIds, ?int $selectedBranchId = null): array
{
    if (empty($visibleBranchIds)) return [];

    $scopeBranchIds = $visibleBranchIds;
    if (!empty($selectedBranchId) && in_array((int)$selectedBranchId, $visibleBranchIds, true)) {
        $scopeBranchIds = [(int)$selectedBranchId];
    }

    $inVisible     = pdo_in_clause($visibleBranchIds); // for visibility gate
    $inScopeForAgg = pdo_in_clause($scopeBranchIds);   // for branch list + donor counts

    $sql = "
      SELECT
        u.user_id,
        u.name,
        u.email,
        u.phone,
        u.is_user_active,

        /* RM's branches (limited to scope set) */
        COALESCE(
          GROUP_CONCAT(DISTINCT b2.branch_name ORDER BY b2.branch_name SEPARATOR ', '),
          '-'
        ) AS branches_csv,

        /* DISTINCT donors assigned to RM with at least one donation in scoped branches */
        COALESCE(dc.assigned_count, 0) AS assigned_count

      FROM users u

      /* visibility: RM must share >=1 visible branch with the viewer */
      INNER JOIN user_branch ubv
        ON ubv.user_id = u.user_id
       AND ubv.branch_id IN {$inVisible['sql']}

      /* aggregate RM's branches within scope */
      LEFT JOIN user_branch uba
        ON uba.user_id = u.user_id
       AND uba.branch_id IN {$inScopeForAgg['sql']}
      LEFT JOIN branch b2
        ON b2.branch_id = uba.branch_id

      /* donor counts: donors -> donations for branch scope */
      LEFT JOIN (
        SELECT d.rm_user_id, COUNT(DISTINCT d.donor_id) AS assigned_count
        FROM donors d
        JOIN donations t
          ON t.donor_id = d.donor_id
        WHERE d.rm_user_id IS NOT NULL
          AND d.organization_id = ?
          AND t.organization_id = ?
          AND t.branch_id IN {$inScopeForAgg['sql']}
        GROUP BY d.rm_user_id
      ) dc
        ON dc.rm_user_id = u.user_id

      WHERE
        u.role_id = 3
        AND u.organization_id = ?
        AND u.is_user_active IN (0,1)

      GROUP BY
        u.user_id, u.name, u.email, u.phone, u.is_user_active, dc.assigned_count

      ORDER BY u.name ASC
    ";

    $params = array_merge(
        $inVisible['params'],          // ubv
        $inScopeForAgg['params'],      // uba/b2
        [$orgId, $orgId],              // dc subquery: d.organization_id, t.organization_id
        $inScopeForAgg['params'],      // dc subquery: t.branch_id IN (...)
        [$orgId]                       // main WHERE u.organization_id = ?
    );

    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}
