<?php
// app/security_aadhaar.php
declare(strict_types=1);

/** ENV: AADHAAR_MASTER_KEY must be base64 of 32 bytes (AES-256 key) */
function aadhaar_get_key_raw(): string {
    $b64 = getenv('AADHAAR_MASTER_KEY') ?: '';
    if (!$b64) throw new RuntimeException('AADHAAR_MASTER_KEY not configured');
    $raw = base64_decode($b64, true);
    if ($raw === false || strlen($raw) !== 32) throw new RuntimeException('AADHAAR_MASTER_KEY must be base64(32 bytes)');
    return $raw;
}

function aadhaar_encrypt(string $digits): string {
    $digits = preg_replace('/\D+/', '', $digits);
    if ($digits === '') return '';
    $key = aadhaar_get_key_raw();
    $iv  = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($digits, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    if ($cipher === false) throw new RuntimeException('Aadhaar encrypt failed');
    return 'v1.' . base64_encode($iv . $tag . $cipher);
}
function aadhaar_decrypt(string $blob): string {
    if ($blob === '') return '';
    [, $b64] = explode('.', $blob, 2) + [null, null];
    if (!$b64) throw new RuntimeException('Invalid Aadhaar blob');
    $raw = base64_decode($b64, true);
    if ($raw === false) throw new RuntimeException('Invalid base64 Aadhaar blob');
    $iv  = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $key = aadhaar_get_key_raw();
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '');
    if ($plain === false) throw new RuntimeException('Aadhaar decryption failed');
    return $plain;
}
function aadhaar_mask(string $digits): string {
    $d = preg_replace('/\D+/', '', $digits);
    if (strlen($d) !== 12) return '';
    return 'xxxx-xxxx-' . substr($d, -4);
}
