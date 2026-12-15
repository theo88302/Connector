<?php
require_once 'dbconnection.php';
require_once 'translate_helper.php';
$me = require_login();
set_time_limit(600);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: write_letter.php'); exit; }

// When the upload is bigger than post_max_size PHP drops $_POST and $_FILES completely.
if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    flash(t('err_upload'), 'err'); header('Location: write_letter.php'); exit;
}

$to = (int)($_POST['to'] ?? 0);
$rec = $to ? row('SELECT id, role, is_verified FROM users WHERE id=?', 'i', $to) : null;
if ($rec && !can_contact($me, $rec)) $rec = null;
$subject = trim($_POST['subject'] ?? '');
$message = trim($_POST['message'] ?? '');
$back = 'write_letter.php' . ($to ? '?to=' . $to : '');
$hasFile = false;
foreach (['attachment', 'voice'] as $f) if (!empty($_FILES[$f]) && $_FILES[$f]['error'] !== UPLOAD_ERR_NO_FILE) $hasFile = true;

if (!$rec)                { flash(t('err_recipient'), 'err'); header('Location: write_letter.php'); exit; }
if ($subject === '')      { flash(t('err_required'), 'err'); header('Location: ' . $back); exit; }
if ($message === '' && !$hasFile) { flash(t('err_empty_letter'), 'err'); header('Location: ' . $back); exit; }   // a voice message or file is enough

/* ---------- attachment (any type, up to 1 GB) or recorded voice ---------- */
$stored = $origName = $mime = null;
$file = null;
foreach (['attachment', 'voice'] as $field) {
    if (!empty($_FILES[$field]) && $_FILES[$field]['error'] !== UPLOAD_ERR_NO_FILE) { $file = $_FILES[$field]; break; }
}
if ($file) {
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] > 1024 * 1024 * 1024) {
        flash(t('err_upload'), 'err'); header('Location: ' . $back); exit;
    }
    $origName = mb_substr(basename(str_replace('\\', '/', $file['name'])), 0, 200);
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    // Block files the web server could execute. Everything else is allowed.
    $blocked = ['php','php3','php4','php5','php7','php8','phtml','phar','pht','phps','cgi','pl','py','asp','aspx','jsp','htaccess','htpasswd','sh','exe','bat','cmd','com','msi','dll','js','html','htm','svg'];
    if (in_array($ext, $blocked, true)) { flash(t('err_upload'), 'err'); header('Location: ' . $back); exit; }
    if (!preg_match('/^[a-z0-9]{1,8}$/', $ext)) $ext = 'bin';
    $dir = UPLOAD_DIR . 'letters/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $stored = bin2hex(random_bytes(16)) . '.' . $ext;      // random name: original name never touches the disk
    if (!move_uploaded_file($file['tmp_name'], $dir . $stored)) { flash(t('err_upload'), 'err'); header('Location: ' . $back); exit; }
    $fi = new finfo(FILEINFO_MIME_TYPE);
    $mime = $fi->file($dir . $stored) ?: 'application/octet-stream';   // detected on the server, not trusted from the browser
    if ($field === 'voice' && $origName === '') $origName = 'voice-message.webm';
}

/* ---------- optional translation (subject + message) before saving ---------- */
$lang = $_POST['translate_to'] ?? 'none';
$GLOBALS['translate_failed'] = false;
if (in_array($lang, ['en', 'rw', 'fr'], true)) {
    $subject = translate_text($subject, $lang);
    $message = $message === '' ? '' : translate_text($message, $lang);
    if (!empty($GLOBALS['translate_failed'])) $lang = $me['language'];   // not translated: keep the original language tag
} else {
    $lang = $me['language'];
}

$st = db('INSERT INTO letters (sender_id, receiver_id, subject, message, language, attachment, attachment_name, attachment_type)
          VALUES (?,?,?,?,?,?,?,?)', 'iissssss',
          $me['id'], $rec['id'], mb_substr($subject, 0, 255), $message, $lang, $stored, $origName, $mime);
if (!$st || $st->affected_rows !== 1) {
    if ($stored) @unlink(UPLOAD_DIR . 'letters/' . $stored);
    flash(t('err_upload'), 'err'); header('Location: ' . $back); exit;
}
if (!empty($GLOBALS['translate_failed'])) flash(t('warn_translate'), 'warn'); else flash(t('sent_ok'));
header('Location: dashboard.php?page=letters');
exit;
