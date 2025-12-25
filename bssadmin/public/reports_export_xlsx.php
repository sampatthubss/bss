<?php
// public/reports_export_xlsx.php
declare(strict_types=1);

/**
 * Renders XLSX only.
 * Expects the controller (reports_export.php) to have set:
 *   - $rows (array)
 *   - $title (string)
 *   - $subtitle (string)
 *   - $branch (int)
 * Also reads $_POST['type'] for the table layout.
 */

require_once __DIR__ . "/../app/auth.php";
require_login();
require_once __DIR__ . "/../app/db.php";
require_once __DIR__ . "/../app/org_service.php";
require_once __DIR__ . "/../vendor/autoload.php";
require_once __DIR__ . "/../app/report_service.php";

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/* --- Optional CSRF check --- */
if (function_exists('csrf_verify')) {
  if (!csrf_verify($_POST['csrf_token'] ?? '')) {
    http_response_code(400);
    exit('Bad request (CSRF)');
  }
}

/* ---- Guard: make sure controller provided what we need ---- */
$type = (string)($_POST['type'] ?? '');
$streamDonations = ($type === 'donations'); // we can stream this without $rows

if (!isset($rows) || !is_array($rows)) {
  if (!$streamDonations) {
    http_response_code(500);
    exit('Template error: $rows not provided');
  }
}

if (!isset($title))    { $title = 'Report'; }
if (!isset($subtitle)) { $subtitle = ''; }
if (!isset($branch))   { $branch = 0; }

/* --- Context for header rows (org/branch label) --- */
$ctx = $branch
  ? get_branch_org_ctx((int)$branch)
  : ['organization_name' => 'Organization', 'branch_name' => 'All Branches'];

/* --- Inputs (layout selector) --- */
$type = (string)($_POST['type'] ?? '');

/* --- Spreadsheet scaffold --- */
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
// Sanitize Excel sheet title:
// - remove invalid chars : \ / ? * [ ]
// - max length 31
$sheetTitle = $title ?: 'Report';
$sheetTitle = preg_replace('/[:\\\\\\/\\?\\*\\[\\]]/', ' ', $sheetTitle); // replace bad chars with space
$sheetTitle = trim($sheetTitle);
if ($sheetTitle === '') {
    $sheetTitle = 'Report';
}
$sheetTitle = mb_substr($sheetTitle, 0, 31);

$sheet->setTitle($sheetTitle);

$row = 1;

/* --- Header rows: org / branch / date / title / subtitle --- */
$sheet->setCellValue("A{$row}", (string)($ctx['organization_name'] ?? 'Organization')); $row++;
$sheet->setCellValue("A{$row}", "Branch: " . (string)($ctx['branch_name'] ?? ''));     $row++;
$sheet->setCellValue("A{$row}", "Generated: " . date('d-M-Y'));                         $row++;
$sheet->setCellValue("A{$row}", $title);                                                $row++;
if ($subtitle !== '') { $sheet->setCellValue("A{$row}", $subtitle); $row++; }
$row++; // spacer

$tableHeaderRow = $row;

