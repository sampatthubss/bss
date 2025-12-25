<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/security.php';
start_secure_session();

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF check
    if (!csrf_validate($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please refresh and try again.';
    } elseif (login_throttled()) {
        $error = 'Too many attempts. Please try again after a few minutes.';
    } else {
        $email = $_POST['email'] ?? '';
        $pass  = $_POST['password'] ?? '';
        $result = login_user($email, $pass);
        /*
          This handles the common variants of login_user():
          - returns array ['user_id' => 123, ...]
          - returns int user_id (123)
          - returns true and has already established the session
          - returns false on failure
        */
        if (is_array($result) && isset($result['user_id'])) {
            establish_session_for_user((int)$result['user_id']);
            header('Location: dashboard.php'); exit;
        } elseif (is_int($result)) {
            establish_session_for_user($result);
            header('Location: dashboard.php'); exit;
        } elseif ($result === true) {
            // If your login_user() already set the session
            header('Location: dashboard.php'); exit;
        } else {
            note_login_attempt();
            $error = 'Invalid email or password.';
        }

        // if (login_user($email, $pass)) {
        //     // After verifying email/password:
        //     establish_session_for_user((int)$row['user_id']);
        //     header('Location: /dashboard.php');
        //     exit;
        // } else {
        //     note_login_attempt();
        //     // Generic message (no user enumeration)
        //     $error = 'Invalid email or password.';
        // }
    }
}

$token = csrf_token();
?>
<!doctype html>
<html lang="en">
<head>
  <base href="/public/">
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign in · <?= htmlspecialchars(APP_NAME) ?></title>
  <base href="/public/">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link href="assets/css/auth.css" rel="stylesheet">
</head>
<body class="bg-light">
  <div class="container d-flex align-items-center justify-content-center min-vh-100">
    <div class="card shadow-sm" style="max-width:420px; width:100%;">
      <div class="card-body p-4 p-sm-5 text-center">
        <img src="assets/img/logo.png" class="rounded-circle mb-3" alt="Logo" width="72" height="72">
        <h4 class="mb-0"><?= htmlspecialchars(APP_NAME) ?></h4>
        <div class="text-muted mb-4">Donor Administration</div>

        <?php if (!empty($_SESSION['flash_ok'])): ?>
          <div class="alert alert-success py-2"><?= htmlspecialchars($_SESSION['flash_ok']) ?></div>
          <?php unset($_SESSION['flash_ok']); ?>
        <?php endif; ?>
        <?php if ($error): ?>
          <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post" novalidate>
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">
          <div class="mb-3 text-start">
            <label class="form-label" for="email">Email</label>
            <input type="email" class="form-control" id="email" name="email"
                   placeholder="you@example.com" autocomplete="username" required>
          </div>
          <div class="mb-3 text-start">
            <label class="form-label" for="password">Password</label>
            <div class="input-group has-validation">
            <input type="password" class="form-control" id="password" name="password"
                   placeholder="••••••••" autocomplete="current-password" required>
            <button class="btn btn-outline-secondary" type="button" id="togglePassword" tabindex="-1" aria-label="Show/Hide PASSWORD">
              <i class="bi bi-eye"></i>
            </button>
            </div>
          </div>
          <button type="submit" class="btn btn-primary w-100">Sign in</button>
        </form>
        <div class="d-flex justify-content-between mt-3">
          <a href="forgot_password.php" class="small">Forgot password?</a>
          <span class="text-muted small">Need an account? Ask an admin.</span>
        </div>
      </div>
      <div class="card-footer text-center small text-muted">
        &copy; <?= date('Y') ?> <?= htmlspecialchars(APP_NAME) ?>
      </div>
    </div>
  </div>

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
