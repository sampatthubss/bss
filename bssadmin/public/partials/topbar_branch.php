<?php
require_once __DIR__ . '/../../app/branch_context.php';

$pdo   = db();
$user  = current_user($pdo);
$curId = get_active_branch($pdo, $user);

// load user branches (similar to your dashboard code)
$roleName = (string)($user['role_name'] ?? '');
$orgId    = (int)($user['organization_id'] ?? 0);
if (strcasecmp($roleName,'Superadmin')===0) {
  $st=$pdo->prepare("SELECT branch_id,branch_name FROM branch WHERE organization_id=? AND is_active=1 ORDER BY branch_name");
  $st->execute([$orgId]);
} else {
  $st=$pdo->prepare("
    SELECT b.branch_id, b.branch_name
    FROM user_branch ub
    JOIN branch b ON b.branch_id=ub.branch_id AND b.is_active=1
    WHERE ub.user_id=? AND b.organization_id=?
    ORDER BY b.branch_name
  ");
  $st->execute([(int)$user['user_id'],$orgId]);
}
$branches=$st->fetchAll(PDO::FETCH_ASSOC);
?>
<?php if (count($branches)>1): ?>
  <form method="post" action="set_branch.php" class="d-inline">
    <select class="form-select form-select-sm" name="branch_id" onchange="this.form.submit()">
      <?php foreach($branches as $b): ?>
        <option value="<?= (int)$b['branch_id'] ?>" <?= ((int)$b['branch_id']===$curId?'selected':'') ?>>
          <?= h($b['branch_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
  </form>
<?php endif; ?>
