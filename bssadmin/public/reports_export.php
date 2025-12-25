<?php
// public/reports_export.php
declare(strict_types=1);
// ini_set('display_errors','1');
// ini_set('display_startup_errors','1');
// error_reporting(E_ALL);

require_once __DIR__ . "/../app/auth.php";
require_login();
require_once __DIR__ . "/../app/db.php";
require_once __DIR__ . "/../app/report_service.php";
require_once __DIR__ . "/../app/org_service.php";
require_once __DIR__ . "/../app/view.php";
require_once __DIR__ . "/../app/validation.php";

try {

  $type = (string)($_POST["type"]   ?? "");   // e.g. donations|donors|unassigned|inactive_donors|top_donors_amount|top_donors_count|rm_summary
  $fmt  = (string)($_POST["format"] ?? "");   // xlsx|pdf

  $allowedTypes  = ['donations','donors','unassigned','inactive_donors','top_donors_amount','top_donors_count','rm_summary','rm_assignment',];
  $allowedFormats= ['xlsx','pdf'];
  if (!in_array($type, $allowedTypes, true))  { http_response_code(400); exit('Bad request: unknown type'); }
  if (!in_array($fmt,  $allowedFormats, true)){ http_response_code(400); exit('Bad request: unknown format'); }

  $user   = current_user();
  $branch = resolve_effective_branch_for_reports($user, $_POST);
  $orgId  = (int)($user['organization_id'] ?? 0);
  if (!$orgId && $branch > 0) {
      $orgId = get_org_id_for_branch($branch);
  }
  
    // Only these types *must* have a concrete branch
    $branchScoped = in_array($type, ['donations','donors','unassigned','top_donors_amount','top_donors_count','rm_assignment'], true);
    if ($branchScoped && $branch <= 0) {
      http_response_code(400);
      exit("Please choose a branch before exporting.");
    }

    // ---------- Filters (raw) ----------
    $baseFilters = [
      "from_date"        => ymd_to_dmy((string)($_POST["from_date"]) ?? ""),
      "to_date"          => ymd_to_dmy((string)($_POST["to_date"]) ?? ""),
      "period"           => (string)($_POST["period"] ?? ""), // month|quarter|year|all|''
      "campaign_id"      => $_POST["campaign_id"]      ?? null,
      "payment_mode_id"  => $_POST["payment_mode_id"]  ?? null,
      "rm_user_id"       => $_POST["rm_user_id"]       ?? null,
      "unassigned_only"  => !empty($_POST["unassigned_only"]),
    ];

    $donationsFilters = $baseFilters;
    $donationsFilters["min_amount"] = (isset($_POST["min"]) && $_POST["min"] !== "") ? (float)$_POST["min"] : null;
    $donationsFilters["max_amount"] = (isset($_POST["max"]) && $_POST["max"] !== "") ? (float)$_POST["max"] : null;
    if (!empty($_POST["limit"])) {
      $donationsFilters["limit"] = (int)$_POST["limit"];
    }

    $rows = [];
    $title = '';
    $subtitle = '';
    
    switch ($type) {

        case 'donations': {
            // Build filters from POST
            $donationsFilters = [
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
            if (!isset($branch)) {
                $branch = (int)($_POST['branch'] ?? $_POST['branch_id'] ?? 0);
            }
        
            // Titles
            $title = "Donations Summary";
            $humanFrom = $_POST['from_date'] ?? $_POST['from'] ?? '';
            $humanTo   = $_POST['to_date']   ?? $_POST['to']   ?? '';
            $subtitle  = "Period: {$humanFrom} to {$humanTo}";
        
            // Size gate for PDF (tune threshold if needed)
            $PDF_MAX_ROWS = 3000;
        
            if ($fmt === 'pdf') {
                // Count first (cheap)
                $count = report_donations_summary_count($branch, $donationsFilters);
        
                if ($count > $PDF_MAX_ROWS) {
                    // Auto-fallback to XLSX (streamed) — no huge memory, no timeout
                    // Pass filters and metadata to the XLSX template
                    $exportFilters = $donationsFilters;
                    $subtitle .= " — {$count} rows (auto-exported as XLSX due to size)";
                    require __DIR__ . '/reports_export_xlsx.php';
                    exit;
                }
        
                // Small enough for PDF → load rows normally
                $rows = report_donations_summary($branch, $donationsFilters);
                require __DIR__ . '/reports_export_pdf_test.php';
                exit;
            }
        
            if ($fmt === 'xlsx') {
                // Streamed export; the XLSX template will page through results
                $exportFilters = $donationsFilters;
                require __DIR__ . '/reports_export_xlsx.php';
                exit;
            }
        
            // Default (on-screen HTML or other)
            $rows = report_donations_summary($branch, $donationsFilters);
            break;
        }

        case 'donors': {
            // Build filters from POST (accept both ISO and dd/mm/yyyy; resolve_period() handles it)
            $donorsFilters = [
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
            if (!isset($branch)) {
                $branch = (int)($_POST['branch'] ?? $_POST['branch_id'] ?? 0);
            }
        
            $title = "Donors Summary";
            $humanFrom = $_POST['from_date'] ?? $_POST['from'] ?? '';
            $humanTo   = $_POST['to_date']   ?? $_POST['to']   ?? '';
            $subtitle  = "Period: {$humanFrom} to {$humanTo}";
        
            $PDF_MAX_ROWS = 3000; // number of donors (not donations)
        
            if ($fmt === 'pdf') {
                $count = report_donors_summary_count($branch, $donorsFilters);
                if ($count > $PDF_MAX_ROWS) {
                    // Auto-fallback to XLSX stream for large reports
                    $exportFilters = $donorsFilters;
                    $subtitle .= " — {$count} donors (auto-exported as XLSX due to size)";
                    require __DIR__ . '/reports_export_xlsx.php';
                    exit;
                }
                // Small enough → use your existing non-paged function or a single paged fetch
                $rows = report_donors_summary($branch, $donorsFilters);
                require __DIR__ . '/reports_export_pdf_test.php';
                exit;
            }
        
            if ($fmt === 'xlsx') {
                // Stream in the XLSX template using the paged function
                $exportFilters = $donorsFilters;
                require __DIR__ . '/reports_export_xlsx.php';
                exit;
            }
        
            // Default (screen)
            $rows = report_donors_summary($branch, $donorsFilters);
            break;
        }

        case 'unassigned': {
            $unassignedFilters = [
                'from'            => (string)($_POST['from'] ?? ''),
                'to'              => (string)($_POST['to'] ?? ''),
                'from_date'       => (string)($_POST['from_date'] ?? ''),
                'to_date'         => (string)($_POST['to_date'] ?? ''),
                'period'          => (string)($_POST['period'] ?? ''),
                'campaign_id'     => (string)($_POST['campaign_id'] ?? ''),      // not used here but harmless
                'payment_mode_id' => (string)($_POST['payment_mode_id'] ?? ''),  // "
                'rm_user_id'      => (string)($_POST['rm_user_id'] ?? ''),       // "
            ];
            if (!isset($branch)) {
                $branch = (int)($_POST['branch'] ?? $_POST['branch_id'] ?? 0);
            }
        
            $title = "Unassigned Donors";
            $humanFrom = $_POST['from_date'] ?? $_POST['from'] ?? '';
            $humanTo   = $_POST['to_date']   ?? $_POST['to']   ?? '';
            $subtitle  = "Period: {$humanFrom} to {$humanTo}";
        
            $PDF_MAX_ROWS = 3000; // number of donors
        
            if ($fmt === 'pdf') {
                $count = report_unassigned_donors_count($branch, $unassignedFilters);
                if ($count > $PDF_MAX_ROWS) {
                    // auto-fallback to XLSX
                    $exportFilters = $unassignedFilters;
                    $subtitle .= " — {$count} donors (auto-exported as XLSX due to size)";
                    require __DIR__ . '/reports_export_xlsx.php';
                    exit;
                }
                $rows = report_unassigned_donors($branch, $unassignedFilters);
                require __DIR__ . '/reports_export_pdf_test.php';
                exit;
            }
        
            if ($fmt === 'xlsx') {
                $exportFilters = $unassignedFilters; // streamed in template
                require __DIR__ . '/reports_export_xlsx.php';
                exit;
            }
        
            // screen
            $rows = report_unassigned_donors($branch, $unassignedFilters);
            break;
        }

  case 'rm_assignment': {
    $branch = (int)($_POST['branch_id'] ?? 0);

    // Filters coming from your new dashboard form
    $exportFilters = [
      'from_date'  => (string)($_POST['from_date'] ?? ''),
      'to_date'    => (string)($_POST['to_date'] ?? ''),
      'rm_status'  => (string)($_POST['rm_status'] ?? ''),    // assigned/unassigned/both
      'rm_user_id' => (string)($_POST['rm_user_id'] ?? ''),   // specific RM or all
    ];

    $title = 'Assigned / Unassigned Donors';
    $subtitle = ''; // we can let XLSX/PDF build a period string if needed

    if ($fmt === 'pdf') {
      // PDF path: we need $rows preloaded
      $rows = [];
      $lastCreated = null;
      $lastDonor   = null;

      do {
        $page = report_rm_assignment_donors_paged(
          $branch,
          $exportFilters,
          $lastCreated,
          $lastDonor,
          5000
        );
        $rows = array_merge($rows, $page['rows']);
        $lastCreated = $page['next_created'];
        $lastDonor   = $page['next_donor'];
      } while ($lastCreated !== null && $lastDonor !== null);

      require __DIR__ . '/reports_export_pdf_test.php';
      exit;
    }

    // XLSX path: let the XLSX template call the service itself via $exportFilters
    require __DIR__ . '/reports_export_xlsx.php';
    exit;
  }

        case 'top_donors_amount': {
          $limit = isset($_POST['limit']) ? (int)$_POST['limit'] : 10;
          $rows  = report_top_donors_by_amount($branch, $baseFilters, $limit);
          $title = "Top Donors (by Amount)";
          break;
        }
    
        case 'top_donors_count': {
          $limit = isset($_POST['limit']) ? (int)$_POST['limit'] : 10;
          $rows  = report_top_donors_by_count($branch, $baseFilters, $limit);
          $title = "Top Donors (by # Donations)";
          break;
        }

        case 'rm_summary': {
          $title = "Regional Managers Summary";
          $subtitle  = "";
          $rows  = report_rm_summary_by_org($orgId);
          break;
        }
        
        case 'inactive_donors': {
            $months = max(1, (int)($_POST['months'] ?? 1));
            $title  = "Inactive Donors";
            $cutoff = (new DateTimeImmutable('today'))->modify("-{$months} months")->format('Y-m-d');
            $cutoffNice  = ymd_to_dmy($cutoff) ?? $cutoff;
            $subtitle  = "No donation in the last {$months} month" . ($months > 1 ? 's' : '')
                       . " (before {$cutoffNice})";
        
            $PDF_MAX_ROWS = 3000;
        
            if ($fmt === 'pdf') {
                $count = report_inactive_donors_org_count($orgId, $months);
                if ($count > $PDF_MAX_ROWS) {
                    // auto-fallback to XLSX
                    $subtitle .= " — {$count} donors (auto-exported as XLSX due to size)";
                    // you can pass a flag if your XLSX needs it (not necessary here)
                    require __DIR__ . '/reports_export_xlsx.php';
                    exit;
                }
                $rows = report_inactive_donors_org($orgId, $months);
                require __DIR__ . '/reports_export_pdf_test.php';
                exit;
            }
        
            if ($fmt === 'xlsx') {
                require __DIR__ . '/reports_export_xlsx.php';
                exit;
            }
        
            // on-screen
            $rows = report_inactive_donors_org($orgId, $months);
            break;
        }

    }

    // Default subtitle for branch-scoped types (date/period hints)
    if ($subtitle === '') {
      $fd = trim((string)($baseFilters["from_date"] ?? ""));
      $td = trim((string)($baseFilters["to_date"]   ?? ""));
      if ($fd || $td) {
        $subtitle = "From " . ($fd ?: "—") . " to " . ($td ?: "—");
      } elseif (!empty($baseFilters["period"])) {
        $map = ["month"=>"This month","quarter"=>"This quarter","year"=>"This year","all"=>"Since inception"];
        $subtitle = $map[$baseFilters["period"]] ?? "";
      }
    }

    // Optional hard limit
    if (!empty($_POST['limit']) && is_array($rows)) {
      $rows = array_slice($rows, 0, (int)$_POST['limit']);
    }
    if ($fmt === 'pdf') {
        require __DIR__ . '/reports_export_pdf_test.php';
        exit;
    }
    if ($fmt === 'xlsx') {
      require __DIR__.'/reports_export_xlsx.php';
      exit;
    }

} catch (Throwable $e) {
  $__DEBUG = 1;    
  // Always log server-side
  error_log('[reports_export] '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine());
  if ($__DEBUG) {
    echo "\n[EXCEPTION] ".$e->getMessage()."\n".$e->getFile().":".$e->getLine()."\n".$e->getTraceAsString()."\n";
  } else {
    http_response_code(500);
    echo "Internal error";
  }
  exit;
}

?>
