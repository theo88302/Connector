<?php
require_once 'layout.php';
require_once 'mailer.php';
require_lang();
$uid = $_SESSION['pending_uid'] ?? 0;
$u = $uid ? row('SELECT * FROM users WHERE id=?', 'i', $uid) : null;
if (!$u || $u['is_verified']) { header('Location: ' . ($u ? 'login.php' : 'language.php')); exit; }

$error = '';
if (isset($_GET['resend'])) {
    issue_verification_code($u);
    flash(t('code_sent'));
    header('Location: verify_code.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = preg_replace('/\D/', '', $_POST['code'] ?? '');     // pasted "123 456" or "123-456" works too
    $expired = !$u['code_expires'] || strtotime($u['code_expires']) < time();
    if ($expired) $error = t('err_code_expired');
    elseif (strlen($code) === 6 && hash_equals((string)$u['verification_code'], $code)) {
        db('UPDATE users SET is_verified=1, verification_code=NULL, code_expires=NULL WHERE id=?', 'i', $u['id']);
        login_user($u['id']);                          // auto-verify + auto-login
        header('Location: dashboard.php?welcome=1');
        exit;
    } else $error = t('err_code');
}
$isEmail = strpos($u['contact_info'], '@') !== false;
auth_start(t('verify_title'), ['switcher' => 'verify_code.php']);
?>
<h1><?= $isEmail ? '📧' : '📱' ?> <?= e(t('verify_title')) ?></h1>
<p class="muted"><?= e(t('code_sent_to')) ?> <strong><?= e($u['contact_info']) ?></strong>. <?= e(t('code_expires')) ?></p>
<?php if (!empty($_SESSION['code_sent'])): ?>
  <div class="alert alert-ok"><?= icon('check', 20) ?><div><?= e(t($isEmail ? 'code_in_email' : 'code_in_sms')) ?></div></div>
<?php elseif (empty($_SESSION['test_code'])): ?>
  <div class="alert alert-err"><?= icon('x', 20) ?><div><?= e(t('code_not_sent')) ?></div></div>
<?php endif; ?>
<?php if ($isEmail) help_box(t('check_spam')); ?>

<?php if (!empty($_SESSION['test_code'])): ?>
  <div class="alert alert-warn"><?= icon('info', 20) ?><div>
    <?= e(t('test_mode')) ?>
    <?php if (DEBUG_TOOLS && !empty($_SESSION['code_error'])): ?><br><small><?= e($_SESSION['code_error']) ?></small><?php endif; ?>
    <div class="code-box"><strong class="code-show" id="testCode"><?= e($_SESSION['test_code']) ?></strong>
      <button type="button" class="btn btn-soft btn-sm" id="copyCode" data-done="<?= e(t('copied')) ?>"><?= icon('copy', 16) ?> <span><?= e(t('copy_code')) ?></span></button></div>
  </div></div>
<?php endif; ?>
<?php if ($error): ?><div class="alert alert-err" role="alert"><?= icon('x', 20) ?><div><?= e($error) ?></div></div><?php endif; ?>

<form method="post" class="form" id="codeForm">
  <div class="field"><label for="codeInput"><?= e(t('verify')) ?> *</label>
    <input class="code-input" id="codeInput" type="text" name="code" inputmode="numeric" maxlength="12" required autofocus
           autocomplete="one-time-code" placeholder="000000">
    <div class="btn-row">
      <button type="button" class="btn btn-soft btn-sm" id="pasteCode" data-fail="<?= e(t('paste_fail')) ?>"><?= icon('copy', 16) ?> <span><?= e(t('paste_code')) ?></span></button>
    </div>
    <small><?= e(t('verify_tip')) ?></small>
  </div>
  <button class="btn btn-primary btn-block btn-lg" type="submit"><?= icon('check', 20) ?> <?= e(t('verify')) ?></button>
</form>
<div class="row-between">
  <a class="btn btn-ghost" href="register.php"><?= icon('left', 18) ?> <?= e(t('back')) ?></a>
  <a href="verify_code.php?resend=1"><?= e(t('resend')) ?></a>
</div>
<?php auth_end(); ?>
