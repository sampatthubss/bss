<?php
// public/reports_export_pdf.php
declare(strict_types=1);

/**
 * This file ONLY renders the PDF.
 * Data ($rows), $title, $subtitle, $branch are prepared by reports_export.php.
 */

require_once __DIR__ . "/../app/report_tpl.php"; // report_css(), report_header_html(), report_footer_html()
require_once __DIR__ . "/../vendor/autoload.php";
require_once __DIR__ . "/../app/view.php";

use Dompdf\Dompdf;
use Dompdf\Options;

/* ---- Guard: make sure controller provided what we need ---- */
if (!isset($rows) || !is_array($rows)) {
  http_response_code(500);
  exit('Template error: $rows not provided');
}
if (!isset($title))    { $title = 'Report'; }
if (!isset($subtitle)) { $subtitle = ''; }
if (!isset($branch))   { $branch = 0; }

/* ---------- Build $headHtml + $rowsHtml based on $type ---------- */
/* The controller also set $type via POST; we’ll read it for layout. */
$type = (string)($_POST['type'] ?? '');

$rowsHtml = '';
$headHtml = '';

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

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

  case 'rm_summary':
    $headHtml = '<th>RM Name</th><th>Address</th><th>Phone</th><th>Email</th><th class="num">Donors Assigned</th>';
    $sum = 0;
    foreach ($rows as $r) {
      $cnt = (int)($r['donor_count'] ?? 0);
      $sum += $cnt;
      $rowsHtml .= '<tr>'
        . '<td>' . h($r['name'] ?? '') . '</td>'
        . '<td style="word-wrap:break-word;max-width:240px">' . nl2br(h($r['address'] ?? '')) . '</td>'
        . '<td>' . h($r['phone'] ?? '') . '</td>'
        . '<td>' . h($r['email'] ?? '') . '</td>'
        . '<td class="num">' . $cnt . '</td>'
        . '</tr>';
    }
    if ($rows) {
      $rowsHtml .= '<tr class="total-row"><td colspan="4" class="right">TOTAL</td>'
        . '<td class="num">' . $sum . '</td></tr>';
    }
    break;

  case 'inactive_donors':
    $headHtml = '<th>Donor</th><th>Phone</th><th>Last Donation</th><th class="num">Days Since</th><th class="num">Total Donations</th><th class="num">Total Amount</th>';
    $sumCnt = 0; $sumAmt = 0.0;
    foreach ($rows as $r) {
      $cnt = (int)($r['total_donations'] ?? 0);
      $amt = (float)($r['total_amount'] ?? 0);
      $sumCnt += $cnt; $sumAmt += $amt;
      $rowsHtml .= '<tr>'
        . '<td>' . h($r['donor_name'] ?? '') . '</td>'
        . '<td>' . h($r['phone'] ?? '') . '</td>'
        . '<td>' . h($r['last_receipt_date'] ?? '') . '</td>'
        . '<td class="num">' . (int)($r['days_since'] ?? 0) . '</td>'
        . '<td class="num">' . $cnt . '</td>'
        . '<td class="num">' . number_format($amt, 2) . '</td>'
        . '</tr>';
    }
    if ($rows) {
      // FIX: colspan must be 4 (skip Donor, Phone, Last Donation, Days Since),
      // then show totals under "Total Donations" and "Total Amount"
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

/* ---------- Compose full HTML ---------- */
$css    = report_css();
$header = report_header_html($branch, $title, $subtitle);
$table  = '<table class="data"><thead><tr>' . $headHtml . '</tr></thead><tbody>' . $rowsHtml . '</tbody></table>';
$footer = report_footer_html('Generated on ' . date('d-M-Y'));

$html = '<!doctype html><html><head><meta charset="utf-8">'.$css.'</head><body>'
      . $header . $table . $footer . '</body></html>';

/* ---------- Render PDF ---------- */
$opt = new Options();
$opt->set('isRemoteEnabled', false);
$dompdf = new Dompdf($opt);
$dompdf->loadHtml($html);
$orientation = in_array($type, ['donors','rm_summary','inactive_donors'], true) ? 'landscape' : 'portrait';
$dompdf->setPaper('A4', $orientation);
$dompdf->render();
$dompdf->stream(strtolower(str_replace(' ', '_', $title)).'.pdf', ['Attachment' => true]);
exit;
