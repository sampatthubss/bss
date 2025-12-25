<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/auth.php';
require_login();
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/flash.php';
require_once __DIR__ . '/../app/view.php';
require_once __DIR__ . '/../app/policy_user.php';

require_permission('user.view');

$pdo = db();

// Scope-aware user listing
$currentUser = current_user($pdo);

// {
//   "currentUser":{
//     "user_id":5,
//     "organization_id":1,
//     "branch_id":null,
//     "role_id":2,
//     "role_name":"Admin",
//     "email":"adminss@gmail.com",
//     "name":"Admin Sampatthu Santavana",
//     "phone":"9845539270",
//     "address":"170, 7th main,5th Cross, Narayana Nagar, Near Mango Grove Apartment, B.C.M.C Layout, Bengaluru - 560062",
//     "avatar_url":null,
//     "is_user_active":1}
//   }

$orgId       = (int)($currentUser['organization_id'] ?? 0);
$isSuper     = (($currentUser['role_name'] ?? '') === 'Superadmin');
$canAdd      = user_can('user.create');
$canManage   = $canAdd;

if ($isSuper) {
    $sql = "
    SELECT 
      u.user_id, u.name, u.email, u.phone, u.avatar_url, u.is_user_active, u.role_id,
      r.role_name,
      COALESCE(GROUP_CONCAT(DISTINCT b.branch_name ORDER BY b.branch_name SEPARATOR ', '), '') AS branches
    FROM users u
    JOIN roles r       ON r.role_id = u.role_id
    LEFT JOIN user_branch ub ON ub.user_id = u.user_id
    LEFT JOIN branch b  ON b.branch_id = ub.branch_id
    WHERE u.organization_id = ?
    GROUP BY u.user_id
    ORDER BY u.is_user_active DESC, r.role_name, u.name
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$orgId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    // Admin: list only users whose branches intersect with the admin's branches, exclude Superadmins
    $stmt = $pdo->prepare("SELECT branch_id FROM user_branch WHERE user_id = ?");
    $stmt->execute([(int)$currentUser['user_id']]);
    $myBranches = array_map('intval', array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'branch_id'));

    if (!$myBranches) {
        // No branches assigned to this admin ⇒ show empty list
        $rows = [];
    } else {
        $in  = implode(',', array_fill(0, count($myBranches), '?'));
        $sql = "
        SELECT 
          u.user_id, u.name, u.email, u.phone, u.avatar_url, u.is_user_active, u.role_id,
          r.role_name,
          COALESCE(GROUP_CONCAT(DISTINCT b.branch_name ORDER BY b.branch_name SEPARATOR ', '), '') AS branches
        FROM users u
        JOIN roles r       
        ON r.role_id = u.role_id
        LEFT JOIN user_branch ub ON ub.user_id = u.user_id
        LEFT JOIN branch b  ON b.branch_id = ub.branch_id
        WHERE u.organization_id = ?
          AND r.role_name <> 'Superadmin'
          AND EXISTS (
            SELECT 1
            FROM user_branch x
            WHERE x.user_id = u.user_id
              AND x.branch_id IN ($in)
          )
        GROUP BY u.user_id
        ORDER BY u.is_user_active DESC, r.role_name, u.name
        ";
        $params = array_merge([$orgId], $myBranches);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

$active = 'users';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Users · <?= h(APP_NAME) ?></title>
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

    <div class="d-flex justify-content-between align-items-center mb-2">
      <h1 class="h4 mb-0">Users</h1>
      <?php if ($canAdd): ?>
        <a class="btn btn-primary" href="users_form.php"><i class="bi bi-plus-lg me-1"></i>Add User</a>
      <?php endif; ?>
    </div>

    <?php foreach (take_flashes() as $f): ?>
      <div class="alert alert-<?= h($f['type']) ?>"><?= h($f['msg']) ?></div>
    <?php endforeach; ?>

    <div class="card shadow-sm">
      <div class="card-body">
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <thead class="table-light">
              <tr>
                <th style="width:48px"></th>
                <th>Name</th>
                <th>Email</th>
                <th>Phone</th>
                <th>Role</th>
                <th>Branches</th>
                <th>Status</th>
                <th class="text-center" style="width:110px;">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $r): ?>
                <tr>
                  <td>
                    <?php if (!empty($r['avatar_url'])): ?>
                      <img src="<?= h($r['avatar_url']) ?>" class="rounded-circle" style="width:36px;height:36px;object-fit:cover" alt="avatar">
                    <?php else: ?>
                      <div class="rounded-circle bg-secondary text-white d-flex align-items-center justify-content-center" style="width:36px;height:36px;">
                        <i class="bi bi-person"></i>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td><?= h($r['name']) ?></td>
                  <td><?= h($r['email']) ?></td>
                  <td><?= h($r['phone'] ?? '') ?></td>
                  <td><?= h($r['role_name'] ?? ('#'.$r['role_id'])) ?></td>
                  <td><?= h($r['branches']) ?></td>
                  <td>
                    <?php if ((int)$r['is_user_active'] === 1): ?>
                      <span class="badge bg-success-subtle text-success">Active</span>
                    <?php else: ?>
                      <span class="badge bg-secondary">Inactive</span>
                    <?php endif; ?>
                  </td>
                  <?php
                  $isSelf       = ((int)$r['user_id'] === (int)$currentUser['user_id']);
                  $targetForAcl = [
                    'user_id'         => (int)$r['user_id'],
                    'role_name'       => (string)($r['role_name'] ?? ''),
                    'organization_id' => (int)$orgId, // from your scoped query; same as u.organization_id
                  ];

                  $mayEdit   = can_edit_user($pdo, $currentUser, $targetForAcl);
                  $mayDelete = can_delete_user($pdo, $currentUser, $targetForAcl);
                  ?>
                  <td class="text-center">
                    <div class="btn-group">
                      <?php if ($mayEdit): ?>
                        <a class="btn btn-sm btn-outline-secondary" href="users_form.php?id=<?= (int)$r['user_id'] ?>">
                          <i class="bi bi-pencil"></i>
                        </a>
                      <?php endif; ?>
                      <?php if ($mayDelete): ?>
                        <form method="post" action="users_delete.php" onsubmit="return confirm('Deactivate this user?');" class="d-inline">
                          <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                          <input type="hidden" name="id" value="<?= (int)$r['user_id'] ?>">
                          <button class="btn btn-sm btn-outline-danger"><i class="bi bi-person-x"></i></button>
                        </form>
                      <?php endif; ?>
                    </div>
                  </td>

                </tr>
              <?php endforeach; ?>
              <?php if (!$rows): ?>
                <tr><td colspan="8" class="text-center text-muted">No users found.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  </div>
  <?php include __DIR__ . '/partials/footer.php'; ?>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
