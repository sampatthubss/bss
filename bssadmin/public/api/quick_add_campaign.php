<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php'; // must pull in auth, db, csrf helpers
header('Content-Type: application/json; charset=utf-8');

try {
    require_login();

    if (!user_can('campaign.create')) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'err' => 'Not permitted']); exit;
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'err' => 'Method not allowed']); exit;
    }
    if (!csrf_verify($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'err' => 'CSRF failed']); exit;
    }

    $pdo   = db();
    $user  = current_user($pdo);
    $orgId = (int)($user['organization_id'] ?? 0);
    if ($orgId <= 0) throw new RuntimeException('Missing organization.');

    $nameRaw = trim((string)($_POST['campaign_name'] ?? ''));
    if ($nameRaw === '') throw new RuntimeException('Campaign name is required.');
    // Normalize: trim + collapse internal spaces
    $name = preg_replace('/\s+/u', ' ', $nameRaw);

    // Branch scope (optional)
    $branchId = ($_POST['branch_id'] ?? '') === '' ? null : (int)$_POST['branch_id'];
    if ($branchId !== null) {
        // Sanity: branch must belong to the same org and be active
        $st = $pdo->prepare("SELECT COUNT(*) FROM branch WHERE branch_id=? AND organization_id=? AND is_active=1");
        $st->execute([$branchId, $orgId]);
        if ((int)$st->fetchColumn() !== 1) {
            throw new RuntimeException('Invalid branch.');
        }
    }

    // 1) Friendly duplicate check (org-wide uniqueness by name)
    $st = $pdo->prepare("SELECT campaign_id FROM campaigns WHERE organization_id=? AND campaign_name=? LIMIT 1");
    $st->execute([$orgId, $name]);
    if ($row = $st->fetch()) {
        echo json_encode(['ok' => true, 'id' => (int)$row['campaign_id'], 'name' => $name, 'dup' => true]); exit;
    }

    // 2) Insert
    $st = $pdo->prepare("INSERT INTO campaigns
        (organization_id, branch_id, campaign_name, is_active, created_at, updated_at)
        VALUES (?, ?, ?, 1, NOW(), NOW())");
    $st->execute([$orgId, $branchId, $name]);

    echo json_encode(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'name' => $name]); exit;

} catch (Throwable $e) {
    // If DB unique key fires (23000), translate to a friendly message
    $msg = $e->getMessage();
    if (str_contains($msg, 'Duplicate') || str_contains($msg, '23000')) {
        $msg = 'Campaign already exists in this organization.';
    }
    http_response_code(200);
    echo json_encode(['ok' => false, 'err' => $msg]);
}
