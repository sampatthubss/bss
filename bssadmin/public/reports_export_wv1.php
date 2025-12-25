<?php
// public/reports_export.php
declare(strict_types=1);
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

require_once __DIR__ . "/../app/auth.php";
require_login();
require_once __DIR__ . "/../app/db.php";              // ensure db() available when we lookup RM names
require_once __DIR__ . "/../app/report_service.php";
require_once __DIR__ . "/../vendor/autoload.php";
require_once __DIR__ . "/../app/report_tpl.php";
require_once __DIR__ . "/../app/validation.php";
require_once __DIR__ . "/../app/org_service.php"; 

use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$user   = current_user();
$branch = resolve_effective_branch_for_reports($user, $_POST);

// If still 0, the user likely has multiple branches and didn’t choose one.
if ($branch <= 0) {
  http_response_code(400);
  exit("Please choose a branch before exporting.");
}

$type = $_POST["type"]   ?? "";   // 'donations' | 'donors' | 'unassigned'
$fmt  = $_POST["format"] ?? "";   // 'xlsx' | 'pdf'

// Base filters from POST (used by all types)
$baseFilters = [
  "from_date"        => $_POST["from_date"] ?? "",
  "to_date"          => $_POST["to_date"] ?? "",
  "period"           => $_POST["period"] ?? "", // 'month'|'quarter'|'year'|'all'|''
  "campaign_id"      => $_POST["campaign_id"] ?? null,
  "payment_mode_id"  => $_POST["payment_mode_id"] ?? null,
  "rm_user_id"       => $_POST["rm_user_id"] ?? null,
  "unassigned_only"  => !empty($_POST["unassigned_only"]),
];
// public/reports_export.php (after $baseFilters = [...])
error_log('REPORTSDBG ' . json_encode([
  'label'       => 'reports_export_post',
  'type'        => $type,
  'format'      => $fmt,
  'branch'      => $branch,
  'baseFilters' => $baseFilters,
  'rawPOST'     => $_POST,
]));
// --- Normalize/resolve date filters ---
// Accept both dd-mm-yyyy and yyyy-mm-dd; convert to SQL yyyy-mm-dd
$fd_ui = trim((string)($baseFilters['from_date'] ?? ''));
$td_ui = trim((string)($baseFilters['to_date']   ?? ''));

// If "period" selected, compute from/to and ignore manual inputs
$period = trim((string)($baseFilters['period'] ?? ''));
if ($period !== '') {
    $now  = new DateTime('now');
    $year = (int)$now->format('Y');
    $mon  = (int)$now->format('n');

    if ($period === 'month') {
        $from = new DateTime(sprintf('%04d-%02d-01', $year, $mon));
        $to   = (clone $from)->modify('last day of this month');
    } elseif ($period === 'quarter') {
        $q    = intdiv($mon - 1, 3) + 1; // 1..4
        $sm   = [1,4,7,10][$q-1];
        $em   = $sm + 2;
        $from = new DateTime(sprintf('%04d-%02d-01', $year, $sm));
        $to   = new DateTime(sprintf('%04d-%02d-01', $year, $em));
        $to->modify('last day of this month');
    } elseif ($period === 'year') {
        $from = new DateTime("$year-01-01");
        $to   = new DateTime("$year-12-31");
    } elseif ($period === 'all') {
        $from = null; // open-start
        $to   = null; // open-end
    } else {
        $from = $to = null; // unknown period
    }

    $baseFilters['from_date'] = $from ? $from->format('Y-m-d') : '';
    $baseFilters['to_date']   = $to   ? $to->format('Y-m-d')   : '';
} else {
    // No "period": normalize any typed dates
    $fd_sql = $fd_ui ? normalize_date_input($fd_ui) : '';
    $td_sql = $td_ui ? normalize_date_input($td_ui) : '';

    // If both provided and reversed, swap
    if ($fd_sql && $td_sql && $fd_sql > $td_sql) {
        [$fd_sql, $td_sql] = [$td_sql, $fd_sql];
    }

    $baseFilters['from_date'] = $fd_sql;
    $baseFilters['to_date']   = $td_sql;
}

