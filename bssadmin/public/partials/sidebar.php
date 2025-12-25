<?php
// Expect $active set by the page: 'dashboard' | 'donors' | 'donations' | 'reports' | ...
require_once __DIR__ . '/../../app/auth.php';
require_once __DIR__ . '/../../app/org_service.php';
require_once __DIR__ . '/../../app/security.php';

$user = current_user(); // has user_id, role_id, role_name, organization_id, etc.

// Compute permission flags (booleans)
$canView   = user_can('user.view');
$canCreate = user_can('user.create');
$canSelf   = user_can('user.self.edit');

$showUsersMenu = ($canView || $canCreate || $canSelf);

// Optional org context (if you need it elsewhere)
$ctx = $ctx ?? (isset($user['branch_id']) ? get_branch_org_ctx((int)$user['branch_id']) : []);
$orgCode = mb_strtoupper((string)($ctx['organization_name'] ?? 'ORG'));

// // TEMP: debug log (remove after)
// error_log('PERM DEBUG: '.json_encode([
//   'user.view'      => $canView,
//   'user.create'    => $canCreate,
//   'user.self.edit' => $canSelf,
//   'showUsersMenu'  => $showUsersMenu,
//   'user_id'        => (int)($user['user_id'] ?? 0),
//   'role'           => ($user['role_name'] ?? 'n/a'),
// ]));

?>
<aside id="sidebar" class="sidebar">
  <div class="brand text-center">
    <img src="assets/img/logo-min.png" alt="Logo" class="brand-logo mb-2">
    <div class="org-name"><?= htmlspecialchars($ctx['organization_name'] ?? 'Organization') ?></div>
  </div>
  <nav class="mt-3">
    <a class="nav-link <?= $active==='dashboard'?'active':'' ?>" href="dashboard.php" title="Dashboard" data-bs-toggle="tooltip" data-bs-placement="right">
      <i class="bi bi-speedometer2"></i><span class="label">Dashboard</span>
    </a>
    <a class="nav-link <?= $active==='donations'?'active':'' ?>" href="donations.php"  title="Donations Report" data-bs-toggle="tooltip" data-bs-placement="right">
      <i class="bi bi-graph-up"></i><span class="label">Donations Report</span>
    </a>
    <a class="nav-link" href="#"><i class="bi bi-megaphone"></i><span class="label">Campaigns</span></a>
    <a class="nav-link <?= ($active ?? '') === 'rms' ? 'active' : '' ?>" href="rms.php">
        <i class="bi bi-person-badge"></i> <span>RMs</span>
    </a>
    <?php if (user_is_admin(current_user(db()))): ?>
        <a class="nav-link" href="donors.php"><i class="bi bi-people"></i> <span class="label">Donors</span></a>
        <a class="nav-link" href="donors_assign.php"><i class="bi bi-diagram-3"></i> <span class="label">Bulk Assign Donors</span></a>
    <?php endif; ?>
    <?php
      $usersHref = (user_can('user.view') || user_can('user.create')) ? 'users.php' : 'profile.php';
    ?>
    <?php if ($showUsersMenu): ?>
      <a class="nav-link <?= ($active==='users'?'active':'') ?>" href="users.php"
        title="Users" data-bs-toggle="tooltip" data-bs-placement="right">
        <i class="bi bi-people"></i><span class="label">Users</span>
      </a>
    <?php endif; ?>
  </nav>
</aside>
