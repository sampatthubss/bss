<?php 
declare(strict_types=1);
require_once __DIR__ . '/../app/auth.php';
require_login();
require_once __DIR__.'/../app/db.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/flash.php';
require_once __DIR__ . '/../app/donations_service.php';
require_once __DIR__ . '/../app/org_service.php';
require_once __DIR__ . '/../app/validation.php';
require_once __DIR__ . '/../app/view.php';

$pdo = db();
$currentUser  = current_user($pdo);
$userId       = (int)($currentUser['user_id'] ?? 0);
$orgId        = (int)($currentUser['organization_id'] ?? 0);

// User's branches (multi-branch friendly)
$st = $pdo->prepare("SELECT branch_id FROM user_branch WHERE user_id=? ORDER BY branch_id");
$st->execute([$userId]);
$myBranchIds = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));

// Choose initial branch:
// - If exactly one, use it
// - Else 0 (unknown yet; e.g., multi-branch Staff on Add flow)
$branchId = (count($myBranchIds) === 1) ? $myBranchIds[0] : 0;

// Load branches the actor can use (for Add flow when user has >1 branch)
$myBranches = [];
if (count($myBranchIds) > 0) {
    $in = implode(',', array_fill(0, count($myBranchIds), '?'));
    $st = $pdo->prepare("SELECT branch_id, branch_name FROM branch WHERE branch_id IN ($in) AND is_active=1 ORDER BY branch_name");
    $st->execute($myBranchIds);
    $myBranches = $st->fetchAll(PDO::FETCH_ASSOC);
}

// Build context for header (prefer branch ctx when available)
if ($branchId > 0) {
    $ctx = get_branch_org_ctx($branchId);
} else {
    $st = $pdo->prepare("SELECT organization_name, organization_code FROM organization WHERE organization_id=?");
    $st->execute([$orgId]);
    $orgRow = $st->fetch(PDO::FETCH_ASSOC) ?: ['organization_name'=>'', 'organization_code'=>''];
    $ctx = [
        'organization_id'   => $orgId,
        'organization_name' => (string)$orgRow['organization_name'],
        'organization_code' => (string)$orgRow['organization_code'],
        'branch_name'       => null,
    ];
}

/* ---------- MODE DECISION ---------- */
$hasId  = isset($_GET['id']) && ctype_digit((string)$_GET['id']);
$isView = isset($_GET['view']) && $_GET['view'] === '1';
$mode   = $hasId ? ($isView ? 'view' : 'edit') : 'add';
$donationId = $hasId ? (int)$_GET['id'] : null;

/* ---------- Permission gates ---------- */
if ($mode === 'add') {
    if (!user_can('donation.create')) {
        flash('danger', 'You are not allowed to add donations.');
        header('Location: donations.php'); exit;
    }
} elseif ($mode === 'edit') {
    if (!user_can('donation.edit')) {
        flash('danger', 'You are not allowed to edit donations.');
        header('Location: donations.php'); exit;
    }
} // (optional) add a donation.view check for $mode==='view'

$errors = [];
$data   = [
  'donor_id'        => '',
  'donor_name'      => '',
  'phone'           => '',
  'pan'             => '',
  'address'         => '',
  'rm_user_id'      => '',
  'receipt_no'      => '',
  'receipt_date'    => date('d-m-Y'),
  'donation_amount' => '',
  'payment_mode_id' => '',
  'campaign_id'     => '',
  'notes'           => '',
  'occasion_type'   => '',
  'occasion_person' => '',
  'occasion_date'   => '',
  'occasion_notes'  => '',
];

$kindItems = [];

