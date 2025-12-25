<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/bootstrap.php';
require_login();

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/rm_service.php';      // get_rm_users_by_org($orgId)
require_once __DIR__ . '/../app/org_service.php';     // get_user_branch_ids($pdo, $userId)
require_once __DIR__ . '/../app/donations_service.php';
require_once __DIR__ . '/../app/config.php';
require_once __DIR__ . '/../app/view.php';

// ---- HARD DEBUG (visit donors.php?debug=1) ----
$DEBUG = isset($_GET['debug']) && $_GET['debug'] == '1';
if ($DEBUG) {
  ini_set('display_errors', '1');
  ini_set('display_startup_errors', '1');
  error_reporting(E_ALL);
  header('Content-Type: text/plain; charset=utf-8');
  set_error_handler(function($severity,$message,$file,$line){
    if (!(error_reporting() & $severity)) return;
    throw new ErrorException($message, 0, $severity, $file, $line);
  });
  register_shutdown_function(function(){
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR])) {
      echo "\n[FATAL] {$e['message']} in {$e['file']}:{$e['line']}\n";
    }
  });
  echo "[DEBUG] donors.php booted\n";
}

$pdo    = db();
$user   = current_user($pdo);
$orgId  = (int)$user['organization_id'];
$userId = (int)$user['user_id'];

// Helpers/UI flags (match dashboard.php style)
$active    = 'donors';
$canAdd    = user_can('donor.create') ?? false;
$canEdit   = user_can('donor.update') ?? false;
$canDelete = user_can('donor.delete') ?? false;
$canAddDonation = user_can('donation.create') ?? false; 
$csrf      = csrf_token();

// filters
$q        = trim((string)($_GET['q'] ?? ''));
$onlyUn   = isset($_GET['only_unassigned']) ? 1 : 0;
$rmId     = isset($_GET['rm']) && $_GET['rm'] !== '' ? (int)$_GET['rm'] : null;
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = min(100, max(10, (int)($_GET['per_page'] ?? 25)));
$offset   = ($page - 1) * $perPage;

// branch scope (admin’s accessible branches)
$branchIds = get_user_branch_ids($pdo, $userId); // should return int[]
$branchIds = array_map('intval', $branchIds);
if (!$branchIds) { $branchIds = [-1]; } // no access fallback

// Build visibility subqueries (NO CTEs; MySQL 5.7 friendly)
$inBranches = implode(',', array_fill(0, count($branchIds), '?'));

// donors with a donation in admin’s branches
$sqlDonorsByDonation = "
  SELECT DISTINCT dn.donor_id
  FROM donations dn
  WHERE dn.is_deleted = 0
    AND dn.branch_id IN ($inBranches)
";

// RMs mapped to admin’s branches
$sqlRmsInBranches = "
  SELECT DISTINCT ub.user_id
  FROM user_branch ub
  WHERE ub.branch_id IN ($inBranches)
";

// donors visible if:
$sqlVisibleDonors = "
  SELECT d.donor_id
  FROM donors d
  WHERE d.donor_id IN ($sqlDonorsByDonation)
     OR (d.rm_user_id IN ($sqlRmsInBranches))
";

// Count + Data WHERE and params
$base = array_merge($branchIds, $branchIds); // used for both subqueries
$filterParams = [];
$where  = " WHERE d.donor_id IN ($sqlVisibleDonors) ";

if ($rmId)        { $where .= " AND d.rm_user_id = ?"; $filterParams[] = $rmId; }
if ($onlyUn)      { $where .= " AND d.rm_user_id IS NULL"; }
if ($q !== '')    {
  $where .= " AND (d.donor_name LIKE ? OR d.phone LIKE ? OR d.pan_masked LIKE ?)";
  $like = "%$q%"; $filterParams[] = $like; $filterParams[] = $like; $filterParams[] = $like;
}

