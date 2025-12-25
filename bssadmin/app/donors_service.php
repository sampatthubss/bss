<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/security_aadhaar.php'; // if you store Aadhaar
require_once __DIR__ . '/donations_service.php'; // if you store Aadhaar

/** Read one donor, scoped to org */
function get_donor(PDO $pdo, int $donorId, int $orgId): ?array {
  $sql = "
    SELECT d.*, u.name AS rm_name
    FROM donors d
    LEFT JOIN users u ON u.user_id = d.rm_user_id
    WHERE d.donor_id = ? AND d.organization_id = ? AND COALESCE(d.is_active,1) = 1
    LIMIT 1
  ";
  $st = $pdo->prepare($sql);
  $st->execute([$donorId, $orgId]);
  $row = $st->fetch(PDO::FETCH_ASSOC);
  return $row ?: null;
}

/** Create new donor; returns donor_id */
function create_donor(PDO $pdo, array $d, int $orgId): int {
  // Name
  $name = required($d['donor_name'] ?? '');
  if (mb_strlen($name) > 150) throw new RuntimeException('Name must be at most 150 characters.');
  if (!preg_match("/^(?=.*[A-Za-z])[A-Za-z0-9 .,'&()\/-]{2,150}$/u", $name)) {
    throw new RuntimeException('Please enter a valid donor name.');
  }

  // Phone (required, ≤15)
  $phone = clean_phone($d['phone'] ?? '');
  if (!$phone) throw new RuntimeException('Phone is required.');
  if (strlen($phone) < 7 || strlen($phone) > 15) throw new RuntimeException('Enter a valid phone (7–15 digits).');

  // PAN (optional)
  $panIn = strtoupper(trim((string)($d['pan'] ?? '')));
  if ($panIn !== '' && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $panIn)) {
    throw new RuntimeException('Please enter a valid PAN (e.g., ABCDE1234F).');
  }
  $panEncrypted = null; // plug-in real encryption later if you like
  $panMasked    = ($panIn !== '') ? pan_mask($panIn) : null;

  // Aadhaar (optional)
  $aadRaw = preg_replace('/\D+/', '', (string)($d['aadhaar_number'] ?? ''));
  $aadCipher = $aadTag = $aadIv = $aadLast4 = null;
  if ($aadRaw !== '') {
    if (strlen($aadRaw) !== 12) throw new RuntimeException('Please enter a valid 12-digit Aadhaar.');
    $enc = aadhaar_encrypt($aadRaw);
    if (is_array($enc)) {
      $aadCipher = (string)($enc['cipher'] ?? ($enc[0] ?? ''));
      $aadTag    = $enc['tag'] ?? ($enc[1] ?? null);
      $aadIv     = $enc['iv']  ?? ($enc[2] ?? null);
    } else {
      $aadCipher = (string)$enc;
    }
    $aadLast4 = substr($aadRaw, -4);
  }

  // Require at least one of PAN/Aadhaar on create
  if ($panMasked === null && $aadCipher === null) {
    throw new RuntimeException('Please enter PAN or Aadhaar for this donor.');
  }

  $address = trim((string)($d['address'] ?? ''));
  $rmId    = (int)($d['rm_user_id'] ?? 0) ?: null;

  if ($aadCipher !== null) {
    $sql = "INSERT INTO donors
      (donor_name, phone, donor_address, rm_user_id,
       pan_encrypted, pan_masked, -- pan_key_version defaults to 'v1'
       aadhaar_cipher, aadhaar_tag, aadhaar_iv, aadhaar_last4,
       organization_id)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $pdo->prepare($sql)->execute([
      $name, $phone, $address, $rmId,
      $panEncrypted, $panMasked,
      $aadCipher, $aadTag, $aadIv, $aadLast4,
      $orgId
    ]);
  } else {
    $sql = "INSERT INTO donors
      (donor_name, phone, donor_address, rm_user_id,
       pan_encrypted, pan_masked,
       organization_id)
      VALUES (?, ?, ?, ?, ?, ?, ?)";
    $pdo->prepare($sql)->execute([
      $name, $phone, $address, $rmId,
      $panEncrypted, $panMasked,
      $orgId
    ]);
  }

  return (int)$pdo->lastInsertId();
}

/** Update donor (scoped to org) */
function update_donor(PDO $pdo, int $donorId, array $d, int $orgId): void {
  // Basic validations
  $name  = required($d['donor_name'] ?? '');
  if (mb_strlen($name) > 150) throw new RuntimeException('Name must be at most 150 characters.');
  if (!preg_match("/^(?=.*[A-Za-z])[A-Za-z0-9 .,'&()\/-]{2,150}$/u", $name)) {
    throw new RuntimeException('Please enter a valid donor name.');
  }

  $phone = clean_phone($d['phone'] ?? '');
  if (!$phone) throw new RuntimeException('Phone is required.');
  if (strlen($phone) < 7 || strlen($phone) > 15) throw new RuntimeException('Enter a valid phone (7–15 digits).');

  $panIn = strtoupper(trim((string)($d['pan'] ?? '')));
  if ($panIn !== '' && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $panIn)) {
    throw new RuntimeException('Please enter a valid PAN (e.g., ABCDE1234F).');
  }

  $address = trim((string)($d['address'] ?? ''));
  $rmId    = (int)($d['rm_user_id'] ?? 0) ?: null;

  $sql  = "UPDATE donors SET donor_name=?, phone=?, donor_address=?, rm_user_id=?";
  $args = [$name, $phone, $address, $rmId];

  // If PAN provided, overwrite masked/encrypted; if blank, keep existing
  if ($panIn !== '') {
    $panEncrypted = null; // real encryption later
    $panMasked    = pan_mask($panIn);
    $sql .= ", pan_encrypted=?, pan_masked=?"; // pan_key_version stays 'v1' by default
    $args[] = $panEncrypted; $args[] = $panMasked;
  }

  // Aadhaar update only if supplied
  $aadRaw = preg_replace('/\D+/', '', (string)($d['aadhaar_number'] ?? ''));
  if ($aadRaw !== '') {
    if (strlen($aadRaw) !== 12) throw new RuntimeException('Please enter a valid 12-digit Aadhaar.');
    $enc = aadhaar_encrypt($aadRaw);
    $aadCipher = is_array($enc) ? (string)($enc['cipher'] ?? ($enc[0] ?? '')) : (string)$enc;
    $aadTag    = is_array($enc) ? ($enc['tag'] ?? ($enc[1] ?? null)) : null;
    $aadIv     = is_array($enc) ? ($enc['iv']  ?? ($enc[2] ?? null)) : null;
    $aadLast4  = substr($aadRaw, -4);
    $sql .= ", aadhaar_cipher=?, aadhaar_tag=?, aadhaar_iv=?, aadhaar_last4=?";
    $args[] = $aadCipher; $args[] = $aadTag; $args[] = $aadIv; $args[] = $aadLast4;
  }

  $sql .= " WHERE donor_id=? AND organization_id=? AND COALESCE(is_active,1)=1";
  $args[] = $donorId; $args[] = $orgId;

  $st = $pdo->prepare($sql);
  $st->execute($args);

  // Ensure we still have PAN or Aadhaar recorded
  if (!donor_has_pan_or_aadhaar($pdo, $donorId, $orgId)) {
    throw new RuntimeException('This donor has neither PAN nor Aadhaar on file. Please add at least one.');
  }
}
