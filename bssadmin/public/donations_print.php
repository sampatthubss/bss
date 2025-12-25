<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/auth.php';
require_login();

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/pdf.php';
require_once __DIR__ . '/../app/donations_service.php';
require_once __DIR__ . '/../app/org_service.php';
require_once __DIR__ . '/../app/security_pan.php';

/* ---------- helpers ---------- */
function dmyHyph(string $sqlDate): string {
    if (!$sqlDate) return '';
    $t = strtotime($sqlDate);
    return $t ? date('d-M-Y', $t) : '';
}
function inr2(float $n): string { return number_format($n, 2, '.', ','); }

/* Indian numbering words */
function rupees_to_words($num): string {
    $num = (int)round($num);
    if ($num === 0) return 'Zero Rupees Only';
    $ones = ['', 'One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven',
             'Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen'];
    $tens = ['', '', 'Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety'];
    $parts = [];
    $units = [
        ['Crore',   10000000],
        ['Lakh',     100000],
        ['Thousand',   1000],
        ['Hundred',     100],
    ];
    foreach ($units as [$label,$div]) {
        if ($num >= $div) {
            $val = intdiv($num, $div);
            $num = $num % $div;
            if ($val >= 20) {
                $parts[] = $tens[intdiv($val,10)] . ($val%10 ? ' '.$ones[$val%10] : '') . " $label";
            } elseif ($val > 0) {
                $parts[] = $ones[$val] . " $label";
            }
        }
    }
    if ($num > 0) {
        if ($num < 20) $parts[] = $ones[$num];
        else $parts[] = $tens[intdiv($num,10)] . ($num%10 ? ' '.$ones[$num%10] : '');
    }
    return trim(implode(' ', $parts)) . ' Only';
}

/* Embed local image as data URI so Dompdf always shows it */
function img_data_uri(string $absPath): ?string {
    if (!is_file($absPath)) return null;
    $data = @file_get_contents($absPath);
    if ($data === false) return null;
    $mime = 'image/png'; // your files are PNG
    return 'data:' . $mime . ';base64,' . base64_encode($data);
}

/* ---------- input ---------- */
$user       = current_user();
$branchId   = (int)$user['branch_id'];
$donationId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

/* donation in branch (join mode+campaign) */
$row = $donationId ? get_donation($branchId, $donationId) : null;
if (!$row) { http_response_code(404); echo 'Donation not found or not accessible.'; exit; }

