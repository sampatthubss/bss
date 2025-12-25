<?php
declare(strict_types=1);
ini_set('display_errors', '1'); 
ini_set('display_startup_errors', '1'); 
error_reporting(E_ALL);
require_once __DIR__ . '/../app/bootstrap.php';
require_login();

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/donors_service.php';
require_once __DIR__ . '/../app/rm_service.php';
require_once __DIR__ . '/../app/org_service.php';
require_once __DIR__ . '/../app/validation.php';
require_once __DIR__ . '/../app/flash.php';
require_once __DIR__ . '/../app/view.php';
require_once __DIR__ . '/../app/security.php';

$pdo         = db();
$currentUser = current_user($pdo);
$userId      = (int)($currentUser['user_id'] ?? 0);
$orgId       = (int)($currentUser['organization_id'] ?? 0);

$hasId  = isset($_GET['id']) && ctype_digit((string)$_GET['id']);
$isView = isset($_GET['view']) && $_GET['view'] === '1';
$mode   = $hasId ? ($isView ? 'view' : 'edit') : 'add';
$donorId = $hasId ? (int)$_GET['id'] : null;

if ($mode === 'add'  && !user_can('donor.create')) { flash('danger','You are not allowed to add donors.');  header('Location: donors.php'); exit; }
if ($mode === 'edit' && !user_can('donor.edit')) { flash('danger','You are not allowed to edit donors.'); header('Location: donors.php'); exit; }

$errors = [];
$data = [
  'donor_id'        => '',
  'donor_name'      => '',
  'phone'           => '',
  'pan'             => '',
  'address'         => '',
  'rm_user_id'      => '',
  'aadhaar_number'  => '',
];

if ($mode !== 'add') {
  $row = get_donor($pdo, $donorId, $orgId);
  if (!$row) { flash('danger', 'Donor not found or not accessible.'); header('Location: donors.php'); exit; }
  $data = array_merge($data, [
    'donor_id'        => $row['donor_id'],
    'donor_name'      => (string)($row['donor_name'] ?? ''),
    'phone'           => (string)($row['phone'] ?? ''),
    'address'         => (string)($row['donor_address'] ?? ''),
    'rm_user_id'      => (string)($row['rm_user_id'] ?? ''),
    'pan'             => '',
    'aadhaar_number'  => '',
  ]);
}

$csrf = csrf_token();
$ro   = ($mode === 'view') ? ' readonly' : '';
$dis  = ($mode === 'view') ? ' disabled' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if ($mode === 'view') {
    $errors[] = 'View mode; cannot submit.';
  } else {
    if (!csrf_validate($_POST['csrf'] ?? '')) {
      $errors[] = 'CSRF token invalid. Please refresh and try again.';
    }
    if (!$errors) {
      try {
        $data = array_merge($data, [
          'donor_name'     => required($_POST['donor_name'] ?? ''),
          'phone'          => $_POST['phone'] ?? '',
          'pan'            => $_POST['pan'] ?? '',
          'address'        => required($_POST['address'] ?? ''),
          'rm_user_id'     => $_POST['rm_user_id'] ?? '',
          'aadhaar_number' => $_POST['aadhaar_number'] ?? '',
        ]);

        if ($mode === 'add') {
          $newId = create_donor($pdo, $data, $orgId);
          flash('success', 'Donor saved.');
        } else {
          update_donor($pdo, $donorId, $data, $orgId);
          flash('success', 'Donor updated.');
        }
        header('Location: donors.php'); exit;
      } catch (Throwable $e) {
        $errors[] = 'Please check the form: ' . $e->getMessage();
      }
    }
  }
}

$rms      = get_rm_users_by_org($orgId, $mode==='edit' ? (int)$data['rm_user_id'] : null);
$active   = 'donors';
$modeText = ($mode === 'add') ? 'Add' : (($mode === 'view') ? 'View' : 'Edit');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?= $modeText ?> Donor</title>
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

    <h1 class="h4 mb-3"><?= $modeText ?> Donor</h1>
    <?php foreach (take_flashes() as $f): ?>
      <div class="alert alert-<?= h($f['type']) ?>"><?= h($f['msg']) ?></div>
    <?php endforeach; ?>
    <?php if ($errors): ?>
      <div class="alert alert-danger"><?php foreach($errors as $e){ echo '<div>'.h($e).'</div>'; }?></div>
    <?php endif; ?>

<form method="post" autocomplete="off" class="form-friendly form-compact needs-validation">
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
    <input type="hidden" name="donor_id" id="donor_id" value="<?= h((string)$data['donor_id']) ?>">
      <input type="hidden" name="organization_id" value="<?= (int)current_user()['organization_id'] ?>">
     
      <div class="row">
        <!-- Left column -->
        <div class="col-lg-12">
            <?php include __DIR__ . '/partials/donor_fields.php'; ?>
        </div>
      </div><!--/row-->

    <div class="form-actions-sticky d-flex justify-content-end gap-2 mt-3">
      <a class="btn btn-outline-secondary" href="donors.php">Back</a>
      <?php if ($mode === 'view'): ?>
        <a class="btn btn-outline-secondary" href="donors.php">Close</a>
      <?php else: ?>
        <a class="btn btn-outline-secondary" href="donors.php">Cancel</a>
        <button class="btn btn-success"><?= $mode==='add' ? 'Save Donor' : 'Update Donor' ?></button>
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

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/app.js"></script>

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

