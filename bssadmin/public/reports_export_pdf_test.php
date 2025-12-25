<?php
// public/reports_export_pdf_test.php
declare(strict_types=1);

require_once __DIR__ . "/../app/report_tpl.php"; // report_css(), report_header_html(), report_footer_html()
require_once __DIR__ . "/../app/view.php";       // h()
require_once __DIR__ . "/../vendor/autoload.php";

use Dompdf\Dompdf;
use Dompdf\Options;

/* ---- Guard: make sure controller provided what we need ---- */
if (!isset($rows) || !is_array($rows)) {
  http_response_code(500);
  exit('Template error: $rows not provided');
}
// Safety net: avoid rendering extremely large PDFs if controller missed the size check
$PDF_MAX_ROWS = 3000;
if (isset($rows) && is_array($rows) && count($rows) > $PDF_MAX_ROWS) {
  header('Content-Type: text/plain; charset=utf-8');
  http_response_code(413);
  echo "PDF too large to render (".count($rows)." rows). Please export to Excel or narrow the date range.";
  exit;
}

if (!isset($title))    { $title = 'Report'; }
if (!isset($subtitle)) { $subtitle = ''; }
if (!isset($branch))   { $branch = 0; }
if (!isset($type))     { $type = 'inactive_donors'; } // default so orientation logic works

$headHtml = '';
$rowsHtml = '';
$table    = '';
$html     = '';

