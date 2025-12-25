<?php
declare(strict_types=1);

function h($v): string {
  return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function money($v): string {
  return number_format((float)($v ?? 0), 2, '.', ',');
}
