<?php
// app/report_service.php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/validation.php'; // normalize_date_input(), dmy_to_sql()

const REPORTS_SQL_DEBUG = true; 

function dbg_sql_log(string $label, string $sql, array $params = [], array $ctx = []): void {
    if (!REPORTS_SQL_DEBUG) return;
    error_log('REPORTSDBG ' . json_encode([
        'label'  => $label,
        'ctx'    => $ctx,
        'params' => $params,
        'sql'    => $sql,
        'interp' => interpolate_sql($sql, $params),
    ]));
}

function interpolate_sql(string $sql, array $params): string {
    // naive and safe-ish for logging (NOT for execution)
    $parts = explode('?', $sql);
    $out = '';
    foreach ($parts as $i => $part) {
        $out .= $part;
        if ($i < count($params)) {
            $v = $params[$i];
            if ($v === null) { $out .= 'NULL'; }
            elseif (is_int($v) || is_float($v)) { $out .= (string)$v; }
            else {
                $s = (string)$v;
                $s = str_replace(["\\", "'"], ["\\\\", "\\'"], $s);
                $out .= "'" . $s . "'";
            }
        }
    }
    return $out;
}

/**
 * Normalize filters:
 * - If 'period' provided, compute from/to (inclusive) in YYYY-MM-DD.
 * - Else, accept either dd-mm-yyyy or yyyy-mm-dd and normalize to YYYY-MM-DD.
 */
// utils/date_helpers.php (or wherever you keep helpers)
function parse_dmy_to_iso(?string $s): ?string {
    if (!$s) return null;
    // Normalize separators to '-'
    $s = preg_replace('/[^\d]/', '-', $s); // '01/04/2025' -> '01-04-2025'
    $dt = DateTime::createFromFormat('!d-m-Y', $s);
    return $dt ? $dt->format('Y-m-d') : null;
}
/**
 * Accepts either:
 *  - ISO: YYYY-MM-DD            (returns as-is)
 *  - DMY: DD/MM/YYYY, DD-MM-YYYY, DD.MM.YYYY
 * Returns ISO YYYY-MM-DD or null on failure.
 */
function parse_any_to_iso(?string $s): ?string {
    if (!$s) return null;
    $s = trim($s);

    // ISO quick path
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
        return $s;
    }

    // Normalize separators to '-'
    $norm = preg_replace('/[^\d]/', '-', $s); // e.g., 01/04/2025 -> 01-04-2025

    // Try DMY
    $dt = DateTime::createFromFormat('!d-m-Y', $norm);
    if ($dt) return $dt->format('Y-m-d');

    // (Optional) Try MDY if your UI could ever send it: 04/01/2025
    // $dt = DateTime::createFromFormat('!m-d-Y', $norm);
    // if ($dt) return $dt->format('Y-m-d');

    return null;
}

/**
 * Resolves date period from filters.
 * Accepts:
 *  - ['from','to'] as ISO 'YYYY-MM-DD'
 *  - or ['from_date','to_date'] as 'DD/MM/YYYY' (or 'DD-MM-YYYY')
 * Returns:
 *  - ['from' => 'YYYY-MM-DD', 'to' => 'YYYY-MM-DD (next day)']
 */
function resolve_period(array $filters): array {
    // Prefer explicit ISO if present
    $fromIso = $filters['from'] ?? null;
    $toIso   = $filters['to']   ?? null;

    // Otherwise accept either ISO or DMY in from_date/to_date
    if (!$fromIso) $fromIso = parse_any_to_iso($filters['from_date'] ?? null);
    if (!$toIso)   $toIso   = parse_any_to_iso($filters['to_date']   ?? null);

    if (!$fromIso || !$toIso) {
        return [
            'from'            => '',
            'to'              => '',
            'campaign_id'     => $filters['campaign_id']     ?? null,
            'payment_mode_id' => $filters['payment_mode_id'] ?? null,
            'rm_user_id'      => $filters['rm_user_id']      ?? null,
        ];
    }

    // Next-day exclusive upper bound (index-friendly)
    $toNext = (new DateTimeImmutable($toIso))->modify('+1 day')->format('Y-m-d');

    return [
        'from'            => $fromIso,
        'to'              => $toNext,
        'campaign_id'     => $filters['campaign_id']     ?? null,
        'payment_mode_id' => $filters['payment_mode_id'] ?? null,
        'rm_user_id'      => $filters['rm_user_id']      ?? null,
    ];
}

/** Build WHERE with params (inclusive date range on dn.receipt_date) */
function build_where(int $branchId, array $f, array &$params): string {
    $w = ["dn.branch_id = ?", "dn.is_deleted = 0"];
    $params[] = $branchId;

    if (!empty($f['from_date']))       { $w[] = "dn.receipt_date >= ?";  $params[] = $f['from_date']; }
    if (!empty($f['to_date']))         { $w[] = "dn.receipt_date <= ?";  $params[] = $f['to_date']; }
    if (!empty($f['campaign_id']))     { $w[] = "dn.campaign_id = ?";    $params[] = (int)$f['campaign_id']; }
    if (!empty($f['payment_mode_id'])) { $w[] = "dn.payment_mode_id = ?";$params[] = (int)$f['payment_mode_id']; }
    if (!empty($f['rm_user_id']))      { $w[] = "d.rm_user_id = ?";      $params[] = (int)$f['rm_user_id']; }

    return 'WHERE ' . implode(' AND ', $w);
}

