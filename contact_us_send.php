<?php
// contact_us_send.php

// If you're using BootstrapMade's php-email-form AJAX, you can keep the same response conventions.
// Otherwise, this returns plain text / 200 with success message.

header('Content-Type: text/plain; charset=UTF-8');

// CONFIG
$to      = 'sampatthubss@gmail.com';   // where messages arrive
$from    = 'no-reply@anakalitha.org'; // envelope/sender (ensure domain allowed on your host)
$subject = 'Contact Us message from website';

// Honeypot
if (!empty($_POST['_hp'] ?? '')) {
  http_response_code(400);
  echo 'Bad request';
  exit;
}

// Read & sanitize
$name    = trim($_POST['name']    ?? '');
$email   = trim($_POST['email']   ?? '');
$phone   = trim($_POST['phone']   ?? '');
$subj    = trim($_POST['subject'] ?? '');
$message = trim($_POST['message'] ?? '');

$MAX_MESSAGE_LEN = 2000;
// Normalize newlines to CRLF for email safety
$normalizedMessage = preg_replace("/\r\n|\r|\n/", "\r\n", $message);

// Enforce max length (multi-byte safe)
if (mb_strlen($normalizedMessage, 'UTF-8') > $MAX_MESSAGE_LEN) {
  $normalizedMessage = mb_substr($normalizedMessage, 0, $MAX_MESSAGE_LEN, 'UTF-8')
                     . "\r\n\r\n[Note: message truncated at {$MAX_MESSAGE_LEN} characters]";
}

// Basic validation
$errors = [];

if ($name === '' || mb_strlen($name) < 2) {
  $errors[] = 'Name is required.';
}
if ($message === '') {
  $errors[] = 'Message is required.';
}

// Email or Phone required
$hasEmail = $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL);
$hasPhone = $phone !== '' && preg_match('/^[6-9]\d{9}$/', $phone);

if (!$hasEmail && !$hasPhone) {
  $errors[] = 'Provide a valid Email or Phone.';
}

if ($errors) {
  http_response_code(422);
  echo implode(' ', $errors);
  exit;
}

// Build email body (text)
$lines = [];
$lines[] = "Name   : {$name}";
if ($hasEmail) $lines[] = "Email  : {$email}";
if ($hasPhone) $lines[] = "Phone  : {$phone}";
if ($subj)     $lines[] = "Subject: {$subj}";
$lines[] = str_repeat('-', 40);
$lines[] = "Message:\n{$normalizedMessage}";
$body = implode("\n", $lines);

// Headers
$headers = [];
$headers[] = 'MIME-Version: 1.0';
$headers[] = 'Content-Type: text/plain; charset=UTF-8';
$headers[] = 'X-Mailer: PHP/' . phpversion();
$headers[] = 'From: ' . $from;
if ($hasEmail) {
  // So you can reply directly
  $headers[] = 'Reply-To: ' . $email;
}

$ok = @mail($to, $subject, $body, implode("\r\n", $headers));

if ($ok) {
  echo 'OK';
} else {
  http_response_code(500);
  echo 'Failed to send email. Please try again later.';
}
