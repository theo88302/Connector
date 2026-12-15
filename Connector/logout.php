<?php
require_once 'layout.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lang = $_SESSION['lang'] ?? 'en';
    $_SESSION = [];
    session_destroy();
    session_start();
    session_regenerate_id(true);
    $_SESSION['lang'] = $lang;           // keep the chosen language
    header('Location: login.php');
    exit;
}
if (!current_user()) { header('Location: login.php'); exit; }
require_login();
auth_start(t('logout'));
?>
<h1><?= e(t('logout')) ?></h1>
<p class="muted"><?= e(t('confirm_logout')) ?></p>
<form method="post" class="btn-row">
  <button class="btn btn-primary" type="submit"><?= e(t('logout')) ?></button>
  <a class="btn btn-soft" href="dashboard.php"><?= e(t('cancel')) ?></a>
</form>
<?php auth_end(); ?>
