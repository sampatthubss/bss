<?php
// app/security_pan.php
declare(strict_types=1);

/**
 * PAN encryption helpers.
 * Stores "v1.<base64(nonce|cipher|tag?)>" depending on backend.
 */

function pan_get_master_key_raw(): string {
    $b64 = getenv('PAN_MASTER_KEY') ?: '';
    if (!$b64) throw new RuntimeException('PAN_MASTER_KEY not configured');
    $raw = base64_decode($b64, true);
    if ($raw === false) throw new RuntimeException('PAN_MASTER_KEY is not valid base64');
    return $raw;
}

function pan_encrypt(string $pan, string $keyVersion = 'v1'): string {
    if ($pan === '') return '';
    if (extension_loaded('sodium')) {
        return pan_encrypt_sodium($pan, $keyVersion);
    }
    return pan_encrypt_aesgcm($pan, $keyVersion);
}

function pan_decrypt(string $blob): string {
    if ($blob === '') return '';
    if (extension_loaded('sodium')) {
        return pan_decrypt_sodium($blob);
    }
    return pan_decrypt_aesgcm($blob);
}

/** ---------- libsodium (preferred) ---------- */
function pan_encrypt_sodium(string $pan, string $keyVersion): string {
    $key = pan_get_master_key_raw();
    if (strlen($key) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
        throw new RuntimeException('PAN key must be 32 bytes for sodium');
    }
    $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
    $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($pan, '', $nonce, $key);
    return $keyVersion . '.' . base64_encode($nonce . $cipher);
}

function pan_decrypt_sodium(string $blob): string {
    [$ver, $b64] = explode('.', $blob, 2) + [null, null];
    if (!$b64) throw new RuntimeException('Invalid PAN blob');
    $raw = base64_decode($b64, true);
    if ($raw === false) throw new RuntimeException('Invalid base64 PAN blob');
    $nlen = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
    $nonce = substr($raw, 0, $nlen);
    $cipher = substr($raw, $nlen);
    $key = pan_get_master_key_raw();
    $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($cipher, '', $nonce, $key);
    if ($plain === false) throw new RuntimeException('PAN decryption failed');
    return $plain;
}

/** ---------- OpenSSL AES-256-GCM (fallback) ---------- */
function pan_encrypt_aesgcm(string $pan, string $keyVersion): string {
    $key = pan_get_master_key_raw();
    if (strlen($key) !== 32) throw new RuntimeException('PAN key must be 32 bytes for AES-256-GCM');
    $iv  = random_bytes(12); // 96-bit IV
    $tag = '';
    $cipher = openssl_encrypt($pan, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    if ($cipher === false) throw new RuntimeException('PAN encrypt failed');
    return $keyVersion . '.' . base64_encode($iv . $tag . $cipher);
}

function pan_decrypt_aesgcm(string $blob): string {
    [$ver, $b64] = explode('.', $blob, 2) + [null, null];
    if (!$b64) throw new RuntimeException('Invalid PAN blob');
    $raw = base64_decode($b64, true);
    if ($raw === false) throw new RuntimeException('Invalid base64 PAN blob');

    $iv  = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $key = pan_get_master_key_raw();

    $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '');
    if ($plain === false) throw new RuntimeException('PAN decryption failed');
    return $plain;
}

/** ---------- Masking helper ---------- */
function pan_mask(string $pan): string {
    $pan = trim($pan);
    $len = strlen($pan);
    if ($len <= 4) return str_repeat('X', max(0, $len - 1)) . substr($pan, -1);
    // Show first 3 and last 1 char, mask the middle
    return substr($pan, 0, 3) . str_repeat('X', $len - 4) . substr($pan, -1);
}
