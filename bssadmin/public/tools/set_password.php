<?php
// tools/set_password.php  (create temporarily outside public OR protect with a long random GET token)
require_once __DIR__ . '/../../app/db.php';

$email = 'admin@sampatthu.org';      // change as needed
$new   = 'Admin@123';                // change as needed

$hash = password_hash($new, PASSWORD_BCRYPT, ['cost' => 10]);
$stmt = db()->prepare("UPDATE users SET password_hash = ? WHERE email = ?");
$stmt->execute([$hash, $email]);

echo "Password reset for $email. Delete this file immediately.";
