<?php
/**
 * Lightweight mail helper built on PHPMailer.
 * Requirements:
 *   - PHPMailer 'src' folder located at public_html/PHPMailer/src/
 * Usage:
 *   include __DIR__.'/mailer.php';
 *   $res = send_mail([ 'subject'=>'Hello', 'html'=>'<b>Hi</b>', 'reply_to'=>'someone@example.com' ]);
 */
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$phpmailer_base = __DIR__ . '/../../PHPMailer/src';

require $phpmailer_base . '/Exception.php';
require $phpmailer_base . '/PHPMailer.php';
require $phpmailer_base . '/SMTP.php';

/**
 * Send an email.
 * Options:
 *  - subject (string)
 *  - html (string)    HTML body
 *  - text (string)    plain-text alternative (optional)
 *  - to (array|string) recipients, overrides defaults from config
 *  - cc (array|string)
 *  - bcc (array|string)
 *  - reply_to (string) address
 *  - reply_to_name (string)
 *  - attachments (array) [ '/path/file.pdf' => 'Receipt.pdf', ... ]
 *
 * Returns: ['ok'=>true] or ['ok'=>false,'error'=>'...']
 */
function send_mail(array $opts): array {
  // Guard constant to protect the config file
  if (!defined('APP_RUNNING')) define('APP_RUNNING', true);

  $cfg = require __DIR__ . '/../_private/config.mail.php';

  $mail = new PHPMailer(true);
  try {
    $mail->isSMTP();
    $mail->Host       = $cfg['host'];
    $mail->SMTPAuth   = true;
    $mail->Username   = $cfg['username'];
    $mail->Password   = $cfg['password'];

    if (($cfg['encryption'] ?? 'ssl') === 'ssl') {
      $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
      $mail->Port       = (int)($cfg['port'] ?? 465) ?: 465;
    } else {
      $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
      $mail->Port       = (int)($cfg['port'] ?? 587) ?: 587;
    }

    // From
    $mail->setFrom($cfg['from_email'], $cfg['from_name']);

    // To, CC, BCC
    $toList = $opts['to'] ?? $cfg['to'] ?? [];
    foreach ((array)$toList as $addr) if ($addr) $mail->addAddress($addr);
    foreach ((array)($opts['cc']  ?? []) as $addr) if ($addr) $mail->addCC($addr);
    foreach ((array)($opts['bcc'] ?? []) as $addr) if ($addr) $mail->addBCC($addr);

    // // Reply-To
    // if (!empty($opts['reply_to'])) {
    //   $mail->addReplyTo($opts['reply_to'], $opts['reply_to_name'] ?? '');
    // }
    // Reply-To (robust)
    $replyTo = trim($opts['reply_to'] ?? '');
    $replyToName = trim($opts['reply_to_name'] ?? '');
    if ($replyTo !== '') {
      // PHPMailer validates; returns false if invalid
      if (!$mail->addReplyTo($replyTo, $replyToName)) {
        // Fallback: force header in case validation failed for a rare but syntactically OK format
        $mail->addCustomHeader('Reply-To', $replyToName ? "$replyToName <$replyTo>" : $replyTo);
      }
    }    
    
    // Content
    $mail->isHTML(true);
    $mail->Subject = $opts['subject'] ?? '(no subject)';
    $mail->Body    = $opts['html'] ?? '';
    $mail->AltBody = $opts['text'] ?? strip_tags($mail->Body);

    // Attachments
    if (!empty($opts['attachments']) && is_array($opts['attachments'])) {
      foreach ($opts['attachments'] as $path => $name) {
        if (is_int($path)) { $path = $name; $name = ''; }
        if ($path && file_exists($path)) $mail->addAttachment($path, $name ?: '');
      }
    }

    // try {
    //   $mail->send();
    //   file_put_contents(__DIR__.'/../_private/last_mail_debug.txt',
    //      "Reply-To: $replyTo ($replyToName) | To: ".json_encode($toList)."\n", FILE_APPEND);
    //   return ['ok' => true];
    // } catch (Exception $e) {
    //   return ['ok' => false, 'error' => $mail->ErrorInfo];
    // }    
    $mail->send();
    return ['ok' => true];
  } catch (Exception $e) {
    return ['ok' => false, 'error' => $mail->ErrorInfo];
  }
}

