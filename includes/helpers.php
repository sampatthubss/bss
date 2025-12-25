<?php
declare(strict_types=1);

/**
 * HTML escape helper (prevents XSS / broken markup).
 */
function e(string $s): string {
  return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

/**
 * Load INI file as array, returns fallback if missing/invalid.
 */
function load_ini(string $absPath, array $fallback): array {
  if (!is_file($absPath)) return $fallback;

  $data = parse_ini_file($absPath, true, INI_SCANNER_RAW);
  if ($data === false || !is_array($data)) return $fallback;

  return $data;
}

/**
 * Extract p1,p2,p3... or b1,b2... in numeric order from an INI section.
 */
function extract_numbered(array $section, string $prefix): array {
  $out = [];
  foreach ($section as $k => $v) {
    if (!is_string($k)) continue;
    if (preg_match('/^' . preg_quote($prefix, '/') . '(\d+)$/', $k, $m)) {
      if (is_string($v)) {
        $val = trim($v);
        if ($val !== '') $out[(int)$m[1]] = $val;
      }
    }
  }
  ksort($out);
  return array_values($out);
}