// --- Prefill from donor when landing from donors.php (GET only) ---
if (
    $mode === 'add' &&
    $_SERVER['REQUEST_METHOD'] !== 'POST' && // don’t clobber user input after a validation error
    isset($_GET['donor_id']) &&
    ctype_digit((string)$_GET['donor_id'])
) {
    $prefillDonorId = (int)$_GET['donor_id'];

    $st = $pdo->prepare("
        SELECT donor_id, donor_name, phone, donor_address AS address, rm_user_id
        FROM donors
        WHERE donor_id = ? AND organization_id = ?
        LIMIT 1
    ");
    $st->execute([$prefillDonorId, $orgId]);
    if ($d = $st->fetch(PDO::FETCH_ASSOC)) {
        $data['donor_id']   = (string)$d['donor_id'];
        $data['donor_name'] = (string)$d['donor_name'];
        $data['phone']      = (string)$d['phone'];
        $data['address']    = (string)$d['address'];
        $data['rm_user_id'] = (string)($d['rm_user_id'] ?? '');
        // PAN/Aadhaar intentionally not auto-filled
    } else {
        flash('warning', 'Selected donor is not accessible; please pick a donor.');
    }
}

/* ---------- Load existing donation for edit/view (includes kind items) ---------- */
if ($mode === 'edit' || $mode === 'view') {
    $row = get_donation($branchId, $donationId);
    // Fallback: if branch was unknown, infer from donation itself
    if (!$row) {
        $st = $pdo->prepare("
            SELECT dn.branch_id, b.organization_id
            FROM donations dn
            JOIN branch b ON b.branch_id = dn.branch_id
            WHERE dn.donation_id = ? AND dn.is_deleted = 0
            LIMIT 1
        ");
        $st->execute([$donationId]);
        if ($ctxRow = $st->fetch(PDO::FETCH_ASSOC)) {
            $branchId = (int)$ctxRow['branch_id'];
            $orgId    = (int)$ctxRow['organization_id'];
            $ctx      = get_branch_org_ctx($branchId);
            $row      = get_donation($branchId, $donationId);
        }
    }

    if (!$row) {
        flash('danger', 'Donation not found or not accessible.');
        header('Location: donations.php'); exit;
    }

    $kindItems = get_kind_items((int)$donationId);    

    $hasKindPrefill = count($kindItems) > 0;

    $data = array_merge($data, [
        'donor_id'        => $row['donor_id'],
        'donor_name'      => $row['donor_name'] ?? '',
        'phone'           => $row['phone'] ?? '',
        'pan'             => '',
        'address'         => $row['address'] ?? '',
        'rm_user_id'      => $row['rm_user_id'] ?? '',
        'receipt_no'      => $row['receipt_no'] ?? '',
        'receipt_date'    => sql_to_dmy($row['receipt_date']) ?? date('d-m-Y'),
        'donation_amount' => (string)$row['donation_amount'],
        'payment_mode_id' => $row['payment_mode_id'] ?? '',
        'mode'            => $row['mode'] ?? '',
        'campaign_id'     => $row['campaign_id'] ?? '',
        'notes'           => $row['notes'] ?? '',
        'occasion_type'   => $row['occasion_type'] ?? '',
        'occasion_person' => $row['occasion_person'] ?? '',
        'occasion_date'   => $row['occasion_date'] ?? '',
        'occasion_notes'  => $row['occasion_notes'] ?? '',
    ]);

    $data['kind_item_name']  = array_map(fn($r) => (string)$r['item_name'],  $kindItems);
    $data['kind_item_unit']  = array_map(fn($r) => (string)($r['unit'] ?? ''), $kindItems);
    $data['kind_item_qty']   = array_map(fn($r) => (string)$r['quantity'],   $kindItems);
    $data['kind_item_value'] = array_map(fn($r) => $r['est_value'] !== null ? (string)$r['est_value'] : '', $kindItems);
    $data['kind_item_notes'] = array_map(fn($r) => (string)($r['notes'] ?? ''), $kindItems);        
}

$ro  = ($mode === 'view') ? ' readonly' : '';
$dis = ($mode === 'view') ? ' disabled' : '';

/* ---------- POST (blocked in view) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($mode === 'view') {
        http_response_code(400);
        $errors[] = 'View mode; cannot submit.';
    } else {
        try {
            // If adding and user has multiple branches, honor posted branch
            if ($mode === 'add' && count($myBranchIds) > 1) {
                $postedBranchId = (int)($_POST['branch_id'] ?? 0);
                if ($postedBranchId <= 0) {
                    throw new RuntimeException('Please select a branch.');
                }
                $branchId = $postedBranchId; // used below in create_donation()
            }

            $data = array_merge($data, [
                'donor_id'        => $_POST['donor_id'] ?? '',
                'donor_name'      => required($_POST['donor_name'] ?? ''),
                'phone'           => $_POST['phone'] ?? '',
                'pan'             => $_POST['pan'] ?? '',
                'address'         => required($_POST['address'] ?? ''),
                'rm_user_id'      => $_POST['rm_user_id'] ?? '',
                'receipt_date'    => required($_POST['receipt_date'] ?? ''),
                'donation_amount' => required($_POST['donation_amount'] ?? ''),
                'payment_mode_id' => $_POST['payment_mode_id'] ?? '',
                'campaign_id'     => required($_POST['campaign_id'] ?? ''),
                'notes'           => $_POST['notes'] ?? '',
                'occasion_type'   => $_POST['occasion_type']   ?? '',
                'occasion_person' => $_POST['occasion_person'] ?? '',
                'occasion_date'   => $_POST['occasion_date']   ?? '',
                'occasion_notes'  => $_POST['occasion_notes']  ?? '',
                'aadhaar_number'  => $_POST['aadhaar_number']  ?? '',
                'kind_item_name'  => $_POST['kind_item_name']  ?? [],
                'kind_item_unit'  => $_POST['kind_item_unit']  ?? [],
                'kind_item_qty'   => $_POST['kind_item_qty']   ?? [],
                'kind_item_value' => $_POST['kind_item_value'] ?? [],
                'kind_item_notes' => $_POST['kind_item_notes'] ?? [],
            ]);

            if ($mode === 'add') {
                $newId = create_donation($branchId, $userId, $data);
                flash('success', 'Donation saved.');
                header('Location: donations.php'); exit;
            } else {
                update_donation($branchId, $donationId, $data);
                flash('success', 'Donation updated.');
                header('Location: donations.php'); exit;
            }
        } catch (Throwable $e) {
            $errors[] = 'Please check the form: ' . $e->getMessage();
        }
    }
}

/* ---------- Lookups ---------- */
$rms       = get_rm_users_by_org($orgId, $mode==='edit' ? (int)$data['rm_user_id'] : null);
$modes     = get_payment_modes();
// Campaigns: if we have a concrete branch, prefer branch-first ordering; else org-wide list
if ($branchId > 0) {
    $campaigns = get_campaigns($branchId);
} else {
    // You can implement get_campaigns_by_org($orgId) as shared earlier; until then, safest is no campaigns or a simple org-wide query.
    if (function_exists('get_campaigns_by_org')) {
        $campaigns = get_campaigns_by_org($orgId);
    } else {
        // Minimal org-wide fallback:
        $st = $pdo->prepare("
            SELECT c.campaign_id, c.campaign_name, c.branch_id
            FROM campaigns c
            WHERE c.organization_id = ?
              AND (c.is_active = 1 OR c.is_active IS NULL)
            ORDER BY CASE WHEN c.branch_id IS NULL THEN 1 ELSE 0 END, c.campaign_name
        ");
        $st->execute([$orgId]);
        $campaigns = $st->fetchAll(PDO::FETCH_ASSOC);
    }
}

$csrf      = csrf_token();
$active    = 'donations';
$ro        = ($mode === 'view') ? ' readonly' : '';
$dis       = ($mode === 'view') ? ' disabled' : '';

$modeText = ($mode === 'add') ? 'Add' : (($mode === 'view') ? 'View' : 'Edit');

$canCreateMode     = user_can('paymentmode.create');
$canCreateCampaign = user_can('campaign.create');

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?= $modeText ?> Donation</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <base href="/public/">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="stylesheet" href="assets/app.css">
  <style>.label-req:after{content:" *";color:#dc3545}.kbd-btn{white-space:nowrap}</style>
</head>
<body>
    <?php include __DIR__ . '/partials/sidebar.php'; ?>
<main class="content">
  <?php include __DIR__ . '/partials/topbar.php'; ?>

  <div class="container-fluid py-1">
    <h1 class="h4 mb-3"><?= $modeText ?> Donation</h1>

    <?php foreach (take_flashes() as $f): ?>
      <div class="alert alert-<?= h($f['type']) ?>"><?= h($f['msg']) ?></div>
    <?php endforeach; ?>
    <?php if ($errors): ?>
      <div class="alert alert-danger"><?php foreach($errors as $e){ echo '<div>'.h($e).'</div>'; }?></div>
    <?php endif; ?>

    <form method="post" autocomplete="off" class="form-friendly form-compact needs-validation">
      <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">
      <input type="hidden" name="donor_id" id="donor_id" value="<?= h((string)$data['donor_id']) ?>">
      <input type="hidden" name="organization_id" value="<?= (int)current_user()['organization_id'] ?>">
     
      <div class="row">
        <!-- Left column -->
        <div class="col-lg-6">

          <!--  <div class="card shadow-sm mb-2">-->
          <!--  <div class="card-header bg-light fw-semibold">Locate Donor</div>-->
          <!--  <div class="card-body">-->
          <!--    <div class="input-group">-->
          <!--      <input type="text" id="locate_query" class="form-control" placeholder="Enter Phone or PAN or Name">-->
          <!--      <button class="btn btn-outline-primary kbd-btn" type="button" id="btnLocate"><i class="bi bi-search"></i> Locate</button>-->
          <!--      <button class="btn btn-outline-secondary kbd-btn" type="button" id="btnClearLocate"><i class="bi bi-x-circle"></i> Clear</button>-->
          <!--    </div>-->
          <!--    <div class="form-text">Search existing donors by Phone, PAN, or Name.</div>-->
          <!--    <div id="donor_locate_hint" class="small mt-1"></div>-->
          <!--  </div>-->
          <!--</div>-->

          <?php if ($mode === 'add' && count($myBranchIds) > 1): ?>
            <div class="mb-2">
              <label class="form-label">Branch</label>
              <select class="form-select" name="branch_id" required>
                <option value="">— Select branch —</option>
                <?php foreach ($myBranches as $b): ?>
                  <option value="<?= (int)$b['branch_id'] ?>" <?= ((int)$b['branch_id'] === (int)$branchId ? 'selected' : '') ?>>
                    <?= h($b['branch_name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php else: ?>
            <!-- Single-branch user or edit/view: carry branch silently -->
            <input type="hidden" name="branch_id" value="<?= (int)$branchId ?>">
          <?php endif; ?>
          <?php include __DIR__ . '/partials/donor_fields.php'; ?>
        </div>

        <!-- Right column -->
        <div class="col-lg-6">
          <div class="card shadow-sm border-success">
            <div class="card-header bg-light fw-semibold">Donation Information</div>
            <div class="card-body">
              <div class="row g-2">
                <div class="col-md-7">
                  <label class="form-label">Receipt No</label>
                  <input class="form-control" value="<?= h($data['receipt_no']) ?>" disabled>
                </div>
                <div class="col-md-5">
                  <label class="form-label label-req">Receipt Date</label>
                  <input
                    type="date"
                    class="form-control"
                    name="receipt_date"
                    id="receipt_date"
                    value="<?= h(date('Y-m-d', strtotime(str_replace('/', '-', $data['receipt_date'])))) ?>"
                    required<?= $ro ?>>                  
                </div>
              </div>

              <div class="row g-2 mt-1">
                <div class="col-md-7">
<label class="form-label label-req">Amount</label>
<!-- max allows up to ₹1,000,000,000 (100 crore) -->
<input
  class="form-control"
  type="number"
  step="0.01"
  min="0"
  max="1000000000"
  name="donation_amount"
  id="donation_amount"
  value="<?= h($data['donation_amount']) ?>"
  required<?= $ro ?>
  oninput="validateAmount()">
<div class="invalid-feedback" id="amount_err"></div>

              </div>
                <div class="col-md-5">
                  <label class="form-label label-req">Payment Mode</label>
                  <div class="input-group">
                    <select class="form-select" name="payment_mode_id" id="payment_mode_id" required<?= $dis ?>>
                      <option value="">Select</option>
                      <?php foreach ($modes as $m): ?>
                        <option value="<?= (int)$m['payment_mode_id'] ?>"
                          <?= ((string)$data['payment_mode_id'] === (string)$m['payment_mode_id']) ? 'selected' : '' ?>>
                          <?= h($m['payment_mode_name']) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                    <!-- TEMP DEBUG BADGE (remove later) -->
						<?php if (!$canCreateMode): ?>
						  <span class="badge bg-danger align-self-center ms-2">NO payment_mode.create</span>
						<?php endif; ?>
                      <button class="btn btn-outline-secondary" type="button" id="btnQuickAddMode" data-bs-toggle="modal" data-bs-target="#quickAddModeModal">
                        <i class="bi bi-plus-lg"></i>
                      </button>
                  </div>
                </div>
              </div>

              <!-- Kind: repeater for add/edit, table for view -->
              <?php if ($mode !== 'view'): ?>
<div id="kindItemsWrap" class="mt-2 d-none">
  <div class="d-flex justify-content-between align-items-center">
    <label class="form-label m-0">Kind Items</label>
    <button type="button" class="btn btn-sm btn-outline-primary" id="addKindItem">Add Item</button>
  </div>

  <div id="kindItemsList" class="mt-2">
    <?php
    $names  = $data['kind_item_name']  ?? [];
    $units  = $data['kind_item_unit']  ?? [];
    $qtys   = $data['kind_item_qty']   ?? [];
    $vals   = $data['kind_item_value'] ?? [];
    $notesA = $data['kind_item_notes'] ?? [];

    for ($i = 0, $n = max(count($names), count($units), count($qtys), count($vals), count($notesA)); $i < $n; $i++):
      $nm = $names[$i]  ?? '';
      $un = $units[$i]  ?? '';
      $qt = $qtys[$i]   ?? '';
      $vl = $vals[$i]   ?? '';
      $nt = $notesA[$i] ?? '';
    ?>
      <div class="row g-2 align-items-end kind-row border rounded p-2 mb-2">
        <div class="col-md-4">
          <label class="form-label">Item</label>
          <input class="form-control" name="kind_item_name[]" value="<?= h($nm) ?>" required <?= $ro ?>>
        </div>
        <div class="col-md-2">
          <label class="form-label">Unit</label>
          <input class="form-control" name="kind_item_unit[]" value="<?= h($un) ?>" placeholder="kg/pcs" <?= $ro ?>>
        </div>
        <div class="col-md-2">
          <label class="form-label">Qty</label>
          <input class="form-control" type="number" step="0.01" min="0" name="kind_item_qty[]" value="<?= h($qt) ?>" required <?= $ro ?>>
        </div>
        <div class="col-md-2">
          <label class="form-label">Est. Value (₹)</label>
          <input class="form-control" type="number" step="0.01" min="0" name="kind_item_value[]" value="<?= h($vl) ?>" <?= $ro ?>>
        </div>
        <div class="col-md-2">
          <button type="button" class="btn btn-outline-danger w-100 removeKindItem" <?= $dis ?>>Remove</button>
        </div>
        <div class="col-12">
          <label class="form-label">Notes</label>
          <input class="form-control" name="kind_item_notes[]" value="<?= h($nt) ?>" placeholder="optional" <?= $ro ?>>
        </div>
      </div>
    <?php endfor; ?>
  </div>
  <template id="kindItemRowTpl">
    <div class="row g-2 align-items-end kind-row border rounded p-2 mb-2">
      <div class="col-md-4">
        <label class="form-label">Item</label>
        <input class="form-control" name="kind_item_name[]" required <?= $ro ?>>
      </div>
      <div class="col-md-2">
        <label class="form-label">Unit</label>
        <input class="form-control" name="kind_item_unit[]" placeholder="kg/pcs" <?= $ro ?>>
      </div>
      <div class="col-md-2">
        <label class="form-label">Qty</label>
        <input class="form-control" type="number" step="0.01" min="0" name="kind_item_qty[]" value="1" required <?= $ro ?>>
      </div>
      <div class="col-md-2">
        <label class="form-label">Est. Value (₹)</label>
        <input class="form-control" type="number" step="0.01" min="0" name="kind_item_value[]" <?= $ro ?>>
      </div>
      <div class="col-md-2">
        <button type="button" class="btn btn-outline-danger w-100 removeKindItem" <?= $dis ?>>Remove</button>
      </div>
      <div class="col-12">
        <label class="form-label">Notes</label>
        <input class="form-control" name="kind_item_notes[]" placeholder="optional" <?= $ro ?>>
      </div>
    </div>
  </template>

  <div class="form-text">Amount is fixed to ₹0.00 for in-kind donations.</div>
</div>

                <?php else: ?>
                <?php if (!empty($kindItems)): ?>
                  <div class="mt-2">
                    <label class="form-label">Kind Items</label>
                    <div class="table-responsive">
                      <table class="table table-sm table-bordered">
                        <thead><tr>
                          <th>Item</th><th>Unit</th><th class="text-end">Qty</th><th class="text-end">Est. Value (₹)</th><th>Notes</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($kindItems as $ki): ?>
                          <tr>
                            <td><?= h($ki['item_name']) ?></td>
                            <td><?= h($ki['unit'] ?? '') ?></td>
                            <td class="text-end"><?= h((string)$ki['quantity']) ?></td>
                            <td class="text-end"><?= $ki['est_value'] !== null ? h(number_format((float)$ki['est_value'], 2)) : '' ?></td>
                            <td><?= h($ki['notes'] ?? '') ?></td>
                          </tr>
                        <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  </div>
                <?php endif; ?>
              <?php endif; ?>
              <div class="row g-2 mt-1">
                <div class="col-md-6">
                  <label class="form-label label-req">Campaign</label>
                  <div class="input-group">
                    <select class="form-select" name="campaign_id" id="campaign_id" required<?= $dis ?>>
                      <option value="">— Choose Campaign —</option>
                      <?php foreach($campaigns as $c): ?>
                        <option value="<?= (int)$c['campaign_id'] ?>" <?= (string)$c['campaign_id']===(string)$data['campaign_id']?'selected':'' ?>>
                          <?= h($c['campaign_name']) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                        <?php if (!$canCreateCampaign): ?>
      <span class="badge bg-danger align-self-center ms-2">NO campaign.create</span>
    <?php endif; ?>

                      <button class="btn btn-outline-secondary" type="button" id="btnQuickAddCampaign" data-bs-toggle="modal" data-bs-target="#quickAddCampaignModal">
                        <i class="bi bi-plus-lg"></i>
                      </button>
                  </div>
                </div>
                <div class="col-md-6">
                  <label class="form-label">Notes</label>
                  <textarea class="form-control" name="notes" id="notes" rows="3"<?= $ro ?>><?= h($data['notes']) ?></textarea>
                </div>
              </div>

              <div class="mt-2 border rounded p-2">
                <div class="row g-2">
                  <div class="col-md-4">
                    <label class="form-label">Occasion</label>
                    <?php $occTypes=['','Birthday','Wedding Anniversary','Death Anniversary','Birth of Child','Festival','Other']; ?>
                    <select class="form-select" name="occasion_type"<?= $dis ?>>
                      <?php foreach($occTypes as $t): ?>
                        <option value="<?= h($t) ?>" <?= (($data['occasion_type']??'')===$t?'selected':'') ?>>
                          <?= $t===''?'(None)':h($t) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-md-4">
                    <label class="form-label">Person</label>
                    <input class="form-control" name="occasion_person" value="<?= h($data['occasion_person']??'') ?>"<?= $ro ?>>
                  </div>
                  <div class="col-md-4">
                    <label class="form-label">Occasion Date</label>
                    <input type="date" class="form-control" name="occasion_date" value="<?= h($data['occasion_date']??'') ?>"<?= $ro ?>>
                  </div>
                  <div class="col-12">
                    <!-- Occasion Notes -->
                    <label class="form-label">Occasion Notes</label>
                    <textarea class="form-control" name="occasion_notes" id="occasion_notes" rows="2" <?= $ro ?>><?= h($data['occasion_notes']??'') ?></textarea>
                  </div>
                </div>
              </div>

            </div>
          </div>
        </div>
      </div><!--/row-->

      <div class="form-actions-sticky d-flex justify-content-end gap-2 mt-3">
        <a class="btn btn-outline-secondary" href="donors.php">Back</a>
        <?php if ($mode === 'view'): ?>
          <a class="btn btn-primary" href="donations_print.php?id=<?= (int)$donationId ?>" target="_blank" rel="noopener">Print Receipt</a>
        <?php else: ?>
          <a class="btn btn-outline-secondary" href="donors.php">Cancel</a>
          <button class="btn btn-success"><?= $mode==='add' ? 'Save Donation' : 'Update Donation' ?></button>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <!-- Existing modals (RM/Campaign/Mode) unchanged; keep them if you use them -->
  <!-- ... -->
<!-- Donor Picker Modal -->
<div class="modal fade"
     id="donorPickerModal"
     tabindex="-1"
     aria-hidden="true"
     data-bs-backdrop="static" 
     data-bs-keyboard="false"> 
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content shadow">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title">Locate Donor</h5>
        <button type="button" class="btn-close btn-close-white" 
                data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <!-- 2) perfectly aligned input + button -->
        <div class="row g-2 align-items-end mb-2">
          <div class="col-sm-8">
            <label class="form-label small mb-1" for="dp_search">Search (Name / phone / PAN / Aadhaar)</label>
            <input type="text" class="form-control" id="dp_search" placeholder="Enter Name / phone / PAN / Aadhaar…">
          </div>
          <div class="col-sm-4">
            <!-- keep a tiny label space so heights match on all breakpoints -->
            <label class="form-label small mb-1 d-none d-sm-block">&nbsp;</label>
            <button class="btn btn-outline-secondary w-100" id="dp_refresh" type="button">
              <span class="me-1" aria-hidden="true">🔍</span> Search
            </button>
          </div>
        </div>

        <div id="dp_status" class="small text-muted mb-2"></div>

        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th style="width:48px;">#</th>
                <th>Donor</th>
                <th>Phone</th>
                <th>PAN</th>
                <th>Aadhaar</th>
                <th style="width:110px;" class="text-end">Action</th>
              </tr>
            </thead>
            <tbody id="dp_tbody">
              <tr><td colspan="6" class="text-center py-4">Type above to search…</td></tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer justify-content-between">
        <div class="d-flex gap-2">
          <button class="btn btn-outline-secondary btn-sm" id="dp_prev" type="button" disabled>Prev</button>
          <button class="btn btn-outline-secondary btn-sm" id="dp_next" type="button" disabled>Next</button>
          <span class="small text-muted" id="dp_page_hint"></span>
        </div>
        <button class="btn btn-secondary" data-bs-dismiss="modal" type="button">Close</button>
      </div>
    </div>
  </div>
</div>
<!-- Quick Add RM -->
<div class="modal fade" id="quickAddRmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="quickAddRmForm">
      <div class="modal-header"><h5 class="modal-title">Add Regional Manager</h5>
        <button class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-2">
          <label class="form-label">Name</label>
          <input class="form-control" name="name" required>
        </div>
        <div class="mb-2">
          <label class="form-label">Phone</label>
          <input class="form-control" name="phone">
        </div>
        <div class="mb-2">
          <label class="form-label">Email</label>
          <input type="email" class="form-control" name="email">
        </div>
        <div class="mb-2">
          <label class="form-label">Password</label>
          <input type="password" class="form-control" name="password" required>
        </div>
        <div class="form-check mt-2">
          <input class="form-check-input" type="checkbox" id="rmAssignMyBranches" name="assign_to_my_branches" value="1" checked>
          <label class="form-check-label" for="rmAssignMyBranches">
            Assign this RM to my branch(es) now
          </label>
        </div>        
        <div class="form-text small">Role will be set to RM (2). User will be active. Assigned to your organization; you can bind branches later if needed.</div>
      </div>
      <div class="modal-footer">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf) ?>">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>
<!-- Quick Add Campaign -->
<!-- Quick Add Campaign -->
<div class="modal fade" id="quickAddCampaignModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="quickAddCampaignForm">
      <div class="modal-header">
        <h5 class="modal-title">Add Campaign</h5>
        <!-- ensure this is not treated as submit -->
        <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <div class="mb-2">
          <label class="form-label">Campaign Name</label>
          <input class="form-control" name="campaign_name" required>
        </div>

        <div class="mb-2">
          <label class="form-label">Branch Scope</label>
          <select class="form-select" name="branch_id">
            <option value="">Organization-wide</option>
            <?php if ((int)$branchId > 0 && !empty($ctx['branch_name'])): ?>
              <option value="<?= (int)$branchId ?>"><?= h($ctx['branch_name']) ?></option>
            <?php endif; ?>
          </select>
        </div>

        <div class="form-text small">
          If you leave Branch blank, campaign applies to all branches under your organization.
        </div>
      </div>

      <div class="modal-footer">
        <input type="hidden" name="csrf_token" value="<?= h((string)$csrf) ?>">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>
<!-- Quick Add Payment Mode -->
<div class="modal fade" id="quickAddModeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="quickAddModeForm">
      <div class="modal-header"><h5 class="modal-title">Add Payment Mode</h5>
        <button class="btn-close" data-bs-dismiss="modal" type="button"></button></div>
      <div class="modal-body">
        <div class="mb-2">
          <label class="form-label">Payment Mode Name</label>
          <input class="form-control" name="payment_mode_name" required>
        </div>
        <div class="form-text small">Demo only; will add option locally.</div>
      </div>
      <div class="modal-footer">
																	   
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>

	   

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/app.js"></script>
<script src="assets/donations.js"></script>
<script>
/* ---- Explicit modal openers (defensive) ---- */
(function wire(btnId, modalId){
  const btn = document.getElementById(btnId);
  const el  = document.getElementById(modalId);
  if (!btn || !el) return;
  const modal = bootstrap.Modal.getOrCreateInstance(el);
  btn.addEventListener('click', (e) => {
    e.preventDefault(); e.stopPropagation();
    btn.removeAttribute('disabled'); btn.setAttribute('aria-disabled','false');
    btn.style.pointerEvents='auto';
    modal.show();
  }, { capture:true });
})('btnQuickAddMode','quickAddModeModal');
(function wire(btnId, modalId){
  const btn = document.getElementById(btnId);
  const el  = document.getElementById(modalId);
  if (!btn || !el) return;
  const modal = bootstrap.Modal.getOrCreateInstance(el);
  btn.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); modal.show(); }, { capture:true });
})('btnQuickAddCampaign','quickAddCampaignModal');
(function wire(btnId, modalId){
  const btn = document.getElementById(btnId);
  const el  = document.getElementById(modalId);
  if (!btn || !el) return;
  const modal = bootstrap.Modal.getOrCreateInstance(el);
  btn.addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); modal.show(); }, { capture:true });
})('btnQuickAddRM','quickAddRmModal');

