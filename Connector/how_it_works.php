<?php
require_once 'layout.php';
if (empty($_SESSION['lang'])) $_SESSION['lang'] = 'en';
$back = current_user() ? 'dashboard.php' : 'login.php';
auth_start(t('how_it_works'), ['wide' => true, 'switcher' => 'how_it_works.php']);
?>
<h1><?= e(t('how_it_works')) ?></h1>
<p class="muted"><?= e(t('hiw_intro')) ?></p>
<ol class="hiw">
  <?php for ($i = 1; $i <= 5; $i++): ?>
    <li><?= e(t('hiw_' . $i)) ?></li>
  <?php endfor; ?>
</ol>
<a class="btn btn-ghost" href="<?= $back ?>"><?= e(t('back')) ?></a>
<?php auth_end(); ?>
