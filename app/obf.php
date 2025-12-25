<?php
declare(strict_types=1);

if (!defined('APP_RUNNING')) {
    http_response_code(403);
    exit('Forbidden');
}

/** Normalize base64: strip whitespace, fix URL-safe chars, and add padding */
function _normalize_b64(string $b64): string {
    $b64 = preg_replace('/\s+/', '', $b64 ?? '');
    $b64 = strtr($b64, '-_', '+/');
    $len = strlen($b64);
    $pad = $len % 4;
    if ($pad > 0) {
        $b64 .= str_repeat('=', 4 - $pad);
    }
    return $b64;
}

/**
 * Decode gz-compressed base64 OR plain-base64-of-HTML and echo HTML.
 * Tries: gzuncompress -> gzinflate -> if those fail, treat decoded as raw HTML if it begins with '<' or '<?'
 */
function obf_echo_html(string $b64): void {
    $b64 = _normalize_b64($b64);

    // strict decode first, fallback to non-strict
    $decoded = base64_decode($b64, true);
    if ($decoded === false) {
        $decoded = base64_decode($b64, false);
        if ($decoded === false) {
            http_response_code(500);
            exit('Failed to decode payload');
        }
    }

    // attempt decompress (zlib)
    $out = @gzuncompress($decoded);
    if ($out === false) {
        // attempt raw deflate
        $out = @gzinflate($decoded);
    }

    // If decompression didn't work, check whether decoded bytes look like plain HTML
    if ($out === false) {
        // trim leading whitespace to detect HTML-like start
        $trimmed = ltrim($decoded);
        if (strpos($trimmed, '<') === 0 || strpos($trimmed, '<?') === 0) {
            // treat as raw HTML bytes
            echo $decoded;
            return;
        }
        http_response_code(500);
        exit('Failed to decompress payload');
    }

    echo $out;
}

/** Execute PHP source encoded as gz-compressed base64 (only for PHP components) */
function obf_include_php(string $b64): void {
    $b64 = _normalize_b64($b64);
    $decoded = base64_decode($b64, true);
    if ($decoded === false) $decoded = base64_decode($b64, false);
    if ($decoded === false) { http_response_code(500); exit('Failed to decode payload'); }

    $src = @gzuncompress($decoded) ?: @gzinflate($decoded);
    if ($src === false) {
        // fallback: if decoded looks like PHP source, eval it
        $trimmed = ltrim($decoded);
        if (strpos($trimmed, '<?') === 0 || strpos($trimmed, '<!') === 0) {
            eval('?>' . $decoded);
            return;
        }
        http_response_code(500); exit('Failed to decompress payload');
    }

    eval('?>' . ltrim($src));
}