/* ---- Mock “Save” handlers: add option to select and close modal ---- */
(function(){
  function addOption(select, value, label) {
    const opt = document.createElement('option');
    opt.value = String(value || label);
    opt.textContent = label;
    select.appendChild(opt);
    select.value = opt.value;
  }

  // Payment Mode
  const modeForm  = document.getElementById('quickAddModeForm');
  const modeModal = document.getElementById('quickAddModeModal');
  modeForm?.addEventListener('submit', (e) => {
    e.preventDefault();
    const name = new FormData(modeForm).get('payment_mode_name')?.toString().trim();
    if (!name) return;
    addOption(document.getElementById('payment_mode_id'), 0, name);
    bootstrap.Modal.getOrCreateInstance(modeModal).hide();
    modeForm.reset();
  });

  // Campaign
  const campForm  = document.getElementById('quickAddCampaignForm');
  const campModal = document.getElementById('quickAddCampaignModal');
  campForm?.addEventListener('submit', (e) => {
    e.preventDefault();
    const name = new FormData(campForm).get('campaign_name')?.toString().trim();
    if (!name) return;
    addOption(document.getElementById('campaign_id'), 0, name);
    bootstrap.Modal.getOrCreateInstance(campModal).hide();
    campForm.reset();
  });

  // RM
  const rmForm  = document.getElementById('quickAddRmForm');
  const rmModal = document.getElementById('quickAddRmModal');
  rmForm?.addEventListener('submit', (e) => {
    e.preventDefault();
    const fd = new FormData(rmForm);
    const name = (fd.get('name')||'').toString().trim();
    if (!name) return;
    addOption(document.getElementById('rm_user_id'), 0, name);
    bootstrap.Modal.getOrCreateInstance(rmModal).hide();
    rmForm.reset();
  });
})();

