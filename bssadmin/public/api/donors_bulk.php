<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/bootstrap.php';
require_login();

require_once __DIR__ . '/../../app/db.php';
require_once __DIR__ . '/../../app/rm_service.php';
require_once __DIR__ . '/../../app/org_service.php';
require_once __DIR__ . '/../../app/security.php'; // csrf_check()

header('Content-Type: application/json');

try {
  csrf_check();

  $pdo   = db();
  $user  = current_user($pdo);
  $orgId = (int)$user['organization_id'];
  $uid   = (int)$user['user_id'];

  // Admins only
  if (!user_is_admin($user)) {
    http_response_code(403);
    echo json_encode(['ok'=>false,'message'=>'Forbidden']); exit;
  }

  $in = json_decode(file_get_contents('php://input'), true) ?? [];

  // Preview endpoint for table fetch
  if (($_GET['action'] ?? '') === 'preview') {
    $page = max(1, (int)($in['page'] ?? 1));
    $ps   = min(100, max(10, (int)($in['page_size'] ?? 50)));
    $offset = ($page-1)*$ps;

    $rows = fetch_scope_donors($pdo, $uid, $in['filter'] ?? [], $orgId, $ps, $offset);
    $total = count_scope_donors($pdo, $uid, $in['filter'] ?? [], $orgId);
    echo json_encode(['ok'=>true, 'total'=>$total, 'page'=>$page, 'page_size'=>$ps, 'rows'=>$rows]);
    exit;
  }

  // Bulk mutate
  $action   = (string)($in['action'] ?? '');
  $reason   = trim((string)($in['reason'] ?? ''));
  $ids      = array_values(array_map('intval', $in['donor_ids'] ?? []));
  $selectAll= !empty($in['select_all']);
  $filter   = $in['filter'] ?? [];

  if (!in_array($action, ['assign','reassign','clear'], true)) {
    throw new RuntimeException('Invalid action.');
  }

  $toRm   = isset($in['target_rm_user_id']) ? (int)$in['target_rm_user_id'] : null;
  $fromRm = isset($in['from_rm_user_id']) ? (int)$in['from_rm_user_id'] : null;

  if ($action === 'assign' && !$toRm) throw new RuntimeException('Target RM required.');
  if ($action === 'reassign' && (!$toRm || !$fromRm)) throw new RuntimeException('From & Target RM required.');

  // Validate target is an RM (for assign/reassign)
  if ($action !== 'clear') {
    if (!is_user_regional_manager($pdo, $toRm, $orgId)) {
      throw new RuntimeException('Target user is not a Regional Manager.');
    }
  }

  // Build candidate donors in scope
  if ($selectAll) {
    $ids = array_map('intval', array_column(fetch_scope_donors($pdo, $uid, $filter, $orgId, 100000, 0, true), 'donor_id'));
  }
  if (!$ids) throw new RuntimeException('No donors selected.');

  // Lock + read
  $place = implode(',', array_fill(0, count($ids), '?'));
  $st = $pdo->prepare("SELECT donor_id, rm_user_id FROM donors WHERE donor_id IN ($place) FOR UPDATE");
  $pdo->beginTransaction();
  $st->execute($ids);
  $rows = $st->fetchAll(PDO::FETCH_ASSOC);
  if (!$rows) { $pdo->rollBack(); throw new RuntimeException('No matching donors.'); }

  // If reassign, keep only those with rm_user_id = fromRm
  if ($action === 'reassign') {
    $rows = array_values(array_filter($rows, fn($r) => (int)$r['rm_user_id'] === $fromRm));
    if (!$rows) { $pdo->rollBack(); throw new RuntimeException('No donors currently under the source RM.'); }
    $ids = array_map(fn($r)=>(int)$r['donor_id'], $rows);
  }

  $ins = $pdo->prepare("INSERT INTO donor_rm_changes
      (donor_id, old_rm_user_id, new_rm_user_id, changed_by_user_id, reason)
      VALUES (?, ?, ?, ?, ?)");

  $changed = 0; $skipped = 0;

  if ($action === 'clear') {
    foreach ($rows as $r) {
      $old = (int)$r['rm_user_id'];
      if ($old === 0 || $old === null) { $skipped++; continue; }
      $ins->execute([(int)$r['donor_id'], $old, null, $uid, $reason ?: 'clear']);
      $changed++;
    }
    if ($changed) {
      $u = $pdo->prepare("UPDATE donors SET rm_user_id = NULL WHERE donor_id IN ($place)");
      $u->execute($ids);
    }
  } else {
    foreach ($rows as $r) {
      $old = (int)$r['rm_user_id'];
      if ($old === $toRm) { $skipped++; continue; }
      $ins->execute([(int)$r['donor_id'], $old ?: null, $toRm, $uid, $reason ?: $action]);
      $changed++;
    }
    if ($changed) {
      $u = $pdo->prepare("UPDATE donors SET rm_user_id = ? WHERE donor_id IN ($place)");
      $u->execute(array_merge([$toRm], $ids));
    }
  }

  $pdo->commit();
  echo json_encode(['ok'=>true,'changed'=>$changed,'skipped'=>$skipped]); exit;

} catch (Throwable $e) {
  if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
  http_response_code(400);
  echo json_encode(['ok'=>false,'message'=>$e->getMessage()]);
  exit;
}

/**
 * Utilities
 */

function is_user_regional_manager(PDO $pdo, int $userId, int $orgId): bool {
  $sql = "SELECT 1
          FROM users u
          JOIN roles r ON r.role_id = u.role_id
          WHERE u.user_id = ? AND u.organization_id = ?
            AND COALESCE(u.is_user_active,1) = 1
            AND (r.role_name = 'Regional Manager' OR r.role_name = 'RM' OR r.role_id = 3)
          LIMIT 1";
  $st = $pdo->prepare($sql);
  $st->execute([$userId, $orgId]);
  return (bool)$st->fetchColumn();
}

/**
 * Fetch donors in admin scope + filter
 * @param bool $idsOnly If true, return minimal rows with donor_id only
 */
function fetch_scope_donors(PDO $pdo, int $actorUserId, array $filter, int $orgId, int $limit, int $offset, bool $idsOnly=false): array {
  $q        = trim((string)($filter['q'] ?? ''));
  $onlyUn   = !empty($filter['only_unassigned']) ? 1 : 0;
  $currRmId = isset($filter['current_rm_user_id']) && $filter['current_rm_user_id'] !== '' ? (int)$filter['current_rm_user_id'] : null;

  // actor branch list
  $branchIds = get_user_branch_ids($pdo, $actorUserId);
  $branchIds = array_map('intval', $branchIds);
  if (!$branchIds) { $branchIds = [-1]; }
  $inBranches = implode(',', array_fill(0, count($branchIds), '?'));

  $sqlDonorsByDonation = "
    SELECT DISTINCT dn.donor_id
    FROM donations dn
    WHERE dn.is_deleted = 0
      AND dn.branch_id IN ($inBranches)
  ";
  $sqlRmsInBranches = "
    SELECT DISTINCT ub.user_id
    FROM user_branch ub
    WHERE ub.branch_id IN ($inBranches)
  ";

  $select = $idsOnly
    ? "d.donor_id"
    : "d.donor_id, d.donor_name, d.phone, d.pan_masked AS pan, d.rm_user_id, u.name AS rm_name";

  // params for the two IN subqueries
  $base = array_merge($branchIds, $branchIds);

  // ✅ parenthesize the scope, then AND filters
  $where = " WHERE ( d.donor_id IN ($sqlDonorsByDonation) OR d.rm_user_id IN ($sqlRmsInBranches) )";
  $filterParams = [];

  // keep results inside the same organization (optional but recommended)
  $where .= " AND d.organization_id = ?";
  $filterParams[] = $orgId;

  if ($currRmId) { $where .= " AND d.rm_user_id = ?"; $filterParams[] = $currRmId; }
  if ($onlyUn)   { $where .= " AND d.rm_user_id IS NULL"; }
  if ($q !== '') {
    $where .= " AND (d.donor_name LIKE ? OR d.phone LIKE ? OR d.pan_masked LIKE ?)";
    $like = "%$q%"; array_push($filterParams, $like, $like, $like);
  }

  $sql = "
    SELECT $select
    FROM donors d
    LEFT JOIN users u ON u.user_id = d.rm_user_id
    $where
    ORDER BY d.donor_name
    LIMIT $limit OFFSET $offset
  ";
  $st = $pdo->prepare($sql);
  $st->execute(array_merge($base, $filterParams));
  return $st->fetchAll(PDO::FETCH_ASSOC);
}

function count_scope_donors(PDO $pdo, int $actorUserId, array $filter, int $orgId): int {
  $q        = trim((string)($filter['q'] ?? ''));
  $onlyUn   = !empty($filter['only_unassigned']) ? 1 : 0;
  $currRmId = isset($filter['current_rm_user_id']) && $filter['current_rm_user_id'] !== '' ? (int)$filter['current_rm_user_id'] : null;

  $branchIds = get_user_branch_ids($pdo, $actorUserId);
  $branchIds = array_map('intval', $branchIds);
  if (!$branchIds) { $branchIds = [-1]; }
  $inBranches = implode(',', array_fill(0, count($branchIds), '?'));

  $sqlDonorsByDonation = "
    SELECT DISTINCT dn.donor_id
    FROM donations dn
    WHERE dn.is_deleted = 0
      AND dn.branch_id IN ($inBranches)
  ";
  $sqlRmsInBranches = "
    SELECT DISTINCT ub.user_id
    FROM user_branch ub
    WHERE ub.branch_id IN ($inBranches)
  ";

  $base = array_merge($branchIds, $branchIds);

  // ✅ same parentheses + org constraint here
  $where = " WHERE ( d.donor_id IN ($sqlDonorsByDonation) OR d.rm_user_id IN ($sqlRmsInBranches) )";
  $filterParams = [];

  $where .= " AND d.organization_id = ?";
  $filterParams[] = $orgId;

  if ($currRmId) { $where .= " AND d.rm_user_id = ?"; $filterParams[] = $currRmId; }
  if ($onlyUn)   { $where .= " AND d.rm_user_id IS NULL"; }
  if ($q !== '') {
    $where .= " AND (d.donor_name LIKE ? OR d.phone LIKE ? OR d.pan_masked LIKE ?)";
    $like = "%$q%"; array_push($filterParams, $like, $like, $like);
  }

  $sql = "SELECT COUNT(*) FROM donors d $where";
  $st = $pdo->prepare($sql);
  $st->execute(array_merge($base, $filterParams));
  return (int)$st->fetchColumn();
}

