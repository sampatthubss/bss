<?php
// app/org_service.php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function get_org_id_for_branch(int $branchId): int {
    $st = db()->prepare("SELECT organization_id FROM branch WHERE branch_id = ?");
    $st->execute([$branchId]);
    return (int)($st->fetchColumn() ?: 0);
}

/**
 * Returns branch & organization context for a branch id.
 * ['branch_name','organization_id','organization_name','organization_code']
 */
function get_branch_org_ctx(int $branchId): array {
    $sql = "
        SELECT
            b.branch_id,
            b.branch_name,
            o.organization_id,
            o.organization_name,
            o.organization_code
        FROM branch b
        JOIN organization o ON o.organization_id = b.organization_id
        WHERE b.branch_id = ?
        LIMIT 1
    ";
    $stmt = db()->prepare($sql);
    $stmt->execute([$branchId]);
    $row = $stmt->fetch() ?: [];

    // Friendly fallbacks if columns/values differ or are empty
    $row['branch_name']        = $row['branch_name']        ?? 'Branch';
    $row['organization_name']  = $row['organization_name']  ?? 'Organization';
    $row['organization_code']  = $row['organization_code']
        ?? mb_strtoupper(mb_substr((string)$row['organization_name'], 0, 3));

    return $row;
}

function receipt_scope_key(int $branchId): array {
    // returns [scope_type, scope_id] for the counter row
    $scope = RECEIPT_NUMBER_SCOPE;
    if ($scope === 'org') {
        return ['org', get_org_id_for_branch($branchId)];
    }
    if ($scope === 'global') {
        return ['global', 0];
    }
    // default branch
    return ['branch', $branchId];
}

function user_allowed_branch_ids(array $user): array {
    $uid = (int)($user['user_id'] ?? 0);
    if ($uid <= 0) return [];

    $pdo = db();
    // Pull branches from user_branch; if none, fall back to users.branch_id if present (>0)
    $st = $pdo->prepare("SELECT branch_id FROM user_branch WHERE user_id = ?");
    $st->execute([$uid]);
    $rows = $st->fetchAll(PDO::FETCH_COLUMN, 0);

    $out = array_map('intval', $rows ?: []);
    if (!$out) {
        $fallback = (int)($user['branch_id'] ?? 0);
        if ($fallback > 0) $out = [$fallback];
    }
    // Superadmins: allow all branches in their org
    if (($user['role_name'] ?? '') === 'Superadmin') {
        $orgId = (int)($user['organization_id'] ?? 0);
        if ($orgId) {
            $st2 = $pdo->prepare("SELECT branch_id FROM branch WHERE organization_id=? AND is_active=1");
            $st2->execute([$orgId]);
            $out = array_map('intval', $st2->fetchAll(PDO::FETCH_COLUMN, 0));
        }
    }
    return array_values(array_unique($out));
}

/**
 * Decide which branch to use for actions/reports.
 * Priority:
 *  1) POST 'branch_id' if provided AND within user's allowed set.
 *  2) If only one allowed branch, use it.
 *  3) Otherwise return 0 to indicate “no selection”.
 */
function resolve_effective_branch_for_reports(array $user, array $post): int {
    $allowed = user_allowed_branch_ids($user);

    // Optional: temp debug
    error_log('REPORTSDBG ' . json_encode([
        'label'   => 'resolve_effective_branch_for_reports',
        'allowed' => $allowed,
        'post_branch' => isset($post['branch_id']) ? (int)$post['branch_id'] : null,
        'user_branch' => (int)($user['branch_id'] ?? 0),
    ]));

    if (!empty($post['branch_id'])) {
        $b = (int)$post['branch_id'];
        if (in_array($b, $allowed, true)) return $b;
    }
    if (count($allowed) === 1) return $allowed[0];

    return 0; // ambiguous; caller should handle
}

function get_user_branch_ids(PDO $pdo, int $userId): array {
  $st = $pdo->prepare("SELECT branch_id FROM user_branch WHERE user_id = ?");
  $st->execute([$userId]);
  return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}
