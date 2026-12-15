<?php
use PHPMailer\PHPMailer\PHPMailer;

// Email settings are in config.php (MAIL_USER / MAIL_PASS). Download PHPMailer (github.com/PHPMailer/PHPMailer)
// and copy its "src" folder to  PHPMailer/src  .

// Sends one email. Returns true on success. On failure the reason is kept in $GLOBALS['delivery_error'].
function send_email($to, $name, $subject, $html, $text = '') {
    $base = __DIR__ . '/PHPMailer/src/';
    if (MAIL_USER === '' || MAIL_PASS === '') { $GLOBALS['delivery_error'] = 'Email is not configured (MAIL_USER / MAIL_PASS in config.php).'; return false; }
    if (!is_file($base . 'PHPMailer.php')) { $GLOBALS['delivery_error'] = 'PHPMailer is missing: copy its "src" folder to PHPMailer/src.'; return false; }
    require_once $base . 'Exception.php';
    require_once $base . 'PHPMailer.php';
    require_once $base . 'SMTP.php';
    try {
        $m = new PHPMailer(true);
        $m->isSMTP();
        $m->Host       = 'smtp.gmail.com';
        $m->SMTPAuth   = true;
        $m->Username   = MAIL_USER;
        $m->Password   = str_replace(' ', '', MAIL_PASS);
        $m->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $m->Port       = 587;
        $m->CharSet    = 'UTF-8';
        $m->Timeout    = 15;
        $m->setFrom(MAIL_USER, MAIL_FROM_NAME);
        $m->addAddress($to, $name);
        $m->isHTML(true);
        $m->Subject = $subject;
        $m->Body    = $html;
        $m->AltBody = $text ?: strip_tags($html);
        $m->send();
        return true;
    } catch (\Throwable $e) {
        $GLOBALS['delivery_error'] = isset($m) ? $m->ErrorInfo : $e->getMessage();
        return false;
    }
}

function code_email_html($name, $code, $purpose) {
    $what = $purpose === 'reset' ? 'reset your password' : 'verify your account';
    return '<div style="font-family:Segoe UI,Arial,sans-serif;max-width:480px;margin:auto;border:1px solid #e2d6fb;border-radius:16px;padding:24px">'
        . '<h2 style="color:#6d28d9;margin:0 0 8px">Connector</h2>'
        . '<p>Hello ' . htmlspecialchars($name) . ',</p><p>Use this code to ' . $what . ':</p>'
        . '<p style="font-size:34px;letter-spacing:8px;font-weight:bold;color:#7c3aed;background:#f3edff;border-radius:12px;text-align:center;padding:14px">' . $code . '</p>'
        . '<p style="color:#666;font-size:13px">The code is valid for 10 minutes. If you did not ask for it, ignore this message.</p></div>';
}

// Sends a 6-digit code to the person's email or phone (SMS). Returns true if it was handed to the provider.
function deliver_code($contact, $name, $code, $purpose = 'verify') {
    unset($GLOBALS['delivery_error']);
    if (strpos($contact, '@') !== false) {
        $subject = $purpose === 'reset' ? 'Connector: your password reset code' : 'Connector: your verification code';
        return send_email($contact, $name, $subject, code_email_html($name, $code, $purpose), "Your Connector code is $code (valid 10 minutes)");
    }
    require_once __DIR__ . '/sms.php';
    return send_sms($contact, "Connector code: $code (valid 10 minutes). Do not share it.");
}

function new_code() { return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT); }

// Verification code for a new sponsor. true = really sent (they must read it in their email inbox / SMS messages).
function issue_verification_code($user) {
    $code = new_code();
    db('UPDATE users SET verification_code=?, code_expires=DATE_ADD(NOW(), INTERVAL 10 MINUTE), is_verified=0 WHERE id=?', 'si', $code, $user['id']);
    $sent = deliver_code($user['contact_info'], $user['full_name'], $code, 'verify');
    unset($_SESSION['test_code']);
    $_SESSION['code_sent'] = $sent;
    $_SESSION['code_error'] = $sent ? '' : ($GLOBALS['delivery_error'] ?? '');
    if (!$sent && SHOW_CODE_IF_SEND_FAILS) $_SESSION['test_code'] = $code;
    $_SESSION['pending_uid'] = (int)$user['id'];
    return $sent;
}

// Password-reset code (sponsors). Same delivery rules.
function issue_reset_code($user) {
    $code = new_code();
    db('UPDATE users SET reset_code=?, reset_expires=DATE_ADD(NOW(), INTERVAL 10 MINUTE) WHERE id=?', 'si', $code, $user['id']);
    $sent = deliver_code($user['contact_info'], $user['full_name'], $code, 'reset');
    unset($_SESSION['test_code']);
    $_SESSION['code_sent'] = $sent;
    $_SESSION['code_error'] = $sent ? '' : ($GLOBALS['delivery_error'] ?? '');
    if (!$sent && SHOW_CODE_IF_SEND_FAILS) $_SESSION['test_code'] = $code;
    $_SESSION['reset_uid'] = (int)$user['id'];
    return $sent;
}