/* ---- Tiny Kind toggle demo ---- */
(function(){
  const KIND_NAME = 'kind';
  const pm   = document.getElementById('payment_mode_id');
  const amt  = document.getElementById('donation_amount');
  const wrap = document.getElementById('kindItemsWrap');
  const list = document.getElementById('kindItemsList');
  const tpl  = document.getElementById('kindItemRowTpl');
  const add  = document.getElementById('addKindItem');

  function isKind(){
    const opt = pm?.options[pm.selectedIndex];
    return (opt?.textContent || '').trim().toLowerCase() === KIND_NAME;
  }
  function addRow(){ list.appendChild(tpl.content.cloneNode(true)); }
  function setKind(on){
    if (!amt || !wrap) return;
    if (on){
      amt.value = '0.00'; amt.setAttribute('readonly','readonly');
      wrap.classList.remove('d-none');
      if (!list.querySelector('.kind-row')) addRow();
    }else{
      amt.removeAttribute('readonly'); wrap.classList.add('d-none');
    }
  }
  pm?.addEventListener('change', () => setKind(isKind()));
  add?.addEventListener('click', addRow);
  list?.addEventListener('click', (e) => {
    if (e.target.classList.contains('removeKindItem')) {
      e.target.closest('.kind-row')?.remove();
    }
  });
})();
</script>
<!-- ===== Validation helpers (Name/Phone/PAN/Aadhaar/Amount) ===== -->
<script>
function setInvalid(el, msgId, cond) {
  const msg = document.getElementById(msgId);
  if (cond) {
    el.classList.add('is-invalid');
    if (msg) msg.style.display = '';
  } else {
    el.classList.remove('is-invalid');
    if (msg) msg.style.display = 'none';
  }
}

