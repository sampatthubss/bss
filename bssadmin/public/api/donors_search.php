<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/auth.php';
require_login();
require_once __DIR__ . '/../../app/donations_service.php';

header('Content-Type: application/json; charset=utf-8');
@ini_set('display_errors', '0');

$q        = trim((string)($_GET['q'] ?? ''));
$limit    = (int)($_GET['limit']  ?? 10);
$offset   = (int)($_GET['offset'] ?? 0);

try {
    if ($q === '') { echo json_encode([]); exit; }

    $rows = search_donors($q, $limit, $offset);
    echo json_encode($rows, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error'=>'search_failed','message'=>$e->getMessage()]);
}
