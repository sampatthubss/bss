<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/org_service.php';
require_once __DIR__ . '/security_pan.php';
require_once __DIR__ . '/security_aadhaar.php';
require_once __DIR__ . '/debug.php';

/* ---------- Helpers you already had ---------- */

/** Ensure the actor is assigned to the branch. */
function assert_user_in_branch(PDO $pdo, int $userId, int $branchId): void {
    $st = $pdo->prepare("SELECT 1 FROM user_branch WHERE user_id=? AND branch_id=?");
    $st->execute([$userId, $branchId]);
    if (!$st->fetchColumn()) {
        throw new RuntimeException('You are not assigned to the selected branch.');
    }
}

/** Return organization_id for a branch, or 0 if missing. */
function org_id_for_branch(PDO $pdo, int $branchId): int {
    $st = $pdo->prepare("SELECT organization_id FROM branch WHERE branch_id=?");
    $st->execute([$branchId]);
    return (int)($st->fetchColumn() ?: 0);
}

/** Validate RM belongs to same org and is active RM. */
function validate_rm_in_org(PDO $pdo, ?int $rmId, int $orgId): bool {
    if (!$rmId) return true;
    $st = $pdo->prepare("
        SELECT COUNT(*)
        FROM users u
        JOIN roles r ON r.role_id = u.role_id
        WHERE u.user_id = ?
          AND u.organization_id = ?
          AND COALESCE(u.is_user_active,1) = 1
          AND r.role_name IN ('Regional Manager','RM')
        LIMIT 1
    ");
    $st->execute([(int)$rmId, $orgId]);
    return (int)$st->fetchColumn() === 1;
}

/** Campaign must be in same org and (branch_id IS NULL OR = given branch). */
function assert_campaign_in_org_branch(PDO $pdo, int $campId, int $orgId, int $branchId): void {
    $st = $pdo->prepare("
        SELECT COUNT(*)
        FROM campaigns
        WHERE campaign_id = ?
          AND organization_id = ?
          AND (branch_id IS NULL OR branch_id = ?)
          AND (is_active = 1 OR is_active IS NULL)
    ");
    $st->execute([$campId, $orgId, $branchId]);
    if ((int)$st->fetchColumn() !== 1) {
        throw new RuntimeException('Invalid campaign for this branch/organization.');
    }
}

/**
 * Ensure the selected donor is compatible with this branch/org.
 * Rule: if donor has an assigned RM, that RM must belong to the same org as the branch.
 * (Donors can donate to multiple branches, so we don't restrict by branch unless you add a donor_branch table.)
 */
function assert_donor_compatible_with_branch(PDO $pdo, int $donorId, int $branchId): void {
    $st = $pdo->prepare("
        SELECT
            b.organization_id AS branch_org,
            rm.organization_id AS rm_org
        FROM donors d
        JOIN branch b ON b.branch_id = ?
        LEFT JOIN users rm ON rm.user_id = d.rm_user_id
        WHERE d.donor_id = ?
        LIMIT 1
    ");
    $st->execute([$branchId, $donorId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new RuntimeException('Invalid donor/branch selection.');

    $branchOrg = (int)$row['branch_org'];
    $rmOrg     = $row['rm_org'] !== null ? (int)$row['rm_org'] : null;

    // If donor has an RM, RM's org must match branch org
    if ($rmOrg !== null && $rmOrg !== $branchOrg) {
        throw new RuntimeException('Donor is assigned to an RM from a different organization.');
    }

    // If you later add a donor_branch table, add a hard check here that donor has that branch.
}

/**
 * Fetch a donation by donation_id only (no branch required).
 * Includes branch_id and organization_id for context-sensitive UIs.
 */
function get_donation_by_id(int $donationId): ?array {
    $sql = "
        SELECT
            dn.*,
            d.donor_name, d.phone,
            d.pan_masked AS pan_masked,
            d.pan_encrypted AS pan_encrypted,
            d.donor_address AS address,
            d.rm_user_id,
            pm.payment_mode_name AS mode_name,
            b.organization_id   AS organization_id
        FROM donations dn
        JOIN donors d         ON d.donor_id = dn.donor_id
        LEFT JOIN payment_modes pm ON pm.payment_mode_id = dn.payment_mode_id
        JOIN branch b         ON b.branch_id = dn.branch_id
        WHERE dn.donation_id = ? AND dn.is_deleted = 0
        LIMIT 1
    ";
    $st = db()->prepare($sql);
    $st->execute([$donationId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Backward-compatible: prefer strict branch match; else fall back to by-ID.
 */
function get_donation(int $branchId, int $donationId): ?array {
    if ($branchId <= 0) return get_donation_by_id($donationId);

    $sql = "
        SELECT
            dn.*,
            d.donor_name, d.phone,
            d.pan_masked AS pan_masked,
            d.pan_encrypted AS pan_encrypted,
            d.donor_address AS address,
            d.rm_user_id,
            pm.payment_mode_name AS mode_name,
            b.organization_id   AS organization_id
        FROM donations dn
        JOIN donors d         ON d.donor_id = dn.donor_id
        LEFT JOIN payment_modes pm ON pm.payment_mode_id = dn.payment_mode_id
        JOIN branch b         ON b.branch_id = dn.branch_id
        WHERE dn.donation_id = ? AND dn.branch_id = ? AND dn.is_deleted = 0
        LIMIT 1
    ";
    $st = db()->prepare($sql);
    $st->execute([$donationId, $branchId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    return $row ?: get_donation_by_id($donationId);
}

/**
 * Org-wide campaigns, optionally prioritizing a subset of branch IDs.
 */
function get_campaigns_by_org(int $orgId, ?array $limitToBranchIds = null): array {
    $pdo = db();

    if ($limitToBranchIds && count($limitToBranchIds) > 0) {
        $limitToBranchIds = array_values(array_unique(array_map('intval', $limitToBranchIds)));
        $in = implode(',', array_fill(0, count($limitToBranchIds), '?'));
        $sql = "
            SELECT c.campaign_id, c.campaign_name, c.branch_id
            FROM campaigns c
            WHERE c.organization_id = ?
              AND (c.is_active = 1 OR c.is_active IS NULL)
              AND (c.branch_id IS NULL OR c.branch_id IN ($in))
            ORDER BY CASE WHEN c.branch_id IS NULL THEN 1 ELSE 0 END, c.campaign_name
        ";
        $params = array_merge([$orgId], $limitToBranchIds);
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    $sql = "
        SELECT c.campaign_id, c.campaign_name, c.branch_id
        FROM campaigns c
        WHERE c.organization_id = ?
          AND (c.is_active = 1 OR c.is_active IS NULL)
        ORDER BY CASE WHEN c.branch_id IS NULL THEN 1 ELSE 0 END, c.campaign_name
    ";
    $st = $pdo->prepare($sql);
    $st->execute([$orgId]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function get_campaigns(int $branchId): array {
    $pdo   = db();
    $orgId = get_org_id_for_branch($branchId);
    return get_campaigns_by_org($orgId, [$branchId]); // prioritise branch first
}

function donor_has_pan_or_aadhaar(int $donorId): bool {
    $st = db()->prepare("
        SELECT 
          (pan_encrypted IS NOT NULL AND pan_encrypted <> '') AS has_pan,
          (aadhaar_cipher IS NOT NULL AND aadhaar_cipher <> '') AS has_aad
        FROM donors WHERE donor_id = ? LIMIT 1
    ");
    $st->execute([$donorId]);
    if (!$row = $st->fetch()) return false;
    return ((int)$row['has_pan'] === 1) || ((int)$row['has_aad'] === 1);
}

function next_receipt_number(PDO $pdo, int $branchId): int {
    [$scopeType, $scopeId] = receipt_scope_key($branchId);
    $ins = $pdo->prepare("INSERT IGNORE INTO receipt_counters(scope_type, scope_id, last_number) VALUES (?, ?, 0)");
    $ins->execute([$scopeType, $scopeId]);

    $sel = $pdo->prepare("SELECT last_number FROM receipt_counters WHERE scope_type = ? AND scope_id = ? FOR UPDATE");
    $sel->execute([$scopeType, $scopeId]);
    $last = (int)$sel->fetchColumn();
    $next = $last + 1;

    $upd = $pdo->prepare("UPDATE receipt_counters SET last_number = ? WHERE scope_type = ? AND scope_id = ?");
    $upd->execute([$next, $scopeType, $scopeId]);

    return $next;
}

function payment_mode_name_by_id(?int $id): ?string {
    if (!$id) return null;
    $st = db()->prepare("SELECT payment_mode_name FROM payment_modes WHERE payment_mode_id = ?");
    $st->execute([$id]);
    $name = $st->fetchColumn();
    return $name ? (string)$name : null;
}

function get_rm_users(int $branchId): array {
    $sql = "SELECT user_id, name FROM users WHERE branch_id = ? AND role_id = 2 AND is_user_active = 1 ORDER BY name";
    $st = db()->prepare($sql);
    $st->execute([$branchId]);
    return $st->fetchAll();
}

function get_payment_modes(): array {
    $sql = "SELECT payment_mode_id, payment_mode_name FROM payment_modes ORDER BY payment_mode_name";
    return db()->query($sql)->fetchAll();
}

function get_rm_users_by_org(int $orgId, ?int $includeUserId = null): array {
    $pdo = db();

    // Resolve RM role(s) by name (support both full and abbreviated labels)
    $st = $pdo->prepare("SELECT role_id FROM roles WHERE role_name IN ('Regional Manager','RM')");
    $st->execute();
    $rmRoleIds = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    if (!$rmRoleIds) return [];

    $in = implode(',', array_fill(0, count($rmRoleIds), '?'));
    $sql = "
        SELECT u.user_id, u.name
        FROM users u
        LEFT JOIN user_branch ub ON ub.user_id = u.user_id
        LEFT JOIN branch b       ON b.branch_id = ub.branch_id
        WHERE u.role_id IN ($in)
          AND COALESCE(u.is_user_active,1) = 1
          AND (u.organization_id = ? OR b.organization_id = ?)
        GROUP BY u.user_id, u.name
        ORDER BY u.name
    ";
    $params = array_merge($rmRoleIds, [$orgId, $orgId]);
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    if ($includeUserId) {
        $exists = false;
        foreach ($rows as $r) { if ((int)$r['user_id'] === (int)$includeUserId) { $exists = true; break; } }
        if (!$exists) {
            $in2 = implode(',', array_fill(0, count($rmRoleIds), '?'));
            $sql2 = "
                SELECT u.user_id, u.name
                FROM users u
                WHERE u.user_id = ?
                  AND u.role_id IN ($in2)
                  AND COALESCE(u.is_user_active,1) = 1
            ";
            $st2 = $pdo->prepare($sql2);
            $st2->execute(array_merge([(int)$includeUserId], $rmRoleIds));
            if ($u = $st2->fetch(PDO::FETCH_ASSOC)) $rows[] = $u;
        }
    }

    return $rows;
}

function search_donors(string $q, int $limit = 10, int $offset = 0): array {
    $pdo   = db();
    $q     = trim($q);
    if ($q === '') return [];

    // Sanitize paging (inline ints to avoid HY093 with native prepares)
    $limit  = max(1, min(50, (int)$limit));
    $offset = max(0, (int)$offset);

    $like1    = '%' . $q . '%';
    $like2    = $like1;
    $like3    = $like1;
    $likeNorm = '%' . preg_replace('/[.\/]/', '', $q) . '%';

    $qDigits  = preg_replace('/\D+/', '', $q);
    $aad4     = (strlen($qDigits) >= 4) ? substr($qDigits, -4) : null;

    $sql = "
        SELECT
            d.donor_id,
            d.donor_name,
            d.phone,
            d.pan_masked AS pan,
            d.aadhaar_last4,
            d.donor_address AS address,
            d.rm_user_id 
        FROM donors d
        WHERE
              d.donor_name      LIKE :like1
           OR d.donor_name_norm LIKE :like_norm
           OR d.phone           LIKE :like2
           OR d.pan_masked      LIKE :like3
           OR (:aad4a IS NOT NULL AND d.aadhaar_last4 = :aad4b)
        ORDER BY d.donor_name
        LIMIT $limit OFFSET $offset
    ";

    $st = $pdo->prepare($sql);
    $st->bindValue(':like1',     $like1,    PDO::PARAM_STR);
    $st->bindValue(':like_norm', $likeNorm, PDO::PARAM_STR);
    $st->bindValue(':like2',     $like2,    PDO::PARAM_STR);
    $st->bindValue(':like3',     $like3,    PDO::PARAM_STR);

    // Bind the two aadhaar placeholders separately (even if both NULL)
    if ($aad4 === null) {
        $st->bindValue(':aad4a', null, PDO::PARAM_NULL);
        $st->bindValue(':aad4b', null, PDO::PARAM_NULL);
    } else {
        $st->bindValue(':aad4a', $aad4, PDO::PARAM_STR);
        $st->bindValue(':aad4b', $aad4, PDO::PARAM_STR);
    }

    $st->execute();
    $rows = $st->fetchAll() ?: [];

    // Derive a display-friendly Aadhaar mask for UI
    foreach ($rows as &$r) {
        $last4        = $r['aadhaar_last4'] ?? null;
        $r['aadhaar'] = $last4 ? ('xxxx-xxxx-' . $last4) : '';
        unset($r['aadhaar_last4']);
    }
    return $rows;
}

/* ---------- NEW: Kind items loader & saver ---------- */

// Robust "Kind" detector: ignores case and stray spaces
function is_kind_mode_name(?string $name): bool {
    if ($name === null) return false;
    $n = strtolower(trim($name));
    return in_array($n, ['kind', 'in-kind', 'in kind'], true);
}

// Loader (matches your table)
function get_kind_items(int $donationId): array {
    $st = db()->prepare("
        SELECT kind_item_id, donation_id, item_name, unit, quantity, est_value, notes
        FROM donation_kind_items
        WHERE donation_id = ?
        ORDER BY kind_item_id ASC
    ");
    $st->execute([$donationId]);
    return $st->fetchAll();
}

function save_kind_items(int $donationId, array $p): void {
    $names = $p['kind_item_name']  ?? [];
    $units = $p['kind_item_unit']  ?? [];
    $qtys  = $p['kind_item_qty']   ?? [];
    $vals  = $p['kind_item_value'] ?? [];
    $notes = $p['kind_item_notes'] ?? [];

    $pdo = db();
    $pdo->prepare("DELETE FROM donation_kind_items WHERE donation_id = ?")->execute([$donationId]);

    $rows = max(count($names), count($units), count($qtys), count($vals), count($notes));
    for ($i = 0; $i < $rows; $i++) {
        $item = trim($names[$i] ?? '');
        if ($item === '') continue;
        $unit = trim($units[$i] ?? '');
        $qty  = (float)($qtys[$i] ?? 0);
        $val  = ($vals[$i] ?? '') !== '' ? (float)$vals[$i] : null;
        $nt   = trim($notes[$i] ?? '');
        $pdo->prepare("
            INSERT INTO donation_kind_items (donation_id, item_name, unit, quantity, est_value, notes)
            VALUES (?, ?, ?, ?, ?, ?)
        ")->execute([$donationId, $item, $unit, $qty, $val, $nt]);
    }
}

/* ---------- Create / Update with Kind + Occasion ---------- */

function assert_campaign_in_scope(int $branchId, ?int $campaignId): void {
    if (!$campaignId) return;
    $pdo   = db();
    $orgId = get_org_id_for_branch($branchId);
    $st = $pdo->prepare("
        SELECT 1 FROM campaigns c
        WHERE c.campaign_id = ?
          AND c.organization_id = ?
          AND (c.branch_id = ? OR c.branch_id IS NULL)
          AND (c.is_active = 1 OR c.is_active IS NULL)
        LIMIT 1
    ");
    $st->execute([$campaignId, $orgId, $branchId]);
    if (!$st->fetchColumn()) {
        throw new RuntimeException('Selected campaign is not available for this branch/organization.');
    }
}



/* ---------- Existing filtered list (unchanged) ---------- */

function list_donations_filtered(int $branchId, array $f): array {
    $sql = "
      SELECT d.donation_id, d.receipt_date, d.donation_amount,
             dn.donor_name, dn.phone,
             pm.payment_mode_name, c.campaign_name
      FROM donations d
      JOIN donors dn ON dn.donor_id = d.donor_id
      LEFT JOIN payment_modes pm ON pm.payment_mode_id = d.payment_mode_id
      LEFT JOIN campaigns c ON c.campaign_id = d.campaign_id
      WHERE d.branch_id = ?
        AND d.is_deleted = 0
    ";
    $params = [$branchId];

    if (!empty($f['from_date'])) { $sql .= " AND d.receipt_date >= ?"; $params[] = $f['from_date'].' 00:00:00'; }
    if (!empty($f['to_date']))   { $sql .= " AND d.receipt_date <= ?"; $params[] = $f['to_date'].' 23:59:59'; }
    if (!empty($f['campaign_id']))     { $sql .= " AND d.campaign_id = ?"; $params[] = (int)$f['campaign_id']; }
    if (!empty($f['payment_mode_id'])) { $sql .= " AND d.payment_mode_id = ?"; $params[] = (int)$f['payment_mode_id']; }
    if (isset($f['rm_user_id']) && $f['rm_user_id'] !== null && $f['rm_user_id'] !== '') {
        $sql .= " AND dn.rm_user_id = ?"; $params[] = (int)$f['rm_user_id'];
    }
    if (isset($f['min_amount']) && $f['min_amount'] !== null && $f['min_amount'] !== '') {
        $sql .= " AND d.donation_amount >= ?"; $params[] = (float)$f['min_amount'];
    }
    if (isset($f['max_amount']) && $f['max_amount'] !== null && $f['max_amount'] !== '') {
        $sql .= " AND d.donation_amount <= ?"; $params[] = (float)$f['max_amount'];
    }
    if (!empty($f['unassigned_only'])) {
        $sql .= " AND (dn.rm_user_id IS NULL OR dn.rm_user_id IN (0))";
    }

    $orderBy = $f['order_by'] ?? 'receipt';
    if ($orderBy === 'created') {
        $sql .= " ORDER BY d.createdat DESC, d.donation_id DESC";
    } else {
        $sql .= " ORDER BY d.receipt_date DESC, d.donation_id DESC";
    }

    if (!empty($f['limit'])) {
        $lim = max(1, (int)$f['limit']);
        $sql .= " LIMIT $lim";
    }
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function create_donation(int $branchId, int $actorUserId, array $p): int {
    $pdo = db();

    if ($branchId <= 0) {
        throw new RuntimeException('Branch is required.');
    }

    // Actor must belong to this branch
    assert_user_in_branch($pdo, $actorUserId, $branchId);

    // Org context
    $orgId = org_id_for_branch($pdo, $branchId);
    if ($orgId <= 0) throw new RuntimeException('Invalid branch/organization.');

    // RM sanity (if provided)
    $rmUserId = isset($p['rm_user_id']) && $p['rm_user_id'] !== '' ? (int)$p['rm_user_id'] : null;
    if (!validate_rm_in_org($pdo, $rmUserId, $orgId)) {
        throw new RuntimeException('Invalid Regional Manager selection.');
    }

    // Upsert donor (this returns donor_id)
    $donorId = upsert_donor(
        ($p['donor_id'] ?? '') ? (int)$p['donor_id'] : null,
        [
            'donor_name'      => $p['donor_name'] ?? '',
            'phone'           => $p['phone'] ?? '',
            'pan'             => $p['pan'] ?? '',
            'address'         => $p['address'] ?? '',
            'rm_user_id'      => $rmUserId,
            'aadhaar_number'  => $p['aadhaar_number'] ?? '',
        ]
    );

    // Donor ↔ branch/org compatibility
    assert_donor_compatible_with_branch($pdo, $donorId, $branchId);

    // Dates & modes
    $dateSql = normalize_date_input($p['receipt_date'] ?? '') ?: null;
    if (!$dateSql) throw new RuntimeException('Receipt Date is required.');

    $pmId   = (int)($p['payment_mode_id'] ?? 0);
    if ($pmId <= 0) throw new RuntimeException('Payment Mode is required.');
    $pmName = payment_mode_name_by_id($pmId);
    $isKind = is_kind_mode_name($pmName);

    $campId = (int)($p['campaign_id'] ?? 0);
    if ($campId <= 0) throw new RuntimeException('Campaign is required.');
    assert_campaign_in_org_branch($pdo, $campId, $orgId, $branchId);

    $amount = clean_money($p['donation_amount'] ?? '0');
    if ($isKind) $amount = 0.00;
    if (!$isKind && $amount <= 0) throw new RuntimeException('Amount must be greater than 0 for non-kind donations.');
    if ($amount < 0)             throw new RuntimeException('Amount cannot be negative.');
    if ($amount > 1000000000)    throw new RuntimeException('Amount is too large.');

    $notes = trim((string)($p['notes'] ?? ''));

    $pdo->beginTransaction();
    try {
        $nextInt = next_receipt_number($pdo, $branchId);
        $nextStr = (string)$nextInt;

        $st = $pdo->prepare("
            INSERT INTO donations
                (organization_id, donor_id, branch_id, campaign_id, payment_mode_id,
                receipt_no_int, receipt_no, receipt_date, donation_amount, notes, is_deleted, createdat, updatedat)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, NOW(), NOW())
        ");
        $st->execute([
            $orgId, $donorId, $branchId, $campId, $pmId,
            $nextInt, $nextStr, $dateSql, $amount, $notes
        ]);

        $id = (int)$pdo->lastInsertId();

        if ($isKind) {
            save_kind_items($id, $p);
        }

        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function update_donation(int $branchId, int $donationId, array $p): void {
    $pdo = db();

    $row = get_donation($branchId, $donationId);
    if (!$row) throw new RuntimeException('Donation not found.');

    $orgId = org_id_for_branch($pdo, $branchId);
    if ($orgId <= 0) throw new RuntimeException('Invalid branch/organization.');

    $rmUserId = isset($p['rm_user_id']) && $p['rm_user_id'] !== '' ? (int)$p['rm_user_id'] : null;
    if (!validate_rm_in_org($pdo, $rmUserId, $orgId)) {
        throw new RuntimeException('Invalid Regional Manager selection.');
    }

    // Upsert donor (existing donor_id from the donation)
    $donorId = (int)$row['donor_id'];
    upsert_donor($donorId, [
        'donor_name'      => $p['donor_name'] ?? '',
        'phone'           => $p['phone'] ?? '',
        'pan'             => $p['pan'] ?? '',
        'address'         => $p['address'] ?? '',
        'rm_user_id'      => $rmUserId,
        'aadhaar_number'  => $p['aadhaar_number'] ?? '',
    ]);

    // Donor ↔ branch/org compatibility
    assert_donor_compatible_with_branch($pdo, $donorId, $branchId);

    $dateSql = dmy_to_sql($p['receipt_date'] ?? '') ?: normalize_date_input($p['receipt_date'] ?? '');
    if (!$dateSql) throw new RuntimeException('Receipt Date is required.');

    $pmId   = (int)($p['payment_mode_id'] ?? 0);
    if ($pmId <= 0) throw new RuntimeException('Payment Mode is required.');
    $pmName = payment_mode_name_by_id($pmId);
    $isKind = is_kind_mode_name($pmName);

    $amount = clean_money($p['donation_amount'] ?? '0');
    if ($isKind) $amount = 0.00;
    if (!$isKind && $amount <= 0) throw new RuntimeException('Amount must be greater than 0 for non-kind donations.');
    if ($amount < 0)             throw new RuntimeException('Amount cannot be negative.');
    if ($amount > 1000000000)    throw new RuntimeException('Amount is too large.');

    $campId = (int)($p['campaign_id'] ?? 0);
    if ($campId <= 0) throw new RuntimeException('Campaign is required.');
    assert_campaign_in_org_branch($pdo, $campId, $orgId, $branchId);

    $notes     = trim((string)($p['notes'] ?? ''));
    $occType   = trim((string)($p['occasion_type']   ?? '')) ?: null;
    $occPerson = trim((string)($p['occasion_person'] ?? '')) ?: null;
    $occDate   = ($p['occasion_date'] ?? '') ?: null;
    $occNotes  = trim((string)($p['occasion_notes']  ?? '')) ?: null;

    $sql = "UPDATE donations
               SET receipt_date=?, donation_amount=?, payment_mode_id=?, campaign_id=?,
                   occasion_type=?, occasion_person=?, occasion_date=?, occasion_notes=?,
                   notes=?, updatedat=NOW()
             WHERE donation_id=? AND branch_id=? AND is_deleted=0";
    $pdo->prepare($sql)->execute([
        $dateSql, $amount, $pmId, $campId,
        $occType, $occPerson, $occDate, $occNotes,
        $notes, $donationId, $branchId
    ]);

    if ($isKind) {
        save_kind_items($donationId, $p);
    } else {
        $pdo->prepare("DELETE FROM donation_kind_items WHERE donation_id = ?")->execute([$donationId]);
    }
}

function upsert_donor(?int $donorId, array $d): int {
    $pdo = db();

    // Name: required + format + length
    $name = required($d['donor_name'] ?? '');
    if (mb_strlen($name) > 150) {
        throw new RuntimeException('Name must be at most 150 characters.');
    }
    if (!preg_match("/^(?=.*[A-Za-z])[A-Za-z0-9 .,'&()\/-]{2,150}$/u", $name)) {
        throw new RuntimeException('Please enter a valid donor name.');
    }

    // Phone: REQUIRED (7–15 digits)
    $phone = clean_phone($d['phone'] ?? '');
    if ($phone === null || $phone === '') {
        throw new RuntimeException('Phone is required.');
    }
    if (strlen($phone) < 7 || strlen($phone) > 15) {
        throw new RuntimeException('Please enter a valid phone number (7–15 digits).');
    }

    // PAN (optional but part of "at least one of PAN/Aadhaar")
    $panIn = strtoupper(trim((string)($d['pan'] ?? '')));
    if ($panIn !== '' && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $panIn)) {
        throw new RuntimeException('Please enter a valid PAN (e.g., ABCDE1234F).');
    }
    $panEncrypted = $panIn !== '' ? pan_encrypt($panIn, 'v1') : null;
    $panMasked    = $panIn !== '' ? pan_mask($panIn)         : null;

    // Aadhaar (optional but part of "at least one")
    require_once __DIR__ . '/security_aadhaar.php';
    $aadRaw = preg_replace('/\D+/', '', (string)($d['aadhaar_number'] ?? ''));
    $aadCipher = null; $aadTag = null; $aadIv = null; $aadLast4 = null;
    if ($aadRaw !== '') {
        if (strlen($aadRaw) !== 12) { throw new RuntimeException('Please enter a valid 12-digit Aadhaar.'); }
        $enc = aadhaar_encrypt($aadRaw);
        // Accept string or array( cipher, tag, iv ) or assoc
        if (is_array($enc)) {
            if (isset($enc['cipher'])) {
                $aadCipher = (string)$enc['cipher'];
                $aadTag    = $enc['tag'] ?? null;
                $aadIv     = $enc['iv']  ?? null;
            } else {
                // numeric-indexed array
                $aadCipher = (string)($enc[0] ?? '');
                $aadTag    = $enc[1] ?? null;
                $aadIv     = $enc[2] ?? null;
            }
        } else {
            $aadCipher = (string)$enc;
        }
        $aadLast4 = substr($aadRaw, -4);
    }

    // Enforce: at least one of PAN/Aadhaar
    if ($donorId) {
        if ($panEncrypted === null && $aadCipher === null) {
            if (!donor_has_pan_or_aadhaar($donorId)) {
                throw new RuntimeException('Please enter PAN or Aadhaar for this donor.');
            }
        }
        $base = "UPDATE donors SET donor_name=?, phone=?, donor_address=?, rm_user_id=?";
        $args = [
            $name,
            $phone,
            trim((string)($d['address'] ?? '')),
            (int)($d['rm_user_id'] ?? 0) ?: null
        ];

        if ($panEncrypted !== null) {
            $base .= ", pan_encrypted=?, pan_masked=?, pan_key_version='v1'";
            $args[] = $panEncrypted; $args[] = $panMasked;
        }
        if ($aadCipher !== null) {
            $base .= ", aadhaar_cipher=?, aadhaar_tag=?, aadhaar_iv=?, aadhaar_last4=?";
            $args[] = $aadCipher;    $args[] = $aadTag;     $args[] = $aadIv;    $args[] = $aadLast4;
        }

        $base .= " WHERE donor_id=?";
        $args[] = $donorId;

        $pdo->prepare($base)->execute($args);
        return $donorId;
    }

    // CREATE
    if ($panEncrypted === null && $aadCipher === null) {
        throw new RuntimeException('Please enter PAN or Aadhaar for this donor.');
    }

    $address = trim((string)($d['address'] ?? ''));
    $rmId    = (int)($d['rm_user_id'] ?? 0) ?: null;

    if ($aadCipher !== null) {
        $sql = "INSERT INTO donors (donor_name, phone, donor_address, rm_user_id,
                pan_encrypted, pan_masked, pan_key_version,
                aadhaar_cipher, aadhaar_tag, aadhaar_iv, aadhaar_last4)
                VALUES (?, ?, ?, ?, ?, ?, 'v1', ?, ?, ?, ?)";
        $pdo->prepare($sql)->execute([$name,$phone,$address,$rmId,$panEncrypted,$panMasked,$aadCipher,$aadTag,$aadIv,$aadLast4]);
    } else {
        $sql = "INSERT INTO donors (donor_name, phone, donor_address, rm_user_id,
                pan_encrypted, pan_masked, pan_key_version)
                VALUES (?, ?, ?, ?, ?, ?, 'v1')";
        $pdo->prepare($sql)->execute([$name,$phone,$address,$rmId,$panEncrypted,$panMasked]);
    }
    return (int)$pdo->lastInsertId();
}

function get_rms_visible(PDO $pdo, int $orgId, array $visibleBranchIds, ?int $selectedBranchId = null): array
{
    // If the viewer has no branch access, return nothing
    if (empty($visibleBranchIds)) return [];
}
