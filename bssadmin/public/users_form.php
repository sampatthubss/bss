<?php
// public/users_form.php
declare(strict_types=1);

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/flash.php';
require_once __DIR__ . '/../app/validation.php';
require_once __DIR__ . '/../app/view.php';          // h(), etc.
require_once __DIR__ . '/../app/config.php';
require_once __DIR__ . '/../lib/Permissions.php';
require_once __DIR__ . '/../app/policy_user.php';

require_login();

$pdo          = db();
$currentUser  = current_user($pdo);
$mode         = isset($_GET['id']) ? 'edit' : 'add';
$orgId        = (int)($currentUser['organization_id'] ?? 0);
$isSuper      = (($currentUser['role_name'] ?? '') === 'Superadmin');

// ---------- Role options helper ----------
function allowedTargetRoles(array $actor): array {
  if (($actor['role_name'] ?? '') === 'Superadmin') {
    // per your policy, Superadmin creates Admin only
    return ['Admin'];
  }
  if (($actor['role_name'] ?? '') === 'Admin') {
    return ['Regional Manager','Staff'];
  }
  return [];
}

// ---------- Load role & branch lists (scoped) ----------
$st = $pdo->query("SELECT role_id, role_name FROM roles ORDER BY role_id");
$allRoles = $st->fetchAll(PDO::FETCH_ASSOC);
$assignableRoleNames = allowedTargetRoles($currentUser);
$roles = array_values(array_filter($allRoles, fn($r) => in_array($r['role_name'], $assignableRoleNames, true)));