// Rebuild donations filters from normalized base
$donationsFilters             = $baseFilters;
$donationsFilters['min_amount'] = (isset($_POST['min']) && $_POST['min'] !== '') ? (float)$_POST['min'] : null;
$donationsFilters['max_amount'] = (isset($_POST['max']) && $_POST['max'] !== '') ? (float)$_POST['max'] : null;
if (!empty($_POST['limit'])) {
  $donationsFilters['limit'] = (int)$_POST['limit'];
}

// For non-donations reports, explicitly *remove* limit so dashboard exports remain unaffected
$noLimitFilters = $baseFilters;
unset($noLimitFilters["limit"]);

// Fetch rows per type
switch ($type) {
  case "donations":
    $rows = report_donations_summary($branch, $donationsFilters);
    break;

  case "donors":
    $rows = report_donors_summary($branch, $baseFilters);
    break;

  case "unassigned":
    $rows = report_unassigned_donors($branch, $baseFilters);
    break;

  default:
    http_response_code(400);
    exit("Bad request");
}

if (!empty($_POST['limit'])) {
  $rows = array_slice($rows ?? [], 0, (int)$_POST['limit']);
}

$title = ($type === "donations")
  ? "Donations Summary"
  : (($type === "donors") ? "Donors Summary" : "Unassigned Donors");

if ($fmt === "xlsx") {
  $spreadsheet = new Spreadsheet();
  $sheet = $spreadsheet->getActiveSheet();

  $sheet->setTitle(substr($title, 0, 31));

  // Headers
  if ($type === "donations") {
    $hdr = ["Receipt #","Date","Donor","Phone","Campaign","Mode","Amount"];
  } elseif ($type === "donors") {
    $hdr = ["Donor","Phone","Masked PAN","Address","Assigned RM","Donation Count","Total Amount"];
  } else { // unassigned
    $hdr = ["Donor","Phone","City","State","Created At"];
  }
  $sheet->fromArray([$hdr], null, "A1");

  // Rows
  $out = [];
  if ($type === "donations") {
    foreach ($rows as $r) {
      $out[] = [
        $r["receipt_no"]     ?? "",
        $r["receipt_date"]   ?? "",
        $r["donor_name"]     ?? "",
        $r["phone"]          ?? "",
        $r["campaign"]       ?? "",
        $r["payment_mode"]   ?? "",
        (float)($r["donation_amount"] ?? 0),
      ];
    }
    if ($out) {
      $grandAmt = array_sum(array_column($rows, "donation_amount"));
      $out[] = ["TOTAL", "", "", "", "", "", $grandAmt];
    }
  } elseif ($type === "donors") {
    // Prefetch RM names to avoid per-row queries
    $rmIds = [];
    foreach ($rows as $r) {
      $rid = (int)($r["rm_user_id"] ?? 0);
      if ($rid && !in_array($rid, [0,4], true)) $rmIds[$rid] = true;
    }
    $rmMap = [];
    if ($rmIds) {
      $pdo = db();
      $in  = implode(",", array_fill(0, count($rmIds), "?"));
      $st  = $pdo->prepare("SELECT user_id, name FROM users WHERE user_id IN ($in)");
      $st->execute(array_keys($rmIds));
      while ($u = $st->fetch()) $rmMap[(int)$u["user_id"]] = (string)$u["name"];
    }

    foreach ($rows as $r) {
      $rid = (int)($r["rm_user_id"] ?? 0);
      $rmName = ($rid && !in_array($rid, [0,4], true) && isset($rmMap[$rid])) ? $rmMap[$rid] : "Unassigned";
      $out[] = [
        $r["donor_name"]     ?? "",
        $r["phone"]          ?? "",
        $r["pan_masked"]     ?? "",
        $r["address"]        ?? "",
        $rmName,
        (int)($r["donation_count"] ?? 0),
        (float)($r["total_amount"]  ?? 0),
      ];
    }
    if ($out) {
      $grandCount = array_sum(array_column($rows, "donation_count"));
      $grandAmt   = array_sum(array_column($rows, "total_amount"));
      $out[] = ["TOTAL", "", "", "", "", $grandCount, $grandAmt];
    }
  } else { // unassigned
    foreach ($rows as $r) {
      $out[] = [
        $r["donor_name"] ?? "",
        $r["phone"]      ?? "",
        $r["city"]       ?? "",
        $r["state"]      ?? "",
        $r["createdat"]  ?? "",
      ];
    }
  }

  if ($out) {
    $sheet->fromArray($out, null, "A2");
  }

  // Bold totals row (if any)
  if ($out) {
    $lastRow = count($out) + 1; // +1 for header row
    $lastRowValues = $out[count($out)-1];
    if (isset($lastRowValues[0]) && $lastRowValues[0] === "TOTAL") {
      $sheet->getStyle("A{$lastRow}:" . chr(ord('A') + count($hdr) - 1) . "{$lastRow}")
            ->getFont()->setBold(true);
    }
  }

  // Number formats
  if ($type === "donations") {
    // Amount column is G
    $last = count($out) + 1;
    if ($last > 1) {
      $sheet->getStyle("G2:G{$last}")->getNumberFormat()->setFormatCode("#,##0.00");
    }
  } elseif ($type === "donors") {
    // Count = F (integer), Amount = G (currency)
    $last = count($out) + 1;
    if ($last > 1) {
      $sheet->getStyle("F2:F{$last}")->getNumberFormat()->setFormatCode("0");
      $sheet->getStyle("G2:G{$last}")->getNumberFormat()->setFormatCode("#,##0.00");
    }
    // Wrap Address column (D) for readability
    $sheet->getStyle("D2:D" . max(2, $last))->getAlignment()->setWrapText(true);
  }

  // Autosize columns a bit
  foreach (range(1, count($hdr)) as $col) {
    $sheet->getColumnDimensionByColumn($col)->setAutoSize(true);
  }

  header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
  header('Content-Disposition: attachment; filename="' . strtolower(str_replace(" ","_",$title)) . '.xlsx"');
  $writer = new Xlsx($spreadsheet);
  $writer->save("php://output");
  exit();
}