/** Donations Summary (row per donation) */
function report_donations_summary(int $branchId, array $filters): array {
    $f = resolve_period($filters); // now returns ISO dates + next-day :to

    // // Optional: write the resolved ISO dates for quick verification
    // $sheet->setCellValue("A{$tableHeaderRow}", 'Resolved: from=' . ($f['from'] ?? '') . ' to<' . ($f['to'] ?? '') . ' (exclusive)');
    // $tableHeaderRow++; $row++;

    $pdo   = db();
    $user  = current_user($pdo);
    $orgId = (int)($user['organization_id'] ?? 0);

    if (empty($f['from']) || empty($f['to'])) {
        echo "<pre>[DEBUG] Missing date range from UI.</pre>";
        return [];
    }

    $where = "WHERE dn.organization_id = :org
                AND dn.is_deleted = 0
                AND dn.receipt_date >= :from
                AND dn.receipt_date <  :to";
    if ($branchId > 0) {
        $where .= " AND dn.branch_id = :branch";
    }

    $sql = "
        SELECT
            dn.donation_id,
            dn.receipt_date,
            dn.donation_amount,
            COALESCE(pm.payment_mode_name,'') AS payment_mode,
            COALESCE(c.campaign_name,'')     AS campaign,
            d.donor_name,
            d.phone
        FROM donations dn FORCE INDEX (idx_donations_org_branch_deleted_date_id)
        JOIN donors d              ON d.donor_id = dn.donor_id
        LEFT JOIN payment_modes pm ON pm.payment_mode_id = dn.payment_mode_id
        LEFT JOIN campaigns c      ON c.campaign_id = dn.campaign_id
        $where
        ORDER BY dn.receipt_date DESC, dn.donation_id DESC
    ";

    $st = $pdo->prepare($sql);
    $st->bindValue(':org',   $orgId, PDO::PARAM_INT);
    $st->bindValue(':from',  $f['from']);
    $st->bindValue(':to',    $f['to']);
    if ($branchId > 0) $st->bindValue(':branch', $branchId, PDO::PARAM_INT);
    $st->execute();

    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function report_donations_summary_count(int $branchId, array $filters): int {
    $f = resolve_period($filters);
    if (empty($f['from']) || empty($f['to'])) return 0;

    $pdo   = db();
    $user  = current_user($pdo);
    $orgId = (int)($user['organization_id'] ?? 0);

    $sql = "SELECT COUNT(*) FROM donations dn
            WHERE dn.organization_id = :org
              AND dn.is_deleted = 0
              AND dn.receipt_date >= :from
              AND dn.receipt_date <  :to" .
            ($branchId > 0 ? " AND dn.branch_id = :branch" : "");

    $st = $pdo->prepare($sql);
    $st->bindValue(':org',  $orgId, PDO::PARAM_INT);
    $st->bindValue(':from', $f['from']);
    $st->bindValue(':to',   $f['to']);
    if ($branchId > 0) $st->bindValue(':branch', $branchId, PDO::PARAM_INT);
    $st->execute();
    return (int)$st->fetchColumn();
}


/**
 * Donations Summary (paged, newest first) — keyset pagination
 * Usage:
 *   // first page
 *   $page = report_donations_summary_paged($branchId, $filters, null, null, 1000);
 *   // next page
 *   $page2 = report_donations_summary_paged($branchId, $filters, $page['next_date'], $page['next_id'], 1000);
 */
function report_donations_summary_paged(
    int $branchId,
    array $filters,
    ?string $afterDate = null,   // cursor: 'YYYY-MM-DD'
    ?int $afterId = null,        // cursor: last donation_id from previous page
    int $limit = 1000
): array {
    $f = resolve_period($filters);  // returns ['from'=>'YYYY-MM-DD','to'=>'YYYY-MM-DD(next day)']
    $pdo   = db();
    $user  = current_user($pdo);
    $orgId = (int)($user['organization_id'] ?? 0);

    if (empty($f['from']) || empty($f['to'])) return ['rows'=>[], 'next_date'=>null, 'next_id'=>null];

    // Base WHERE
    $where = "WHERE dn.organization_id = :org
                AND dn.is_deleted = 0
                AND dn.receipt_date >= :from
                AND dn.receipt_date <  :to";
    if ($branchId > 0) $where .= " AND dn.branch_id = :branch";

    // Keyset window (newest → oldest)
    $keyset = "";
    if ($afterDate !== null && $afterId !== null) {
        $keyset = " AND (dn.receipt_date < :after_date
                     OR (dn.receipt_date = :after_date AND dn.donation_id < :after_id))";
    }

    $sql = "
        SELECT
            dn.donation_id,
            dn.receipt_date,
            dn.donation_amount,
            COALESCE(pm.payment_mode_name,'') AS payment_mode,
            COALESCE(c.campaign_name,'')     AS campaign,
            d.donor_name,
            d.phone
        FROM donations dn FORCE INDEX (idx_donations_org_branch_deleted_date_id)
        JOIN donors d              ON d.donor_id = dn.donor_id
        LEFT JOIN payment_modes pm ON pm.payment_mode_id = dn.payment_mode_id
        LEFT JOIN campaigns c      ON c.campaign_id = dn.campaign_id
        $where
        $keyset
        ORDER BY dn.receipt_date DESC, dn.donation_id DESC
        LIMIT :limit
    ";

    $st = $pdo->prepare($sql);
    $st->bindValue(':org',  $orgId, PDO::PARAM_INT);
    $st->bindValue(':from', $f['from']);
    $st->bindValue(':to',   $f['to']);
    if ($branchId > 0) $st->bindValue(':branch', $branchId, PDO::PARAM_INT);
    if ($afterDate !== null && $afterId !== null) {
        $st->bindValue(':after_date', $afterDate);
        $st->bindValue(':after_id',   $afterId, PDO::PARAM_INT);
    }
    $st->bindValue(':limit', $limit, PDO::PARAM_INT);
    $st->execute();

    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    // Build next-page cursor from the last row (if we hit the limit)
    $nextDate = null; $nextId = null;
    if (count($rows) === $limit) {
        $last = end($rows);
        $nextDate = $last['receipt_date'];
        $nextId   = (int)$last['donation_id'];
    }

    return ['rows'=>$rows, 'next_date'=>$nextDate, 'next_id'=>$nextId];
}