// NOTE: safer pattern (hyphen at end; no escaped '/')
function validateDonorName(){
  const el = document.getElementById('donor_name');
  const ok = /^(?=.*[A-Za-z])[A-Za-z0-9 .,'&()/-]{2,150}$/.test((el?.value||'').trim());
  setInvalid(el, 'donor_name_err', !ok);
}
document.addEventListener('DOMContentLoaded', () => {
  document.getElementById('donor_name')?.addEventListener('input', validateDonorName);
});

function validatePhone(){
  const el = document.getElementById('phone');
  const ok = /^\+?\d{7,15}$/.test((el?.value||'').trim());
  setInvalid(el, 'phone_err', !ok);
}

function validatePAN(){
  const el = document.getElementById('pan');
  const v = (el?.value||'').trim();
  if (v==='') { setInvalid(el, 'pan_err', false); return; } // optional
  const ok = /^[A-Z]{5}[0-9]{4}[A-Z]$/.test(v);
  setInvalid(el, 'pan_err', !ok);
}

function aadhaarMaskAndValidate(el){
  let v = (el.value||'').replace(/\D+/g,'').slice(0,12);
  el.value = v.replace(/(\d{4})(\d{1,4})?(\d{1,4})?/, (_,a,b,c)=>[a,b,c].filter(Boolean).join(' '));
  const ok = v.length===12;
  setInvalid(el, 'aadhaar_err', v!=='' && !ok);
}

function validateAmount(){
  const amtEl = document.getElementById('donation_amount');
  const modeEl= document.getElementById('payment_mode_id');
  const isKind = modeEl && /(^|[^a-z])kind([^a-z]|$)/i.test(modeEl.options[modeEl.selectedIndex]?.text||'');
  const v = parseFloat(amtEl?.value);
  let err = '';
  if (!isFinite(v)) err = 'Please enter a valid amount.';
  else if (!isKind && v <= 0) err = 'Amount must be greater than 0 for non-Kind donations.';
  else if (v < 0) err = 'Amount cannot be negative.';
  else if (v > 1000000000) err = 'Amount is too large.';
  document.getElementById('amount_err').textContent = err;
  setInvalid(amtEl, 'amount_err', !!err);
}
document.getElementById('payment_mode_id')?.addEventListener('change', validateAmount);
</script>

																			
		
			
																
														
														 
														  
													   
													   
															
														 
								 
																			
								   
																					  
		
													 
			
																		   
									   
										   
										   
																 
   
																												   
																
								
			 
																										 
										   
			 
	 
							  
									 
		 
																																														
																			  
													  
													  
																										   
																											  
													 
	   
								  
					   
														
											   
			   
					   
																											
										   
	 
   
														
							
								
																							 
			 
	 
										  
											 
									
									  
								 
							   
								   
																							 
								   
														 
				  
										  
							 
							  
							
							
							 
																	  
								
									
									  
									   
								
												  
			 
			 
				
   
														  
										   
																
					
													  
										 
										  
											
									   
									   
	  
							   
				   
	 
													   
																									 
																									 
																					
																	  
													   
											 
													 
															  
																										  
	 
															
														 
								 
																			
								   
																					  
		
													 
			
																		   
									   
										   
										   
																 
   
																												   
																
								
			 
																										 
										   
			 
	 
							  
									 
		 
																																														
																			  
													  
													  
																										   
																											  
													 
	   
								  
					   
														
											   
			   
					   
																											
										   
	 
   
														
							
								
																							 
			 
	 
										  
											 
									
									  
								 
							   
								   
																							 
								   
														 
				  
										  
							 
							  
							
							
							 
																	  
								
									
									  
									   
								
												  
			 
			 
				
   
														  
										   
																
					
													  
										 
										  
											
									   
									   
	  
							   
				   
	 
													   
																									 
																									 
																					
																	  
													   
											 
													 
															  
																										  
	 
															
														 
								 

								   
																					  

													 

																		   
									   
										   
										   
																 
   
																												   

								
			 
																										 
										   
			 
	 
							  
									 
		 
																																														
																			  
													  
													  
																										   
																											  
													 
	   
								  
					   
														
											   
			   
					   
																											
										   
	 
   

							
								
																							 
			 
	 
										  
											 
									
									  
								 
							   
								   
																							 
								   

				  
										  
							 
							  
							
							
							 
																	  
								
									
									  
									   
								
												  
			 
			 
				
   

										   
																
					
													  
										 
										  
											
									   
									   
	  
							   
				   
	 

																									 
																									 
																					
																	  

											 
													 
															  
																										  
	 

														   
													  
															  
			 
									
									   
																									   
										 
				   
																		
	
	 
		 
<script>
document.getElementById('togglePan')?.addEventListener('click', function () {
  const el = document.getElementById('pan');
  if (!el) return;
  const isPwd = el.getAttribute('type') === 'password';
  el.setAttribute('type', isPwd ? 'text' : 'password');
  this.querySelector('i')?.classList.toggle('bi-eye');
  this.querySelector('i')?.classList.toggle('bi-eye-slash');
});
</script>
<script>
(function(){
  const csrf = "<?= htmlspecialchars($csrf) ?>";

  function addOption(select, value, label) {
    const opt = document.createElement('option');
    opt.value = String(value);
    opt.textContent = label;
    select.appendChild(opt);
    select.value = String(value);
  }

  async function readJsonSafe(res) {
    const text = await res.text();
    try {
      return JSON.parse(text);
    } catch (e) {
      console.error('Non-JSON response:', text);
      alert('Server returned an unexpected response. Please check console for details.');
      return null;
    }
  }

  // ----- RM -----
  const btnRM = document.getElementById('btnQuickAddRM');
  const rmModalEl = document.getElementById('quickAddRmModal');
  const rmForm = document.getElementById('quickAddRmForm');
  let rmModal   = rmModalEl   ? bootstrap.Modal.getOrCreateInstance(rmModalEl)   : null;

  // btnRM && btnRM.addEventListener('click', () => rmModal.show());
  rmForm && rmForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = rmForm.querySelector('button.btn-primary');
    btn.disabled = true;
    try {
      const fd = new FormData(rmForm);
      fd.set('csrf_token', csrf);
      const res = await fetch('api/quick_add_rm.php', { method:'POST', body: fd });
      const j = await readJsonSafe(res);
      if (!j) return; // stop if not JSON
      if (!j.ok) { alert(j.err || 'Failed'); return; }
      addOption(document.getElementById('rm_user_id'), j.id, j.name);
      rmModal.hide();
      rmForm.reset();
    } finally {
      btn.disabled = false;
    }
  });

  // ----- Campaign -----
  const btnCamp = document.getElementById('btnQuickAddCampaign');
  const campModalEl = document.getElementById('quickAddCampaignModal');
  const campForm = document.getElementById('quickAddCampaignForm');
  let campModal = campModalEl ? bootstrap.Modal.getOrCreateInstance(campModalEl) : null;

  campForm && campForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = campForm.querySelector('button.btn-primary'); // ← was rmForm
    btn.disabled = true;
    try {
      const fd = new FormData(campForm);
      fd.set('csrf_token', csrf);
      const res = await fetch('api/quick_add_campaign.php', { method:'POST', body: fd });
      const j = await readJsonSafe(res);
      if (!j) return;
      if (!j.ok) { alert(j.err || 'Failed'); return; }
      addOption(document.getElementById('campaign_id'), j.id, j.name);
      campModal.hide();
      campForm.reset();
    } finally {
      btn.disabled = false;
    }
  });

  // ----- Payment Mode -----
  const btnMode = document.getElementById('btnQuickAddMode');
  const modeModalEl = document.getElementById('quickAddModeModal');
  const modeForm = document.getElementById('quickAddModeForm');
  let modeModal = modeModalEl ? bootstrap.Modal.getOrCreateInstance(modeModalEl) : null;

  modeForm && modeForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = modeForm.querySelector('button.btn-primary'); // ← was rmForm
    btn.disabled = true;
    try {
      const fd = new FormData(modeForm);
      fd.set('csrf_token', csrf);
      const res = await fetch('api/quick_add_payment_mode.php', { method:'POST', body: fd });
      const j = await readJsonSafe(res);
      if (!j) return;
      if (!j.ok) { alert(j.err || 'Failed'); return; }
      addOption(document.getElementById('payment_mode_id'), j.id, j.name);
      modeModal.hide();
      modeForm.reset();
    } finally {
      btn.disabled = false;
    }
  });

})();
</script>
<script>
  // Safe defaults for this page
  window.KIND_PREFILL = <?= isset($hasKindPrefill) && $hasKindPrefill ? 'true' : 'false' ?>;
  window.CSRF = "<?= h($csrf) ?>";

  // Prevent double-submit
  document.querySelector('form')?.addEventListener('submit', function (e) {
    if (!e.submitter) return;
    e.submitter.disabled = true;
  });

  <?php if ($mode === 'view'): ?>
  // In view mode, ensure Kind JS doesn’t try to toggle inputs
  document.getElementById('payment_mode_id')?.setAttribute('disabled','disabled');
  <?php endif; ?>
</script>

</body>
</html>
