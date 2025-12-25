<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/db.php';

start_secure_session();

$error = null;
$ok    = null;

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request. Please refresh and try again.';
    } elseif (forgot_throttled()) {
        $error = 'Too many reset attempts. Please try again later.';
    } else {
        $email    = trim((string)($_POST['email'] ?? ''));
        $pass1    = (string)($_POST['password'] ?? '');
        $pass2    = (string)($_POST['confirm_password'] ?? '');

        // Basic validation
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif ($pass1 === '' || strlen($pass1) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif ($pass1 !== $pass2) {
            $error = 'Passwords do not match.';
        } else {
            // Update
            $pdo = db();
            $ok = reset_password_by_email($pdo, $email, $pass1);

            // Do not leak whether email exists (internal site: keep it simple but safe)
            if ($ok) {
                // Success: redirect back to login with a flash message
                $_SESSION['flash_ok'] = 'Password has been reset. You can sign in now.';
                header('Location: /public/login.php'); exit;
            } else {
                // Either email not found or inactive user
                note_forgot_attempt();
                // Generic message so we don't reveal which emails exist
                $error = 'If the email is registered and active, the password has been updated.';
            }
        }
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
  <title>Forgot Password · <?= htmlspecialchars(APP_NAME) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link href="assets/css/auth.css" rel="stylesheet">
</head>
<body class="bg-light">
  <div class="container d-flex align-items-center justify-content-center min-vh-100">
    <div class="card shadow-sm" style="max-width:480px; width:100%;">
      <div class="card-body p-4 p-sm-5">
        <a href="login.php" class="text-decoration-none small">&larr; Back to sign in</a>
        <h4 class="mt-2 mb-0 text-center">Reset your password</h4>
        <p class="text-muted text-center mb-4">Enter your registered email and set a new password.</p>

        <?php if ($error): ?>
          <div class="alert alert-warning py-2"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post" novalidate>
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token) ?>">

          <div class="mb-3">
            <label for="email" class="form-label">Registered Email</label>
            <input type="email" class="form-control" id="email" name="email"
                   placeholder="you@example.com" autocomplete="email" required>
          </div>

          <div class="mb-3">
            <label for="password" class="form-label">New Password</label>
            <div class="input-group">
              <input type="password" class="form-control" id="password" name="password"
                     placeholder="At least 8 characters" autocomplete="new-password" required>
              <button class="btn btn-outline-secondary" type="button" id="togglePassword" tabindex="-1">
                <i class="bi bi-eye"></i>
              </button>
            </div>
          </div>

          <div class="mb-3">
            <label for="confirm_password" class="form-label">Confirm Password</label>
            <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                   placeholder="Re-enter password" autocomplete="new-password" required>
          </div>

          <button type="submit" class="btn btn-primary w-100">Submit</button>
        </form>
      </div>
      <div class="card-footer text-center small text-muted">
        &copy; <?= date('Y') ?> <?= htmlspecialchars(APP_NAME) ?>
      </div>
    </div>
  </div>

<script>
document.getElementById('togglePassword')?.addEventListener('click', function () {
  const el = document.getElementById('password');
  if (!el) return;
  const isPwd = el.type === 'password';
  el.type = isPwd ? 'text' : 'password';
  const icon = this.querySelector('i');
  if (icon) { icon.classList.toggle('bi-eye', !isPwd); icon.classList.toggle('bi-eye-slash', isPwd); }
});
</script>
</body>
</html>
