<?php
// app/config.php
declare(strict_types=1);

/**
 * Simple .env loader (no external lib).
 */
function load_env(string $path): void {
    if (!file_exists($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#')) {
            continue;
        }
        [$name, $value] = array_map('trim', explode('=', $line, 2) + [null, null]);
        if ($name === null || $value === null) {
            continue;
        }
        $value = trim($value, "\"'");
        putenv("$name=$value");
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }
}

// Load .env from project root
load_env(__DIR__ . '/../.env');

// Database config (read from env)
const DB_HOST    = 'env'; // marker, we’ll use getenv below
const DB_NAME    = 'env';
const DB_USER    = 'env';
const DB_PASS    = 'env';
const DB_CHARSET = 'env';

// Use getters so you can override easily
function db_host(): string    { return getenv('DB_HOST')    ?: '127.0.0.1'; }
function db_name(): string    { return getenv('DB_NAME')    ?: 'charity_db'; }
function db_user(): string    { return getenv('DB_USER')    ?: 'root'; }
function db_pass(): string    { return getenv('DB_PASS')    ?: ''; }
function db_charset(): string { return getenv('DB_CHARSET') ?: 'utf8mb4'; }

// App basics
const APP_NAME = 'Bharat Seva Sangh';
const SESSION_NAME = 'charity_session';

// Cookie flags
const COOKIE_SECURE   = false;
const COOKIE_SAMESITE = 'Lax';

// Receipt number scope
const RECEIPT_NUMBER_SCOPE = 'branch';
const SUPERADMIN_CAN_CREATE_ALL_ROLES = false;
