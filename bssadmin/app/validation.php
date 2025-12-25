<?php
declare(strict_types=1);

function dmy_to_sql(?string $d): ?string {
    if (!$d) return null;
    $d = trim($d);
    if (!preg_match('~^(\d{2})-(\d{2})-(\d{4})$~', $d, $m)) return null;
    return "{$m[3]}-{$m[2]}-{$m[1]}";
}
function sql_to_dmy(?string $d): ?string {
    if (!$d) return null;
    $t = strtotime($d);
    return $t ? date('d-m-Y', $t) : null;
}
function ymd_to_dmy(?string $ymd, string $sep = '/'): ?string {
    if (!$ymd) return null;
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $ymd);
    return $dt ? $dt->format("d{$sep}m{$sep}Y") : $ymd;
}
function clean_money(string $s): float {
    return (float)preg_replace('/[^\d.]/', '', $s);
}
function clean_phone(?string $s): ?string {
    if ($s === null) return null;
    $p = preg_replace('/\D+/', '', $s);
    return $p ?: null;
}
function required(?string $s): string {
    $s = trim((string)$s);
    if ($s === '') throw new RuntimeException('required');
    return $s;
}
function normalize_date_input(?string $s): ?string {
    if (!$s) return null;
    $s = trim($s);
    if (preg_match('~^\d{4}-\d{2}-\d{2}$~', $s)) return $s;                 // already ISO
    $d = dmy_to_sql($s);                                                    // dd-mm-yyyy -> yyyy-mm-dd
    return $d ?: null;
}
