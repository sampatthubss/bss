<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/bootstrap.php';
require_login();

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/dashboard_service.php';
require_once __DIR__ . '/../app/donations_service.php';
require_once __DIR__ . '/../app/org_service.php';
require_once __DIR__ . '/../app/view.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/branch_context.php';

$pdo         = db();
$currentUser = current_user($pdo);

// OPTIONAL: allow ?branch_id= to set the active branch, then redirect to clean URL
if (isset($_GET['branch_id']) && ctype_digit((string)$_GET['branch_id'])) {
  if (set_active_branch($pdo, $currentUser, (int)$_GET['branch_id'])) {
    header('Location: dashboard.php'); exit;
  }
  // optionally flash('warning','Cannot switch to that branch.');
}

// Single source of truth: session-backed active branch
$branchId = get_active_branch($pdo, $currentUser);

$userOrgId = (int)($currentUser['organization_id'] ?? 0);

// Context & org id
$ctx   = ($branchId > 0) ? get_branch_org_ctx($branchId) : [
  'organization_id'   => $userOrgId,
  'organization_name' => ($currentUser['organization_name'] ?? 'Organization'),
  'branch_name'       => 'No Branch'
];
$orgId = (int)($ctx['organization_id'] ?? $userOrgId);

// Lookups + data (all scoped to $branchId where applicable)
$campaigns = $branchId > 0 ? get_campaigns($branchId) : [];
$modes     = get_payment_modes();            // org-wide is fine for dashboard filters
$rms       = get_rm_users_by_org($orgId);    // org scope
$kpis      = $branchId > 0 ? get_dashboard_kpis_fy($branchId, $orgId)
                           : ['donors_fy'=>0,'donations_fy'=>0,'campaigns_active'=>0,'unassigned'=>0];
$rows      = $branchId > 0 ? get_latest_donations($branchId, 100) : [];

