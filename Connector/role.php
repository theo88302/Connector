<?php
require_once 'layout.php';
require_lang();
if (current_user()) { header('Location: dashboard.php'); exit; }

if (isset($_GET['set']) && in_array($_GET['set'], ['child', 'sponsor'], true)) {
    $_SESSION['role'] = $_GET['set'];
    header('Location: register.php');
    exit;
}
auth_start(t('choose_role'), ['step' => 2, 'switcher' => 'role.php']);
?>
<h1><?= e(t('choose_role')) ?></h1>
<p class="muted"><?= e(t('role_help')) ?></p>
<div class="choice-list">
  <a class="choice" href="role.php?set=child">
    <span class="choice-ico">🧒</span>
    <span class="choice-text"><strong><?= e(t('child')) ?></strong><small><?= e(t('child_desc')) ?></small></span>
  </a>
  <a class="choice" href="role.php?set=sponsor">
    <span class="choice-ico">🤝</span>
    <span class="choice-text"><strong><?= e(t('sponsor')) ?></strong><small><?= e(t('sponsor_desc')) ?></small></span>
  </a>
</div>
<div class="row-between">
  <a class="btn btn-ghost" href="language.php"><?= e(t('back')) ?></a>
  <span class="small"><?= e(t('have_account')) ?> <a href="login.php"><?= e(t('login')) ?></a></span>
</div>
<?php auth_end(); ?>