/* org/branch header */
$pdo = db();
$st = $pdo->prepare("
  SELECT b.branch_name,
         o.organization_name, o.organization_code, b.branch_name,
         o.pan_no, o.address_line1, o.address_line2, o.phone_numbers
    FROM branch b
    JOIN organization o ON o.organization_id = b.organization_id
   WHERE b.branch_id = ?");
$st->execute([$branchId]);
$org = $st->fetch() ?: [];

$orgName  = $org['organization_name'] ?? 'BHARATH SEVA SANGH';
$projName = $org['branch_name']      ?? 'SAMPATTHU';
$orgPAN   = $org['pan_no']            ?? 'AACTB-3250B';
$addr1    = $org['address_line1']     ?? '#170, 7th Main, 5th A Cross, Doddakallasandra, 1st Stage, Narayananagar, Bangalore 560 062';
$addr2    = $org['address_line2']     ?? '';
$phones   = $org['phone_numbers']     ?? 'Phone: 9845539270, 98804 73407';

/* donation fields */
$receiptNo   = $row['receipt_no'] ?? (string)($row['receipt_no_int'] ?? '');
$receiptDt   = dmyHyph($row['receipt_date']);
$donorName   = $row['donor_name'] ?? '';
$donorPAN = '';
if (!empty($row['pan_encrypted'])) {
    try {
        $donorPAN = pan_decrypt((string)$row['pan_encrypted']);
    } catch (Throwable $e) {
        $donorPAN = ''; // fail closed — don't render PAN if decryption fails
    }
}
$donorAddr   = trim((string)($row['address'] ?? ''));
$amount      = (float)($row['donation_amount'] ?? 0);
$amountWords = rupees_to_words($amount);
$modeName    = $row['mode_name'] ?? '';
$campaign    = $row['campaign_name'] ?? 'DONATION';

/* RM footer line */
$rmLine = '';
if (!empty($row['rm_user_id'])) {
    $s = $pdo->prepare("SELECT name, phone FROM users WHERE user_id = ?");
    $s->execute([(int)$row['rm_user_id']]);
    if ($u = $s->fetch()) {
        $rmLine = 'Tel/Mob No: ' . trim($u['name'].' '.$u['phone']);
    }
}

/* assets: embed as data URIs */
$logoSrc = img_data_uri(__DIR__.'/assets/img/logo.png');
$signSrc = img_data_uri(__DIR__.'/assets/img/signature.png');

/* ---------- HTML ---------- */
$html = '
<!doctype html><html><meta charset="utf-8"><title>Receipt '.$receiptNo.'</title>
<style>
  @page { margin: 10px; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color:#000; }
  .sheet { border: 1.0px solid #000; padding: 6px; }
  .row { display:flex; }
  .center { text-align:center; }
  .right  { text-align:right; }
  .left   { text-align:left; }
  .bold   { font-weight:700; }
  .u      { text-decoration: underline; }
  .mt4{margin-top:4px;} .mt6{margin-top:6px;} .mt8{margin-top:8px;}
  .hdr1 { font-size: 22px; letter-spacing:.4px; }
  .hdr2 { font-size: 15px; text-transform: uppercase; }
  .small { font-size:11px; }
  .red { color:#d11; }
  .amt { font-size:15px; font-weight:700; }

  /* tables w/o borders */
  table.clean { width:100%; border-collapse:collapse; }
  table.clean td { border:none; padding:6px 8px; vertical-align:top; }

  /* only the numeric amount box gets a border 
  .amtbox { border:1px solid #000; padding:6px 8px; border-radius:2px; }
  */
  .amtbox { border:1px solid #000; padding:6px 8px; border-radius:2px; display:inline-block; }
  .mt8{margin-top:8px;}

  /* a light separator line where needed */
  .sep { border-top: 1px solid #000; margin-top:6px; }
</style>
<body>
  <div class="sheet">

    <!-- top line with PAN on right -->
    <table class="clean">
      <tr>
        <td style="width:60%">&nbsp;</td>
        <td class="right small">PAN NO.: <span class="bold">'.htmlspecialchars($orgPAN).'</span></td>
      </tr>
    </table>

    <!-- logo + org/project -->
    <table class="clean">
      <tr>
        <td style="width:70px">'.($logoSrc?'<img src="'.$logoSrc.'" style="height:56px;">':'&nbsp;').'</td>
        <td class="center">
          <div class="hdr1 bold">'.htmlspecialchars(mb_strtoupper($orgName)).'</div>
          <div class="hdr2 bold">Branch : '.htmlspecialchars(mb_strtoupper($projName)).'</div>
        </td>
        <td style="width:70px">&nbsp;</td>
      </tr>
    </table>

    <div class="center bold mt4">'.htmlspecialchars($addr1).'</div>'.
    ($addr2 ? '<div class="center bold">'.htmlspecialchars($addr2).'</div>' : '').
    '<div class="center bold">'.htmlspecialchars($phones).'</div>

    <!-- No. (left aligned) and DATE (label right-aligned, value right-aligned) -->
    <table class="clean mt6">
      <tr>
        <td style="width:20%"><span class="bold">No.</span></td>
        <td style="width:40%" class="left"><span class="bold red" style="font-size:16px;">'.htmlspecialchars($receiptNo).'</span></td>
        <td style="width:20%" class="right"><span class="bold">DATE</span></td>
        <td style="width:20%" class="right">'.htmlspecialchars($receiptDt).'</td>
      </tr>
    </table>

    <!-- Received with thanks -->
    '. 
    '<div class="mt6">'.
      '<div>Received with thanks from &nbsp;<span class="u">Smt./Shri.</span>&nbsp;'.
        '<span class="bold">'.htmlspecialchars($donorName).'</span> '.
        ($donorPAN ? '(Pan# '.htmlspecialchars($donorPAN).')' : '').
      '</div>'.
      ($donorAddr ? '<div class="mt8">'.nl2br(htmlspecialchars($donorAddr)).'</div>' : '').
    '</div>'.
'
    <!-- Rupees in words and towards (no borders) -->
    <table class="clean mt6">
      <tr>
        <td style="width:50%"><span class="u">Rupees</span><br><span class="bold red">'.htmlspecialchars($amountWords).'</span></td>
        <td style="width:50%"><span class="u">towards</span>&nbsp;&nbsp;<span class="bold">'.htmlspecialchars(mb_strtoupper($campaign)).'</span></td>
      </tr>
    </table>

    <!-- Amount box (border ONLY here) + Mode (no border) -->
    <!-- Amount box + Mode (same row) -->
    '.
    '<table class="clean">'.
      '<tr>'.
        '<td style="width:50%; vertical-align:middle;">'.
          '<div class="amtbox"><span class="amt">Rupees '.htmlspecialchars(inr2($amount)).'</span></div>'.
        '</td>'.
        '<td style="width:50%; vertical-align:middle;">'.
          '<span class="bold">'.htmlspecialchars($modeName).'</span>'.
        '</td>'.
      '</tr>'.
    '</table>'.
'

    <!-- Exemption text + Signature (no extra borders) -->
    <table class="clean mt6">
      <tr>
        <td style="width:60%" class="small">
          Donations to the Trust are Exempt under 80 G of the I.T Act. 1961 by Commissioner of
          Income Tax vide Regn.No.<span class="bold"> AACTB 3250B E20214</span> dt. <span class="bold">31-05-2021</span>
        </td>
        <td style="width:40%; text-align:right;">
          '.($signSrc ? '<img src="'.$signSrc.'" style="height:44px;"><br>' : '<br><br><br>').'
          <span class="bold">Managing Trustee / Hon. Secretary</span>
        </td>
      </tr>
    </table>

    <div class="small mt6">'.htmlspecialchars($rmLine).'</div>

  </div>
</body></html>
';

/* stream inline (your links/buttons already use target=_blank) */
$download = isset($_GET['download']) && $_GET['download'] === '1';
pdf_stream_html($html, 'receipt-'.preg_replace('/[^A-Za-z0-9_-]/','',$receiptNo).'.pdf', $download);
