<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/bootstrap.php';
require_login();
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/branch_context.php';

$pdo   = db();
$user  = current_user($pdo);

if (!csrf_validate($_POST['csrf_token'] ?? '')) {
  http_response_code(403); exit('CSRF failed.');
}

$bid = (int)($_POST['branch_id'] ?? 0);
if (!set_active_branch($pdo, $user, $bid)) {
  flash('danger','Cannot switch to that branch.');
}

// go back
$ref = $_SERVER['HTTP_REFERER'] ?? 'dashboard.php';
header('Location: '.$ref); exit;
