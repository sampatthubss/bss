<?php
// public/tools/backfill_encrypt_pan.php (or app/tools)
// Run from CLI: php public/tools/backfill_encrypt_pan.php
declare(strict_types=1);

require_once __DIR__ . '/../../app/db.php';
require_once __DIR__ . '/../../app/security_pan.php';

$pdo = db();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$pdo->beginTransaction();

try {
    $q = $pdo->query("SELECT donor_id, donor_pan FROM donors WHERE donor_pan IS NOT NULL AND donor_pan <> ''");
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);

    $upd = $pdo->prepare("UPDATE donors SET pan_encrypted = ?, pan_masked = ?, pan_key_version = 'v1' WHERE donor_id = ?");

    foreach ($rows as $r) {
        $plain = (string)$r['donor_pan'];
        $enc   = pan_encrypt($plain, 'v1');
        $mask  = pan_mask($plain);
        $upd->execute([$enc, $mask, (int)$r['donor_id']]);
    }

    $pdo->commit();
    echo "Backfill complete: " . count($rows) . " rows updated.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "Error: " . $e->getMessage() . PHP_EOL);
    exit(1);
}
