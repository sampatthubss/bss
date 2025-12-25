<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/auth.php';
require_login();
require_once __DIR__ . '/../app/flash.php';
require_once __DIR__ . '/../app/donations_service.php';
require_once __DIR__ . '/../app/security.php';
require_super_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_validate($_POST['csrf_token'] ?? '')) {
    flash('danger', 'Invalid request.');
    header('Location: /donations.php'); exit;
}

$user     = current_user();
$branchId = (int)$user['branch_id'];
$userId   = (int)$user['id'];

try {
    $id     = (int)($_POST['donation_id'] ?? 0);
    $reason = trim((string)($_POST['reason'] ?? ''));
    delete_donation($branchId, $id, $reason, $userId);
    flash('success', 'Donation deleted.');
} catch (Throwable $e) {
    flash('danger', 'Delete failed: '.$e->getMessage());
}

header('Location: donations.php'); exit;