if ($isSuper) {
  $st = $pdo->prepare("SELECT branch_id, branch_name FROM branch WHERE organization_id=? AND is_active=1 ORDER BY branch_name");
  $st->execute([$orgId]);
  $visibleBranches = $st->fetchAll(PDO::FETCH_ASSOC);
} else {
  // Admin: only their assigned branches
  $st = $pdo->prepare("
    SELECT b.branch_id, b.branch_name
    FROM user_branch ub
    JOIN branch b ON b.branch_id = ub.branch_id
    WHERE ub.user_id = ? AND b.is_active=1 AND b.organization_id=?
    ORDER BY b.branch_name
  ");
  $st->execute([(int)$currentUser['user_id'], $orgId]);
  $visibleBranches = $st->fetchAll(PDO::FETCH_ASSOC);
}
$myBranchIds = array_map('intval', array_column($visibleBranches, 'branch_id'));

// Permissions catalog (for overrides UI)
$allPermissions = $pdo->query("SELECT perm_key, perm_desc FROM permissions ORDER BY perm_key")->fetchAll(PDO::FETCH_ASSOC);

// ---------- Target (edit) ----------
$targetUser = null;
if ($mode === 'edit') {
  $targetId = (int)($_GET['id'] ?? 0);
  if ($targetId <= 0) { http_response_code(400); exit('Bad Request'); }

  $st = $pdo->prepare("
    SELECT u.*, r.role_name
    FROM users u
    JOIN roles r ON r.role_id = u.role_id
    WHERE u.user_id = ? AND u.organization_id = ?
    LIMIT 1
  ");
  $st->execute([$targetId, $orgId]);
  $targetUser = $st->fetch(PDO::FETCH_ASSOC);
  if (!$targetUser) { http_response_code(404); exit('User not found'); }

  // Server-side authorization (centralized)
  if (!can_edit_user($pdo, $currentUser, [
    'user_id' => (int)$targetUser['user_id'],
    'organization_id' => (int)$targetUser['organization_id'],
    'role_name' => (string)$targetUser['role_name'],
  ])) {
    http_response_code(403); exit('Forbidden');
  }
} else {
  // Add: only creators allowed
  if (!can_add_user($pdo, $currentUser)) { http_response_code(403); exit('Forbidden'); }
}

// ---------- Current permissions for edit (for overrides UI) ----------
$userPerms = [];
if ($mode === 'edit') {
  $st = $pdo->prepare("
    SELECT p.perm_key
    FROM user_permission up
    JOIN permissions p ON p.permission_id = up.permission_id
    WHERE up.user_id = ? AND up.allow = 1
  ");
  $st->execute([(int)$targetUser['user_id']]);
  $userPerms = array_column($st->fetchAll(PDO::FETCH_ASSOC), 'perm_key');
}

// ---------- Form model ----------
$data = [
  'name' => '',
  'email' => '',
  'phone' => '',
  'address' => '',
  'role_id' => $roles ? (string)$roles[0]['role_id'] : '', // default to first assignable
  'is_user_active' => 1,
  'branches' => [],
  'avatar_url' => '',
];

if ($mode === 'edit') {
  $data = array_merge($data, [
    'name'         => (string)($targetUser['name'] ?? ''),
    'email'        => (string)($targetUser['email'] ?? ''),
    'phone'        => (string)($targetUser['phone'] ?? ''),
    'address'      => (string)($targetUser['address'] ?? ''),
    'role_id'      => (string)($targetUser['role_id'] ?? ''),
    'is_user_active'=> (int)($targetUser['is_user_active'] ?? 1),
    'avatar_url'   => (string)($targetUser['avatar_url'] ?? ''),
  ]);
  $st = $pdo->prepare("SELECT branch_id FROM user_branch WHERE user_id=? ORDER BY branch_id");
  $st->execute([(int)$targetUser['user_id']]);
  $data['branches'] = array_map('intval', array_column($st->fetchAll(PDO::FETCH_ASSOC), 'branch_id'));
} else {
  // Add: if Admin with exactly one branch, preselect it
  if (!$isSuper && count($myBranchIds) === 1) {
    $data['branches'] = $myBranchIds;
  }
}

$csrf   = csrf_token();
$errors = [];

// ---------- POST handler ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    if (!csrf_validate($_POST['csrf_token'] ?? '')) {
      throw new RuntimeException('Invalid request. Please refresh and try again.');
    }

    // Recheck authorization on intent
    if ($mode === 'add') {
      if (!can_add_user($pdo, $currentUser)) { throw new RuntimeException('Forbidden'); }
    } else {
      if (!can_edit_user($pdo, $currentUser, [
        'user_id' => (int)$targetUser['user_id'],
        'organization_id' => (int)$targetUser['organization_id'],
        'role_name' => (string)$targetUser['role_name'],
      ])) { throw new RuntimeException('Forbidden'); }
    }

    $name    = required($_POST['name'] ?? '');
    $email   = required($_POST['email'] ?? '');
    $phone   = trim((string)($_POST['phone'] ?? ''));
    $address = trim((string)($_POST['address'] ?? ''));
    $roleId  = (int)($_POST['role_id'] ?? 0);
    $active  = isset($_POST['is_user_active']) ? 1 : 0;

    // Resolve role_name from selected role_id
    $selRoleName = '';
    foreach ($allRoles as $r) {
      if ((int)$r['role_id'] === $roleId) { $selRoleName = $r['role_name']; break; }
    }
    // Enforce allowed target roles
    if (!in_array($selRoleName, $assignableRoleNames, true)) {
      // Self-edit (no-manage) may submit disabled role_id; in that case keep original
      if ($mode === 'edit' && (int)$targetUser['user_id'] === (int)$currentUser['user_id'] && !user_can('user.create')) {
        $roleId = (int)$targetUser['role_id']; // lock role
      } else {
        throw new RuntimeException('You cannot assign that role.');
      }
    }

    // Unique email within organization
    if ($mode === 'add') {
      $st = $pdo->prepare("SELECT 1 FROM users WHERE organization_id=? AND email=? LIMIT 1");
      $st->execute([$orgId, $email]);
      if ($st->fetchColumn()) throw new RuntimeException('Email already exists in this organization.');
    } else {
      $st = $pdo->prepare("SELECT 1 FROM users WHERE organization_id=? AND email=? AND user_id<>? LIMIT 1");
      $st->execute([$orgId, $email, (int)$targetUser['user_id']]);
      if ($st->fetchColumn()) throw new RuntimeException('Email already exists in this organization.');
    }

    // Password handling
    $passwordHash = null;
    if ($mode === 'add') {
      $pwd = required($_POST['password'] ?? '');
      if (mb_strlen($pwd) < 6) throw new RuntimeException('Password must be at least 6 characters.');
      $passwordHash = password_hash($pwd, PASSWORD_DEFAULT);
    } else {
      $pwd = trim((string)($_POST['password'] ?? ''));
      if ($pwd !== '') {
        if (mb_strlen($pwd) < 6) throw new RuntimeException('Password must be at least 6 characters.');
        $passwordHash = password_hash($pwd, PASSWORD_DEFAULT);
      }
    }

    // Branch selection (scoped)
    $selBranches = array_filter(array_map('intval', (array)($_POST['branches'] ?? [])));
    if ($selRoleName !== 'Superadmin') { // any non-super target must have branches
      if ($isSuper) {
        if (empty($selBranches)) throw new RuntimeException('Select at least one branch.');
        // validate branches belong to org & active
        $in = implode(',', array_fill(0, count($selBranches), '?'));
        $params = $selBranches;
        array_unshift($params, $orgId);
        $chk = $pdo->prepare("SELECT COUNT(*) FROM branch WHERE organization_id=? AND is_active=1 AND branch_id IN ($in)");
        $chk->execute($params);
        if ((int)$chk->fetchColumn() !== count($selBranches)) throw new RuntimeException('Invalid branch selection.');
      } else {
        // Admin: if only one branch, force it; else restrict to intersection
        if (count($myBranchIds) === 1) {
          $selBranches = $myBranchIds;
        } else {
          $selBranches = array_values(array_intersect($selBranches, $myBranchIds));
          if (empty($selBranches)) throw new RuntimeException('Select at least one of your assigned branches.');
        }
      }
    } else {
      // Creating Admin (target role) can be branch-scoped; already handled above
    }

    // Avatar (optional) -> normalize to PNG, <=200KB
    $avatarUrl = ($mode === 'edit') ? (string)($targetUser['avatar_url'] ?? '') : '';
    $avatarUploadPresent = !empty($_FILES['avatar']['name']) && (int)$_FILES['avatar']['error'] === UPLOAD_ERR_OK;
    if ($avatarUploadPresent) {
      $tmp  = $_FILES['avatar']['tmp_name'];
      $size = (int)$_FILES['avatar']['size'];
      if ($size > 200 * 1024) throw new RuntimeException('Avatar must be ≤ 200KB.');
      $info = @getimagesize($tmp);
      if (!$info) throw new RuntimeException('Invalid image.');
    }

    // Self-edit field lock (if actor lacks user.create)
    $isSelf = ($mode === 'edit' && (int)$targetUser['user_id'] === (int)$currentUser['user_id']);
    if ($isSelf && !user_can('user.create')) {
      // lock role/active/branches to existing values
      $roleId        = (int)$targetUser['role_id'];
      $active        = (int)$targetUser['is_user_active'];
      $selBranches   = $data['branches']; // from earlier load
    }

    // ---------- Persist ----------
    $pdo->beginTransaction();
    try {
      if ($mode === 'add') {
        $st = $pdo->prepare("
          INSERT INTO users (organization_id, email, password_hash, name, address, phone, role_id, is_user_active, created_at, updated_at)
          VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
        ");
        $st->execute([$orgId, $email, $passwordHash, $name, $address, $phone, $roleId, $active]);
        $newId = (int)$pdo->lastInsertId();

        if ($avatarUploadPresent) {
          $img = imagecreatefromstring(file_get_contents($_FILES['avatar']['tmp_name']));
          if ($img) {
            $path = __DIR__ . '/assets/img/avatars/user_' . $newId . '.png';
            @imagepng($img, $path);
            imagedestroy($img);
            $avatarUrl = '/assets/img/avatars/user_' . $newId . '.png?ver=' . time();
            $pdo->prepare("UPDATE users SET avatar_url=? WHERE user_id=?")->execute([$avatarUrl, $newId]);
          }
        }

        // user_branch
        $pdo->prepare("DELETE FROM user_branch WHERE user_id=?")->execute([$newId]);
        if ($selBranches) {
          $ins = $pdo->prepare("INSERT INTO user_branch (user_id, branch_id) VALUES (?, ?)");
          foreach ($selBranches as $bid) { $ins->execute([$newId, $bid]); }
        }

        // permission overrides
        $pdo->prepare("DELETE FROM user_permission WHERE user_id=?")->execute([$newId]);
        if (!empty($_POST['perm_overrides']) && is_array($_POST['perm_overrides'])) {
          $selKeys = array_map('trim', $_POST['perm_overrides']);
          $in  = str_repeat('?,', count($selKeys)-1) . '?';
          $st  = $pdo->prepare("SELECT permission_id, perm_key FROM permissions WHERE perm_key IN ($in)");
          $st->execute($selKeys);
          $permMap = $st->fetchAll(PDO::FETCH_KEY_PAIR);
          $ins = $pdo->prepare("INSERT INTO user_permission (user_id, permission_id, allow) VALUES (?, ?, 1)");
          foreach ($selKeys as $k) if (isset($permMap[$k])) $ins->execute([$newId, $permMap[$k]]);
        }

        $pdo->commit();
        flash('success','User created.');
        header('Location: users.php'); exit;

      } else { // edit
        $sql = "UPDATE users SET email=?, name=?, address=?, phone=?, role_id=?, is_user_active=?, updated_at=NOW()";
        $params = [$email, $name, $address, $phone, $roleId, $active];
        if ($passwordHash) { $sql .= ", password_hash=?"; $params[] = $passwordHash; }
        if ($avatarUploadPresent) {
          $img = imagecreatefromstring(file_get_contents($_FILES['avatar']['tmp_name']));
          if ($img) {
            $path = __DIR__ . '/assets/img/avatars/user_' . (int)$targetUser['user_id'] . '.png';
            @imagepng($img, $path);
            imagedestroy($img);
            $avatarUrl = '/assets/img/avatars/user_' . (int)$targetUser['user_id'] . '.png?ver=' . time();
            $sql .= ", avatar_url=?"; $params[] = $avatarUrl;
          }
        }
        $sql .= " WHERE user_id=? AND organization_id=?";
        $params[] = (int)$targetUser['user_id'];
        $params[] = $orgId;
        $st = $pdo->prepare($sql);
        $st->execute($params);

        // replace branches (if not self-locked)
        if (!($isSelf && !user_can('user.create'))) {
          $pdo->prepare("DELETE FROM user_branch WHERE user_id=?")->execute([(int)$targetUser['user_id']]);
          if ($selBranches) {
            $ins = $pdo->prepare("INSERT INTO user_branch (user_id, branch_id) VALUES (?, ?)");
            foreach ($selBranches as $bid) { $ins->execute([(int)$targetUser['user_id'], $bid]); }
          }
        }

        // permission overrides
        $pdo->prepare("DELETE FROM user_permission WHERE user_id=?")->execute([(int)$targetUser['user_id']]);
        if (!empty($_POST['perm_overrides']) && is_array($_POST['perm_overrides'])) {
          $selKeys = array_map('trim', $_POST['perm_overrides']);
          if ($selKeys) {
            $in  = str_repeat('?,', count($selKeys)-1) . '?';
            $st  = $pdo->prepare("SELECT permission_id, perm_key FROM permissions WHERE perm_key IN ($in)");
            $st->execute($selKeys);
            $permMap = $st->fetchAll(PDO::FETCH_KEY_PAIR);
            $ins = $pdo->prepare("INSERT INTO user_permission (user_id, permission_id, allow) VALUES (?, ?, 1)");
            foreach ($selKeys as $k) if (isset($permMap[$k])) $ins->execute([(int)$targetUser['user_id'], $permMap[$k]]);
          }
        }

        $pdo->commit();
        flash('success','User updated.');
        header('Location: users.php'); exit;
      }
    } catch (Throwable $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      throw $e;
    }
  } catch (Throwable $e) {
    $errors[] = $e->getMessage();
    // repopulate from POST
    $data = array_merge($data, [
      'name' => $_POST['name'] ?? $data['name'],
      'email' => $_POST['email'] ?? $data['email'],
      'phone' => $_POST['phone'] ?? $data['phone'],
      'address' => $_POST['address'] ?? $data['address'],
      'role_id' => (string)($roleId ?? $data['role_id']),
      'is_user_active' => $active ?? $data['is_user_active'],
      'branches' => array_map('intval', (array)($_POST['branches'] ?? $data['branches'])),
    ]);
  }
}

$active = 'users';
$selfNoManage = ($mode === 'edit'
  && (int)($targetUser['user_id'] ?? 0) === (int)$currentUser['user_id']
  && !user_can('user.create'));
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?= $mode==='add'?'Add User':'Edit User' ?> · <?= h(APP_NAME) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <base href="/public/">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="stylesheet" href="assets/app.css">
</head>
<body>
<?php include __DIR__ . '/partials/sidebar.php'; ?>
<main class="content">
  <?php include __DIR__ . '/partials/topbar.php'; ?>

  <div class="container-fluid py-3">
    <h1 class="h4 mb-3"><?= $mode==='add' ? 'Add User' : 'Edit User' ?></h1>

    <?php foreach (take_flashes() as $f): ?>
      <div class="alert alert-<?= h($f['type']) ?>"><?= h($f['msg']) ?></div>
    <?php endforeach; ?>
    <?php if ($errors): ?>
      <div class="alert alert-danger"><?php foreach($errors as $e){ echo '<div>'.h($e).'</div>'; }?></div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" autocomplete="off" class="form-friendly">
      <input type="hidden" name="csrf_token" value="<?= h($csrf) ?>">

      <div class="row g-3">
        <div class="col-lg-8">
          <div class="card shadow-sm">
            <div class="card-body">
              <div class="mb-2">
                <label class="form-label">Name</label>
                <input class="form-control" name="name" value="<?= h($data['name']) ?>" required>
              </div>
              <div class="row g-2">
                <div class="col-md-6">
                  <label class="form-label">Email (Login)</label>
                  <input type="email" class="form-control" name="email" value="<?= h($data['email']) ?>" required>
                </div>
                <div class="col-md-6">                  
                  <label class="form-label"><?= $mode==='add' ? 'Password' : 'Password (leave blank to keep unchanged)' ?></label>
                  <div class="input-group password-toggle">
                    <input type="password" class="form-control" name="password" id="password" <?= $mode==='add'?'required':'' ?>>
                    <button class="btn btn-outline-secondary" id="togglePassword" type="button"
                            data-toggle="password" aria-label="Show password" aria-pressed="false">
                      <i class="bi bi-eye"></i>
                    </button>
                  </div>  
                </div>
              </div>
              <div class="row g-2 mt-1">
                <div class="col-md-6">
                  <label class="form-label">Phone</label>
                  <input class="form-control" name="phone" value="<?= h($data['phone']) ?>">
                </div>
                <div class="col-md-6">
                  <label class="form-label">Role</label>
                  <select class="form-select" name="role_id" <?= $selfNoManage ? 'disabled' : '' ?>>
                    <?php foreach ($roles as $r): ?>
                      <option value="<?= (int)$r['role_id'] ?>" <?= ((string)$data['role_id']===(string)$r['role_id'])?'selected':'' ?>>
                        <?= h($r['role_name']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <?php if ($selfNoManage): ?>
                    <input type="hidden" name="role_id" value="<?= (int)$data['role_id'] ?>">
                  <?php endif; ?>
                </div>
              </div>
              <div class="mt-2">
                <label class="form-label">Address</label>
                <textarea class="form-control" name="address" rows="2"><?= h($data['address']) ?></textarea>
              </div>

              <div class="card mt-3">
                <div class="card-header bg-light fw-semibold">Grant Access Privileges (Overrides)</div>
                <div class="card-body">
                  <div class="row">
                    <?php foreach ($allPermissions as $p): ?>
                      <div class="col-md-6">
                        <div class="form-check">
                          <input class="form-check-input" type="checkbox"
                                 name="perm_overrides[]"
                                 value="<?= h($p['perm_key']) ?>"
                                 <?= in_array($p['perm_key'], $userPerms, true) ? 'checked' : '' ?>>
                          <label class="form-check-label">
                            <?= h($p['perm_desc'] ?? $p['perm_key']) ?>
                          </label>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                  <div class="form-text small">
                    Overrides the default role. Example: a Staff can be given "Add Campaign" without changing the Staff role.
                  </div>
                </div>
              </div>

              <div class="form-check mt-2">
                <input type="checkbox" class="form-check-input" id="is_user_active" name="is_user_active" value="1"
                       <?= $data['is_user_active'] ? 'checked' : '' ?> <?= $selfNoManage ? 'disabled' : '' ?>>
                <label for="is_user_active" class="form-check-label">Active</label>
                <?php if ($selfNoManage): ?>
                  <input type="hidden" name="is_user_active" value="<?= (int)$data['is_user_active'] ?>">
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>

        <div class="col-lg-4">
          <div class="card shadow-sm">
            <div class="card-body">
              <label class="form-label">Avatar (max 200KB)</label>
              <?php if ($data['avatar_url']): ?>
                <div class="mb-2">
                  <img src="<?= h($data['avatar_url']) ?>" style="width:80px;height:80px;object-fit:cover" class="rounded" alt="avatar">
                </div>
              <?php endif; ?>
              <input type="file" class="form-control" name="avatar" accept=".jpg,.jpeg,.png,image/jpeg,image/png">
            </div>
          </div>

          <div class="card shadow-sm mt-2">
            <div class="card-body">
              <label class="form-label">Assign Branches</label>

              <?php if (!$isSuper && count($myBranchIds) === 1): ?>
                <?php if ($mode === 'add') { $data['branches'] = $myBranchIds; } ?>
                <input type="hidden" name="branches[]" value="<?= (int)$myBranchIds[0] ?>">
                <input type="text" class="form-control" value="<?= h($visibleBranches[0]['branch_name'] ?? 'Your branch') ?>" readonly>
                <div class="form-text">Users you create will be assigned to your branch.</div>
              <?php else: ?>
                <select name="branches[]" class="form-select" multiple size="8" <?= $selfNoManage ? 'disabled' : '' ?>>
                  <?php foreach ($visibleBranches as $b): ?>
                    <option value="<?= (int)$b['branch_id'] ?>" <?= in_array((int)$b['branch_id'], $data['branches'], true) ? 'selected' : '' ?>>
                      <?= h($b['branch_name']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <?php if ($selfNoManage): ?>
                  <?php foreach ($data['branches'] as $bid): ?>
                    <input type="hidden" name="branches[]" value="<?= (int)$bid ?>">
                  <?php endforeach; ?>
                <?php endif; ?>
                <div class="form-text">Hold Ctrl/Shift to select multiple branches.</div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>

      <div class="d-flex justify-content-end gap-2 mt-3">
        <a class="btn btn-outline-secondary" href="users.php">Cancel</a>
        <button class="btn btn-success"><?= $mode==='add' ? 'Create User' : 'Update User' ?></button>
      </div>
    </form>
  </div>

  <?php include __DIR__ . '/partials/footer.php'; ?>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="/assets/app.js"></script>
<script>
document.getElementById('togglePassword')?.addEventListener('click', function () {
  const el = document.getElementById('password');   // ← correct target
  if (!el) return;

  const isPwd = el.getAttribute('type') === 'password';
  el.setAttribute('type', isPwd ? 'text' : 'password');

  // swap icon
  const icon = this.querySelector('i');
  if (icon) {
    icon.classList.toggle('bi-eye',  !isPwd);
    icon.classList.toggle('bi-eye-slash', isPwd);
  }
});
</script>
</body>
</html>