if ($fmt === "pdf") {
  $rowsHtml = "";
  if ($type === "donations") {
    foreach ($rows as $r) {
      $rowsHtml .= '<tr>'
        . '<td>' . htmlspecialchars((string)($r["receipt_no"]   ?? "")) . '</td>'
        . '<td>' . htmlspecialchars((string)($r["receipt_date"] ?? "")) . '</td>'
        . '<td>' . htmlspecialchars((string)($r["donor_name"]   ?? "")) . '</td>'
        . '<td>' . htmlspecialchars((string)($r["phone"]        ?? "")) . '</td>'
        . '<td>' . htmlspecialchars((string)($r["campaign"]     ?? "")) . '</td>'
        . '<td>' . htmlspecialchars((string)($r["payment_mode"] ?? "")) . '</td>'
        . '<td class="num">' . number_format((float)($r["donation_amount"] ?? 0), 2) . '</td>'
        . '</tr>';
    }
    if ($rows) {
      $grandAmt = array_sum(array_column($rows, "donation_amount"));
      $rowsHtml .= '<tr class="total-row">'
        . '<td colspan="6" class="right">TOTAL</td>'
        . '<td class="num">' . number_format((float)$grandAmt, 2) . '</td>'
        . '</tr>';
    }
    $headHtml = '<th>Receipt #</th><th>Date</th><th>Donor</th><th>Phone</th><th>Campaign</th><th>Mode</th><th class="num">Amount</th>';

  } elseif ($type === "donors") {
    // Preload RM names (same idea as XLSX)
    $rmIds = [];
    foreach ($rows as $r) {
      $rid = (int)($r["rm_user_id"] ?? 0);
      if ($rid && !in_array($rid, [0,4], true)) $rmIds[$rid] = true;
    }
    $rmMap = [];
    if ($rmIds) {
      $pdo = db();
      $in  = implode(",", array_fill(0, count($rmIds), "?"));
      $st  = $pdo->prepare("SELECT user_id, name FROM users WHERE user_id IN ($in)");
      $st->execute(array_keys($rmIds));
      while ($u = $st->fetch()) $rmMap[(int)$u["user_id"]] = (string)$u["name"];
    }

    foreach ($rows as $r) {
      $rid = (int)($r["rm_user_id"] ?? 0);
      $rmName = ($rid && !in_array($rid, [0,4], true) && isset($rmMap[$rid])) ? $rmMap[$rid] : "Unassigned";

      $rowsHtml .= '<tr>'
        . '<td>' . htmlspecialchars((string)($r["donor_name"] ?? "")) . '</td>'
        . '<td>' . htmlspecialchars((string)($r["phone"] ?? "")) . '</td>'
        . '<td>' . htmlspecialchars((string)($r["pan_masked"] ?? "")) . '</td>'
        . '<td style="word-wrap:break-word;max-width:220px">' . nl2br(htmlspecialchars((string)($r["address"] ?? ""))) . '</td>'
        . '<td>' . htmlspecialchars($rmName) . '</td>'
        . '<td class="num">' . (int)($r["donation_count"] ?? 0) . '</td>'
        . '<td class="num">' . number_format((float)($r["total_amount"] ?? 0), 2) . '</td>'
        . '</tr>';
    }
    $headHtml = '<th>Donor</th><th>Phone</th><th>Masked PAN</th><th>Address</th><th>Assigned RM</th><th class="num">Donation Count</th><th class="num">Total Amount</th>';

    if ($rows) {
      $grandCount = array_sum(array_column($rows, "donation_count"));
      $grandAmt   = array_sum(array_column($rows, "total_amount"));
      $rowsHtml  .= '<tr class="total-row">'
        . '<td colspan="5" class="right">TOTAL</td>'
        . '<td class="num">' . $grandCount . '</td>'
        . '<td class="num">' . number_format((float)$grandAmt, 2) . '</td>'
        . '</tr>';
    }

  } else { // unassigned
    foreach ($rows as $r) {
      $rowsHtml .= '<tr>'
        . '<td>' . htmlspecialchars((string)($r["donor_name"] ?? "")) . '</td>'
        . '<td>' . htmlspecialchars((string)($r["phone"] ?? "")) . '</td>'
        . '<td>' . htmlspecialchars((string)($r["city"] ?? "")) . '</td>'
        . '<td>' . htmlspecialchars((string)($r["state"] ?? "")) . '</td>'
        . '<td>' . htmlspecialchars((string)($r["createdat"] ?? "")) . '</td>'
        . '</tr>';
    }
    $headHtml = "<th>Donor</th><th>Phone</th><th>City</th><th>State</th><th>Created At</th>";
  }

  // Optional subtitle from filters
  $subtitle = "";
  $fd = trim((string)($baseFilters["from_date"] ?? ""));
  $td = trim((string)($baseFilters["to_date"]   ?? ""));
  if ($fd || $td) {
    $subtitle = "From " . ($fd ?: "—") . " to " . ($td ?: "—");
  } elseif (!empty($baseFilters["period"])) {
    $map = ["month"=>"This month","quarter"=>"This quarter","year"=>"This year","all"=>"Since inception"];
    $subtitle = $map[$baseFilters["period"]] ?? "";
  }

  // Compose HTML with shared CSS + fixed header & footer
  $html = '<!doctype html><html><head><meta charset="utf-8">'
        . report_css()
        . '</head><body>'
        . report_header_html($branch, $title, $subtitle)
        . '<div style="height:8mm"></div>'
        . '<table class="data"><thead><tr>' . $headHtml . '</tr></thead><tbody>'
        . $rowsHtml
        . '</tbody></table>'
        . report_footer_html("Generated on " . date("d-M-Y"))
        . '</body></html>';

  $opt = new Options();
  $opt->set("isRemoteEnabled", false);
  $dompdf = new Dompdf($opt);
  $dompdf->loadHtml($html);
  $dompdf->setPaper("A4", $type === "donors" ? "landscape" : "portrait");
  $dompdf->render();
  $dompdf->stream(strtolower(str_replace(" ","_",$title)).".pdf", ["Attachment" => true]);
  exit();
}

http_response_code(400);
echo "Unsupported format";
