<?php
require_once 'layout.php';
if (current_user()) { header('Location: dashboard.php'); exit; }
auth_start(t('choose_language'), ['step' => 1]);
$langs = [['en', 'English', '🇬🇧'], ['rw', 'Kinyarwanda', '🇷🇼'], ['fr', 'Français', '🇫🇷']];
?>
<h1><?= e(t('choose_language')) ?></h1>
<p class="muted"><?= e(t('language_help')) ?></p>
<div class="choice-list">
  <?php foreach ($langs as [$c, $name, $flag]): ?>
    <a class="choice <?= cur_lang() === $c && !empty($_SESSION['lang']) ? 'selected' : '' ?>" href="set_language.php?lang=<?= $c ?>&next=role.php">
      <span class="choice-ico"><?= $flag ?></span>
      <span class="choice-text"><strong><?= e($name) ?></strong></span>
    </a>
  <?php endforeach; ?>
</div>
<p class="center small"><?= e(t('have_account')) ?> <a href="login.php"><?= e(t('login')) ?></a></p>
<?php auth_end(); ?>
