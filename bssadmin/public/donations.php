<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/auth.php';
require_login();
require_once __DIR__ . '/../app/flash.php';
require_once __DIR__ . '/../app/donations_service.php';
require_once __DIR__ . '/../app/org_service.php';
require_once __DIR__ . '/../app/validation.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/view.php';

$pdo         = db();
$currentUser = current_user($pdo);
$userId      = (int)($currentUser['user_id'] ?? 0);
$userOrgId   = (int)($currentUser['organization_id'] ?? 0);
$isSuper     = user_is_super_admin() || ((int)($currentUser['role_id'] ?? 0) === 1);

/**
 * Branch scope:
 * - Superadmin: all active branches in their org
 * - Others: branches from user_branch
 */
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

// Selected branch (from query or default to first available)
$requestedBranch = isset($_GET['branch_id']) ? (int)$_GET['branch_id'] : null;
if ($requestedBranch && in_array($requestedBranch, $myBranchIds, true)) {
  $branchId = $requestedBranch;
} else {
  $branchId = $myBranchIds[0] ?? 0; // 0 = no branches available
}

// Context (optional; handy for headings)
$ctx = $branchId > 0 ? get_branch_org_ctx($branchId)
                     : ['organization_id'=>$userOrgId,
                        'organization_name'=>($currentUser['organization_name'] ?? 'Organization'),
                        'branch_name'=>'All Branches'];

// Read filters from query string
$from_ui = trim($_GET['from'] ?? '');
$to_ui   = trim($_GET['to'] ?? '');
$camp_ui = $_GET['campaign_id'] ?? '';
$mode_ui = $_GET['payment_mode_id'] ?? '';
$min_ui  = trim($_GET['min'] ?? '');
$max_ui  = trim($_GET['max'] ?? '');
$quick   = $_GET['quick'] ?? '';      

$rm_ui   = $_GET['rm_user_id'] ?? ''; 
$unassigned_ui = isset($_GET['unassigned']) && $_GET['unassigned'] === '1';

// Convert dd-mm-yyyy -> Y-m-d
$from_sql = $from_ui ? dmy_to_sql($from_ui) : null;
$to_sql   = $to_ui   ? dmy_to_sql($to_ui)   : null;

