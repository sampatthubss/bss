<?php
// TEMP DEBUG (remove after it works)
// ini_set('display_errors', 1); error_reporting(E_ALL);
// --- TEMP DEBUG (remove after fixing) ---
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/_php_error.log');

// Catch fatals, not just warnings/notices
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        echo "<pre style='white-space:pre-wrap;background:#fee;padding:12px;border:1px solid #f99'>";
        echo "FATAL: {$e['message']} in {$e['file']} on line {$e['line']}";
        echo "</pre>";
    }
});

chdir(__DIR__ . '/public');           // make /public the working directory
require 'index.php';                  // run the real front controller