<script src="assets/donations.js"></script>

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

<!-- ===== Donor Picker modal controller (no nested <script> tags) ===== -->
<script>
(function(){
  const modalEl   = document.getElementById('donorPickerModal');
  const tbody     = document.getElementById('dp_tbody');
  const searchInp = document.getElementById('dp_search');
  const refreshBt = document.getElementById('dp_refresh');
  const prevBt    = document.getElementById('dp_prev');
  const nextBt    = document.getElementById('dp_next');
  const pageHint  = document.getElementById('dp_page_hint');
  const statusEl  = document.getElementById('dp_status');
  if (!modalEl || !tbody) return;

  // static backdrop + no ESC close
  const bsModal = new bootstrap.Modal(modalEl, { keyboard:false, backdrop:'static' });

  let onPick = null, q = '', page = 1, pageSize = 10;

  function setStatus(msg){ if(statusEl) statusEl.textContent = msg || ''; }
  function setPager(hasPrev, hasNext) {
    if (prevBt) prevBt.disabled = !hasPrev;
    if (nextBt) nextBt.disabled = !hasNext;
    if (pageHint) pageHint.textContent = q ? `Page ${page}` : '';
  }
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));

  async function fetchDonors() {
    if (!q) {
      tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4">Type above to search…</td></tr>';
      setPager(false,false); setStatus('');
      return;
    }
    setStatus('Searching…');
    const offset = (page-1)*pageSize;
    try {
      const url = `api/donors_search.php?q=${encodeURIComponent(q)}&limit=${pageSize}&offset=${offset}`;
      const r   = await fetch(url, { headers:{'Accept':'application/json'} });
      const ct  = r.headers.get('content-type') || '';
      if (!r.ok || !ct.includes('application/json')) {
        const t = await r.text().catch(()=>'(no body)'); console.error('Picker fetch failed', r.status, t);
        tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-danger">Search failed.</td></tr>';
        setPager(false,false); setStatus(''); return;
      }
      const rows = await r.json();
      renderRows(rows);
      setStatus(rows.length ? '' : 'No matches found.');
      setPager(page>1, rows.length===pageSize);
    } catch(e){
      console.error(e);
      tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-danger">Search failed.</td></tr>';
      setPager(false,false); setStatus('');
    }
  }

  function renderRows(rows){
    if (!rows || !rows.length) {
      tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4">No results.</td></tr>';
      return;
    }
    tbody.innerHTML = rows.map((d, i) => {
      const idx  = (page-1)*pageSize + i + 1;
      const id   = d.donor_id ?? '';
      const name = d.donor_name ?? '';
      const phone= d.phone ?? '';
      const pan  = d.pan ?? '';
      const addr = d.address ?? '';
      const rm   = (d.rm_user_id != null && d.rm_user_id !== '') ? String(d.rm_user_id) : '';
      const aad  = d.aadhaar || '';

      return `<tr>
        <td class="text-muted">${idx}</td>
        <td>${esc(name)}</td>
        <td>${esc(phone)}</td>
        <td>${esc(pan)}</td>
        <td>${esc(aad)}</td>
        <td class="text-end">
          <button type="button" class="btn btn-sm btn-primary dp-pick"
            data-id="${esc(id)}"
            data-name="${esc(name)}"
            data-phone="${esc(phone)}"
            data-address="${esc(addr)}"
            data-rm="${esc(rm)}"
            data-pan="${esc(pan)}">Select</button>
        </td>
      </tr>`;
    }).join('');
  }

  tbody.addEventListener('click', (ev) => {
    const btn = ev.target.closest('.dp-pick'); if (!btn) return;
    const picked = {
      donor_id:   parseInt(btn.dataset.id || '0', 10),
      donor_name: btn.dataset.name || '',
      phone:      btn.dataset.phone || '',
      address:    btn.dataset.address || '',
      rm_user_id: btn.dataset.rm || '',
      pan:        btn.dataset.pan || ''
    };
    if (onPick) onPick(picked);
    bsModal.hide();
  });

  searchInp?.addEventListener('input', () => { q = searchInp.value.trim(); page=1; fetchDonors(); });
  refreshBt?.addEventListener('click', () => { q = searchInp.value.trim(); page=1; fetchDonors(); });
  prevBt?.addEventListener('click', () => { if (page>1){ page--; fetchDonors(); }});
  nextBt?.addEventListener('click', () => { page++; fetchDonors(); });

  // Clears page-level hint when modal closes
  modalEl.addEventListener('hidden.bs.modal', () => {
    const hint = document.getElementById('donor_locate_hint');
    if (hint) { hint.textContent = ''; hint.classList.remove('text-danger','text-success','text-muted'); }
  });

  // Expose entrypoint; accepts initialQuery to auto-search
  window.pickDonor = function(callback, initialQuery){
    onPick = (typeof callback==='function') ? callback : null;
    page = 1;
    q = (initialQuery || '').trim();
    if (searchInp) searchInp.value = q;
    tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4">Type above to search…</td></tr>';
    setPager(false,false); setStatus('');
    bsModal.show();
    if (q) fetchDonors(); else setTimeout(()=> searchInp?.focus(), 150);
  };
})();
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

</body>
</html>

