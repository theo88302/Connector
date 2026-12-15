<?php
// Open  http://localhost/dribbble/test_delivery.php  to check that email / SMS delivery works.
require_once 'config.php';
if (!DEBUG_TOOLS) { http_response_code(404); exit('Disabled (DEBUG_TOOLS=false in config.php).'); }
require_once 'mailer.php';
$out = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $to = trim($_POST['to'] ?? '');
    $ok = deliver_code($to, 'Test', '123456', 'verify');
    $out = $ok ? '<p style="color:green"><b>✓ Sent.</b> Check the email inbox (and Spam) or the phone messages for the code 123456.</p>'
               : '<p style="color:#b91c1c"><b>✗ Not sent.</b> Reason: ' . htmlspecialchars($GLOBALS['delivery_error'] ?? 'unknown') . '</p>';
}
?><!DOCTYPE html><meta charset="utf-8"><title>Test delivery</title>
<body style="font-family:Segoe UI,Arial;max-width:520px;margin:40px auto;padding:0 16px">
<h2>Test email / SMS delivery</h2>
<p>Type an email address or a phone number (e.g. <code>+250788123456</code>). A test code will be sent.</p>
<form method="post"><input name="to" required style="padding:10px;width:70%"> <button style="padding:10px 16px">Send test</button></form>
<?= $out ?>
<p style="color:#666;font-size:14px">Email: <?= MAIL_USER !== '' ? 'configured (' . htmlspecialchars(MAIL_USER) . ')' : 'NOT configured' ?> · SMS provider: <?= SMS_PROVIDER ?: 'none' ?></p>
</body>