// Helpers/UI flags
function inr(float $n): string { return '₹ ' . number_format($n, 2); }
$active    = 'dashboard';
$canAdd    = user_can('donation.create');
$canEdit   = user_can('donation.edit');      // <- fixed key
$canDelete = user_can('donation.delete');
$csrf      = csrf_token();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Dashboard · <?= h(APP_NAME) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <base href="/public/">

  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/app.css">
  <style>
    .report-card { border: 0; }
    .bg-soft-blue   { background: #eef6ff; }
    .bg-soft-green  { background: #edf8f0; }
    .bg-soft-orange { background: #fff3e6; }
    .report-card .card-body { padding: 14px 14px 16px; }
    .report-card .form-label { margin-bottom: .25rem; }
    .report-card .btn { font-weight: 600; }
  </style>
</head>
<body>
<?php include __DIR__ . '/partials/sidebar.php'; ?>

<main class="content">
  <?php include __DIR__ . '/partials/topbar.php'; ?>

  <div class="container-fluid py-3">
    <div class="main-content">
      <div class="section-card hero green mb-3">
        <div class="section-title mb-0">
          Welcome to <span class="text-primary"><?= h($ctx['branch_name']) ?></span> Dashboard
          <small class="text-muted">• use the topbar to change branch</small>
        </div>
      </div>

      <!-- ======= KPI ROW ======= -->
      <div class="section-card orange mb-3">
        <div class="row row-cols-1 row-cols-md-4 g-3">
          <div class="col">
            <div class="card kpi-card kpi-donors h-100">
              <div class="card-body d-flex align-items-center">
                <i class="bi bi-people-fill kpi-icon"></i>
                <div>
                  <h6 class="mb-0">Donors</h6>
                  <p class="mb-0 fs-5 fw-bold"><?= (int)($kpis['donors_fy'] ?? 0) ?></p>
                  <div class="small text-muted">Total registered</div>
                  <?php if (!empty($kpis['fy_start']) && !empty($kpis['fy_end'])): ?>
                    <div class="small text-muted">between <?= h(ymd_to_dmy($kpis['fy_start'])) ?> and <?= h(ymd_to_dmy($kpis['fy_end'])) ?></div>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>
          <div class="col">
            <div class="card kpi-card kpi-donations h-100">
              <div class="card-body d-flex align-items-center">
                <i class="bi bi-cash-stack kpi-icon"></i>
                <div>
                  <h6 class="mb-0">Donations</h6>
                  <p class="mb-0 fs-5 fw-bold"><?= inr((float)($kpis['donations_fy'] ?? 0)) ?></p>
                  <div class="small text-muted">Amount received</div>
                  <?php if (!empty($kpis['fy_start']) && !empty($kpis['fy_end'])): ?>
                    <div class="small text-muted">between <?= h(ymd_to_dmy($kpis['fy_start'])) ?> and <?= h(ymd_to_dmy($kpis['fy_end'])) ?></div>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>
          <div class="col">
            <div class="card kpi-card kpi-campaigns h-100">
              <div class="card-body d-flex align-items-center">
                <i class="bi bi-megaphone-fill kpi-icon"></i>
                <div>
                  <h6 class="mb-0">Campaigns</h6>
                  <p class="mb-0 fs-5 fw-bold"><?= (int)($kpis['campaigns_active'] ?? 0) ?></p>
                  <div class="small text-muted">Active campaigns</div>
                </div>
              </div>
            </div>
          </div>
          <div class="col">
            <div class="card kpi-card kpi-unassigned h-100">
              <div class="card-body d-flex align-items-center">
                <i class="bi bi-exclamation-triangle-fill kpi-icon"></i>
                <div>
                  <h6 class="mb-0">Unassigned Donors</h6>
                  <p class="mb-0 fs-5 fw-bold"><?= (int)($kpis['unassigned'] ?? 0) ?></p>
                  <div class="small text-muted">Need RM assignment</div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- ======= DONATIONS TABLE ======= -->
      <div class="row mb-4 mt-4">
        <div class="col-12">
          <div class="card shadow-sm">
            <div class="card-body">
              <div class="d-flex justify-content-between align-items-center mb-2">
                <h5 class="mb-0">List of Donations</h5>
                <?php if ($canAdd && $branchId > 0): ?>
                  <a href="donations_form.php" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Add New Donation</a>
                <?php endif; ?>
              </div>

              <?php if ($branchId === 0): ?>
                <div class="alert alert-info py-2">Select a branch (topbar) to view and add donations.</div>
              <?php endif; ?>

              <div class="table-responsive">
                <table class="table table-sm table-striped align-middle" id="dashDonationsDT">
                  <thead class="table-light">
                    <tr>
                      <th>Donation Id</th>
                      <th>Name</th>
                      <th>Phone</th>
                      <th>Receipt Date</th>
                      <th class="text-end">Amount</th>
                      <th class="text-center" style="width:48px;">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($rows as $r): ?>
                      <tr>
                        <td><?= h($r['donation_id'] ?? '-') ?></td>
                        <td><?= h($r['donor_name'] ?? '-') ?></td>
                        <td><?= h($r['phone'] ?? '-') ?></td>
                        <td><?= h(ymd_to_dmy($r['receipt_date']) ?? '-') ?></td>
                        <td class="text-end"><?= '₹ ' . number_format((float)($r['donation_amount'] ?? 0), 2) ?></td>
                        <td class="text-center">
                          <?php if (!empty($r['donation_id'])): ?>
                            <div class="dropdown">
                              <button class="btn btn-sm btn-outline-secondary border-0" type="button" data-bs-toggle="dropdown">
                                <i class="bi bi-three-dots-vertical"></i>
                              </button>
                              <ul class="dropdown-menu dropdown-menu-end">
                                <li>
                                  <a class="dropdown-item" href="donations_form.php?id=<?= (int)$r['donation_id'] ?>">
                                    <i class="bi bi-pencil-square me-2"></i>Edit
                                  </a>
                                </li>
                                <li>
                                  <a class="dropdown-item" target="_blank" href="donations_print.php?id=<?= (int)$r['donation_id'] ?>">
                                    <i class="bi bi-printer me-2"></i>Print Receipt
                                  </a>
                                </li>
                              </ul>
                            </div>
                          <?php else: ?>&nbsp;<?php endif; ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>

            </div>
          </div>
        </div>
      </div>

      <!-- ======= REPORTING SECTION ======= -->
      <div class="row g-3 mb-3">
        <!-- Donations Summary Report -->
        <div class="col-lg-4">
          <div class="card report-card bg-soft-orange shadow-sm">
            <div class="card-body">
              <h5 class="card-title mb-2">Donations Summary Report</h5>
              <div class="text-muted small mb-3">Choose filters and export to Excel/PDF.</div>

              <form id="export-donations" action="reports_export.php" method="post" target="_blank">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="type" value="donations">
                <input type="hidden" name="branch_id" value="<?= (int)$branchId ?>"><!-- fixed -->
                <div class="row g-2">
                  <div class="col-6">
                    <label class="form-label small">Start Date</label>
                    <input type="date" class="form-control" name="from_date">
                  </div>
                  <div class="col-6">
                    <label class="form-label small">End Date</label>
                    <input type="date" class="form-control" name="to_date">
                  </div>
                  <div class="col-12">
                    <label class="form-label small">Periodwise</label>
                    <select class="form-select" name="period">
                      <option value="">—</option>
                      <option value="month">This month</option>
                      <option value="quarter">This quarter</option>
                      <option value="year">This year</option>
                      <option value="all">Since inception</option>
                    </select>
                  </div>
                  <div class="col-12">
                    <label class="form-label small">Choose Campaign</label>
                    <select class="form-select" name="campaign_id">
                      <option value="">None</option>
                      <?php foreach($campaigns as $c): ?>
                        <option value="<?= (int)$c['campaign_id'] ?>"><?= h($c['campaign_name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-12">
                    <label class="form-label small">Choose Mode</label>
                    <select class="form-select" name="payment_mode_id">
                      <option value="">None</option>
                      <?php foreach($modes as $m): ?>
                        <option value="<?= (int)$m['payment_mode_id'] ?>"><?= h($m['payment_mode_name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-12">
                    <label class="form-label small">Choose RM</label>
                    <select class="form-select" name="rm_user_id">
                      <option value="">None</option>
                      <?php foreach($rms as $rm): ?>
                        <option value="<?= (int)$rm['user_id'] ?>"><?= h($rm['name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="d-grid gap-2 mt-2">
                    <button class="btn btn-primary" name="format" value="xlsx" data-token="dl_ready">Export to Excel</button>
                    <button class="btn btn-outline-primary" name="format" value="pdf" data-token="dl_ready">Export to PDF</button>
                  </div>
                </div>
              </form>

            </div>
          </div>
        </div>

        <!-- Donors Summary Report -->
        <div class="col-lg-4">
          <div class="card report-card bg-soft-blue shadow-sm">
            <div class="card-body">
              <h5 class="card-title mb-2">Donors Summary Report</h5>
              <div class="text-muted small mb-3">Totals by donor within filters.</div>

              <form id="export-donors" action="reports_export.php" method="post" target="_blank">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="type" value="donors">
                <input type="hidden" name="branch_id" value="<?= (int)$branchId ?>">
                <div class="row g-2">
                  <div class="col-6">
                    <label class="form-label small">Start Date</label>
                    <input type="date" class="form-control" name="from_date">
                  </div>
                  <div class="col-6">
                    <label class="form-label small">End Date</label>
                    <input type="date" class="form-control" name="to_date">
                  </div>
                  <div class="col-12">
                    <label class="form-label small">Periodwise</label>
                    <select class="form-select" name="period">
                      <option value="">—</option>
                      <option value="month">This month</option>
                      <option value="quarter">This quarter</option>
                      <option value="year">This year</option>
                      <option value="all">Since inception</option>
                    </select>
                  </div>
                  <div class="col-12">
                    <label class="form-label small">Choose Campaign</label>
                    <select class="form-select" name="campaign_id">
                      <option value="">None</option>
                      <?php foreach($campaigns as $c): ?>
                        <option value="<?= (int)$c['campaign_id'] ?>"><?= h($c['campaign_name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-12">
                    <label class="form-label small">Choose Mode</label>
                    <select class="form-select" name="payment_mode_id">
                      <option value="">None</option>
                      <?php foreach($modes as $m): ?>
                        <option value="<?= (int)$m['payment_mode_id'] ?>"><?= h($m['payment_mode_name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-12">
                    <label class="form-label small">Choose RM</label>
                    <select class="form-select" name="rm_user_id">
                      <option value="">None</option>
                      <?php foreach($rms as $rm): ?>
                        <option value="<?= (int)$rm['user_id'] ?>"><?= h($rm['name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="d-grid gap-2 mt-2">
                    <button class="btn btn-primary" name="format" value="xlsx" data-token="dl_ready">Export to Excel</button>
                    <button class="btn btn-outline-primary" name="format" value="pdf" data-token="dl_ready">Export to PDF</button>
                  </div>
                </div>
              </form>

            </div>
          </div>
        </div>

<!-- Donor RM Assignment (Assigned / Unassigned / Both) -->
<div class="col-lg-4">
  <div class="card report-card bg-soft-green shadow-sm">
    <div class="card-body">
      <h5 class="card-title mb-2">Assigned / Unassigned Donors</h5>
      <div class="text-muted small mb-3">
        List donors with RM assignment status and RM name.
      </div>

      <form action="reports_export.php" method="post" target="_blank">
        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
        <input type="hidden" name="type" value="rm_assignment">
        <input type="hidden" name="branch_id" value="<?= (int)$branchId ?>">

        <div class="row g-2">
          <!-- Status dropdown -->
          <div class="col-12">
            <label class="form-label small">Assignment status</label>
            <select class="form-select" name="rm_status">
              <option value="">Assigned &amp; Unassigned</option>
              <option value="assigned">Assigned only</option>
              <option value="unassigned">Unassigned only</option>
            </select>
          </div>

          <!-- RM dropdown -->
          <div class="col-12">
            <label class="form-label small">RM</label>
            <select class="form-select" name="rm_user_id">
              <option value="">All RMs</option>
              <?php foreach ($rms as $rm): ?>
                <option value="<?= (int)$rm['user_id'] ?>">
                  <?= h($rm['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <!-- Date range (based on donors.createdat) -->
          <div class="col-6">
            <label class="form-label small">From (Created)</label>
            <input type="date" class="form-control" name="from_date">
          </div>
          <div class="col-6">
            <label class="form-label small">To (Created)</label>
            <input type="date" class="form-control" name="to_date">
          </div>

          <div class="d-grid gap-2 mt-2">
            <button class="btn btn-primary" name="format" value="xlsx" data-token="dl_ready">
              Export to Excel
            </button>
            <button class="btn btn-outline-primary" name="format" value="pdf" data-token="dl_ready">
              Export to PDF
            </button>
          </div>
        </div>
      </form>

    </div>
  </div>
</div>

      <!-- ======= INSIGHTS (Top Donors / RM Summary / Inactive Donors) ======= -->
      <div class="row g-3 mb-3">
        <!-- Top Donors -->
        <div class="col-lg-4">
          <div class="card report-card bg-soft-orange shadow-sm">
            <div class="card-body">
              <h5 class="card-title mb-2">Top Donors</h5>
              <div class="text-muted small mb-3">Sort by amount or by count.</div>

              <form action="reports_export.php" method="post" class="row g-2" target="_blank">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="branch_id"  value="<?= (int)$branchId ?>">
                <div class="col-12">
                  <label class="form-label small">Measure</label>
                  <select class="form-select" name="type">
                    <option value="top_donors_amount">By Amount</option>
                    <option value="top_donors_count">By # Donations</option>
                  </select>
                </div>
                <div class="col-6">
                  <label class="form-label small">From</label>
                  <input type="date" class="form-control" name="from_date">
                </div>
                <div class="col-6">
                  <label class="form-label small">To</label>
                  <input type="date" class="form-control" name="to_date">
                </div>
                <div class="col-6">
                  <label class="form-label small">Limit</label>
                  <input type="number" class="form-control" name="limit" value="10" min="1" max="100">
                </div>
                <div class="col-6">
                  <label class="form-label small">Periodwise</label>
                  <select class="form-select" name="period">
                    <option value="">—</option>
                    <option value="month">This month</option>
                    <option value="quarter">This quarter</option>
                    <option value="year">This year</option>
                    <option value="all">Since inception</option>
                  </select>
                </div>
                <div class="d-grid gap-2 mt-2">
                  <button class="btn btn-primary" name="format" value="xlsx">Export to Excel</button>
                  <button class="btn btn-outline-primary" name="format" value="pdf">Export to PDF</button>
                </div>
              </form>
            </div>
          </div>
        </div>

        <!-- RM Summary -->
        <div class="col-lg-4">
          <div class="card report-card bg-soft-blue shadow-sm">
            <div class="card-body">
              <h5 class="card-title mb-2">Regional Managers</h5>
              <div class="text-muted small mb-3">With count of assigned donors.</div>

              <form action="reports_export.php" method="post" class="row g-2" target="_blank">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="type" value="rm_summary">
                <input type="hidden" name="org_id" value="<?= (int)$orgId ?>">
                <div class="col-12 small text-muted">
                  Scope: <?= h($ctx['organization_name'] ?? 'Organization') ?>
                </div>
                <div class="d-grid gap-2 mt-2">
                  <button class="btn btn-primary" name="format" value="xlsx">Export to Excel</button>
                  <button class="btn btn-outline-primary" name="format" value="pdf">Export to PDF</button>
                </div>
              </form>
            </div>
          </div>
        </div>

        <!-- Inactive Donors -->
        <div class="col-lg-4">
          <div class="card report-card bg-soft-green shadow-sm">
            <div class="card-body">
              <h5 class="card-title mb-2">Inactive Donors</h5>
              <div class="text-muted small mb-3">No donation in the last X months.</div>

              <form action="reports_export.php" method="post" class="row g-2" target="_blank">
                <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
                <input type="hidden" name="type" value="inactive_donors">
                <input type="hidden" name="branch_id" value="<?= (int)$branchId ?>">
                <div class="col-12">
                  <label class="form-label small">Period</label>
                  <select class="form-select" name="months" required>
                    <option value="1">Last 1 month</option>
                    <option value="3">Last 3 months</option>
                    <option value="6">Last 6 months</option>
                    <option value="12">Last 1 year</option>
                    <option value="24">Last 2 years</option>
                    <option value="36">Last 3 years</option>
                  </select>
                </div>
                <div class="d-grid gap-2 mt-2">
                  <button class="btn btn-primary" name="format" value="xlsx">Export to Excel</button>
                  <button class="btn btn-outline-primary" name="format" value="pdf">Export to PDF</button>
                </div>
              </form>
            </div>
          </div>
        </div>
      </div>
      <!-- ======= /INSIGHTS ======= -->

    </div><!-- /.main-content -->
  </div>

  <?php include __DIR__ . '/partials/footer.php'; ?>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>

<script src="assets/app.js"></script>
<script>
  if (window.jQuery && $('#dashDonationsDT').length) {
    $('#dashDonationsDT').DataTable({
      pageLength: 5,
      lengthChange: false,
      order: [[3,'desc']], // Receipt Date
      columnDefs: [
        { targets: 5, orderable: false, searchable: false },
        { targets: 4, className: 'text-end' }
      ],
      language: { emptyTable: 'No donations found for this branch.' }
    });
  }
</script>

</body>
</html>
