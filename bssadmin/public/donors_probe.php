<?php
declare(strict_types=1);
require_once __DIR__.'/../app/bootstrap.php';
require_login();
require_once __DIR__.'/../app/db.php';
header('Content-Type: text/plain; charset=utf-8');
echo "probe boot\n";
$pdo = db();
echo "db ok\n";
$n1 = (int)$pdo->query("SELECT COUNT(*) FROM donors")->fetchColumn();
$n2 = (int)$pdo->query("SELECT COUNT(*) FROM donations WHERE is_deleted = 0")->fetchColumn();
echo "donors=$n1 donations=$n2\n";
