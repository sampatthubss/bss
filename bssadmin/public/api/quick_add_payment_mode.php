<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

try {
    require_login();

    if (!user_can('paymentmode.create')) {  // or whatever key you use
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

    $nameRaw = trim((string)($_POST['payment_mode_name'] ?? ''));
    if ($nameRaw === '') throw new RuntimeException('Payment Mode name is required.');
    $name = preg_replace('/\s+/u', ' ', $nameRaw);

    // Friendly duplicate check (org-wide by name)
    $st = $pdo->prepare("SELECT payment_mode_id FROM payment_modes WHERE organization_id=? AND payment_mode_name=? LIMIT 1");
    $st->execute([$orgId, $name]);
    if ($row = $st->fetch()) {
        echo json_encode(['ok' => true, 'id' => (int)$row['payment_mode_id'], 'name' => $name, 'dup' => true]); exit;
    }

    // Insert
    $st = $pdo->prepare("INSERT INTO payment_modes
        (organization_id, payment_mode_name, is_active, created_at, updated_at)
        VALUES (?, ?, 1, NOW(), NOW())");
    $st->execute([$orgId, $name]);

    echo json_encode(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'name' => $name]); exit;

} catch (Throwable $e) {
    $msg = $e->getMessage();
    if (str_contains($msg, 'Duplicate') || str_contains($msg, '23000')) {
        $msg = 'Payment Mode already exists in this organization.';
    }
    http_response_code(200);
    echo json_encode(['ok' => false, 'err' => $msg]);
}
