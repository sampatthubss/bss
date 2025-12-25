<?php
// app/dashboard_service.php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/org_service.php';

function get_dashboard_kpis(int $branchId): array {
    if ($branchId <= 0) {
        return ['donors'=>0,'donations'=>0.0,'campaigns'=>0,'unassigned'=>0];
    }

    $pdo = db();

    // Donors who have at least one non-deleted donation in this branch
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT d.donor_id)
        FROM donations dn
        JOIN donors d ON d.donor_id = dn.donor_id
        WHERE dn.branch_id = ? AND dn.is_deleted = 0
    ");
    $stmt->execute([$branchId]);
    $donorsCount = (int)$stmt->fetchColumn();

    // Sum of donations in this branch (non-deleted)
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(dn.donation_amount), 0)
        FROM donations dn
        WHERE dn.branch_id = ? AND dn.is_deleted = 0
    ");
    $stmt->execute([$branchId]);
    $donationsSum = (float)$stmt->fetchColumn();

    // Active campaigns visible to this branch:
    // - org-wide (branch_id IS NULL) OR
    // - branch-specific (branch_id = :branchId)
    $orgId = get_org_id_for_branch($branchId);
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM campaigns c
        WHERE c.organization_id = ?
          AND c.is_active = 1
          AND (c.branch_id IS NULL OR c.branch_id = ?)
    ");
    $stmt->execute([$orgId, $branchId]);
    $campaignsCount = (int)$stmt->fetchColumn();

    // Unassigned donors (no RM) who donated in this branch
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT d.donor_id)
        FROM donations dn
        JOIN donors d ON d.donor_id = dn.donor_id
        WHERE dn.branch_id = ?
          AND dn.is_deleted = 0
          AND d.rm_user_id IS NULL
    ");
    $stmt->execute([$branchId]);
    $unassignedCount = (int)$stmt->fetchColumn();

    return [
        'donors'     => $donorsCount,
        'donations'  => $donationsSum,
        'campaigns'  => $campaignsCount,
        'unassigned' => $unassignedCount,
    ];
}

/**
 * Indian FY window based on reference date (default: now).
 * FY runs Apr 1 → Mar 31, inclusive.
 *
 * @return array{start:DateTimeImmutable,end:DateTimeImmutable,label:string}
 */
function current_fy_window(?DateTimeInterface $now = null): array {
    $now = $now ? DateTimeImmutable::createFromInterface($now) : new DateTimeImmutable('now');
    $y   = (int)$now->format('Y');
    $m   = (int)$now->format('n');

    if ($m < 4) {
        $fyStart = new DateTimeImmutable(($y - 1) . '-04-01');
        $fyEnd   = new DateTimeImmutable($y . '-03-31');
        $label   = ($y - 1) . '-' . substr((string)$y, -2); // e.g., 2024-25
    } else {
        $fyStart = new DateTimeImmutable($y . '-04-01');
        $fyEnd   = new DateTimeImmutable(($y + 1) . '-03-31');
        $label   = $y . '-' . substr((string)($y + 1), -2); // e.g., 2025-26
    }

    return [
        'start' => $fyStart,
        'end'   => $fyEnd,
        'label' => $label,
    ];
}

/**
 * Latest donations (example helper if you already show a recent list).
 */
function get_latest_donations(int $branchId, int $limit = 10): array {
    if ($branchId <= 0) return [];
    $pdo = db();
    $sql = "
        SELECT
            dn.donation_id,
            dn.receipt_no_int AS receipt_no,
            d.donor_name,
            d.phone,
            dn.receipt_date,
            dn.donation_amount
        FROM donations dn
        LEFT JOIN donors d ON d.donor_id = dn.donor_id
        WHERE dn.branch_id = ?
          AND dn.is_deleted = 0
        ORDER BY dn.receipt_date DESC, dn.donation_id DESC
        LIMIT ?
    ";
    $st = $pdo->prepare($sql);
    $st->bindValue(1, $branchId, PDO::PARAM_INT);
    $st->bindValue(2, $limit, PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll();
}

/**
 * KPIs for the given branch (selected in the dashboard dropdown).
 * Returns:
 *  - donors_fy        : int
 *  - donations_fy     : float
 *  - campaigns_active : int
 *  - unassigned       : int
 *  - fy_start, fy_end : 'YYYY-MM-DD'
 *  - fy_label         : 'YYYY-YY'
 */
function get_dashboard_kpis_fy(int $branchId, int $orgId, ?DateTimeInterface $asOf = null): array {
    if ($branchId <= 0) {
        // Enforce branch selection; UI defaults one branch when user has multiple.
        return [
            'donors_fy'        => 0,
            'donations_fy'     => 0.0,
            'campaigns_active' => 0,
            'unassigned'       => 0,
            'fy_start'         => '',
            'fy_end'           => '',
            'fy_label'         => '',
        ];
    }

    $pdo = db();
    $w   = current_fy_window($asOf);
    $from = $w['start']->format('Y-m-d');
    $to   = $w['end']->format('Y-m-d');

    // 1) Distinct donors (FY) from donations (branch-scoped)
    $sqlDonors = "
        SELECT COUNT(DISTINCT dn.donor_id)
        FROM donations dn
        WHERE dn.is_deleted = 0
          AND dn.branch_id = ?
          AND dn.receipt_date BETWEEN ? AND ?
    ";
    $st = $pdo->prepare($sqlDonors);
    $st->execute([$branchId, $from, $to]);
    $donorsFy = (int)$st->fetchColumn();

    // 2) Sum of donations (FY) (branch-scoped)
    $sqlSum = "
        SELECT COALESCE(SUM(dn.donation_amount), 0)
        FROM donations dn
        WHERE dn.is_deleted = 0
          AND dn.branch_id = ?
          AND dn.receipt_date BETWEEN ? AND ?
    ";
    $st = $pdo->prepare($sqlSum);
    $st->execute([$branchId, $from, $to]);
    $donationsFy = (float)$st->fetchColumn();

    // 3) Active campaigns visible to this branch
    // org-wide (branch_id IS NULL) OR branch-specific (branch_id = :branchId), under same org
    $orgId = get_org_id_for_branch($branchId);
    $sqlCamp = "
        SELECT COUNT(*)
        FROM campaigns c
        WHERE c.organization_id = ?
          AND c.is_active = 1
          AND (c.branch_id IS NULL OR c.branch_id = ?)
    ";
    $st = $pdo->prepare($sqlCamp);
    $st->execute([$orgId, $branchId]);
    $campaignsActive = (int)$st->fetchColumn();

    // 4) Unassigned donors (no RM) who donated in this branch (any time)
    $sqlUnassigned = "
        SELECT COUNT(*)
        FROM donors d
        LEFT JOIN users u ON u.user_id = d.rm_user_id
        WHERE d.organization_id = ?
          AND (
                d.rm_user_id IS NULL
             OR d.rm_user_id = 0
             OR u.user_id IS NULL
             OR u.role_id <> 3
          )
    ";
    $st = $pdo->prepare($sqlUnassigned);
    $st->execute([$orgId]);
    $unassigned = (int)$st->fetchColumn();

    return [
        'donors_fy'        => $donorsFy,
        'donations_fy'     => $donationsFy,
        'campaigns_active' => $campaignsActive,
        'unassigned'       => $unassigned,
        'fy_start'         => $from,
        'fy_end'           => $to,
        'fy_label'         => $w['label'],
    ];
}
