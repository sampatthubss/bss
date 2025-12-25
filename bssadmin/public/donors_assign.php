<?php
declare(strict_types=1);
ini_set('display_errors', '1'); 
ini_set('display_startup_errors', '1'); 
error_reporting(E_ALL);
require_once __DIR__ . '/../app/bootstrap.php';
require_login();

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/rm_service.php';
require_once __DIR__ . '/../app/org_service.php';
require_once __DIR__ . '/../app/donations_service.php';
require_once __DIR__ . '/../app/config.php';
require_once __DIR__ . '/../app/view.php';

$pdo    = db();
$user   = current_user($pdo);
$orgId  = (int)$user['organization_id'];
$userId = (int)$user['user_id'];

// gate: Admins only (replace with your actual capability check)
if (!user_is_admin($user)) {
  http_response_code(403);
  echo "Forbidden";
  exit;
}

$csrf = csrf_token(); // your existing helper

$rms = get_rm_users_by_org($orgId);

// Filters (default empty; actual data loads via AJAX using same query logic as donors.php)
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
    <h1 class="h4 mb-0">Bulk Assign / Reassign Donors</h1>
    <div class="ms-auto">
      <a href="donors.php" class="btn btn-outline-secondary">Back to Donors</a>
    </div>
  </div>

  <div class="alert alert-info small">
    You can select donors across pages using <strong>Select all results</strong>. Scope is limited to donors you can access (by branch/assignment).
  </div>

  <form id="filterForm" class="row g-2 mb-3">
    <div class="col-md-4">
      <input type="text" name="q" class="form-control" placeholder="Search name / phone / PAN">
    </div>
    <div class="col-md-3">
      <select name="current_rm_user_id" class="form-select">
        <option value="">All RMs</option>
        <?php foreach ($rms as $rm): ?>
          <option value="<?= (int)$rm['user_id'] ?>">
            <?= htmlspecialchars($rm['full_name'] ?? ($rm['name'] ?? ('#'.$rm['user_id']))) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3 d-flex align-items-center">
      <div class="form-check">
        <input class="form-check-input" type="checkbox" name="only_unassigned" value="1" id="onlyUn">
        <label class="form-check-label" for="onlyUn">Only unassigned</label>
      </div>
    </div>
    <div class="col-md-2 text-end">
      <button class="btn btn-outline-secondary" type="submit">Apply</button>
    </div>
  </form>

  <div class="mb-2 d-none" id="selectAllBanner">
    <div class="alert alert-secondary py-2 px-3">
      <span id="selectAllText">Selected X donors on this page.</span>
      <button class="btn btn-sm btn-link" id="selectAllResults">Select all results</button>
      <button class="btn btn-sm btn-link" id="clearAllSelections">Clear</button>
    </div>
  </div>
  <div id="resultCount" class="mb-2 small text-muted"></div>
  <div class="table-responsive">
    <table class="table table-sm align-middle" id="donorTable">
      <thead>
        <tr>
          <th style="width:32px;"><input type="checkbox" id="checkAll"></th>
          <th>ID</th><th>Donor</th><th>Phone</th><th>PAN</th><th>Current RM</th>
        </tr>
      </thead>
      <tbody>
        <tr><td colspan="6" class="text-muted text-center py-4">Use filters and click Apply.</td></tr>
      </tbody>
    </table>
  </div>

  <div class="card mt-3">
    <div class="card-body">
      <div class="row g-2 align-items-end">
        <div class="col-md-3">
          <label class="form-label">Action</label>
          <select class="form-select" id="bulkAction">
            <option value="">Choose…</option>
            <option value="assign">Assign to RM</option>
            <option value="reassign">Reassign (from A → B)</option>
            <option value="clear">Clear RM</option>
          </select>
        </div>

        <div class="col-md-3 action-field d-none" data-action="assign reassign">
          <label class="form-label">Target RM</label>
          <select class="form-select" id="targetRm">
            <option value="">Select RM…</option>
            <?php foreach ($rms as $rm): ?>
            <option value="<?= (int)$rm['user_id'] ?>">
              <?= htmlspecialchars($rm['full_name'] ?? ($rm['name'] ?? ('#'.$rm['user_id']))) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-md-3 action-field d-none" data-action="reassign">
          <label class="form-label">From RM</label>
          <select class="form-select" id="fromRm">
            <option value="">Select RM…</option>
            <?php foreach ($rms as $rm): ?>
            <option value="<?= (int)$rm['user_id'] ?>">
              <?= htmlspecialchars($rm['full_name'] ?? ($rm['name'] ?? ('#'.$rm['user_id']))) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-md-3">
          <label class="form-label">Reason (optional)</label>
          <input type="text" class="form-control" id="reason" maxlength="200">
        </div>

        <div class="col-md-12 text-end mt-2">
          <button class="btn btn-primary" id="doBulk" disabled>Run</button>
        </div>
      </div>
    </div>
  </div>

    <?php include __DIR__ . '/partials/footer.php'; ?>
