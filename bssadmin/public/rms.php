<?php
// public/rms.php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';
require_login();

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/view.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/org_service.php';
require_once __DIR__ . '/../app/rm_service.php';
require_once __DIR__ . '/../app/branch_context.php';

$pdo         = db();
$currentUser = current_user($pdo);
$userOrgId   = (int)($currentUser['organization_id'] ?? 0);

// Single source of truth: active branch from topbar/session
$branchId = get_active_branch($pdo, $currentUser);

// Context (falls back gracefully if no branch)
if ($branchId > 0) {
  $ctx   = get_branch_org_ctx($branchId);
  $orgId = (int)($ctx['organization_id'] ?? $userOrgId);
} else {
  $ctx   = [
    'organization_id'   => $userOrgId,
    'organization_name' => ($currentUser['organization_name'] ?? 'Organization'),
    'branch_name'       => 'No Branch',
  ];
  $orgId = $userOrgId;
}

// Load RMs visible for this org/branch selection
// If your rm_service supports a simpler function, feel free to swap this call.
// Passing [$branchId] keeps signature compatible with prior code.
$rows = get_rm_users_visible($pdo, $orgId, [$branchId], $branchId);

// UI helpers / flags
$active    = 'rms';
$csrf      = csrf_token();
// Choose whichever permission keys your app uses:
$canAdd    = user_can('user.create') || user_can('rm.create');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Regional Managers · <?= h(APP_NAME) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <base href="/public/">

  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/app.css">
</head>
<body>
<?php include __DIR__ . '/partials/sidebar.php'; ?>

<main class="content">
  <?php include __DIR__ . '/partials/topbar.php'; ?>

  <div class="container-fluid py-3">

    <!-- Header -->
    <div class="section-card hero green mb-3">
      <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <div class="section-title mb-0">
          Regional Managers — <span class="text-primary"><?= h($ctx['branch_name']) ?></span>
          <small class="text-muted">• use the topbar to change branch</small>
        </div>
      </div>
    </div>

    <!-- Optional alerts -->
    <?php if (isset($_GET['s']) && $_GET['s'] === 'deleted'): ?>
      <div class="alert alert-success py-2">RM deleted and donors unassigned.</div>
    <?php elseif (!empty($_GET['e'])): ?>
      <div class="alert alert-danger py-2"><?= h((string)$_GET['e']) ?></div>
    <?php endif; ?>

    <!-- Table -->
    <div class="card shadow-sm">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <h5 class="mb-0">List of Regional Managers</h5>
          <?php if ($canAdd && $branchId > 0): ?>
            <a href="users_form.php?role=3" class="btn btn-primary">
              <i class="bi bi-plus-lg"></i> Add New RM
            </a>
          <?php endif; ?>
        </div>

        <?php if ($branchId === 0): ?>
          <div class="alert alert-info py-2">Please select a branch using the topbar dropdown.</div>
        <?php endif; ?>

        <div class="table-responsive">
          <table class="table table-sm table-striped align-middle" id="dashRMsDT">
            <thead class="table-light">
              <tr>
                <th>RM Id</th>
                <th>Name</th>
                <th>Email</th>
                <th>Phone</th>
                <th>Branch</th>
                <th class="text-end">Assigned Donors</th>
                <th class="text-center">Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $r): ?>
                <tr>
                  <td><?= (int)($r['user_id'] ?? 0) ?></td>
                  <td><?= h($r['name'] ?? '') ?></td>
                  <td><?= h($r['email'] ?? '') ?></td>
                  <td><?= h($r['phone'] ?? '') ?></td>
                  <td><?= h($r['branch_name'] ?? '-') ?></td>
                  <td class="text-end"><?= (int)($r['assigned_count'] ?? 0) ?></td>
                  <td class="text-center">
                    <?php if (!empty($r['is_user_active'])): ?>
                      <span class="badge bg-success-subtle text-success border border-success-subtle">Active</span>
                    <?php else: ?>
                      <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Disabled</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (empty($rows)): ?>
                <tr><td colspan="7" class="text-center text-muted py-3">No Regional Managers found for this branch.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

      </div>
    </div>

  </div>

  <?php include __DIR__ . '/partials/footer.php'; ?>
</main>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>

<script>
  if (window.jQuery && $('#dashRMsDT').length) {
    $('#dashRMsDT').DataTable({
      pageLength: 10,
      lengthChange: false,
      order: [[5, 'desc']], // sort by assigned donors
      columnDefs: [
        { targets: 6, orderable: false, searchable: false }, // Status
        { targets: 5, className: 'text-end' }
      ],
      language: { emptyTable: 'No Regional Managers found.' }
    });
  }
</script>
</body>
</html>