$sqlCount = "SELECT COUNT(*) FROM donors d $where";
$sqlData = "
  SELECT d.donor_id, d.donor_name, d.phone, d.pan_masked AS pan,
         d.rm_user_id, u.name AS rm_name
  FROM donors d
  LEFT JOIN users u ON u.user_id = d.rm_user_id
  $where
  ORDER BY d.donor_name
  LIMIT $perPage OFFSET $offset
";

// Execute with robust debug
try {
  // COUNT
  $st = $pdo->prepare($sqlCount);
  $countParams = array_merge($base, $filterParams);
  $st->execute($countParams);
  $total = (int)$st->fetchColumn();

  // DATA
  $st = $pdo->prepare($sqlData);
  $dataParams = array_merge($base, $filterParams);
  $st->execute($dataParams);
  $rows = $st->fetchAll(PDO::FETCH_ASSOC);

  if ($DEBUG) {
    echo "[DEBUG] user_id={$userId}, org_id={$orgId}\n";
    echo "[DEBUG] branchIds=" . json_encode($branchIds) . "\n";
    echo "[DEBUG] filters=" . json_encode([
      'q'=>$q,'only_unassigned'=>$onlyUn,'rmId'=>$rmId,'page'=>$page,'perPage'=>$perPage
    ]) . "\n\n";

    echo "[DEBUG] SQL(count):\n$sqlCount\n";
    echo "[DEBUG] SQL(data):\n$sqlData\n";
    echo "[DEBUG] params(count)=" . json_encode($countParams) . "\n";
    echo "[DEBUG] params(data) =" . json_encode($dataParams) . "\n";
    echo "[DEBUG] total={$total}, rowsOnPage=" . count($rows) . "\n";
    echo "[DEBUG] sampleRows=" . json_encode(array_slice($rows, 0, 3)) . "\n";

    // quick table probes
    $probeDonors    = (int)$pdo->query("SELECT COUNT(*) FROM donors")->fetchColumn();
    $probeDonations = (int)$pdo->query("SELECT COUNT(*) FROM donations WHERE is_deleted = 0")->fetchColumn();
    echo "[DEBUG] probes donors={$probeDonors}, donations={$probeDonations}\n";

    // stop before HTML
    exit;
  }
} catch (Throwable $e) {
  if ($DEBUG) {
    echo "[EXCEPTION] " . $e->getMessage() . "\n";
    echo $e->getFile() . ':' . $e->getLine() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit;
  }
  http_response_code(500);
  echo "Internal error. Please try again later.";
  exit;
}

// RMs for filter dropdown
$rms = function_exists('get_rm_users_by_org') ? get_rm_users_by_org($orgId) : [];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Donors · <?= h(APP_NAME) ?></title>
  <base href="/public/">

  <!-- Bootstrap + Icons -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <!-- Inter + App CSS -->
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/app.css">
</head>
<body>
<?php include __DIR__ . '/partials/sidebar.php'; ?>

<main class="content">
  <?php include __DIR__ . '/partials/topbar.php'; ?>

  <div class="container-fluid py-3">

    <div class="d-flex align-items-center mb-3">
      <h1 class="h4 mb-0">Donors</h1>
      <div class="ms-auto">
        <a class="btn btn-primary" href="donors_assign.php">
          <i class="bi bi-diagram-3"></i> Bulk Assign
        </a>
        <?php if ($canAdd): ?>
          <a class="btn btn-success ms-2" href="donors_form.php">
            <i class="bi bi-plus-lg"></i> Add Donor
          </a>
        <?php endif; ?>
      </div>
    </div>

    <form class="row g-2 mb-3" method="get">
      <div class="col-md-4">
        <input type="text" name="q" value="<?= h($q) ?>" class="form-control" placeholder="Search name / phone / PAN">
      </div>
      <div class="col-md-3">
        <select name="rm" class="form-select">
          <option value="">All RMs</option>
          <?php foreach ($rms as $rm): ?>
            <?php $rid = (int)($rm['user_id'] ?? 0);
                  $rname = $rm['full_name'] ?? ($rm['name'] ?? ('#'.$rid)); ?>
            <option value="<?= $rid ?>" <?= $rmId===$rid?'selected':'' ?>>
              <?= h($rname) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3 d-flex align-items-center">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="only_unassigned" value="1" id="onlyUn" <?= $onlyUn?'checked':'' ?>>
          <label class="form-check-label" for="onlyUn">Only unassigned</label>
        </div>
      </div>
      <div class="col-md-2 text-end">
        <button class="btn btn-outline-secondary">Filter</button>
      </div>
    </form>

    <div class="table-responsive">
      <table class="table table-sm align-middle" id="donorsDT">
        <thead>
          <tr>
            <th style="width:80px;">ID</th>
            <th>Donor</th>
            <th>Phone</th>
            <th>PAN</th>
            <th>RM</th>
            <th style="width:160px;">Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= (int)$r['donor_id'] ?></td>
            <td><?= h($r['donor_name']) ?></td>
            <td><?= h($r['phone']) ?></td>
            <td><?= h($r['pan']) ?></td>
            <td><?= $r['rm_user_id'] ? h($r['rm_name']) : '<span class="text-muted">Unassigned</span>' ?></td>