</div>
</main>

<!-- Scripts (match dashboard.php) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>

<script src="assets/app.js"></script>

<script>
const CSRF = <?= json_encode($csrf) ?>;
let lastTotal = 0;

const tableBody = document.querySelector('#donorTable tbody');
const filterForm = document.getElementById('filterForm');
const checkAll   = document.getElementById('checkAll');
const banner     = document.getElementById('selectAllBanner');
const bannerText = document.getElementById('selectAllText');
const btnSelectAllResults = document.getElementById('selectAllResults');
const btnClearSel = document.getElementById('clearAllSelections');

const bulkAction = document.getElementById('bulkAction');
const doBulk     = document.getElementById('doBulk');
const targetRm   = document.getElementById('targetRm');
const fromRm     = document.getElementById('fromRm');
const reason     = document.getElementById('reason');

let currentRows = []; // last fetched page
let selectedIds = new Set();
let selectAllAcross = false;
let lastFilter = {};

function updateActionFields(){
  document.querySelectorAll('.action-field').forEach(el=>{
    const acts = (el.dataset.action||'').split(/\s+/);
    if (acts.includes(bulkAction.value)) el.classList.remove('d-none');
    else el.classList.add('d-none');
  });
  doBulk.disabled = !bulkAction.value;
}
bulkAction.addEventListener('change', updateActionFields);
updateActionFields();

function renderRows(rows){
  currentRows = rows;
  if (!rows.length){
    tableBody.innerHTML = `<tr><td colspan="6" class="text-muted text-center py-4">No donors found.</td></tr>`;
    return;
  }
  tableBody.innerHTML = rows.map(r=>{
    const checked = selectAllAcross ? 'checked' : (selectedIds.has(r.donor_id)?'checked':'');
    return `<tr>
      <td><input type="checkbox" class="rowchk" data-id="${r.donor_id}" ${checked}></td>
      <td>${r.donor_id}</td>
      <td>${escapeHtml(r.donor_name||'')}</td>
      <td>${escapeHtml(r.phone||'')}</td>
      <td>${escapeHtml(r.pan||'')}</td>
      <td>${r.rm_name ? escapeHtml(r.rm_name) : '<span class="text-muted">Unassigned</span>'}</td>
    </tr>`;
  }).join('');
  bindRowChecks();
  refreshBanner();
}

function bindRowChecks(){
  document.querySelectorAll('.rowchk').forEach(chk=>{
    chk.addEventListener('change', ()=>{
      const id = parseInt(chk.dataset.id,10);
      if (chk.checked) selectedIds.add(id); else selectedIds.delete(id);
      selectAllAcross = false;
      refreshBanner();
    });
  });
}

checkAll.addEventListener('change', ()=>{
  if (checkAll.checked){
    currentRows.forEach(r=>selectedIds.add(r.donor_id));
  } else {
    currentRows.forEach(r=>selectedIds.delete(r.donor_id));
  }
  selectAllAcross = false;
  document.querySelectorAll('.rowchk').forEach(c=>c.checked = checkAll.checked);
  refreshBanner();
});