/* --- Render table header + body based on $type --- */
switch ($type) {
    case 'donations': {
        // Header row
        $hdr = ["Date","Donor","Phone","Campaign","Mode","Amount"];
        $sheet->fromArray([$hdr], null, "A{$row}"); $row++;
    
        // Ensure $branch still exists (fallback)
        if (!isset($branch)) { $branch = (int)($_POST['branch'] ?? $_POST['branch_id'] ?? 0); }
    
        // Prefer controller-provided filters; fallback to POST
        $donationsFilters = isset($exportFilters) && is_array($exportFilters)
            ? $exportFilters
            : [
                'from'            => (string)($_POST['from'] ?? ''),
                'to'              => (string)($_POST['to'] ?? ''),
                'from_date'       => (string)($_POST['from_date'] ?? ''),
                'to_date'         => (string)($_POST['to_date'] ?? ''),
                'period'          => (string)($_POST['period'] ?? ''),
                'campaign_id'     => (string)($_POST['campaign_id'] ?? ''),
                'payment_mode_id' => (string)($_POST['payment_mode_id'] ?? ''),
                'rm_user_id'      => (string)($_POST['rm_user_id'] ?? ''),
                'unassigned_only' => (bool)($_POST['unassigned_only'] ?? false),
                'min_amount'      => $_POST['min_amount'] ?? null,
                'max_amount'      => $_POST['max_amount'] ?? null,
              ];
    
        // Resolve dates exactly like the on-screen report (handles dd/mm/yyyy)
        $f = resolve_period($donationsFilters);
    
        // Optional: write subtitle with human-readable period
        if (empty($subtitle)) {
            $humanFrom = $_POST['from_date'] ?? $_POST['from'] ?? ($f['from'] ?? '');
            $humanTo   = $_POST['to_date']   ?? $_POST['to']   ?? (($f['to'] ?? '') ? date('d/m/Y', strtotime($f['to'].' -1 day')) : '');
            $subtitle = 'Period: ' . $humanFrom . ' to ' . $humanTo;
            $sheet->setCellValue("A{$tableHeaderRow}", $subtitle);
            $tableHeaderRow++; $row++;
        }
    
        // If dates still missing, show what we actually received and stop
        if (empty($f['from']) || empty($f['to'])) {
            $sheet->fromArray([['No data: missing date range (controller didn\'t pass, or form field names mismatch).']], null, "A{$row}"); $row++;
            // Dump key POST values into the sheet for quick diagnosis
            $sheet->fromArray([[ 'POST.from', (string)($_POST['from'] ?? '') ]], null, "A{$row}"); $row++;
            $sheet->fromArray([[ 'POST.to',   (string)($_POST['to']   ?? '') ]], null, "A{$row}"); $row++;
            $sheet->fromArray([[ 'POST.from_date', (string)($_POST['from_date'] ?? '') ]], null, "A{$row}"); $row++;
            $sheet->fromArray([[ 'POST.to_date',   (string)($_POST['to_date']   ?? '') ]], null, "A{$row}"); $row++;
            break;
        }
    
        // Quick count — if zero, write friendly message
        $totalCount = report_donations_summary_count((int)$branch, $donationsFilters);
        if ($totalCount === 0) {
            $sheet->fromArray([['No donations found for the selected period.']], null, "A{$row}");
            break;
        }
    
        // …(keep your existing paged loop from here unchanged)
        // Paged fetch (newest -> oldest)
        $afterDate = null; $afterId = null;
        $pageSize  = 5000;
        $sumAmount = 0.0;
        $firstDataRow = $row;
    
        do {
            $page = report_donations_summary_paged((int)$branch, $donationsFilters, $afterDate, $afterId, $pageSize);
            foreach ($page['rows'] as $r) {
                $amt = (float)($r['donation_amount'] ?? 0);
                $sumAmount += $amt;
                $sheet->fromArray([[
                    (string)($r['receipt_date'] ?? ''),
                    (string)($r['donor_name']   ?? ''),
                    (string)($r['phone']        ?? ''),
                    (string)($r['campaign']     ?? ''),
                    (string)($r['payment_mode'] ?? ''),
                    $amt
                ]], null, "A{$row}");
                $row++;
            }
            $afterDate = $page['next_date'];
            $afterId   = $page['next_id'];
        } while ($afterDate !== null && $afterId !== null);
    
        if ($row > $firstDataRow) {
            $sheet->fromArray([["TOTAL","","","","",$sumAmount]], null, "A{$row}");
            $sheet->getStyle("A{$row}:F{$row}")->getFont()->setBold(true);
        }
        $lastDataRow = max($firstDataRow, $row);
        $sheet->getStyle("F{$firstDataRow}:F{$lastDataRow}")->getNumberFormat()->setFormatCode("#,##0.00");
        break;
    }

    case 'donors': {
        $hdr = ["Donor","Phone","Masked PAN","Address","Assigned RM","RM Name","Donation Count","Total Amount"];
        $sheet->fromArray([$hdr], null, "A{$row}"); $row++;
    
        if (!isset($branch)) { $branch = (int)($_POST['branch'] ?? $_POST['branch_id'] ?? 0); }
    
        // Prefer controller-provided filters
        $donorsFilters = isset($exportFilters) && is_array($exportFilters)
            ? $exportFilters
            : [
                'from'            => (string)($_POST['from'] ?? ''),
                'to'              => (string)($_POST['to'] ?? ''),
                'from_date'       => (string)($_POST['from_date'] ?? ''),
                'to_date'         => (string)($_POST['to_date'] ?? ''),
                'period'          => (string)($_POST['period'] ?? ''),
                'campaign_id'     => (string)($_POST['campaign_id'] ?? ''),
                'payment_mode_id' => (string)($_POST['payment_mode_id'] ?? ''),
                'rm_user_id'      => (string)($_POST['rm_user_id'] ?? ''),
                'unassigned_only' => (bool)($_POST['unassigned_only'] ?? false),
                'min_amount'      => $_POST['min_amount'] ?? null,
                'max_amount'      => $_POST['max_amount'] ?? null,
              ];
    
        // Optional subtitle if missing
        if (empty($subtitle)) {
            $humanFrom = $_POST['from_date'] ?? $_POST['from'] ?? '';
            $humanTo   = $_POST['to_date']   ?? $_POST['to']   ?? '';
            $subtitle = "Period: {$humanFrom} to {$humanTo}";
            $sheet->setCellValue("A{$tableHeaderRow}", $subtitle);
            $tableHeaderRow++; $row++;
        }
    
        // Fast count to display "TOTAL" later (and to short-circuit empty)
        $totalDonors = report_donors_summary_count((int)$branch, $donorsFilters);
        if ($totalDonors === 0) {
            $sheet->fromArray([['No donors found for the selected period.']], null, "A{$row}");
            break;
        }
    
        $pageSize = 5000; // donors per page
        $sumCnt = 0; $sumAmt = 0.0;
        $firstDataRow = $row;
    
        $lastTotal = null; $lastCount = null; $lastDonor = null;
        do {
            $page = report_donors_summary_paged((int)$branch, $donorsFilters, $lastTotal, $lastCount, $lastDonor, $pageSize);
            foreach ($page['rows'] as $r) {
                $cnt = (int)($r['donation_count'] ?? 0);
                $amt = (float)($r['total_amount']  ?? 0);
                $sumCnt += $cnt; $sumAmt += $amt;
                $rmName = (string)($r['rm_user_id'] ? 'Assigned' : 'Unassigned');
                $sheet->fromArray([[
                    (string)($r['donor_name'] ?? ''),
                    (string)($r['phone'] ?? ''),
                    (string)($r['pan_masked'] ?? ''),
                    (string)($r['address'] ?? ''),
                    $rmName,
                    (string)($r['rm_name']        ?? ''),
                    $cnt,
                    $amt
                ]], null, "A{$row}");
                $row++;
            }
            $lastTotal = $page['next_total'];
            $lastCount = $page['next_count'];
            $lastDonor = $page['next_donor'];
        } while ($lastTotal !== null && $lastCount !== null && $lastDonor !== null);
    
        // Totals row
        if ($row > $firstDataRow) {
            $sheet->fromArray([["TOTAL","","","", "", "", $sumCnt, $sumAmt]], null, "A{$row}");
            $sheet->getStyle("A{$row}:G{$row}")->getFont()->setBold(true);
        }
    
        $lastDataRow  = max($firstDataRow, $row);
        // Count col F, Amount col G
        $sheet->getStyle("F{$firstDataRow}:F{$lastDataRow}")->getNumberFormat()->setFormatCode("0");
        $sheet->getStyle("G{$firstDataRow}:G{$lastDataRow}")->getNumberFormat()->setFormatCode("#,##0.00");
        // Wrap address (col D)
        $sheet->getStyle("D{$firstDataRow}:D{$lastDataRow}")->getAlignment()->setWrapText(true);
        break;
    }

    case 'unassigned': {
        $hdr = ["Donor","Phone","City","State","Created At"];
        $sheet->fromArray([$hdr], null, "A{$row}"); $row++;
    
        if (!isset($branch)) { $branch = (int)($_POST['branch'] ?? $_POST['branch_id'] ?? 0); }
    
        $unassignedFilters = isset($exportFilters) && is_array($exportFilters)
            ? $exportFilters
            : [
                'from'            => (string)($_POST['from'] ?? ''),
                'to'              => (string)($_POST['to'] ?? ''),
                'from_date'       => (string)($_POST['from_date'] ?? ''),
                'to_date'         => (string)($_POST['to_date'] ?? ''),
                'period'          => (string)($_POST['period'] ?? ''),
              ];
    
        if (empty($subtitle)) {
            $humanFrom = $_POST['from_date'] ?? $_POST['from'] ?? '';
            $humanTo   = $_POST['to_date']   ?? $_POST['to']   ?? '';
            $subtitle = "Period: {$humanFrom} to {$humanTo}";
            $sheet->setCellValue("A{$tableHeaderRow}", $subtitle);
            $tableHeaderRow++; $row++;
        }
    
        $totalDonors = report_unassigned_donors_count((int)$branch, $unassignedFilters);
        if ($totalDonors === 0) {
            $sheet->fromArray([['No unassigned donors found for the selected period.']], null, "A{$row}");
            break;
        }
    
        $pageSize = 5000;
        $firstDataRow = $row;
        $lastCreated = null; $lastDonor = null;
    
        do {
            $page = report_unassigned_donors_paged((int)$branch, $unassignedFilters, $lastCreated, $lastDonor, $pageSize);
            foreach ($page['rows'] as $r) {
                $sheet->fromArray([[
                    (string)($r['donor_name'] ?? ''),
                    (string)($r['phone'] ?? ''),
                    (string)($r['city'] ?? ''),
                    (string)($r['state'] ?? ''),
                    (string)($r['createdat'] ?? ''),
                ]], null, "A{$row}");
                $row++;
            }
            $lastCreated = $page['next_created'];
            $lastDonor   = $page['next_donor'];
        } while ($lastCreated !== null && $lastDonor !== null);
    
        // (No totals row here; just data)
        break;
    }

    case 'rm_assignment': {
        $hdr = ["Donor","Phone","City","State","Created At","RM Status","RM Name"];
        $sheet->fromArray([$hdr], null, "A{$row}"); $row++;

        if (!isset($branch)) {
            $branch = (int)($_POST['branch'] ?? $_POST['branch_id'] ?? 0);
        }

        // Prefer controller-provided filters
        $assignFilters = isset($exportFilters) && is_array($exportFilters)
            ? $exportFilters
            : [
                'from'       => (string)($_POST['from'] ?? ''),
                'to'         => (string)($_POST['to'] ?? ''),
                'from_date'  => (string)($_POST['from_date'] ?? ''),
                'to_date'    => (string)($_POST['to_date'] ?? ''),
                'rm_status'  => (string)($_POST['rm_status'] ?? ''),
                'rm_user_id' => (string)($_POST['rm_user_id'] ?? ''),
              ];

        if (empty($subtitle)) {
            $humanFrom = $_POST['from_date'] ?? $_POST['from'] ?? '';
            $humanTo   = $_POST['to_date']   ?? $_POST['to']   ?? '';
            $subtitle = "Donors created between {$humanFrom} and {$humanTo}";
            $sheet->setCellValue("A{$tableHeaderRow}", $subtitle);
            $tableHeaderRow++; $row++;
        }

        $totalDonors = report_rm_assignment_donors_count((int)$branch, $assignFilters);
        if ($totalDonors === 0) {
            $sheet->fromArray(
              [['No donors found for the selected filters.']],
              null,
              "A{$row}"
            );
            break;
        }

        $pageSize = 5000;
        $firstDataRow = $row;
        $lastCreated = null; $lastDonor = null;

        do {
            $page = report_rm_assignment_donors_paged(
                (int)$branch,
                $assignFilters,
                $lastCreated,
                $lastDonor,
                $pageSize
            );
            foreach ($page['rows'] as $r) {
                $rmStatus = ((int)($r['rm_user_id'] ?? 0) > 0) ? 'Assigned' : 'Unassigned';
                $sheet->fromArray([[
                    (string)($r['donor_name'] ?? ''),
                    (string)($r['phone'] ?? ''),
                    (string)($r['city'] ?? ''),
                    (string)($r['state'] ?? ''),
                    (string)($r['createdat'] ?? ''),
                    $rmStatus,
                    (string)($r['rm_name'] ?? ''),
                ]], null, "A{$row}");
                $row++;
            }
            $lastCreated = $page['next_created'];
            $lastDonor   = $page['next_donor'];
        } while ($lastCreated !== null && $lastDonor !== null);

        break;
    }

  case 'top_donors_amount':
  case 'top_donors_count': {
    $hdr = ["Donor","Phone","Donation Count","Total Amount","Last Receipt"];
    $sheet->fromArray([$hdr], null, "A{$row}"); $row++;
    $sumCnt = 0; $sumAmt = 0.0;
    foreach ($rows as $r) {
      $cnt = (int)($r['donation_count'] ?? 0);
      $amt = (float)($r['total_amount'] ?? 0);
      $sumCnt += $cnt; $sumAmt += $amt;
      $sheet->fromArray([[
        (string)($r['donor_name'] ?? ''),
        (string)($r['phone'] ?? ''),
        $cnt,
        $amt,
        (string)($r['last_receipt_date'] ?? '')
      ]], null, "A{$row}");
      $row++;
    }
    if ($rows) {
      $sheet->fromArray([["TOTAL","", $sumCnt, $sumAmt, ""]], null, "A{$row}");
      $sheet->getStyle("A{$row}:E{$row}")->getFont()->setBold(true);
    }
    $firstDataRow = $tableHeaderRow + 1;
    $lastDataRow  = max($firstDataRow, $row);
    // Count col C, Amount col D
    $sheet->getStyle("C{$firstDataRow}:C{$lastDataRow}")->getNumberFormat()->setFormatCode("0");
    $sheet->getStyle("D{$firstDataRow}:D{$lastDataRow}")->getNumberFormat()->setFormatCode("#,##0.00");
    break;
  }

    case 'rm_summary': {
      // Header now includes both counts
      $hdr = ["RM Name","Address","Phone","Email","Donors Assigned","Assigned w/ Donations"];
      $sheet->fromArray([$hdr], null, "A{$row}"); $row++;
    
      $sumAssigned = 0;
      $sumWithDon  = 0;
    
      foreach ($rows as $r) {
        $assigned = (int)($r['donor_count'] ?? 0);
        $withDon  = (int)($r['donor_count_with_donations'] ?? 0);
    
        $sumAssigned += $assigned;
        $sumWithDon  += $withDon;
    
        $sheet->fromArray([[
          (string)($r['name'] ?? ''),
          (string)($r['address'] ?? ''),
          (string)($r['phone'] ?? ''),
          (string)($r['email'] ?? ''),
          $assigned,
          $withDon
        ]], null, "A{$row}");
        $row++;
      }
    
      if (!empty($rows)) {
        $sheet->fromArray([["TOTAL","","","",$sumAssigned,$sumWithDon]], null, "A{$row}");
        $sheet->getStyle("A{$row}:F{$row}")->getFont()->setBold(true);
      }
    
      // Formatting
      $firstDataRow = $tableHeaderRow + 1;
      $lastDataRow  = max($firstDataRow, $row);
      // Counts are columns E and F
      $sheet->getStyle("E{$firstDataRow}:E{$lastDataRow}")->getNumberFormat()->setFormatCode("0");
      $sheet->getStyle("F{$firstDataRow}:F{$lastDataRow}")->getNumberFormat()->setFormatCode("0");
      // Wrap Address (col B)
      $sheet->getStyle("B{$firstDataRow}:B{$lastDataRow}")->getAlignment()->setWrapText(true);
      break;
    }

    case 'inactive_donors': {
        $hdr = ["Donor","Phone","Last Donation","Days Since","Total Donations","Total Amount"];
        $sheet->fromArray([$hdr], null, "A{$row}"); $row++;
    
        $months = max(1, (int)($_POST['months'] ?? 1));
        if (empty($subtitle)) {
            $cutoff = (new DateTimeImmutable('today'))->modify("-{$months} months")->format('Y-m-d');
            $cutoffNice  = function_exists('ymd_to_dmy') ? ymd_to_dmy($cutoff) : $cutoff;
            $subtitle = "No donation in the last {$months} month" . ($months > 1 ? 's' : '')
                      . " (before {$cutoffNice})";
            $sheet->setCellValue("A{$tableHeaderRow}", $subtitle);
            $tableHeaderRow++; $row++;
        }
    
        $totalDonors = report_inactive_donors_org_count($orgId, $months);
        if ($totalDonors === 0) {
            $sheet->fromArray([['No inactive donors for the chosen window.']], null, "A{$row}");
            break;
        }
    
        $pageSize = 5000;
        $firstDataRow = $row;
    
        $cursor = ['ord1'=>null,'dt'=>null,'name'=>null,'id'=>null];
        do {
            $page = report_inactive_donors_org_paged($orgId, $months, $cursor['ord1'], $cursor['dt'], $cursor['name'], $cursor['id'], $pageSize);
            foreach ($page['rows'] as $r) {
                $sheet->fromArray([[
                    (string)($r['donor_name'] ?? ''),
                    (string)($r['phone'] ?? ''),
                    (string)($r['last_receipt_date'] ?? ''),
                    ($r['days_since'] === null ? '—' : (int)$r['days_since']),
                    (int)($r['total_donations'] ?? 0),
                    (float)($r['total_amount'] ?? 0),
                ]], null, "A{$row}");
                $row++;
            }
            $cursor = $page['next'];
        } while ($cursor['ord1'] !== null);
    
        if ($row > $firstDataRow) {
            // Format numeric columns: Days (D), Total donations (E), Total amount (F)
            $lastDataRow = max($firstDataRow, $row);
            $sheet->getStyle("D{$firstDataRow}:D{$lastDataRow}")->getNumberFormat()->setFormatCode("0");
            $sheet->getStyle("E{$firstDataRow}:E{$lastDataRow}")->getNumberFormat()->setFormatCode("0");
            $sheet->getStyle("F{$firstDataRow}:F{$lastDataRow}")->getNumberFormat()->setFormatCode("#,##0.00");
        }
        break;
    }

  default: {
    // Fallback: dump JSON
    $sheet->fromArray([['Data']], null, "A{$row}"); $row++;
    foreach ($rows as $r) {
      $sheet->fromArray([[json_encode($r, JSON_UNESCAPED_UNICODE)]], null, "A{$row}");
      $row++;
    }
    break;
  }
}

/* --- Autosize columns --- */
$highestCol = $sheet->getHighestDataColumn();
foreach (range('A', $highestCol) as $col) {
  $sheet->getColumnDimension($col)->setAutoSize(true);
}

/* --- Output --- */
header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
header('Content-Disposition: attachment; filename="' . strtolower(str_replace(' ','_',$title)) . '.xlsx"');
$writer = new Xlsx($spreadsheet);
$writer->save("php://output");
exit;
