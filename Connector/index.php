<?php
require_once 'dbconnection.php';
if (current_user()) { header('Location: dashboard.php'); exit; }
header('Location: ' . (empty($_SESSION['lang']) ? 'language.php' : 'login.php'));
exit;
