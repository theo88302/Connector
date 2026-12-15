<?php
require_once 'dbconnection.php';
$lang = $_GET['lang'] ?? '';
if (in_array($lang, ['en', 'rw', 'fr'], true)) {
    $_SESSION['lang'] = $lang;
    if (!empty($_SESSION['uid'])) db('UPDATE users SET language=? WHERE id=?', 'si', $lang, $_SESSION['uid']);
}
// only allow redirects to our own pages
$allowed = ['language.php', 'role.php', 'login.php', 'register.php', 'verify_code.php', 'how_it_works.php', 'dashboard.php', 'logout.php', 'forgot_password.php', 'reset_password.php'];
$to = $_GET['back'] ?? ($_GET['next'] ?? 'role.php');
header('Location: ' . (in_array($to, $allowed, true) ? $to : 'role.php'));
exit;
