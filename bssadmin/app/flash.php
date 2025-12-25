<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

function flash(string $type, string $msg): void {
    start_secure_session();
    $_SESSION['flash'][] = ['type'=>$type, 'msg'=>$msg];
}
function take_flashes(): array {
    start_secure_session();
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}
