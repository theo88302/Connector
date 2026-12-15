<?php
require_once 'layout.php';
require_once 'mailer.php';
require_lang();
if (current_user()) { header('Location: dashboard.php'); exit; }
$uid = $_SESSION['reset_uid'] ?? 0;
$u = $uid ? row('SELECT * FROM users WHERE id=?', 'i', $uid) : null;
if (!$u) { header('Location: forgot_password.php'); exit; }

$error = '';
if (isset($_GET['resend'])) { issue_reset_code($u); flash(t('code_sent')); header('Location: reset_password.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = preg_replace('/\D/', '', $_POST['code'] ?? '');
    $pw = $_POST['new_password'] ?? ''; $pw2 = $_POST['new_password2'] ?? '';
    if ($u['locked_until'] && strtotime($u['locked_until']) > time()) $error = t('err_locked');
    elseif (!$u['reset_expires'] || strtotime($u['reset_expires']) < time()) $error = t('err_code_expired');
    elseif (strlen($code) !== 6 || !hash_equals((string)$u['reset_code'], $code)) {
        $n = (int)$u['reset_attempts'] + 1;
        if ($n >= 5) { db('UPDATE users SET reset_attempts=0, reset_code=NULL, locked_until=DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id=?', 'i', $u['id']); $error = t('err_locked'); }
        else { db('UPDATE users SET reset_attempts=? WHERE id=?', 'ii', $n, $u['id']); $error = t('err_code'); }
    }
    elseif (strlen($pw) < 6) $error = t('err_password');
    elseif ($pw !== $pw2) $error = t('err_pw_match');
    else {
        db('UPDATE users SET password=?, reset_code=NULL, reset_expires=NULL, reset_attempts=0, locked_until=NULL WHERE id=?', 'si', password_hash($pw, PASSWORD_DEFAULT), $u['id']);
        unset($_SESSION['reset_uid'], $_SESSION['test_code'], $_SESSION['code_sent']);
        flash(t('reset_done'));
        header('Location: login.php'); exit;
    }
}
$isEmail = strpos($u['contact_info'], '@') !== false;
auth_start(t('reset_password'), ['switcher' => 'reset_password.php']);
?>
<h1><?= $isEmail ? '📧' : '📱' ?> <?= e(t('reset_password')) ?></h1>
<p class="muted"><?= e(t('code_sent_to')) ?> <strong><?= e($u['contact_info']) ?></strong>. <?= e(t('code_expires')) ?></p>
<?php if (!empty($_SESSION['code_sent'])): ?>
  <div class="alert alert-ok"><?= icon('check', 20) ?><div><?= e(t($isEmail ? 'code_in_email' : 'code_in_sms')) ?></div></div>
<?php elseif (empty($_SESSION['test_code'])): ?>
  <div class="alert alert-err"><?= icon('x', 20) ?><div><?= e(t('code_not_sent')) ?></div></div>
<?php endif; ?>
<?php if (!empty($_SESSION['test_code'])): ?>
  <div class="alert alert-warn"><?= icon('info', 20) ?><div><?= e(t('test_mode')) ?>
    <?php if (DEBUG_TOOLS && !empty($_SESSION['code_error'])): ?><br><small><?= e($_SESSION['code_error']) ?></small><?php endif; ?>
    <div class="code-box"><strong class="code-show" id="testCode"><?= e($_SESSION['test_code']) ?></strong>
      <button type="button" class="btn btn-soft btn-sm" id="copyCode" data-done="<?= e(t('copied')) ?>"><?= icon('copy', 16) ?> <span><?= e(t('copy_code')) ?></span></button></div></div></div>
<?php endif; ?>
<?php if ($error): ?><div class="alert alert-err" role="alert"><?= icon('x', 20) ?><div><?= e($error) ?></div></div><?php endif; ?>

<form method="post" class="form" autocomplete="off">
  <div class="field"><label for="codeInput"><?= e(t('verify')) ?> *</label>
    <input class="code-input" id="codeInput" type="text" name="code" inputmode="numeric" maxlength="12" required autocomplete="one-time-code" placeholder="000000">
    <div class="btn-row"><button type="button" class="btn btn-soft btn-sm" id="pasteCode" data-fail="<?= e(t('paste_fail')) ?>"><?= icon('copy', 16) ?> <span><?= e(t('paste_code')) ?></span></button></div>
    <small><?= e(t('verify_tip')) ?></small></div>
  <div class="field"><label for="np1"><?= e(t('new_password')) ?> *</label>
    <div class="input-wrap"><span class="ii"><?= icon('lock', 20) ?></span><input type="password" name="new_password" id="np1" required minlength="6"><?= eye_btn('np1') ?></div>
    <small><?= e(t('hint_password')) ?></small></div>
  <div class="field"><label for="np2"><?= e(t('confirm_password')) ?> *</label>
    <div class="input-wrap"><span class="ii"><?= icon('lock', 20) ?></span><input type="password" name="new_password2" id="np2" required minlength="6"><?= eye_btn('np2') ?></div></div>
  <button class="btn btn-primary btn-block btn-lg" type="submit"><?= icon('check', 20) ?> <?= e(t('reset_password')) ?></button>
</form>
<div class="row-between">
  <a class="btn btn-ghost" href="forgot_password.php"><?= icon('left', 18) ?> <?= e(t('back')) ?></a>
  <a href="reset_password.php?resend=1"><?= e(t('resend')) ?></a>
</div>
<?php auth_end(); ?>