switch ($type) {

  case 'donations':
    $headHtml = '<th>Date</th><th>Donor</th><th>Phone</th><th>Campaign</th><th>Mode</th><th class="num">Amount</th>';
    $total = 0.0;
    foreach ($rows as $r) {
      $amt = (float)($r['donation_amount'] ?? 0);
      $total += $amt;
      $rowsHtml .= '<tr>'
        . '<td>' . h($r['receipt_date'] ?? '') . '</td>'
        . '<td>' . h($r['donor_name']   ?? '') . '</td>'
        . '<td>' . h($r['phone']        ?? '') . '</td>'
        . '<td>' . h($r['campaign']     ?? '') . '</td>'
        . '<td>' . h($r['payment_mode'] ?? '') . '</td>'
        . '<td class="num">' . number_format($amt, 2) . '</td>'
        . '</tr>';
    }
    if ($rows) {
      $rowsHtml .= '<tr class="total-row"><td colspan="5" class="right">TOTAL</td>'
                 . '<td class="num">' . number_format($total, 2) . '</td></tr>';
    }
    break;

  case 'donors':
    // We don’t have RM map here; controller didn’t pass it. Show the raw name if present, else fallback.
    $headHtml = '<th>Donor</th><th>Phone</th><th>Masked PAN</th><th>Address</th><th>Assigned RM</th><th class="num">Donation Count</th><th class="num">Total Amount</th>';
    $grandCount = 0; $grandAmt = 0.0;
    foreach ($rows as $r) {
      $cnt = (int)($r['donation_count'] ?? 0);
      $amt = (float)($r['total_amount']  ?? 0);
      $grandCount += $cnt; $grandAmt += $amt;
      $rmName = (string)($r['rm_name'] ?? ($r['rm_user_id'] ? 'Assigned' : 'Unassigned'));
      $rowsHtml .= '<tr>'
        . '<td>' . h($r['donor_name'] ?? '') . '</td>'
        . '<td>' . h($r['phone'] ?? '') . '</td>'
        . '<td>' . h($r['pan_masked'] ?? '') . '</td>'
        . '<td style="word-wrap:break-word;max-width:240px">' . nl2br(h($r['address'] ?? '')) . '</td>'
        . '<td>' . h($rmName) . '</td>'
        . '<td class="num">' . $cnt . '</td>'
        . '<td class="num">' . number_format($amt, 2) . '</td>'
        . '</tr>';
    }
    if ($rows) {
      $rowsHtml .= '<tr class="total-row"><td colspan="5" class="right">TOTAL</td>'
        . '<td class="num">' . $grandCount . '</td>'
        . '<td class="num">' . number_format($grandAmt, 2) . '</td></tr>';
    }
    break;

  case 'unassigned':
    $headHtml = '<th>Donor</th><th>Phone</th><th>City</th><th>State</th><th>Created At</th>';
    foreach ($rows as $r) {
      $rowsHtml .= '<tr>'
        . '<td>' . h($r['donor_name'] ?? '') . '</td>'
        . '<td>' . h($r['phone'] ?? '') . '</td>'
        . '<td>' . h($r['city'] ?? '') . '</td>'
        . '<td>' . h($r['state'] ?? '') . '</td>'
        . '<td>' . h($r['createdat'] ?? '') . '</td>'
        . '</tr>';
    }
    break;

  case 'rm_assignment':
    $headHtml = '<th>Donor</th><th>Phone</th><th>City</th>'
              . '<th>State</th><th>Created At</th>'
              . '<th>RM Status</th><th>RM Name</th>';
    foreach ($rows as $r) {
      $status = ((int)($r['rm_user_id'] ?? 0) > 0) ? 'Assigned' : 'Unassigned';
      $rowsHtml .= '<tr>'
        . '<td>' . h($r['donor_name'] ?? '') . '</td>'
        . '<td>' . h($r['phone']      ?? '') . '</td>'
        . '<td>' . h($r['city']       ?? '') . '</td>'
        . '<td>' . h($r['state']      ?? '') . '</td>'
        . '<td>' . h($r['createdat']  ?? '') . '</td>'
        . '<td>' . h($status) . '</td>'
        . '<td>' . h($r['rm_name']    ?? '') . '</td>'
        . '</tr>';
    }
    break;

  case 'top_donors_amount':
  case 'top_donors_count':
    $headHtml = '<th>Donor</th><th>Phone</th><th class="num">Donation Count</th><th class="num">Total Amount</th><th>Last Receipt</th>';
    $sumCnt = 0; $sumAmt = 0.0;
    foreach ($rows as $r) {
      $cnt = (int)($r['donation_count'] ?? 0);
      $amt = (float)($r['total_amount']  ?? 0);
      $sumCnt += $cnt; $sumAmt += $amt;
      $rowsHtml .= '<tr>'
        . '<td>' . h($r['donor_name'] ?? '') . '</td>'
        . '<td>' . h($r['phone'] ?? '') . '</td>'
        . '<td class="num">' . $cnt . '</td>'
        . '<td class="num">' . number_format($amt, 2) . '</td>'
        . '<td>' . h($r['last_receipt_date'] ?? '') . '</td>'
        . '</tr>';
    }
    if ($rows) {
      $rowsHtml .= '<tr class="total-row"><td colspan="2" class="right">TOTAL</td>'
        . '<td class="num">' . $sumCnt . '</td>'
        . '<td class="num">' . number_format($sumAmt, 2) . '</td><td></td></tr>';
    }
    break;


    case 'rm_summary': // <-- match the controller
      $headHtml = '<th>RM Name</th><th>Address</th><th>Phone</th><th>Email</th>'
                . '<th class="num">Donors Assigned</th><th class="num">Assigned w/ Donations</th>';
      $sumAssigned = 0;
      $sumWithDon  = 0;
    
      foreach ($rows as $r) {
        $assigned = (int)($r['donor_count'] ?? 0);
        $withDon  = (int)($r['donor_count_with_donations'] ?? 0);
        $sumAssigned += $assigned;
        $sumWithDon  += $withDon;
    
        $rowsHtml .= '<tr>'
          . '<td>' . h($r['name'] ?? '') . '</td>'
          . '<td style="word-wrap:break-word;max-width:240px">' . nl2br(h($r['address'] ?? '')) . '</td>'
          . '<td>' . h($r['phone'] ?? '') . '</td>'
          . '<td>' . h($r['email'] ?? '') . '</td>'
          . '<td class="num">' . $assigned . '</td>'
          . '<td class="num">' . $withDon  . '</td>'
          . '</tr>';
      }
    
      if (!empty($rows)) {
        $rowsHtml .= '<tr class="total-row"><td colspan="4" class="right">TOTAL</td>'
                   . '<td class="num">' . $sumAssigned . '</td>'
                   . '<td class="num">' . $sumWithDon  . '</td></tr>';
      }
      break;

  case 'inactive_donors':
    $headHtml = '<th>Donor</th><th>Phone</th><th>Last Donation</th><th class="num">Days Since</th><th class="num">Total Donations</th><th class="num">Total Amount</th>';
    $sumCnt = 0;
    $sumAmt = 0.0;
    foreach ($rows as $r) {
      $cnt = (int)($r['total_donations'] ?? 0);
      $amt = (float)($r['total_amount'] ?? 0);
      $sumCnt += $cnt;
      $sumAmt += $amt;

      $last = $r['last_receipt_date'] ?? null;
      $days = array_key_exists('days_since', $r) ? $r['days_since'] : null;

      $rowsHtml .= '<tr>'
        . '<td>' . h($r['donor_name'] ?? '') . '</td>'
        . '<td>' . h($r['phone'] ?? '') . '</td>'
        . '<td>' . ($last ? h($last) : '—') . '</td>'
        . '<td class="num">' . ($days !== null ? (int)$days : '—') . '</td>'
        . '<td class="num">' . $cnt . '</td>'
        . '<td class="num">' . number_format($amt, 2) . '</td>'
        . '</tr>';
    }
    if (!empty($rows)) {
      $rowsHtml .= '<tr class="total-row"><td colspan="4" class="right">TOTAL</td>'
                 . '<td class="num">' . $sumCnt . '</td>'
                 . '<td class="num">' . number_format($sumAmt, 2) . '</td></tr>';
    }
    break;

  default:
    $headHtml = '<th>Data</th>';
    foreach ($rows as $r) {
      $rowsHtml .= '<tr><td>' . h(json_encode($r)) . '</td></tr>';
    }
    break;
}

/* ---------- Compose full HTML for all cases ---------- */
$table  = '<table class="data"><thead><tr>' . $headHtml . '</tr></thead><tbody>' . $rowsHtml . '</tbody></table>';
$css    = report_css();
$header = report_header_html($branch, $title, $subtitle);
$footer = report_footer_html('Generated on ' . date('d-M-Y'));

$html = '<!doctype html><html><head><meta charset="utf-8">'.$css.'</head><body>'
      . $header . $table . $footer . '</body></html>';

/* ---------- Render PDF ---------- */
$opt = new Options();
$opt->set('isRemoteEnabled', false);
$opt->set('isHtml5ParserEnabled', true);
$opt->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($opt);
$dompdf->loadHtml($html);

// Wide tables -> landscape looks better for both of these
$orientation = in_array($type, ['donors','rm_summary','inactive_donors'], true) ? 'landscape' : 'portrait';
$dompdf->setPaper('A4', $orientation);

// Clean buffers to avoid corrupt PDFs
while (ob_get_level() > 0) { ob_end_clean(); }
if (function_exists('ini_get') && ini_get('zlib.output_compression')) {
  @ini_set('zlib.output_compression', '0');
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . strtolower(str_replace(' ', '_', $title)) . '.pdf"');
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: public');

$dompdf->render();
echo $dompdf->output();
exit;
