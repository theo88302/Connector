<?php
require_once 'layout.php';
require_once 'mailer.php';
require_lang();
if (current_user()) { header('Location: dashboard.php'); exit; }

$error = '';
$role = $_POST['role'] ?? ($_SESSION['role'] ?? '');
$ident = trim($_POST['identifier'] ?? '');

// Find an account by username / child number / email / phone for a given role.
function find_account($role, $ident) {
    if ($role === 'child') {
        return row("SELECT * FROM users WHERE role='child' AND (username=? OR child_number=?) LIMIT 1", 'ss', $ident, strtoupper(preg_replace('/\s+/', '', $ident)));
    }
    $c = check_contact($ident);                      // turns 0788 123 456 into +250788123456, lower-cases emails
    $alt = $c['value'] !== '' ? $c['value'] : $ident;
    return row("SELECT * FROM users WHERE role='sponsor' AND (username=? OR contact_info=? OR contact_info=?) LIMIT 1", 'sss', $ident, $ident, $alt);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass = $_POST['password'] ?? '';
    if (!in_array($role, ['child', 'sponsor'], true)) $error = t('select_role');
    elseif ($ident === '' || $pass === '') $error = t('err_required');
    else {
        $u = find_account($role, $ident);
        if (!$u) {
            $other = find_account($role === 'child' ? 'sponsor' : 'child', $ident);
            $error = $other ? t('err_wrong_role') : t($role === 'child' ? 'err_no_child' : 'err_no_sponsor');
        } elseif (!password_verify($pass, $u['password'])) {
            $error = t('err_wrong_password');
        } else {
            if (!$u['is_verified']) {                 // sponsor who never entered the code
                issue_verification_code($u);
                header('Location: verify_code.php');
                exit;
            }
            login_user($u['id']);
            header('Location: dashboard.php');
            exit;
        }
    }
}
auth_start(t('login'), ['switcher' => 'login.php']);
?>
<h1>👋 <?= e(t('login')) ?></h1>
<p class="muted"><?= e(t('login_intro')) ?></p>
<?php if ($error): ?><div class="alert alert-err" role="alert"><?= icon('x', 20) ?><div><?= e($error) ?></div></div><?php endif; ?>
<form method="post" class="form" autocomplete="off">
  <div class="field"><label for="loginRole"><?= e(t('role')) ?> *</label>
    <div class="input-wrap"><span class="ii"><?= icon('users', 20) ?></span>
      <select name="role" id="loginRole" required>
        <option value=""><?= e(t('select_role')) ?></option>
        <option value="child" <?= $role === 'child' ? 'selected' : '' ?>>🧒 <?= e(t('child')) ?></option>
        <option value="sponsor" <?= $role === 'sponsor' ? 'selected' : '' ?>>🤝 <?= e(t('sponsor')) ?></option>
      </select></div></div>

  <div class="field"><label for="identifier" id="identLabel"
      data-child="<?= e(t('login_child_id')) ?>" data-sponsor="<?= e(t('login_sponsor_id')) ?>"><?= e($role === 'sponsor' ? t('login_sponsor_id') : t('login_child_id')) ?> *</label>
    <div class="input-wrap"><span class="ii"><?= icon('user', 20) ?></span>
      <input type="text" id="identifier" name="identifier" required value="<?= e($ident) ?>" autocapitalize="none"></div></div>

  <div class="field"><label for="pw"><?= e(t('password')) ?> *</label>
    <div class="input-wrap"><span class="ii"><?= icon('lock', 20) ?></span>
      <input type="password" name="password" required id="pw">
      <?= eye_btn('pw') ?></div></div>

  <button class="btn btn-primary btn-block btn-lg" type="submit"><?= e(t('login')) ?> <?= icon('right', 18) ?></button>
  <p class="center small"><a href="forgot_password.php"><?= icon('lock', 14) ?> <?= e(t('forgot_password')) ?></a></p>
</form>
<div class="divider"><span><?= e(t('new_here')) ?></span></div>
<a class="btn btn-soft btn-block" href="language.php"><?= icon('plus', 18) ?> <?= e(t('create_account')) ?></a>
<p class="center small"><a href="how_it_works.php"><?= icon('info', 14) ?> <?= e(t('how_it_works')) ?></a></p>
<?php auth_end(); ?>
