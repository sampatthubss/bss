<?php
// public/reports_export_filtered.php
declare(strict_types=1);

require_once __DIR__ . '/../app/auth.php';
require_login();

require_once __DIR__ . '/../app/validation.php';      // dmy_to_sql/sql_to_dmy
require_once __DIR__ . '/../app/donations_service.php'; // list_donations_filtered
require_once __DIR__ . '/../app/report_tpl.php';      // report_css(), report_header_html(), report_footer_html()
require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/org_service.php';
require_once __DIR__ . '/../app/view.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/* -------------------------------------------------
   Actor + Branch scope (handles Superadmin properly)
   ------------------------------------------------- */
$pdo         = db();
$currentUser = current_user($pdo);
$userId      = (int)($currentUser['user_id'] ?? 0);
$userOrgId   = (int)($currentUser['organization_id'] ?? 0);
$isSuper     = function_exists('user_is_super_admin')
               ? user_is_super_admin()
               : ((int)($currentUser['role_id'] ?? 0) === 1);

// Build list of allowed branches for the actor
if ($isSuper) {
  $st = $pdo->prepare("SELECT branch_id, branch_name
                       FROM branch
                       WHERE organization_id = ? AND is_active = 1
                       ORDER BY branch_name");
  $st->execute([$userOrgId]);
  $myBranches = $st->fetchAll(PDO::FETCH_ASSOC);
} else {
  $st = $pdo->prepare("SELECT b.branch_id, b.branch_name
                       FROM user_branch ub
                       JOIN branch b ON b.branch_id = ub.branch_id AND b.is_active = 1
                       WHERE ub.user_id = ? AND b.organization_id = ?
                       ORDER BY b.branch_name");
  $st->execute([$userId, $userOrgId]);
  $myBranches = $st->fetchAll(PDO::FETCH_ASSOC);
}
$myBranchIds = array_map('intval', array_column($myBranches, 'branch_id'));

// Resolve selected branch from POST or default to first allowed
$branchId = isset($_POST['branch_id']) ? (int)$_POST['branch_id'] : 0;
if ($branchId && !in_array($branchId, $myBranchIds, true)) {
  $branchId = $myBranchIds[0] ?? 0;
} elseif (!$branchId) {
  $branchId = $myBranchIds[0] ?? 0;
}

// Build context for header (for title rendering)
$ctx = $branchId > 0
      ? get_branch_org_ctx($branchId)
      : ['organization_id' => $userOrgId,
         'organization_name' => ($currentUser['organization_name'] ?? 'Organization'),
         'branch_name' => 'All Branches'];

/* -------------------------------------------------
   Inputs (match donations.php filter bar)
   ------------------------------------------------- */
$fmt    = $_POST['format'] ?? '';              // 'xlsx' | 'pdf'

$from_ui = trim($_POST['from'] ?? '');
$to_ui   = trim($_POST['to'] ?? '');
$quick   = $_POST['quick'] ?? '';              // 'm'|'q'|'y'|''

$rm_ui   = $_POST['rm_user_id'] ?? '';
$camp_ui = $_POST['campaign_id'] ?? '';
$mode_ui = $_POST['payment_mode_id'] ?? '';
$min_ui  = trim($_POST['min'] ?? '');
$max_ui  = trim($_POST['max'] ?? '');
$unassigned_only = !empty($_POST['unassigned_only']);
$limit   = isset($_POST['limit']) ? (int)$_POST['limit'] : null;

// Normalize dd-mm-yyyy -> Y-m-d
$from_sql = $from_ui ? dmy_to_sql($from_ui) : null;
$to_sql   = $to_ui   ? dmy_to_sql($to_ui)   : null;

// Quick range (overrides date fields)
if (in_array($quick, ['m','q','y'], true)) {
  $now  = new DateTime('now');
  $year = (int)$now->format('Y');
  $mon  = (int)$now->format('n');
  if ($quick === 'm') {
    $from = new DateTime("$year-$mon-01");
    $to   = (clone $from)->modify('last day of this month');
  } elseif ($quick === 'q') {
    $q    = intdiv($mon - 1, 3) + 1;  // 1..4
    $sm   = [1,4,7,10][$q-1];
    $em   = $sm + 2;
    $from = new DateTime(sprintf('%04d-%02d-01', $year, $sm));
    $to   = new DateTime(sprintf('%04d-%02d-01', $year, $em));
    $to->modify('last day of this month');
  } else { // 'y'
    $from = new DateTime("$year-01-01");
    $to   = new DateTime("$year-12-31");
  }
  $from_sql = $from->format('Y-m-d');
  $to_sql   = $to->format('Y-m-d');
}

// Swap if from > to
if ($from_sql && $to_sql && $from_sql > $to_sql) {
  [$from_sql, $to_sql] = [$to_sql, $from_sql];
}

// Build service filters exactly like the table
$filters = [
  'from_date'       => $from_sql,
  'to_date'         => $to_sql,
  'campaign_id'     => $camp_ui ? (int)$camp_ui : null,
  'payment_mode_id' => $mode_ui ? (int)$mode_ui : null,
  'min_amount'      => $min_ui !== '' ? (float)$min_ui : null,
  'max_amount'      => $max_ui !== '' ? (float)$max_ui : null,
  'rm_user_id'      => $rm_ui ? (int)$rm_ui : null,
  'unassigned_only' => $unassigned_only,
];

// Fetch rows (if we have a valid branch)
$rows = $branchId > 0 ? list_donations_filtered($branchId, $filters) : [];

// Enforce the table limit (defaults to 10 on-screen if caller set it)
if (!empty($limit) && $limit > 0) {
  $rows = array_slice($rows, 0, $limit);
}

// Title/subtitle for headers
$title = 'Donations (Filtered)';
$subtitle = '';
if ($from_sql || $to_sql) {
  $subtitle = 'From ' . ($from_sql ?: '—') . ' to ' . ($to_sql ?: '—');
} elseif ($quick) {
  $map = ['m'=>'This month','q'=>'This quarter','y'=>'This year'];
  $subtitle = $map[$quick] ?? '';
}
if ($unassigned_only) {
  $subtitle .= ($subtitle ? ' — ' : '') . 'Unassigned donors only';
}

/* -------------------------------------------------
   XLSX
   ------------------------------------------------- */
if ($fmt === 'xlsx') {
  $spreadsheet = new Spreadsheet();
  $sheet = $spreadsheet->getActiveSheet();
  $sheet->setTitle('Donations');

  // (optional) Header rows for org/branch/date/title
  $row = 1;
  $sheet->setCellValue("A{$row}", (string)($ctx['organization_name'] ?? 'Organization')); $row++;
  $sheet->setCellValue("A{$row}", "Branch: " . (string)($ctx['branch_name'] ?? '')); $row++;
  $sheet->setCellValue("A{$row}", "Generated: " . date('d-M-Y')); $row++;
  $sheet->setCellValue("A{$row}", $title); $row++;
  if ($subtitle !== '') { $sheet->setCellValue("A{$row}", $subtitle); $row++; }
  $row++; // spacer

  // headers: match on-screen table columns
  $hdr = ['Receipt #','Donor','Phone','Mode','Campaign','Date','Amount'];
  $sheet->fromArray([$hdr], null, "A{$row}");
  $row++;

  // data rows
  $startAmtRow = $row;
  foreach ($rows as $r) {
    $sheet->fromArray([[
      (string)($r['receipt_no']        ?? ''),
      (string)($r['donor_name']        ?? ''),
      (string)($r['phone']             ?? ''),
      (string)($r['payment_mode_name'] ?? ''),
      (string)($r['campaign_name']     ?? ''),
      (string)($r['receipt_date']      ?? ''),
      (float)  ($r['donation_amount']  ?? 0),
    ]], null, "A{$row}");
    $row++;
  }

  // number format for Amount
  if ($row > $startAmtRow) {
    $sheet->getStyle("G{$startAmtRow}:G".($row-1))->getNumberFormat()->setFormatCode('#,##0.00');
  }

  // autosize
  $highestCol = $sheet->getHighestDataColumn();
  foreach (range('A', $highestCol) as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
  }

  header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
  header('Content-Disposition: attachment; filename="donations_filtered.xlsx"');
  (new Xlsx($spreadsheet))->save('php://output');
  exit;
}

/* -------------------------------------------------
   PDF
   ------------------------------------------------- */
if ($fmt === 'pdf') {
  // rows
  $rowsHtml = '';
  foreach ($rows as $r) {
    $rowsHtml .= '<tr>'
      . '<td>'.h($r['receipt_no']        ?? '').'</td>'
      . '<td>'.h($r['donor_name']        ?? '').'</td>'
      . '<td>'.h($r['phone']             ?? '').'</td>'
      . '<td>'.h($r['payment_mode_name'] ?? '').'</td>'
      . '<td>'.h($r['campaign_name']     ?? '').'</td>'
      . '<td>'.h($r['receipt_date']      ?? '').'</td>'
      . '<td class="num">'.number_format((float)($r['donation_amount'] ?? 0), 2).'</td>'
      . '</tr>';
  }

  // header row (match table)
  $headHtml = '<th>Receipt #</th><th>Donor</th><th>Phone</th><th>Mode</th><th>Campaign</th><th>Date</th><th class="num">Amount</th>';

  // optional totals row
  if ($rows) {
    $sum = array_sum(array_map(fn($x)=> (float)($x['donation_amount'] ?? 0), $rows));
    $rowsHtml .= '<tr class="total-row">'
               . '<td colspan="6" class="right">TOTAL</td>'
               . '<td class="num">'.number_format($sum,2).'</td>'
               . '</tr>';
  }

  // compose HTML with small spacer to avoid header overlap
  $html = '<!doctype html><html><head><meta charset="utf-8">'
        . report_css()
        . '</head><body>'
        . report_header_html($branchId, $title, $subtitle)
        . '<div style="height:36px"></div>'
        . '<table class="data"><thead><tr>'.$headHtml.'</tr></thead><tbody>'.$rowsHtml.'</tbody></table>'
        . report_footer_html('Generated on '.date('d-M-Y'))
        . '</body></html>';

  $opt = new Options(); $opt->set('isRemoteEnabled', false);
  $dompdf = new Dompdf($opt);
  $dompdf->loadHtml($html);
  $dompdf->setPaper('A4', 'portrait');
  $dompdf->render();
  $dompdf->stream('donations_filtered.pdf', ['Attachment'=>true]);
  exit;
}

http_response_code(400);
echo 'Unsupported format';
