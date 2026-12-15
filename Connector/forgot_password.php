<?php
require_once 'layout.php';
require_once 'mailer.php';
require_lang();
if (current_user()) { header('Location: dashboard.php'); exit; }

$as = ($_GET['as'] ?? $_POST['as'] ?? 'sponsor') === 'child' ? 'child' : 'sponsor';
$error = '';
$months = month_names();

// 5 wrong tries lock password reset for that account for 15 minutes
function reset_fail($u) {
    $n = (int)$u['reset_attempts'] + 1;
    if ($n >= 5) db('UPDATE users SET reset_attempts=0, locked_until=DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id=?', 'i', $u['id']);
    else db('UPDATE users SET reset_attempts=? WHERE id=?', 'ii', $n, $u['id']);
}
function is_locked($u) { return $u['locked_until'] && strtotime($u['locked_until']) > time(); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ident = trim($_POST['identifier'] ?? '');
    if ($ident === '') $error = t('err_required');
    elseif ($as === 'sponsor') {
        $c = check_contact($ident);
        $alt = $c['value'] !== '' ? $c['value'] : $ident;
        $u = row("SELECT * FROM users WHERE role='sponsor' AND is_verified=1 AND (username=? OR contact_info=? OR contact_info=?) LIMIT 1", 'sss', $ident, $ident, $alt);
        if (!$u) $error = t('err_reset_identity');
        elseif (is_locked($u)) $error = t('err_locked');
        else { issue_reset_code($u); header('Location: reset_password.php'); exit; }
    } else {
        $u = row("SELECT * FROM users WHERE role='child' AND (username=? OR child_number=?) LIMIT 1", 'ss', $ident, strtoupper(preg_replace('/\s+/', '', $ident)));
        $pw = $_POST['new_password'] ?? ''; $pw2 = $_POST['new_password2'] ?? '';
        $dob = sprintf('%04d-%02d-%02d', (int)($_POST['year'] ?? 0), (int)($_POST['month'] ?? 0), (int)($_POST['day'] ?? 0));
        if (!$u) $error = t('err_reset_identity');
        elseif (is_locked($u)) $error = t('err_locked');
        elseif (mb_strtolower(trim($_POST['full_name'] ?? '')) !== mb_strtolower($u['full_name']) || $dob !== $u['dob']) { reset_fail($u); $error = t('err_reset_identity'); }
        elseif (strlen($pw) < 6) $error = t('err_password');
        elseif ($pw !== $pw2) $error = t('err_pw_match');
        else {
            db('UPDATE users SET password=?, reset_attempts=0, locked_until=NULL WHERE id=?', 'si', password_hash($pw, PASSWORD_DEFAULT), $u['id']);
            flash(t('reset_done'));
            header('Location: login.php'); exit;
        }
    }
}
auth_start(t('forgot_password'), ['switcher' => 'forgot_password.php', 'wide' => $as === 'child']);
?>
<h1>🔑 <?= e(t('forgot_password')) ?></h1>
<p class="muted"><?= e(t('forgot_help')) ?></p>
<div class="method-tabs tabs-links">
  <a class="mt <?= $as === 'sponsor' ? 'on' : '' ?>" href="forgot_password.php?as=sponsor"><span><?= icon('mail', 18) ?> <?= e(t('sponsor')) ?></span></a>
  <a class="mt <?= $as === 'child' ? 'on' : '' ?>" href="forgot_password.php?as=child"><span><?= icon('user', 18) ?> <?= e(t('child')) ?></span></a>
</div>
<?php if ($error): ?><div class="alert alert-err" role="alert"><?= icon('x', 20) ?><div><?= e($error) ?></div></div><?php endif; ?>
<?php help_box(t($as === 'sponsor' ? 'forgot_sponsor_help' : 'forgot_child_help')); ?>

<form method="post" class="form" autocomplete="off">
  <input type="hidden" name="as" value="<?= e($as) ?>">
  <div class="field"><label for="identifier"><?= e(t($as === 'sponsor' ? 'login_sponsor_id' : 'login_child_id')) ?> *</label>
    <div class="input-wrap"><span class="ii"><?= icon('user', 20) ?></span>
      <input type="text" id="identifier" name="identifier" required value="<?= e($_POST['identifier'] ?? '') ?>" autocapitalize="none"></div></div>

  <?php if ($as === 'child'): ?>
    <div class="field"><label for="fn"><?= e(t('full_name')) ?> *</label>
      <div class="input-wrap"><span class="ii"><?= icon('user', 20) ?></span><input type="text" id="fn" name="full_name" required value="<?= e($_POST['full_name'] ?? '') ?>"></div></div>
    <div class="field"><label><?= e(t('dob')) ?> *</label>
      <div class="dob-row">
        <select name="day" required><option value=""><?= e(t('day')) ?></option><?php for ($d = 1; $d <= 31; $d++): ?><option value="<?= $d ?>" <?= (string)$d === ($_POST['day'] ?? '') ? 'selected' : '' ?>><?= $d ?></option><?php endfor; ?></select>
        <select name="month" required><option value=""><?= e(t('month')) ?></option><?php foreach ($months as $i => $mn): ?><option value="<?= $i + 1 ?>" <?= (string)($i + 1) === ($_POST['month'] ?? '') ? 'selected' : '' ?>><?= e($mn) ?></option><?php endforeach; ?></select>
        <select name="year" required><option value=""><?= e(t('year')) ?></option><?php for ($y = (int)date('Y'); $y >= 1990; $y--): ?><option value="<?= $y ?>" <?= (string)$y === ($_POST['year'] ?? '') ? 'selected' : '' ?>><?= $y ?></option><?php endfor; ?></select>
      </div></div>
    <div class="field"><label for="np1"><?= e(t('new_password')) ?> *</label>
      <div class="input-wrap"><span class="ii"><?= icon('lock', 20) ?></span><input type="password" name="new_password" id="np1" required minlength="6"><?= eye_btn('np1') ?></div>
      <small><?= e(t('hint_password')) ?></small></div>
    <div class="field"><label for="np2"><?= e(t('confirm_password')) ?> *</label>
      <div class="input-wrap"><span class="ii"><?= icon('lock', 20) ?></span><input type="password" name="new_password2" id="np2" required minlength="6"><?= eye_btn('np2') ?></div></div>
  <?php endif; ?>

  <button class="btn btn-primary btn-block btn-lg" type="submit"><?= e(t($as === 'sponsor' ? 'send_reset_code' : 'reset_password')) ?> <?= icon('right', 18) ?></button>
</form>
<div class="row-between"><a class="btn btn-ghost" href="login.php"><?= icon('left', 18) ?> <?= e(t('back_to_login')) ?></a></div>
<?php auth_end(); ?>
