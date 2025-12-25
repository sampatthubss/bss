<?php
// contact_send.php — compatible with php-email-form (always 200 status)
define('APP_RUNNING', true);
require __DIR__ . '/lib/mailer.php';

// Inputs
$name    = trim($_POST['name']    ?? '');
$email   = trim($_POST['email']   ?? '');
$phone   = trim($_POST['phone']   ?? '');
$amount  = trim($_POST['amount']  ?? '');
$pan     = strtoupper(trim($_POST['pan'] ?? ''));
$msg     = trim($_POST['message'] ?? '');
$hp      = trim($_POST['_hp']     ?? ''); // honeypot

// 0) Honeypot: if filled, pretend success (silent drop)
if ($hp !== '') { echo 'OK'; exit; }

// 1) Required fields (server truth)
if ($name === '' || $phone === '' || $pan === '' || $amount === '') {
  echo 'Please fill Name, Phone, PAN, and Donation Amount.'; exit;
}

// 2) Field rules
// Email is optional; validate if present
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
  echo 'Please enter a valid email address.'; exit;
}

// Indian 10-digit mobile (basic)
if (!preg_match('/^[6-9]\d{9}$/', $phone)) {
  echo 'Please enter a valid 10-digit phone number.'; exit;
}

// PAN format: 5 letters, 4 digits, 1 letter
if (!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pan)) {
  echo 'Please enter a valid PAN (e.g., ABCDE1234F).'; exit;
}

// Amount: integer >= 1
if (!preg_match('/^\d+$/', $amount) || (int)$amount < 1) {
  echo 'Please enter a valid donation amount.'; exit;
}

// Message is optional; normalize
if ($msg !== '' && mb_strlen($msg) < 3) {
  echo 'Message is too short.'; exit;
}

// 3) Build email (EXCLUDES PAN and Amount by design)
$subject = 'BSS Website Contact';
$html = "<h3>New message from website</h3>"
      . "<p><strong>Name:</strong> " . htmlspecialchars($name) . "</p>"
      . "<p><strong>Email:</strong> " . ($email !== '' ? htmlspecialchars($email) : '<em>not provided</em>') . "</p>"
      . "<p><strong>Phone:</strong> " . htmlspecialchars($phone) . "</p>"
      . "<p><strong>Donation Amount:</strong> " . htmlspecialchars($amount_fmt) . "</p>"
      . "<p><strong>PAN:</strong> " . htmlspecialchars($pan) . "</p>"
      . ($msg !== '' ? "<p><strong>Message:</strong><br>" . nl2br(htmlspecialchars($msg)) . "</p>" : "")
      . '<hr><p style="font-size:12px;color:#666">Bharath Seva Sangh • Bengaluru 560062</p>';

$text = "New message from website\n"
      . "Name: $name\n"
      . "Email: " . ($email !== '' ? $email : 'not provided') . "\n"
      . "Phone: $phone\n"
      . ($msg !== '' ? "\n$msg\n" : "");

// 4) Send
$res = send_mail([
  'subject'       => $subject,
  'html'          => $html,
  'text'          => $text,
  'reply_to'      => ($email !== '' ? $email : ''),
  'reply_to_name' => $name,
  'cc'            => ['vprasadIKL@gmail.com'],
]);

// 5) Respond in the format expected by php-email-form
if ($res['ok']) {
  echo 'OK';
} else {
  echo 'Message could not be sent. Error: ' . htmlspecialchars($res['error']);
}