/** Donors Summary (row per donor; totals within filters) */
function report_donors_summary(int $branchId, array $filters): array {
    $f = resolve_period($filters);
    $params = [];
    $where  = build_where($branchId, $f, $params);

    $sql = "
        SELECT
            d.donor_id,
            d.donor_name,
            d.phone,
            COALESCE(d.pan_masked,'') AS pan_masked,
            d.donor_address AS address,
            d.rm_user_id,
            u.name                                     AS rm_name,
            COUNT(*)                                   AS donation_count,
            COALESCE(SUM(dn.donation_amount), 0.00)    AS total_amount
        FROM donations dn
        JOIN donors d ON d.donor_id = dn.donor_id
        LEFT JOIN users u
              ON u.user_id = d.rm_user_id
             AND u.role_id = 3   
        $where
        GROUP BY d.donor_id, d.donor_name, d.phone, d.pan_masked, d.donor_address, d.rm_user_id
        ORDER BY total_amount DESC, donation_count DESC, d.donor_name
    ";
    // // report_donors_summary()
    // dbg_sql_log('report_donors_summary', $sql, $params, [
    //     'branchId' => $branchId,
    //     'filters'  => $f,
    // ]);
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/**
 * Count distinct donors in range (fast COUNT for size gating)
 */
function report_donors_summary_count(int $branchId, array $filters): int {
    $f = resolve_period($filters);
    if (empty($f['from']) || empty($f['to'])) return 0;

    $pdo   = db();
    $user  = current_user($pdo);
    $orgId = (int)($user['organization_id'] ?? 0);

    $sql = "SELECT COUNT(DISTINCT dn.donor_id)
            FROM donations dn
            WHERE dn.organization_id = :org
              AND dn.is_deleted = 0
              AND dn.receipt_date >= :from
              AND dn.receipt_date <  :to" .
           ($branchId > 0 ? " AND dn.branch_id = :branch" : "");

    $st = $pdo->prepare($sql);
    $st->bindValue(':org',  $orgId, PDO::PARAM_INT);
    $st->bindValue(':from', $f['from']);
    $st->bindValue(':to',   $f['to']);
    if ($branchId > 0) $st->bindValue(':branch', $branchId, PDO::PARAM_INT);
    $st->execute();
    return (int)$st->fetchColumn();
}

/**
 * Donors Summary — paged (aggregates then orders by total_amount DESC, donation_count DESC, donor_name)
 * Keyset pagination over the aggregate tuple.
 * Cursor: last_total (DECIMAL), last_count (INT), last_donor (INT)
 */
function report_donors_summary_paged(
    int $branchId,
    array $filters,
    ?string $lastTotal = null,
    ?int $lastCount = null,
    ?int $lastDonorId = null,
    int $limit = 1000
): array {
    $f = resolve_period($filters);
    if (empty($f['from']) || empty($f['to'])) return ['rows'=>[], 'next_total'=>null, 'next_count'=>null, 'next_donor'=>null];

    $pdo   = db();
    $user  = current_user($pdo);
    $orgId = (int)($user['organization_id'] ?? 0);

    // Pre-aggregate on donations first (small set), then join donor fields
    $baseAgg = "
        SELECT dn.donor_id,
               COUNT(*) AS donation_count,
               COALESCE(SUM(dn.donation_amount),0.00) AS total_amount
        FROM donations dn FORCE INDEX (idx_donations_org_branch_deleted_date_donor)
        WHERE dn.organization_id = :org
          AND dn.is_deleted = 0
          AND dn.receipt_date >= :from
          AND dn.receipt_date <  :to" .
        ($branchId > 0 ? " AND dn.branch_id = :branch" : "") . "
        GROUP BY dn.donor_id
    ";

    // Keyset window on the aggregate tuple (newest/top first = highest totals first)
    $keyset = "";
    if ($lastTotal !== null && $lastCount !== null && $lastDonorId !== null) {
        // Order is total_amount DESC, donation_count DESC, donor_name (we’ll use donor_id as a stable tiebreaker)
        $keyset = "WHERE (agg.total_amount < :ltotal)
                        OR (agg.total_amount = :ltotal AND agg.donation_count < :lcount)
                        OR (agg.total_amount = :ltotal AND agg.donation_count = :lcount AND d.donor_id > :ldonor)";
        // Note: final tiebreaker uses donor_id ASC to guarantee forward progress.
    }

    $sql = "
        SELECT d.donor_id, d.donor_name, d.phone,
               COALESCE(d.pan_masked,'') AS pan_masked,
               d.donor_address AS address,
               d.rm_user_id,
               u.name                          AS rm_name,
               agg.donation_count,
               agg.total_amount
        FROM ($baseAgg) agg
        JOIN donors d ON d.donor_id = agg.donor_id
        LEFT JOIN users u
        ON u.user_id = d.rm_user_id
        AND u.role_id = 3 
        $keyset
        ORDER BY agg.total_amount DESC, agg.donation_count DESC, d.donor_name ASC, d.donor_id ASC
        LIMIT :limit
    ";

    $st = $pdo->prepare($sql);
    $st->bindValue(':org',  $orgId, PDO::PARAM_INT);
    $st->bindValue(':from', $f['from']);
    $st->bindValue(':to',   $f['to']);
    if ($branchId > 0) $st->bindValue(':branch', $branchId, PDO::PARAM_INT);
    if ($keyset !== "") {
        $st->bindValue(':ltotal', (string)$lastTotal);
        $st->bindValue(':lcount', (int)$lastCount, PDO::PARAM_INT);
        $st->bindValue(':ldonor', (int)$lastDonorId, PDO::PARAM_INT);
    }
    $st->bindValue(':limit', $limit, PDO::PARAM_INT);
    $st->execute();

    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    // Build next cursor from the last row (if page full)
    $nextTotal = null; $nextCount = null; $nextDonor = null;
    if (count($rows) === $limit) {
        $last = end($rows);
        $nextTotal = (string)$last['total_amount'];
        $nextCount = (int)$last['donation_count'];
        $nextDonor = (int)$last['donor_id'];
    }

    return ['rows'=>$rows, 'next_total'=>$nextTotal, 'next_count'=>$nextCount, 'next_donor'=>$nextDonor];
}

/**
 * Unassigned Donors for the selected branch:
 * Donors who have at least one (non-deleted) donation in this branch AND rm_user_id is NULL/0/4.
 * Optional date bounds apply to dn.receipt_date (not donors.created_at) for consistency with other reports.
 */
/**
 * Unassigned Donors (distinct donors with at least one matching donation in branch & period).
 * Unassigned = donors.rm_user_id IS NULL OR IN (0,4)  (kept as per your logic)
 * Date filter applies to donations.receipt_date.
 */
function report_unassigned_donors(int $branchId, array $filters): array {
    $f = resolve_period($filters);
    if (empty($f['from']) || empty($f['to'])) return [];

    $pdo   = db();
    $user  = current_user($pdo);
    $orgId = (int)($user['organization_id'] ?? 0);

    // Get distinct donor_ids from donations first (fast using the composite index)
    $baseAgg = "
        SELECT DISTINCT dn.donor_id
        FROM donations dn FORCE INDEX (idx_donations_org_branch_deleted_date_donor)
        WHERE dn.organization_id = :org
          AND dn.is_deleted = 0
          AND dn.receipt_date >= :from
          AND dn.receipt_date <  :to
          " . ($branchId > 0 ? " AND dn.branch_id = :branch" : "") . "
    ";

    $sql = "
        SELECT d.donor_id, d.donor_name, d.phone, d.city, d.state, d.createdat
        FROM ($baseAgg) x
        JOIN donors d ON d.donor_id = x.donor_id
        WHERE (d.rm_user_id IS NULL OR d.rm_user_id IN (0,4))
        ORDER BY d.createdat DESC, d.donor_name ASC
    ";

    $st = $pdo->prepare($sql);
    $st->bindValue(':org',  $orgId, PDO::PARAM_INT);
    $st->bindValue(':from', $f['from']);
    $st->bindValue(':to',   $f['to']);
    if ($branchId > 0) $st->bindValue(':branch', $branchId, PDO::PARAM_INT);
    $st->execute();

    return $st->fetchAll(PDO::FETCH_ASSOC);
}

function report_unassigned_donors_count(int $branchId, array $filters): int {
    $f = resolve_period($filters);
    if (empty($f['from']) || empty($f['to'])) return 0;

    $pdo   = db();
    $user  = current_user($pdo);
    $orgId = (int)($user['organization_id'] ?? 0);

    $sql = "
        SELECT COUNT(*) FROM (
          SELECT DISTINCT dn.donor_id
          FROM donations dn FORCE INDEX (idx_donations_org_branch_deleted_date_donor)
          JOIN donors d ON d.donor_id = dn.donor_id
          WHERE dn.organization_id = :org
            AND dn.is_deleted = 0
            AND dn.receipt_date >= :from
            AND dn.receipt_date <  :to
            " . ($branchId > 0 ? " AND dn.branch_id = :branch" : "") . "
            AND (d.rm_user_id IS NULL OR d.rm_user_id IN (0,4))
        ) t
    ";

    $st = $pdo->prepare($sql);
    $st->bindValue(':org',  $orgId, PDO::PARAM_INT);
    $st->bindValue(':from', $f['from']);
    $st->bindValue(':to',   $f['to']);
    if ($branchId > 0) $st->bindValue(':branch', $branchId, PDO::PARAM_INT);
    $st->execute();

    return (int)$st->fetchColumn();
}

function report_unassigned_donors_paged(
    int $branchId,
    array $filters,
    ?string $lastCreatedAt = null, // 'YYYY-MM-DD hh:mm:ss' (same type as donors.createdat)
    ?int $lastDonorId = null,
    int $limit = 1000
): array {
    $f = resolve_period($filters);
    if (empty($f['from']) || empty($f['to'])) {
        return ['rows'=>[], 'next_created'=>null, 'next_donor'=>null];
    }

    $pdo   = db();
    $user  = current_user($pdo);
    $orgId = (int)($user['organization_id'] ?? 0);

    $baseAgg = "
        SELECT DISTINCT dn.donor_id
        FROM donations dn FORCE INDEX (idx_donations_org_branch_deleted_date_donor)
        WHERE dn.organization_id = :org
          AND dn.is_deleted = 0
          AND dn.receipt_date >= :from
          AND dn.receipt_date <  :to
          " . ($branchId > 0 ? " AND dn.branch_id = :branch" : "") . "
    ";

    $keyset = "";
    if ($lastCreatedAt !== null && $lastDonorId !== null) {
        $keyset = " AND (d.createdat < :last_created
                    OR (d.createdat = :last_created AND d.donor_id < :last_id))";
    }

    $sql = "
        SELECT d.donor_id, d.donor_name, d.phone, d.city, d.state, d.createdat
        FROM ($baseAgg) x
        JOIN donors d ON d.donor_id = x.donor_id
        WHERE (d.rm_user_id IS NULL OR d.rm_user_id IN (0,4))
        $keyset
        ORDER BY d.createdat DESC, d.donor_id DESC
        LIMIT :limit
    ";

    $st = $pdo->prepare($sql);
    $st->bindValue(':org',  $orgId, PDO::PARAM_INT);
    $st->bindValue(':from', $f['from']);
    $st->bindValue(':to',   $f['to']);
    if ($branchId > 0) $st->bindValue(':branch', $branchId, PDO::PARAM_INT);
    if ($keyset !== "") {
        $st->bindValue(':last_created', $lastCreatedAt);
        $st->bindValue(':last_id',      $lastDonorId, PDO::PARAM_INT);
    }
    $st->bindValue(':limit', $limit, PDO::PARAM_INT);
    $st->execute();

    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    $nextCreated = null; $nextDonor = null;
    if (count($rows) === $limit) {
        $last = end($rows);
        $nextCreated = $last['createdat'];
        $nextDonor   = (int)$last['donor_id'];
    }

    return ['rows'=>$rows, 'next_created'=>$nextCreated, 'next_donor'=>$nextDonor];
}

