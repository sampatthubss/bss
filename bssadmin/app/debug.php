<?php
// app/debug.php
declare(strict_types=1);

/** Interpolate a PDO SQL string with ? placeholders using $params (for logging only). */
function pdo_interpolate(PDO $pdo, string $sql, array $params): string {
    $parts = explode('?', $sql);
    $out = '';
    foreach ($parts as $i => $part) {
        $out .= $part;
        if ($i < count($params)) {
            $v = $params[$i];
            // Mask very sensitive values
            if (is_string($v) && preg_match('/password|secret|token/i', $sql)) {
                $out .= "'***'";
            } else {
                // Use PDO::quote for strings, leave numbers NULL as-is
                if (is_null($v)) {
                    $out .= 'NULL';
                } elseif (is_int($v) || is_float($v)) {
                    $out .= (string)$v;
                } else {
                    $out .= $pdo->quote((string)$v);
                }
            }
        }
    }
    return $out;
}

/** Log an SQL with params as a single line. */
function log_sql(PDO $pdo, string $sql, array $params, array $ctx = []): void {
    $interp = pdo_interpolate($pdo, $sql, $params);
    error_log('SQLDBG '.json_encode([
        'ctx'     => $ctx,         // any extra context you want
        'sql'     => $sql,
        'params'  => $params,
        'interp'  => $interp,      // copy-paste into Workbench
    ]));
}