// Apply Quick Range if chosen (server-side, so the fields will show the resolved dates on reload)
if (in_array($quick, ['m','q','y'], true)) {
    $now  = new DateTime('now');
    $year = (int)$now->format('Y');
    $mon  = (int)$now->format('n');

    if ($quick === 'm') {
        $from = new DateTime("$year-$mon-01");
        $to   = (clone $from)->modify('last day of this month');
    } elseif ($quick === 'q') {
        $q    = intdiv($mon - 1, 3) + 1;              // 1..4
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
    // reflect back to UI fields
    $from_ui  = sql_to_dmy($from_sql);
    $to_ui    = sql_to_dmy($to_sql);
}

// Swap if user entered from > to
if ($from_sql && $to_sql && $from_sql > $to_sql) {
    [$from_sql, $to_sql] = [$to_sql, $from_sql];
    [$from_ui,  $to_ui ] = [$to_ui,  $from_ui ];
}

// Build filter array for service
$filters = [
  'from_date'        => $from_sql,
  'to_date'          => $to_sql,
  'campaign_id'      => $camp_ui ? (int)$camp_ui : null,
  'payment_mode_id'  => $mode_ui ? (int)$mode_ui : null,
  'min_amount'       => $min_ui !== '' ? (float)$min_ui : null,
  'max_amount'       => $max_ui !== '' ? (float)$max_ui : null,
  'rm_user_id'       => $rm_ui ? (int)$rm_ui : null,
  'unassigned_only'  => $unassigned_ui,
  'limit'    => 0,
  'order_by' => 'created', // show last 10 entered  
];

// Add this right after $filters = [...]
$unassigned_ui = isset($_GET['unassigned']) && $_GET['unassigned'] === '1';
$filters['unassigned_only'] = $unassigned_ui ? true : false;

// Decide if any filter is set (ignoring empty/blank)
$is_any_filter = false;
foreach (['from_date','to_date','campaign_id','payment_mode_id','min_amount','max_amount','rm_user_id'] as $k) {
    if (!empty($filters[$k]) || $filters[$k] === 0) { $is_any_filter = true; break; }
}
if ($unassigned_ui) $is_any_filter = true;

// If no filters at all, default to latest 10
if (!$is_any_filter) {
    $filters['limit'] = 10;
    $showing_note = 'Showing latest 10 donations. Use filters to view more.';
} else {
    $showing_note = '';
}

// Data for selects (campaigns are branch-scoped; when $branchId=0, keep empty)
$campaigns = $branchId > 0 ? get_campaigns($branchId) : [];
$modes     = get_payment_modes(); // org-wide list is fine

// RMs by organization (use user's org directly; don't call get_org_id_for_branch on 0)
$rms   = get_rm_users_by_org($userOrgId, null);

// Rows
$rows = ($branchId > 0) ? list_donations_filtered($branchId, $filters) : [];
$csrf   = csrf_token();
$active = 'donations';

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Donations</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <base href="/public/">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="stylesheet" href="assets/app.css">
  <style>
    .act-cell{width:48px;text-align:center}
  </style>
</head>
<body>
<?php include __DIR__ . '/partials/sidebar.php'; ?>
<main class="content">
  <?php include __DIR__ . '/partials/topbar.php'; ?>

  <div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h1 class="h4 mb-0">Donations</h1>
      <a href="donations_form.php" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Add Donation</a>
    </div>

    <?php foreach (take_flashes() as $f): ?>
      <div class="alert alert-<?= h($f['type']) ?>"><?= h($f['msg']) ?></div>
    <?php endforeach; ?>

    <div class="card shadow-sm">
      <div class="card-body">
        <div class="table-responsive">

        <form method="get" class="card card-body mb-3 filter-bar">

        <div class="row g-3 align-items-end">
            <div class="col-md-2">
              <label class="form-label">From</label>
              <input type="text" class="form-control" name="from" id="flt_from"
                    placeholder="dd-mm-yyyy" value="<?= h($from_ui) ?>">
            </div>
            <div class="col-md-2">
              <label class="form-label">To</label>
              <input type="text" class="form-control" name="to" id="flt_to"
                    placeholder="dd-mm-yyyy" value="<?= h($to_ui) ?>">
            </div>
            <div class="col-md-2">
              <label class="form-label">Quick Range</label>
              <select class="form-select" name="quick" id="flt_quick">
                <option value="">Custom</option>
                <option value="m" <?= $quick==='m'?'selected':'' ?>>This Month</option>
                <option value="q" <?= $quick==='q'?'selected':'' ?>>This Quarter</option>
                <option value="y" <?= $quick==='y'?'selected':'' ?>>This Year</option>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label d-block">Unassigned Donors</label>
              <div class="form-check form-switch fs-6">
                <input class="form-check-input" type="checkbox" id="flt_unassigned" name="unassigned" value="1"
                      <?= $unassigned_ui ? 'checked' : '' ?>>
                <label class="form-check-label fw-semibold text-danger px-2" for="flt_unassigned">
                    Show only unassigned
                </label>
              </div>
            </div>
            <div class="col-md-3">
              <label class="form-label">Regional Manager</label>
              <select class="form-select" name="rm_user_id">
                <option value="">All RMs</option>
                <?php foreach($rms as $rm): ?>
                  <option value="<?= (int)$rm['user_id'] ?>" <?= ((string)$rm_ui === (string)$rm['user_id'])?'selected':'' ?>>
                    <?= h($rm['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label">Campaign</label>
              <select class="form-select" name="campaign_id">
                <option value="">All campaigns</option>
                <?php foreach($campaigns as $c): ?>
                  <option value="<?= (int)$c['campaign_id'] ?>"
                    <?= ((string)$camp_ui === (string)$c['campaign_id']) ? 'selected' : '' ?>>
                    <?= h($c['campaign_name']) ?><?= $c['branch_id']===null ? ' (Org-wide)' : '' ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label">Mode</label>
              <select class="form-select" name="payment_mode_id">
                <option value="">All modes</option>
                <?php foreach($modes as $m): ?>
                  <option value="<?= (int)$m['payment_mode_id'] ?>"
                    <?= ((string)$mode_ui === (string)$m['payment_mode_id']) ? 'selected' : '' ?>>
                    <?= h($m['payment_mode_name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-1">
              <label class="form-label">Min</label>
              <input type="number" step="0.01" class="form-control" name="min" value="<?= h($min_ui) ?>">
            </div>
            <div class="col-md-1">
              <label class="form-label">Max</label>
              <input type="number" step="0.01" class="form-control" name="max" value="<?= h($max_ui) ?>">
            </div>

            <div class="col-12 d-flex gap-2 justify-content-end mt-2">
              <a class="btn btn-outline-secondary" href="donations.php">Clear</a>
              <button class="btn btn-primary">Apply Filters</button>
            </div>
          </div>
        </form>

          <?php if ($showing_note): ?>
            <div class="alert alert-info py-2 mb-2"><?= h($showing_note) ?></div>
          <?php endif; ?>        
<!-- Export the SAME rows currently shown -->
<div class="d-flex justify-content-end mb-2">
  <form method="post" action="reports_export_filtered.php" class="d-flex gap-2">
    <!-- What to export -->
    <input type="hidden" name="format" id="x_fmt" value="">
    <input type="hidden" name="title" value="Donations (Filtered)">

    <!-- Branch scope -->
    <input type="hidden" name="branch_id" value="<?= (int)$branchId ?>">

    <!-- Filters (mirror the on-screen state exactly) -->
    <input type="hidden" name="from"  value="<?= h($from_ui) ?>">
    <input type="hidden" name="to"    value="<?= h($to_ui) ?>">
    <input type="hidden" name="quick" value="<?= h($quick) ?>">

    <input type="hidden" name="campaign_id"     value="<?= h((string)$camp_ui) ?>">
    <input type="hidden" name="payment_mode_id" value="<?= h((string)$mode_ui) ?>">
    <input type="hidden" name="rm_user_id"      value="<?= h((string)$rm_ui) ?>">

    <input type="hidden" name="min" value="<?= h($min_ui) ?>">
    <input type="hidden" name="max" value="<?= h($max_ui) ?>">

    <!-- checkbox-style filter: send 1 when active -->
    <input type="hidden" name="unassigned_only" value="<?= $unassigned_ui ? '1' : '' ?>">

    <!-- Match the table limit (default 10 when no filters) -->
    <?php if (!empty($filters['limit'])): ?>
      <input type="hidden" name="limit" value="<?= (int)$filters['limit'] ?>">
    <?php endif; ?>

    <!-- CSRF (if your export expects it) -->
    <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

    <!-- Buttons (each posts its own format) -->
    <button class="btn btn-outline-secondary" name="format" value="xlsx">
      <i class="bi bi-file-earmark-excel"></i> Export to XLSX
    </button>
    <button class="btn btn-primary" name="format" value="pdf">
      <i class="bi bi-file-earmark-pdf"></i> Export to PDF
    </button>
  </form>
</div>

          <table class="table table-sm table-striped align-middle">
            <thead class="table-light">
              <tr>
                <th>Donor</th>
                <th>Phone</th>
                <th>Mode</th>
                <th>Campaign</th>
                <th>Date</th>
                <th class="text-end">Amount</th>
                <th class="act-cell">Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$rows): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">No donations yet.</td></tr>
              <?php else: foreach ($rows as $r): ?>
                <tr>
                  <td><?= h($r['donor_name']) ?></td>
                  <td><?= h($r['phone']) ?></td>
                  <td><?= h($r['payment_mode_name']) ?></td>
                  <td><?= h($r['campaign_name']) ?></td>
                  <td><?= h(sql_to_dmy($r['receipt_date'])) ?></td>
                  <td class="text-end"><?= '₹ '.number_format((float)$r['donation_amount'],2) ?></td>
                  <td class="act-cell">
                    <div class="dropdown dropstart">
                      <button
                        class="btn btn-link p-0 dot-btn"
                        data-bs-toggle="dropdown"
                        data-bs-auto-close="outside"
                        data-bs-offset="0,8"
                        aria-expanded="false">
                        <i class="bi bi-three-dots-vertical"></i>
                      </button>
                      <ul class="dropdown-menu shadow-sm action-menu">
  <li>
    <a class="dropdown-item" href="donations_form.php?id=<?= (int)$r['donation_id'] ?>&view=1">
      <i class="bi bi-eye me-2"></i> View
    </a>
  </li>

  <?php if (user_can('donation.update')): ?>
  <li>
    <a class="dropdown-item" href="donations_form.php?id=<?= (int)$r['donation_id'] ?>">
      <i class="bi bi-pencil me-2"></i> Edit
    </a>
  </li>
  <?php endif; ?>

  <li>
    <a class="dropdown-item act-print" href="#" data-id="<?= (int)$r['donation_id'] ?>">
      <i class="bi bi-printer me-2"></i> Print
    </a>
  </li>

  <li><hr class="dropdown-divider"></li>

  <?php if (user_can('donation.delete')): ?>
  <li>
    <a class="dropdown-item text-danger btn-del" href="#"
       data-id="<?= (int)$r['donation_id'] ?>"
       data-receipt="<?= h($r['receipt_no']) ?>"
       data-donor="<?= h($r['donor_name']) ?>"
       data-date="<?= h(sql_to_dmy($r['receipt_date'])) ?>"
       data-amount="<?= number_format((float)$r['donation_amount'], 2) ?>">
      <i class="bi bi-trash me-2"></i> Delete…
    </a>
  </li>
  <?php endif; ?>
</ul>

                    </div>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

<!-- Delete modal -->
<div class="modal fade" id="delModal" tabindex="-1" aria-hidden="true"
     data-bs-backdrop="static" data-bs-keyboard="false">
  <div class="modal-dialog">
    <form class="modal-content" method="post" action="donations_delete.php">
      <div class="modal-header">
        <h5 class="modal-title">Delete Donation</h5>
        <!-- No close (X) so users must choose Cancel or Delete -->
      </div>
      <div class="modal-body">
        <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
        <input type="hidden" name="donation_id" id="delDonationId">

        <!-- Summary of the record being deleted -->
        <div class="alert alert-warning d-flex align-items-start gap-2 py-2">
          <i class="bi bi-exclamation-triangle-fill mt-1"></i>
          <div>
            <div class="fw-semibold">You are about to delete this donation:</div>
            <div id="delSummary" class="small text-muted mt-1">
              <!-- Filled by JS: BR01-000004 — Vinutha N.R. — ₹ 4,350.00 — 16-05-2025 -->
            </div>
          </div>
        </div>

        <div class="mb-2">
          <label class="form-label">Reason (required)</label>
          <textarea class="form-control" name="reason" rows="3" required></textarea>
        </div>
        <div class="alert alert-secondary small mb-0">
          This is a <strong>soft delete</strong>. The record will be hidden from lists and totals.
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-danger">Delete</button>
      </div>
    </form>
  </div>
</div>

<!-- Receipt Viewer Modal -->
<div class="modal fade" id="receiptModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header py-2">
        <h5 class="modal-title">Donation Receipt</h5>
        <div class="d-flex gap-2">
          <a id="btnReceiptDownload" class="btn btn-outline-secondary btn-sm" href="#" target="_blank" rel="noopener">
            Download
          </a>
          <button id="btnReceiptPrint" class="btn btn-primary btn-sm" type="button">Print</button>
          <button class="btn btn-light btn-sm" data-bs-dismiss="modal" type="button">Close</button>
        </div>
      </div>
      <!-- <div class="modal-body p-0">
        <iframe id="receiptFrame" style="width:100%; height:80vh; border:0;" title="Receipt PDF"></iframe>
      </div> -->
      <div class="modal-body p-0 position-relative">
        <!-- Spinner overlay -->
        <div id="receiptSpinner"
            class="d-none position-absolute top-0 start-0 w-100 h-100 d-flex flex-column align-items-center justify-content-center bg-white bg-opacity-75">
          <div class="spinner-border" role="status" aria-label="Loading receipt…"></div>
          <div class="mt-2 small text-muted" id="receiptSpinnerText">Loading receipt…</div>
        </div>

        <!-- PDF iframe -->
        <iframe id="receiptFrame" style="width:100%; height:80vh; border:0;" title="Receipt PDF"></iframe>
      </div>
    </div>
  </div>
</div>

  
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/app.js"></script>
<script>
(function(){
  function findScroller(el){
    return el.closest('.dataTables_scrollBody, .table-wrap, .table-responsive');
  }
  document.querySelectorAll('.dropdown').forEach(function(dd){
    dd.addEventListener('show.bs.dropdown', function(){
      const sc = findScroller(dd);
      if (!sc) return;
      dd._prevOverflow = sc.style.overflow;
      sc.style.overflow = 'visible';
    });
    dd.addEventListener('hide.bs.dropdown', function(){
      const sc = findScroller(dd);
      if (!sc) return;
      sc.style.overflow = dd._prevOverflow || '';
      delete dd._prevOverflow;
    });
  });
})();
</script>
<script>
(function(){
  // ----- Close dropdown as soon as a menu item is clicked -----
  document.addEventListener('click', function(e){
    const item = e.target.closest('.dropdown-menu .dropdown-item');
    if (!item) return;
    const dd = item.closest('.dropdown');
    if (!dd) return;
    const toggle = dd.querySelector('[data-bs-toggle="dropdown"], .dropdown-toggle');
    if (!toggle) return;
    (bootstrap.Dropdown.getInstance(toggle) || new bootstrap.Dropdown(toggle)).hide();
  });

  // ----- Receipt modal plumbing -----
  const modalEl = document.getElementById('receiptModal');
  const frame   = document.getElementById('receiptFrame');
  const btnDl   = document.getElementById('btnReceiptDownload');
  const btnPr   = document.getElementById('btnReceiptPrint');
  const spin    = document.getElementById('receiptSpinner');
  const spinTxt = document.getElementById('receiptSpinnerText');

  const modal = bootstrap.Modal.getOrCreateInstance(modalEl, { backdrop: true, keyboard: true });

  let slowTimer = null, failTimer = null;

  function showSpinner(msg) {
    if (spinTxt && msg) spinTxt.textContent = msg;
    if (spin) spin.classList.remove('d-none');
  }
  function hideSpinner() {
    if (spin) spin.classList.add('d-none');
    if (slowTimer) { clearTimeout(slowTimer); slowTimer = null; }
    if (failTimer) { clearTimeout(failTimer); failTimer = null; }
  }

  function openReceipt(id) {
    const viewUrl = '/donations_print.php?id=' + encodeURIComponent(id);
    const dlUrl   = '/donations_print.php?download=1&id=' + encodeURIComponent(id);

    // Reset + loading state
    try { frame.removeAttribute('src'); } catch(e){}
    frame.style.opacity = '0.01';
    showSpinner('Loading receipt…');

    // Progressive feedback + hard fallback
    slowTimer = setTimeout(() => showSpinner('Still loading… one moment please'), 1800);
    failTimer = setTimeout(() => {
      hideSpinner();
      // If it takes too long, fall back to opening in a new tab
      window.open(dlUrl, '_blank', 'noopener');
      // Keep modal open in case they return; or close it:
      // modal.hide();
    }, 10000);

    frame.onload = () => {
      hideSpinner();
      frame.style.opacity = '1';
    };
    frame.onerror = () => {
      hideSpinner();
      window.open(dlUrl, '_blank', 'noopener');
      modal.hide();
    };

    frame.src = viewUrl;
    btnDl.href = dlUrl;
    modal.show();
  }

  // Auto-open when coming from Save & Print (?print_id=...)
  const params = new URLSearchParams(location.search);
  const pid = params.get('print_id');
  if (pid) {
    setTimeout(() => openReceipt(pid), 120);
    // Clean URL so refresh doesn’t re-open the modal
    params.delete('print_id');
    const clean = location.pathname + (params.toString() ? '?' + params.toString() : '');
    history.replaceState({}, '', clean);
  }

  // In-table "Print" action
  document.addEventListener('click', function(e){
    const a = e.target.closest('.act-print');
    if (!a) return;
    e.preventDefault();
    const id = a.getAttribute('data-id');
    if (id) openReceipt(id);
  });

  // Print the PDF in the iframe
  btnPr?.addEventListener('click', () => {
    try { frame.contentWindow?.focus(); frame.contentWindow?.print(); }
    catch { window.open(btnDl.href, '_blank', 'noopener'); }
  });

  // ----- Robust cleanup on close -----
  modalEl.addEventListener('hidden.bs.modal', function () {
    hideSpinner();
    try {
      frame.src = 'about:blank';
      frame.removeAttribute('src');
      frame.style.opacity = '1';
    } catch(e){}
    document.querySelectorAll('.modal-backdrop').forEach(el => el.remove());
    document.body.classList.remove('modal-open');
    document.body.style.removeProperty('overflow');
    document.body.style.removeProperty('padding-right');
  });
})();
</script>
<script>
(function () {
  const modalEl = document.getElementById('delModal');
  const summary = document.getElementById('delSummary');
  const idInput = document.getElementById('delDonationId');

  // Single reusable instance; static backdrop + no Esc
  const delModal = new bootstrap.Modal(modalEl, { backdrop: 'static', keyboard: false });

  // Delegated handler so it works for any row
  document.addEventListener('click', function (e) {
    const btn = e.target.closest('.btn-del');
    if (!btn) return;

    e.preventDefault();

    const rec   = btn.dataset.receipt || '';
    const donor = btn.dataset.donor || '';
    const date  = btn.dataset.date || '';
    const amt   = btn.dataset.amount || '';

    idInput.value = btn.dataset.id || '';
    summary.textContent = `${rec} — ${donor} — ₹ ${amt} — ${date}`;

    delModal.show();
  });
})();
</script>
<script>
(function(){
  // Close any open dropdown when a menu item is clicked (View/Edit/Print/Delete)
  document.addEventListener('click', function(e){
    const item = e.target.closest('.dropdown-menu .dropdown-item');
    if (!item) return;
    const dd = item.closest('.dropdown');
    if (!dd) return;
    const toggle = dd.querySelector('[data-bs-toggle="dropdown"], .dropdown-toggle');
    if (!toggle) return;
    const inst = bootstrap.Dropdown.getInstance(toggle) || new bootstrap.Dropdown(toggle);
    inst.hide();
  });
})();
</script>
</body>
</html>
