<?php
require_once __DIR__ . '/../../app/auth.php';
require_once __DIR__ . '/../../app/org_service.php';
require_once __DIR__ . '/../../app/view.php';
require_once __DIR__ . '/../../app/db.php';
require_once __DIR__ . '/../../app/branch_context.php'; // <-- add this

$user = current_user();
$pdo  = db(); // if not already available in scope, require db.php earlier
$activeBranchId = get_active_branch($pdo, $user);

// Fallback ctx for the label when there’s only one branch (or switcher hidden)
$ctx  = $ctx ?? get_branch_org_ctx($activeBranchId);
?>
<div class="topbar">
  <button id="hamburger" class="hamburger" aria-label="Toggle sidebar" aria-expanded="true" aria-controls="sidebar">
    <i class="bi bi-list"></i><span class="d-none d-sm-inline ms-2">Menu</span>
  </button>

  <div class="d-flex align-items-center gap-2 small text-muted">
    <span><?= h($user['name'] ?? 'User') ?> ·</span>

    <!-- Inline include: renders a <select> if multiple branches, else nothing -->
    <?php include __DIR__ . '/topbar_branch.php'; ?>

    <!-- Graceful fallback label if the include rendered nothing (single-branch users) -->
    <span class="text-muted"><?= h($ctx['branch_name'] ?? 'Branch') ?></span>

    <span>&nbsp;|&nbsp;</span>
    <form class="d-inline" action="logout.php" method="post">
      <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
      <button class="btn btn-link btn-sm text-decoration-none p-0 align-baseline">Logout</button>
    </form>
  </div>
</div>