// --- scoped WHERE for donations (branch + optional date/campaign/mode/rm) ---
function build_where_scoped(int $branchId, array $f, array &$params): string {
    $w = ["dn.branch_id = ?", "dn.is_deleted = 0"];
    $params[] = $branchId;

    if (!empty($f['from_date']))       { $w[] = "dn.receipt_date >= ?";  $params[] = $f['from_date']; }
    if (!empty($f['to_date']))         { $w[] = "dn.receipt_date <= ?";  $params[] = $f['to_date']; }
    if (!empty($f['campaign_id']))     { $w[] = "dn.campaign_id = ?";    $params[] = (int)$f['campaign_id']; }
    if (!empty($f['payment_mode_id'])) { $w[] = "dn.payment_mode_id = ?";$params[] = (int)$f['payment_mode_id']; }
    if (!empty($f['rm_user_id']))      { $w[] = "d.rm_user_id = ?";      $params[] = (int)$f['rm_user_id']; }

    return 'WHERE ' . implode(' AND ', $w);
}

/** Top Donors by TOTAL AMOUNT (within branch + optional period filters) */
/** Top Donors by NUMBER OF DONATIONS (within branch + optional period filters) */
/** Top Donors by TOTAL AMOUNT (branch-scoped if $branchId>0) */
function report_top_donors_by_amount(int $branchId, array $filters, int $limit = 10): array {
    $f = resolve_period($filters); // returns ['from'=>'YYYY-MM-DD','to'=>'YYYY-MM-DD(next day)']
    $pdo   = db();
    $user  = current_user($pdo);
    $orgId = (int)($user['organization_id'] ?? 0);

    // Base WHERE on donations (index-friendly)
    $where = "WHERE dn.organization_id = :org
                AND dn.is_deleted = 0";
    if (!empty($f['from']) && !empty($f['to'])) {
        $where .= " AND dn.receipt_date >= :from AND dn.receipt_date < :to";
    }
    if ($branchId > 0) {
        $where .= " AND dn.branch_id = :branch";
    }
    // Optional extra filters (only if your UI uses them)
    if (!empty($filters['campaign_id'])) {
        $where .= " AND dn.campaign_id = :campaign";
    }
    if (!empty($filters['payment_mode_id'])) {
        $where .= " AND dn.payment_mode_id = :paymode";
    }
    if (!empty($filters['rm_user_id'])) {
        // rm_user_id is on donors; join predicate below after the agg join
        // We'll add it in the outer WHERE (see $havingJoin)
    }

    // Aggregate FIRST in donations; then join donors for display
    $agg = "
        SELECT dn.donor_id,
               COUNT(*) AS donation_count,
               COALESCE(SUM(dn.donation_amount),0.00) AS total_amount,
               MAX(dn.receipt_date) AS last_receipt_date
        FROM donations dn FORCE INDEX (idx_donations_org_branch_deleted_date_donor)
        $where
        GROUP BY dn.donor_id
    ";

    $havingJoin = ""; // RM filter applies after join to donors
    if (!empty($filters['rm_user_id'])) {
        $havingJoin = " WHERE d.rm_user_id = :rm ";
    }

    $sql = "
        SELECT d.donor_id, d.donor_name, d.phone,
               a.donation_count, a.total_amount, a.last_receipt_date
        FROM ($agg) a
        JOIN donors d ON d.donor_id = a.donor_id
        $havingJoin
        ORDER BY a.total_amount DESC, a.donation_count DESC, d.donor_name ASC
        LIMIT :limit
    ";

    $st = $pdo->prepare($sql);
    $st->bindValue(':org', $orgId, PDO::PARAM_INT);
    if (!empty($f['from']) && !empty($f['to'])) {
        $st->bindValue(':from', $f['from']);
        $st->bindValue(':to',   $f['to']);
    }
    if ($branchId > 0) $st->bindValue(':branch', $branchId, PDO::PARAM_INT);
    if (!empty($filters['campaign_id']))     $st->bindValue(':campaign', (int)$filters['campaign_id'], PDO::PARAM_INT);
    if (!empty($filters['payment_mode_id'])) $st->bindValue(':paymode',  (int)$filters['payment_mode_id'], PDO::PARAM_INT);
    if (!empty($filters['rm_user_id']))      $st->bindValue(':rm',       (int)$filters['rm_user_id'], PDO::PARAM_INT);
    $st->bindValue(':limit', max(1,$limit), PDO::PARAM_INT);

    $st->execute();
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** Top Donors by NUMBER OF DONATIONS (branch-scoped if $branchId>0) */
function report_top_donors_by_count(int $branchId, array $filters, int $limit = 10): array {
    $f = resolve_period($filters);
    $pdo   = db();
    $user  = current_user($pdo);
    $orgId = (int)($user['organization_id'] ?? 0);

    $where = "WHERE dn.organization_id = :org
                AND dn.is_deleted = 0";
    if (!empty($f['from']) && !empty($f['to'])) {
        $where .= " AND dn.receipt_date >= :from AND dn.receipt_date < :to";
    }
    if ($branchId > 0) {
        $where .= " AND dn.branch_id = :branch";
    }
    if (!empty($filters['campaign_id'])) {
        $where .= " AND dn.campaign_id = :campaign";
    }
    if (!empty($filters['payment_mode_id'])) {
        $where .= " AND dn.payment_mode_id = :paymode";
    }

    $agg = "
        SELECT dn.donor_id,
               COUNT(*) AS donation_count,
               COALESCE(SUM(dn.donation_amount),0.00) AS total_amount,
               MAX(dn.receipt_date) AS last_receipt_date
        FROM donations dn FORCE INDEX (idx_donations_org_branch_deleted_date_donor)
        $where
        GROUP BY dn.donor_id
    ";

    $sql = "
        SELECT d.donor_id, d.donor_name, d.phone,
               a.donation_count, a.total_amount, a.last_receipt_date
        FROM ($agg) a
        JOIN donors d ON d.donor_id = a.donor_id
        ORDER BY a.donation_count DESC, a.total_amount DESC, d.donor_name ASC
        LIMIT :limit
    ";

    $st = $pdo->prepare($sql);
    $st->bindValue(':org', $orgId, PDO::PARAM_INT);
    if (!empty($f['from']) && !empty($f['to'])) {
        $st->bindValue(':from', $f['from']);
        $st->bindValue(':to',   $f['to']);
    }
    if ($branchId > 0) $st->bindValue(':branch', $branchId, PDO::PARAM_INT);
    if (!empty($filters['campaign_id']))     $st->bindValue(':campaign', (int)$filters['campaign_id'], PDO::PARAM_INT);
    if (!empty($filters['payment_mode_id'])) $st->bindValue(':paymode',  (int)$filters['payment_mode_id'], PDO::PARAM_INT);
    $st->bindValue(':limit', max(1,$limit), PDO::PARAM_INT);

    $st->execute();
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Regional Managers in org with COUNT of assigned donors.
 * Counts donors assigned to the RM that have at least one donation in ANY branch of this org.
 */
function report_rm_summary_by_org(int $orgId): array {
    $pdo = db();

    // If your system treats some roles as RM, keep that filter; otherwise remove role_id IN (...)
    $rmRoleIds = [3]; // adjust if needed; or fetch like you did earlier

    $sql = "
        SELECT
            u.user_id,
            u.name,
            u.address,
            u.phone,
            u.email,

            -- all donors assigned to this RM in this org
            COUNT(d.donor_id) AS donor_count,

            -- of those, how many have at least one non-deleted donation in this org
            SUM(CASE WHEN EXISTS (
                    SELECT 1
                    FROM donations dn
                    WHERE dn.organization_id = u.organization_id
                      AND dn.is_deleted = 0
                      AND dn.donor_id = d.donor_id
                    LIMIT 1
                ) THEN 1 ELSE 0 END) AS donor_count_with_donations

        FROM users u
        LEFT JOIN donors d
               ON d.rm_user_id = u.user_id
              AND d.organization_id = u.organization_id

        WHERE u.organization_id = :org
          AND COALESCE(u.is_user_active,1) = 1
          AND u.role_id IN (" . implode(',', array_map('intval', $rmRoleIds)) . ")

        GROUP BY u.user_id, u.name, u.address, u.phone, u.email
        ORDER BY donor_count DESC, u.name ASC
    ";

    $st = $pdo->prepare($sql);
    $st->bindValue(':org', $orgId, PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Donors who have NOT donated in the last N months in the given branch.
 * $months: 1,3,6,12,24,36,...
 */
function report_inactive_donors(int $branchId, int $months): array {
    if ($months < 1) $months = 1;
    $cutoff = (new DateTimeImmutable('today'))->modify("-{$months} months")->format('Y-m-d');

    $sql = "
      SELECT
        d.donor_id,
        d.donor_name,
        d.phone,
        MAX(dn.receipt_date) AS last_receipt_date,
        COUNT(*)             AS total_donations,
        SUM(dn.donation_amount) AS total_amount
      FROM donations dn
      JOIN donors d ON d.donor_id = dn.donor_id
      WHERE dn.branch_id = ?
        AND dn.is_deleted = 0
      GROUP BY d.donor_id, d.donor_name, d.phone
      HAVING (last_receipt_date < ?)
      ORDER BY last_receipt_date ASC, d.donor_name
    ";
    $st = db()->prepare($sql);
    $st->execute([$branchId, $cutoff]);
    $rows = $st->fetchAll();

    // Add days_since for convenience (optional)
    foreach ($rows as &$r) {
        $r['days_since'] = (int)((new DateTimeImmutable('today'))->diff(new DateTimeImmutable((string)$r['last_receipt_date']))->days);
    }
    return $rows;
}

// app/report_service.php

/**
 * Inactive donors across the ORGANIZATION (not branch-scoped).
 * Includes donors who have never donated, or whose last donation is older than the cutoff.
 */
// app/report_service.php
// app/report_service.php

/**
 * Inactive donors across the organization.
 * Inactive = never donated OR last_receipt_date < cutoff (today - N months).
 * Fast: aggregate in donations first, then join donors.
 */
function report_inactive_donors_org(int $orgId, int $months): array {
    if ($months < 1) $months = 1;
    $cutoff = (new DateTimeImmutable('today'))->modify("-{$months} months")->format('Y-m-d');

    $pdo = db();

    $agg = "
      SELECT dn.donor_id,
             MAX(dn.receipt_date)                AS last_receipt_date,
             COUNT(*)                             AS total_donations,
             COALESCE(SUM(dn.donation_amount),0)  AS total_amount
      FROM donations dn FORCE INDEX (idx_donations_org_deleted_date_donor)
      WHERE dn.organization_id = :org1
        AND dn.is_deleted = 0
      GROUP BY dn.donor_id
    ";

    $sql = "
      SELECT d.donor_id, d.donor_name, d.phone,
             a.last_receipt_date,
             a.total_donations, a.total_amount,
             CASE WHEN a.last_receipt_date IS NULL THEN NULL
                  ELSE DATEDIFF(CURDATE(), a.last_receipt_date) END AS days_since
      FROM donors d
      LEFT JOIN ($agg) a ON a.donor_id = d.donor_id
      WHERE d.organization_id = :org2
        AND (a.last_receipt_date IS NULL OR a.last_receipt_date < :cutoff)
      ORDER BY
        (a.last_receipt_date IS NULL) DESC,
        a.last_receipt_date ASC,
        d.donor_name ASC, d.donor_id ASC
    ";

    $st = $pdo->prepare($sql);
    $st->bindValue(':org1', $orgId, PDO::PARAM_INT);
    $st->bindValue(':org2', $orgId, PDO::PARAM_INT);
    $st->bindValue(':cutoff', $cutoff);
    $st->execute();
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

// app/report_service.php

function report_inactive_donors_org_count(int $orgId, int $months): int {
    if ($months < 1) $months = 1;
    $cutoff = (new DateTimeImmutable('today'))->modify("-{$months} months")->format('Y-m-d');

    $pdo = db();

    $agg = "
      SELECT dn.donor_id,
             MAX(dn.receipt_date) AS last_receipt_date
      FROM donations dn FORCE INDEX (idx_donations_org_deleted_date_donor)
      WHERE dn.organization_id = :org1
        AND dn.is_deleted = 0
      GROUP BY dn.donor_id
    ";

    $sql = "
      SELECT COUNT(*) FROM (
        SELECT d.donor_id
        FROM donors d
        LEFT JOIN ($agg) a ON a.donor_id = d.donor_id
        WHERE d.organization_id = :org2
          AND (a.last_receipt_date IS NULL OR a.last_receipt_date < :cutoff)
      ) t
    ";

    $st = $pdo->prepare($sql);
    $st->bindValue(':org1', $orgId, PDO::PARAM_INT);
    $st->bindValue(':org2', $orgId, PDO::PARAM_INT);
    $st->bindValue(':cutoff', $cutoff);
    $st->execute();
    return (int)$st->fetchColumn();
}

// app/report_service.php

/**
 * Paged inactive donors.
 * Order: never donated first, then by last_receipt_date ASC, then donor_name, donor_id.
 * Cursor: ord1 (0 for NULL, 1 otherwise), last_date (or '0000-00-00' for NULL), last_name, last_id
 */
function report_inactive_donors_org_paged(
    int $orgId,
    int $months,
    ?int $lastOrd1 = null,
    ?string $lastDate = null,
    ?string $lastName = null,
    ?int $lastDonorId = null,
    int $limit = 1000
): array {
    if ($months < 1) $months = 1;
    $cutoff = (new DateTimeImmutable('today'))->modify("-{$months} months")->format('Y-m-d');

    $pdo = db();

    $agg = "
      SELECT dn.donor_id,
             MAX(dn.receipt_date)                AS last_receipt_date,
             COUNT(*)                             AS total_donations,
             COALESCE(SUM(dn.donation_amount),0)  AS total_amount
      FROM donations dn FORCE INDEX (idx_donations_org_deleted_date_donor)
      WHERE dn.organization_id = :org1
        AND dn.is_deleted = 0
      GROUP BY dn.donor_id
    ";

    $keyset = "";
    if ($lastOrd1 !== null && $lastDate !== null && $lastName !== null && $lastDonorId !== null) {
        $keyset = "
          AND (
               ord1 > :k_ord1
            OR (ord1 = :k_ord1 AND dt > :k_dt)
            OR (ord1 = :k_ord1 AND dt = :k_dt AND d.donor_name > :k_name)
            OR (ord1 = :k_ord1 AND dt = :k_dt AND d.donor_name = :k_name AND d.donor_id > :k_id)
          )
        ";
    }

    $sql = "
      SELECT
        d.donor_id, d.donor_name, d.phone,
        a.last_receipt_date,
        a.total_donations, a.total_amount,
        CASE WHEN a.last_receipt_date IS NULL THEN NULL
             ELSE DATEDIFF(CURDATE(), a.last_receipt_date) END AS days_since,
        IF(a.last_receipt_date IS NULL, 0, 1) AS ord1,
        IFNULL(a.last_receipt_date, '0000-00-00') AS dt
      FROM donors d
      LEFT JOIN ($agg) a ON a.donor_id = d.donor_id
      WHERE d.organization_id = :org2
        AND (a.last_receipt_date IS NULL OR a.last_receipt_date < :cutoff)
        $keyset
      ORDER BY ord1 ASC, dt ASC, d.donor_name ASC, d.donor_id ASC
      LIMIT :limit
    ";

    $st = $pdo->prepare($sql);
    $st->bindValue(':org1', $orgId, PDO::PARAM_INT);
    $st->bindValue(':org2', $orgId, PDO::PARAM_INT);
    $st->bindValue(':cutoff', $cutoff);
    if ($keyset !== "") {
        $st->bindValue(':k_ord1', (int)$lastOrd1, PDO::PARAM_INT);
        $st->bindValue(':k_dt',   $lastDate);
        $st->bindValue(':k_name', $lastName);
        $st->bindValue(':k_id',   (int)$lastDonorId, PDO::PARAM_INT);
    }
    $st->bindValue(':limit', $limit, PDO::PARAM_INT);
    $st->execute();

    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    $next = ['ord1'=>null,'dt'=>null,'name'=>null,'id'=>null];
    if (count($rows) === $limit) {
        $last = end($rows);
        $next = [
          'ord1' => (int)$last['ord1'],
          'dt'   => (string)$last['dt'],
          'name' => (string)$last['donor_name'],
          'id'   => (int)$last['donor_id'],
        ];
    }

    return ['rows'=>$rows, 'next'=>$next];
}

/**
 * Count donors for the RM assignment report.
 *
 * Filters (in $filters):
 *  - from / to or from_date / to_date (via resolve_period)
 *    -> applied to donors.createdat (inclusive range)
 *  - rm_status: 'assigned' | 'unassigned' | '' (both)
 *  - rm_user_id: specific RM user_id (optional)
 */
function report_rm_assignment_donors_count(int $branchId, array $filters): int {
    $f = resolve_period($filters);
    if (empty($f['from']) || empty($f['to'])) return 0;

    $pdo   = db();
    $user  = current_user($pdo);
    $orgId = (int)($user['organization_id'] ?? 0);

    $rmStatus = (string)($filters['rm_status'] ?? '');
    $rmUserId = isset($filters['rm_user_id']) && $filters['rm_user_id'] !== ''
        ? (int)$filters['rm_user_id']
        : null;

    // Base WHERE: org + date range on donors.createdat
    $where = "d.organization_id = :org
              AND d.createdat >= :from
              AND d.createdat <  :to";

    // NO branch filter here – donors are org-level only

    // Assignment status filter
    if ($rmStatus === 'assigned') {
        $where .= " AND d.rm_user_id IS NOT NULL AND d.rm_user_id > 0";
    } elseif ($rmStatus === 'unassigned') {
        $where .= " AND (d.rm_user_id IS NULL OR d.rm_user_id <= 0)";
    }

    // Specific RM filter
    if ($rmUserId !== null && $rmUserId > 0) {
        $where .= " AND d.rm_user_id = :rm_user_id";
    }

    $sql = "SELECT COUNT(*) FROM donors d WHERE {$where}";

    dbg_sql_log('rm_assignment_count', $sql, [
        'org'        => $orgId,
        'from'       => $f['from'],
        'to'         => $f['to'],
        'branch'     => $branchId,   // just for logging; not used in SQL
        'rm_status'  => $rmStatus,
        'rm_user_id' => $rmUserId,
    ], ['branchId' => $branchId]);

    $st = $pdo->prepare($sql);
    $st->bindValue(':org',  $orgId, PDO::PARAM_INT);
    $st->bindValue(':from', $f['from']);
    $st->bindValue(':to',   $f['to']);

    // 🔴 NO :branch binding any more

    if ($rmUserId !== null && $rmUserId > 0) {
        $st->bindValue(':rm_user_id', $rmUserId, PDO::PARAM_INT);
    }

    $st->execute();
    return (int)$st->fetchColumn();
}

/**
 * Paged list (keyset) of donors with RM assignment status.
 *
 * Returns:
 *  - ['rows'=>[..], 'next_created'=>?string, 'next_donor'=>?int]
 */
function report_rm_assignment_donors_paged(
    int $branchId,
    array $filters,
    ?string $lastCreatedAt = null, // 'YYYY-MM-DD hh:mm:ss'
    ?int $lastDonorId = null,
    int $limit = 1000
): array {
    $f = resolve_period($filters);
    if (empty($f['from']) || empty($f['to'])) {
        return ['rows' => [], 'next_created' => null, 'next_donor' => null];
    }

    $pdo   = db();
    $user  = current_user($pdo);
    $orgId = (int)($user['organization_id'] ?? 0);

    $rmStatus = (string)($filters['rm_status'] ?? '');
    $rmUserId = isset($filters['rm_user_id']) && $filters['rm_user_id'] !== ''
        ? (int)$filters['rm_user_id']
        : null;

    $where = "d.organization_id = :org
              AND d.createdat >= :from
              AND d.createdat <  :to";

    // NO branch filter here – donors are org-level only

    if ($rmStatus === 'assigned') {
        $where .= " AND d.rm_user_id IS NOT NULL AND d.rm_user_id > 0";
    } elseif ($rmStatus === 'unassigned') {
        $where .= " AND (d.rm_user_id IS NULL OR d.rm_user_id <= 0)";
    }

    if ($rmUserId !== null && $rmUserId > 0) {
        $where .= " AND d.rm_user_id = :rm_user_id";
    }

    $keyset = "";
    if ($lastCreatedAt !== null && $lastDonorId !== null) {
        $keyset = " AND (d.createdat < :last_created
                    OR (d.createdat = :last_created AND d.donor_id < :last_id))";
    }

    $sql = "
        SELECT
            d.donor_id,
            d.donor_name,
            d.phone,
            d.city,
            d.state,
            d.createdat,
            d.rm_user_id,
            u.name AS rm_name
        FROM donors d
        LEFT JOIN users u
          ON u.user_id = d.rm_user_id
         AND u.role_id = 3  -- RM only
        WHERE {$where}
        {$keyset}
        ORDER BY d.createdat DESC, d.donor_id DESC
        LIMIT :limit
    ";

    dbg_sql_log('rm_assignment_page', $sql, [
        'org'          => $orgId,
        'from'         => $f['from'],
        'to'           => $f['to'],
        'branch'       => $branchId,     // still fine for logging
        'rm_status'    => $rmStatus,
        'rm_user_id'   => $rmUserId,
        'last_created' => $lastCreatedAt,
        'last_id'      => $lastDonorId,
        'limit'        => $limit,
    ], ['branchId' => $branchId]);

    $st = $pdo->prepare($sql);
    $st->bindValue(':org',  $orgId, PDO::PARAM_INT);
    $st->bindValue(':from', $f['from']);
    $st->bindValue(':to',   $f['to']);

    // 🔴 NO :branch binding

    if ($rmUserId !== null && $rmUserId > 0) {
        $st->bindValue(':rm_user_id', $rmUserId, PDO::PARAM_INT);
    }
    if ($keyset !== "") {
        $st->bindValue(':last_created', $lastCreatedAt);
        $st->bindValue(':last_id',      $lastDonorId, PDO::PARAM_INT);
    }
    $st->bindValue(':limit', $limit, PDO::PARAM_INT);

    $st->execute();
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    $nextCreated = null;
    $nextDonor   = null;
    if (count($rows) === $limit) {
        $last = end($rows);
        $nextCreated = $last['createdat'];
        $nextDonor   = (int)$last['donor_id'];
    }

    return [
        'rows'         => $rows,
        'next_created' => $nextCreated,
        'next_donor'   => $nextDonor,
    ];
}
