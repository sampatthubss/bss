<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/auth.php';
require_login();

require_once __DIR__ . '/../app/dashboard_service.php';
require_once __DIR__ . '/../app/donations_service.php';
require_once __DIR__ . '/../app/org_service.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../app/security_pan.php';

use Dompdf\Dompdf;
use Dompdf\Options;

$user   = current_user();
$branch = (int)$user['branch_id'];

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    http_response_code(400);
    echo 'Invalid receipt id';
    exit;
}

$row = get_donation($branch, $id); // branch-guarded
if (!$row) {
    http_response_code(404);
    echo 'Donation not found';
    exit;
}

$panPlain = '';
if (!empty($row['pan_encrypted'])) {
    // Decrypt JUST IN TIME for the receipt
    $panPlain = pan_decrypt((string)$row['pan_encrypted']);
}

// Build donor block with plaintext PAN (receipt only)
$donorBlock = trim(implode("\n", array_filter([
    $row['donor_name'] ?? '',
    $row['address']    ?? '',
    ($row['phone'] ? 'Phone: ' . $row['phone'] : ''),
    ($panPlain ? 'PAN: ' . $panPlain : ''),
])));

$ctx = get_branch_org_ctx($branch);

/** Helpers */
function inr(float $n): string {
    return '₹ ' . number_format($n, 2);
}
function amount_in_words(float $amount): string {
    // Use Intl if available (recommended)
    if (class_exists(\NumberFormatter::class)) {
        $fmt = new \NumberFormatter('en_IN', \NumberFormatter::SPELLOUT);
        $rs  = (int)floor($amount);
        $ps  = (int)round(($amount - $rs) * 100);
        $parts = [];
        if ($rs > 0)   $parts[] = ucfirst($fmt->format($rs)) . ' rupees';
        if ($ps > 0)   $parts[] = $fmt->format($ps) . ' paise';
        return $parts ? implode(' and ', $parts) . ' only' : 'Zero rupees only';
    }
    // Fallback (no Intl): show numeric
    return number_format($amount, 2) . ' only';
}

// Choose a display receipt number (string if present, else INT, else ID)
$receiptNo = $row['receipt_no'] ?? ($row['receipt_no_int'] ?? $row['donation_id']);

// Dompdf options: lock to /public so images work with relative paths like assets/img/logo.png
$options = new Options();
$options->set('isRemoteEnabled', false);
$options->setChroot(realpath(__DIR__));
// If your logo/signature are outside /public, move them in or use setChroot to a higher safe dir.

$dompdf = new Dompdf($options);

// ======== HTML (print-ready A5 portrait) =========
$logoPath = 'assets/img/logo.png';       // /public/assets/img/logo.png
$signPath = 'assets/img/signature.png';  // /public/assets/img/signature.png

$paymentMode = $row['mode_name'] ?? ($row['payment_mode_id'] ? 'Payment Mode #' . (int)$row['payment_mode_id'] : '');
$campaign    = $row['campaign_id'] ? ($row['campaign_name'] ?? '') : '';

$donorBlock = trim(implode("\n", array_filter([
    $row['donor_name'] ?? '',
    $row['address']    ?? '',
    ($row['phone'] ? 'Phone: ' . $row['phone'] : ''),
    ($row['pan']   ? 'PAN: '   . $row['pan']   : ''),
])));

$amount = (float)$row['donation_amount'];

$html = '
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Receipt ' . htmlspecialchars((string)$receiptNo) . '</title>
<style>
  @page { size: A5 portrait; margin: 14mm 12mm; }
  body { font-family: DejaVu Sans, Arial, Helvetica, sans-serif; font-size: 12px; color: #111; }
  .wrap { width: 100%; }
  .header { display: flex; align-items: center; gap: 12px; border-bottom: 1px solid #ddd; padding-bottom: 8px; }
  .logo { width: 56px; height: 56px; object-fit: contain; }
  .org { line-height: 1.2; }
  .org .name { font-size: 16px; font-weight: 700; }
  .org .code { font-size: 12px; color: #555; }
  .title { text-align: center; margin: 8px 0 10px; font-weight: 700; letter-spacing: .5px; }
  .meta { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
  .meta td { padding: 4px 6px; vertical-align: top; }
  .meta td.key { width: 120px; color:#333; }
  .box { border: 1px solid #ddd; border-radius: 6px; padding: 8px; }
  .amount { font-size: 18px; font-weight: 700; }
  .muted { color: #666; }
  .footer { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 16px; }
  .sign img { height: 42px; margin-bottom: -6px; }
  .sign .cap { border-top: 1px solid #333; display: inline-block; padding-top: 2px; font-size: 11px; }
  .small { font-size: 11px; }
  .right { text-align: right; }
  .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
</style>
</head>
<body>
  <div class="wrap">
    <div class="header">
      <img class="logo" src="' . (file_exists(__DIR__ . '/' . $logoPath) ? $logoPath : '') . '" alt="Logo">
      <div class="org">
        <div class="name">' . htmlspecialchars($ctx["organization_name"]) . '</div>
        <div class="code muted">' . htmlspecialchars($ctx["organization_code"]) . ' · ' . htmlspecialchars($ctx["branch_name"]) . '</div>
      </div>
      <div style="margin-left:auto;text-align:right">
        <div class="muted small">Receipt No.</div>
        <div style="font-weight:700">' . htmlspecialchars((string)$receiptNo) . '</div>
      </div>
    </div>

    <div class="title">DONATION RECEIPT</div>

    <table class="meta">
      <tr>
        <td class="key">Date</td>
        <td>' . htmlspecialchars((string)$row["receipt_date"]) . '</td>
      </tr>
      <tr>
        <td class="key">Received from</td>
        <td>' . nl2br(htmlspecialchars($donorBlock)) . '</td>
      </tr>
      <tr>
        <td class="key">Towards</td>
        <td>' . ($campaign !== "" ? htmlspecialchars($campaign) : "General Donation") . '</td>
      </tr>
      <tr>
        <td class="key">Payment Mode</td>
        <td>' . htmlspecialchars($paymentMode) . '</td>
      </tr>
    </table>

    <div class="grid">
      <div class="box">
        <div class="muted small">Amount</div>
        <div class="amount">' . htmlspecialchars(inr($amount)) . '</div>
        <div class="small muted">(' . htmlspecialchars(amount_in_words($amount)) . ')</div>
      </div>
      <div class="box">
        <div class="muted small">Notes</div>
        <div>' . nl2br(htmlspecialchars((string)($row["notes"] ?? ""))) . '</div>
      </div>
    </div>

    <div class="footer">
      <div class="small muted">
        This is a computer-generated receipt.
      </div>
      <div class="sign right">
        ' . (file_exists(__DIR__ . '/' . $signPath) ? '<img src="' . $signPath . '" alt="Signature">' : '') . '
        <div class="cap">Authorised Signatory</div>
      </div>
    </div>
  </div>
</body>
</html>
';

$dompdf->loadHtml($html);
$dompdf->setPaper('A5', 'portrait'); // Or "A4" if your format needs it
$dompdf->render();

// Inline view in browser (not forced download)
$dompdf->stream('receipt-' . $receiptNo . '.pdf', ['Attachment' => false]);