btnSelectAllResults.addEventListener('click', (e)=>{
  e.preventDefault();
  selectAllAcross = true;
  refreshBanner();
});
btnClearSel.addEventListener('click', (e)=>{
  e.preventDefault();
  selectedIds.clear(); selectAllAcross=false; checkAll.checked=false; refreshBanner();
});

function refreshBanner(){
  const pageSel = document.querySelectorAll('.rowchk:checked').length;
  const anySel  = pageSel>0 || selectAllAcross || selectedIds.size>0;
  banner.classList.toggle('d-none', !anySel);
  const text = selectAllAcross
   ? `All ${lastTotal} results matching the current filter are selected.`
   : `Selected ${pageSel} donors on this page.`;
  bannerText.textContent = text;
  doBulk.disabled = !anySel || !bulkAction.value || (bulkAction.value==='assign' && !targetRm.value)
                    || (bulkAction.value==='reassign' && (!targetRm.value || !fromRm.value));
}

filterForm.addEventListener('submit', async (e)=>{
  e.preventDefault();
  const fd = new FormData(filterForm);
  lastFilter = {
    q: (fd.get('q')||'').toString().trim(),
    only_unassigned: fd.get('only_unassigned') ? 1 : 0,
    current_rm_user_id: fd.get('current_rm_user_id') ? parseInt(fd.get('current_rm_user_id'),10) : null
  };
  // fetch page 1 data
  renderRows([]);
  tableBody.innerHTML = `<tr><td colspan="6" class="text-center py-4">Loading…</td></tr>`;
  try {
    const res = await fetch('api/donors_bulk.php?action=preview', {
      method:'POST',
      headers:{'Content-Type':'application/json','X-CSRF-Token':CSRF},
      body: JSON.stringify({ csrf: CSRF, filter: lastFilter, page:1, page_size:50 })
    });
    if (!res.ok) {
      const text = await res.text();
      throw new Error(`HTTP ${res.status} ${res.statusText}: ${text.slice(0,300)}`);
    }
    const json = await res.json();
    if (!json.ok) throw new Error(json.message || 'Error');
    lastTotal = Number(json.total || 0);
    document.getElementById('resultCount').textContent =
      `Found ${lastTotal} donors (showing ${ (json.rows||[]).length } on this page).`;
    renderRows(json.rows||[]);    
  } catch (err) {
    console.error(err);
    tableBody.innerHTML = `<tr><td colspan="6" class="text-danger text-center py-4">${escapeHtml(String(err))}</td></tr>`;
  }

  checkAll.checked=false;
});

document.getElementById('doBulk').addEventListener('click', async ()=>{
  const payload = {
    action: bulkAction.value,
    reason: reason.value || '',
    donor_ids: selectAllAcross ? [] : Array.from(selectedIds),
    select_all: selectAllAcross,
    filter: lastFilter
  };
  if (bulkAction.value==='assign' || bulkAction.value==='reassign') payload.target_rm_user_id = parseInt(targetRm.value||'0',10);
  if (bulkAction.value==='reassign') payload.from_rm_user_id = parseInt(fromRm.value||'0',10);

  doBulk.disabled = true; doBulk.textContent = 'Working…';
  const res = await fetch('api/donors_bulk.php', {
    method:'POST',
    headers:{'Content-Type':'application/json','X-CSRF-Token':CSRF},
    body: JSON.stringify({ csrf: CSRF, ...payload })
  });
  const json = await res.json().catch(()=>({ok:false,message:'Invalid JSON'}));
  doBulk.disabled = false; doBulk.textContent = 'Run';
  if (!json.ok){ alert(json.message||'Failed'); return; }
  alert(`Done. Changed: ${json.changed}, Skipped: ${json.skipped}`);
  // refresh table
  filterForm.dispatchEvent(new Event('submit'));
  // reset selection
  selectedIds.clear(); selectAllAcross=false; checkAll.checked=false; refreshBanner();
});

function escapeHtml(s){ return (s||'').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m])); }
</script>
</body>
</html>

