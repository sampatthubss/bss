<?php
declare(strict_types=1);

// Robust bootstrap path
$ROOT = dirname(__DIR__, 2);   // /public/api -> / (project root)
require_once $ROOT . '/app/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

try {
    require_login();

    // Allow either explicit rm.create or general user.create (your policy)
    if (!user_can('rm.create') && !user_can('user.create')) {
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

    $pdo  = db();
    $user = current_user($pdo);
    $orgId = (int)($user['organization_id'] ?? 0);
    if ($orgId <= 0) throw new RuntimeException('Missing organization.');

    // Resolve RM role id by name (no magic numbers)
    $st = $pdo->prepare("SELECT role_id FROM roles WHERE role_name IN ('Regional Manager','RM') ORDER BY role_id ASC LIMIT 1");
    $st->execute();
    $rmRoleId = (int)($st->fetchColumn() ?: 0);
    if ($rmRoleId <= 0) throw new RuntimeException('RM role is not configured.');

    // Inputs
    $name  = trim((string)($_POST['name'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $pwd   = (string)($_POST['password'] ?? '');
    $assignNow = isset($_POST['assign_to_my_branches']) && $_POST['assign_to_my_branches'] === '1';

    if ($name === '')  throw new RuntimeException('Name is required.');
    if ($email === '') throw new RuntimeException('Email is required.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Please enter a valid email address.');
    }
    if (mb_strlen($pwd) < 8) {
        throw new RuntimeException('Password must be at least 8 characters.');
    }
    $phoneDigits = preg_replace('/\D+/', '', $phone);
    if ($phone !== '' && (strlen($phoneDigits) < 7 || strlen($phoneDigits) > 15)) {
        throw new RuntimeException('Please enter a valid phone number (7–15 digits).');
    }

    // Unique email
    $st = $pdo->prepare("SELECT user_id FROM users WHERE email=? LIMIT 1");
    $st->execute([$email]);
    if ($st->fetch()) {
        throw new RuntimeException('Email already exists.');
    }

    $hash = password_hash($pwd, PASSWORD_DEFAULT);

    $pdo->beginTransaction();
    try {
        // Create RM attached to organization; no default branch_id; active
        $st = $pdo->prepare("
            INSERT INTO users
                (role_id, email, password_hash, name, address, phone,
                 is_user_active, organization_id, branch_id, created_at, updated_at)
            VALUES (?, ?, ?, ?, '', ?, 1, ?, NULL, NOW(), NOW())
        ");
        $st->execute([$rmRoleId, $email, $hash, $name, $phoneDigits, $orgId]);
        $newRmId = (int)$pdo->lastInsertId();

        // Optionally assign this RM to all branches of the creator (actor)
        if ($assignNow) {
            // Fetch actor’s branches
            $st = $pdo->prepare("
                SELECT b.branch_id
                FROM user_branch ub
                JOIN branch b ON b.branch_id = ub.branch_id
                WHERE ub.user_id = ?
                  AND b.is_active = 1
                  AND b.organization_id = ?
                ORDER BY b.branch_id
            ");
            $st->execute([(int)$user['user_id'], $orgId]);
            $actorBranches = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));

            if ($actorBranches) {
                // Insert RM’s memberships; ignore duplicates if any
                $ins = $pdo->prepare("INSERT IGNORE INTO user_branch (user_id, branch_id) VALUES (?, ?)");
                foreach ($actorBranches as $bid) {
                    $ins->execute([$newRmId, $bid]);
                }
            }
        }

        $pdo->commit();
        echo json_encode(['ok' => true, 'id' => $newRmId, 'name' => $name, 'assigned' => $assignNow]);
        exit;

    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }

} catch (Throwable $e) {
    $msg = $e->getMessage();
    if (str_contains($msg, 'Duplicate') || str_contains($msg, '23000')) {
        $msg = 'Email already exists.';
    }
    http_response_code(200);
    echo json_encode(['ok' => false, 'err' => $msg]);
}