<td class="text-nowrap">
  <div class="dropdown">
    <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" aria-expanded="false">
      <i class="bi bi-three-dots-vertical"></i>
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
      <li>
        <a class="dropdown-item" href="donors_form.php?id=<?= (int)$r['donor_id'] ?>">
          <i class="bi bi-pencil-square me-2"></i> Edit
        </a>
      </li>
      <li><hr class="dropdown-divider"></li>
      <li>
        <a class="dropdown-item text-danger" href="<?= 'donors_delete.php?id='.(int)$r['donor_id'] ?>"
           onclick="return confirm('Delete this donor? This cannot be undone.');">
          <i class="bi bi-trash me-2"></i> Delete
        </a>
      </li>
<?php if ($canAddDonation): ?>
  <li>
    <a class="dropdown-item" href="donations_form.php?donor_id=<?= (int)$r['donor_id'] ?>">
      <i class="bi bi-cash-coin me-2"></i> Add Donation
    </a>
  </li>
  <li><hr class="dropdown-divider"></li>
<?php endif; ?>
  </ul>
  </div>
</td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
          <tr data-empty-row="1">
            <td colspan="6" class="text-center text-muted py-4">No donors found.</td>
          </tr>
        <?php endif; ?>

        </tbody>
      </table>
    </div>

    <?php
    $pages = max(1, (int)ceil($total / $perPage));
    if ($pages > 1): ?>
      <nav class="mt-3">
        <ul class="pagination">

          <?php for ($i=1; $i<=$pages; $i++): ?>
            <?php
            $qs = $_GET; $qs['page']=$i;
            $url = 'donors.php?' . http_build_query($qs);
            ?>
            <li class="page-item <?= $i===$page?'active':'' ?>">
              <a class="page-link" href="<?= h($url) ?>"><?= $i ?></a>
            </li>
          <?php endfor; ?>
        </ul>
      </nav>
    <?php endif; ?>

    <?php include __DIR__ . '/partials/footer.php'; ?>
  </div><!-- /.container-fluid -->
</main>

<!-- Scripts (match dashboard.php) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>

<script src="assets/app.js"></script>
<script>
  if (window.jQuery && $('#donorsDT').length) {
    const $tbl = $('#donorsDT');

    // Remove manual "no data" placeholder row (keeps DT happy if no rows)
    $tbl.find('tbody tr[data-empty-row]').remove();

    $tbl.DataTable({
      // We already do server-side paging
      paging: false,
      info: false,
      searching: false,
      lengthChange: false,

      // Sort by Donor name
      order: [[1, 'asc']],

      // Styling only
      columnDefs: [
        { targets: [0,5], className: 'text-nowrap' },
        { targets: 5, orderable: false, searchable: false }
      ],

      language: { emptyTable: 'No donors found.' }
    });
  }
</script>
</body>
</html>
