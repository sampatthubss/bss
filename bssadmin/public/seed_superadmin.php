<?php
// public/seed_superadmin.php — run once, then delete.
declare(strict_types=1);

require __DIR__ . '/../app/db.php';
$pdo = db();

// --- config ---
$orgId    = 1;                               // target organization_id
$branchId = null;                            // set to a real branch_id or leave NULL if column allows
$email    = 'Staff1Santvana@gmail.com';
$name     = 'Santvana Staff 1';
$phone    = '9845539270';
$address  = '170, 7th main,5th Cross, Narayana Nagar, Near Mango Grove Apartment, B.C.M.C Layout, Bengaluru - 560062';
$pass     = 'SantvanaStaff1@7102';              // force change on first login
// $pass     = '';              // force change on first login
$exists   = true;
// -------------

if ($exists) {
  $userId = 7;
  $pwd_hash = password_hash($pass, PASSWORD_DEFAULT);
  $roleId = 4;
  $sql = "UPDATE users
             SET role_id=?, password_hash=?, is_user_active=1,
                 name=?, address=?, phone=?, updated_at=NOW()
           WHERE user_id=? AND organization_id=?";
  $ok = $pdo->prepare($sql)->execute([
    $roleId, $pwd_hash, $name, $address, $phone, (int)$userId, $orgId
  ]);
  if (!$ok) die("Failed to upgrade existing user #$existingId to Superadmin.\n");
  echo "Upgraded existing user #$userId to Superadmin. Temp password: $pass\n";
  exit;
}


// 1) Resolve Superadmin role_id
$stmt = $pdo->query("SELECT role_id FROM roles WHERE role_name='Superadmin' LIMIT 1");
$roleId = (int)$stmt->fetchColumn();
if (!$roleId) {
  die("Role 'Superadmin' missing. Create it first.\n");
}

// 2) Respect the 'max 2 per org' rule before attempting insert
$stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE organization_id=? AND role_id=?");
$stmt->execute([$orgId, $roleId]);
$cnt = (int)$stmt->fetchColumn();
if ($cnt >= 2) {
  die("Aborted: Organization $orgId already has $cnt Superadmin(s); limit is 2.\n");
}

// 3) If same email in this org exists, upgrade it to Superadmin
$stmt = $pdo->prepare("SELECT user_id FROM users WHERE organization_id=? AND email=? LIMIT 1");
$stmt->execute([$orgId, $email]);
$existingId = $stmt->fetchColumn();

$hash = password_hash($pass, PASSWORD_DEFAULT);

if ($existingId) {
  $sql = "UPDATE users
             SET role_id=?, password_hash=?, is_user_active=1,
                 name=?, address=?, phone=?, updated_at=NOW()
           WHERE user_id=? AND organization_id=?";
  $ok = $pdo->prepare($sql)->execute([
    $roleId, $hash, $name, $address, $phone, (int)$existingId, $orgId
  ]);
  if (!$ok) die("Failed to upgrade existing user #$existingId to Superadmin.\n");
  echo "Upgraded existing user #$existingId to Superadmin. Temp password: $pass\n";
  exit;
}

// 4) Fresh insert
if (columnExists($pdo, 'users', 'branch_id')) {
  $sql = "INSERT INTO users
            (role_id, email, password_hash, name, address, phone,
             is_user_active, organization_id, branch_id, created_at, updated_at)
          VALUES
            (?,       ?,     ?,             ?,    ?,       ?,
             1,              ?,              ?,        NOW(),    NOW())";
  $ok = $pdo->prepare($sql)->execute([
    $roleId, $email, $hash, $name, $address, $phone,
    $orgId, $branchId
  ]);
} else {
  // if your schema doesn't have users.branch_id
  $sql = "INSERT INTO users
            (role_id, email, password_hash, name, address, phone,
             is_user_active, organization_id, created_at, updated_at)
          VALUES
            (?,       ?,     ?,             ?,    ?,       ?,
             1,              ?,              NOW(),    NOW())";
  $ok = $pdo->prepare($sql)->execute([
    $roleId, $email, $hash, $name, $address, $phone, $orgId
  ]);
}

if (!$ok) die("Insert failed (check constraints/branch_id nullability).\n");

$userId = (int)$pdo->lastInsertId();
echo "Seeded Superadmin #$userId with email $email. Temp password: $pass\n";

// --- helper: check column existence (works on MySQL) ---
function columnExists(PDO $pdo, string $table, string $column): bool {
  $stmt = $pdo->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE()
                           AND TABLE_NAME = ?
                           AND COLUMN_NAME = ?");
  $stmt->execute([$table, $column]);
  return (int)$stmt->fetchColumn() > 0;
}
