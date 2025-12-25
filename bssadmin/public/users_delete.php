<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/auth.php';
require_login();
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/flash.php';
require_once __DIR__ . '/../app/db.php';

require_permission('user.delete');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Method not allowed'); }
if (!csrf_verify($_POST['csrf_token'] ?? '')) { flash('danger','Invalid request.'); header('Location: /users.php'); exit; }

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) { flash('danger','Invalid user.'); header('Location: /users.php'); exit; }

$pdo = db();
$st = $pdo->prepare("UPDATE users SET is_user_active=0, updated_at=NOW() WHERE user_id=?");
$st->execute([$id]);

flash('success','User deactivated.');
header('Location: users.php'); exit;
