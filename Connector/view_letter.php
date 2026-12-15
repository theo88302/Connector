<?php
require_once 'layout.php';
require_once 'translate_helper.php';
$me = require_login();

$id = (int)($_GET['id'] ?? 0);
// Only the sender and the receiver may open a letter or its attachment.
$l = row('SELECT l.*, s.full_name AS sender_name, s.profile_image AS sender_img, r.full_name AS receiver_name
          FROM letters l JOIN users s ON s.id=l.sender_id JOIN users r ON r.id=l.receiver_id
          WHERE l.id=? AND (l.sender_id=? OR l.receiver_id=?)', 'iii', $id, $me['id'], $me['id']);
if (!$l) { header('Location: dashboard.php?page=inbox'); exit; }

$isReceiver = (int)$l['receiver_id'] === (int)$me['id'];
if ($isReceiver && !$l['is_read']) {
    db('UPDATE letters SET is_read=1, read_at=NOW() WHERE id=?', 'i', $id);
    $l['is_read'] = 1;
}

/* ---------- file streaming: ?file=1 (inline preview) or ?file=1&download=1 ---------- */
if (isset($_GET['file'])) {
    $path = UPLOAD_DIR . 'letters/' . $l['attachment'];
    if (!$l['attachment'] || !is_file($path)) { http_response_code(404); exit; }
    session_write_close();                                // do not lock the session during a big download
    $mime = $l['attachment_type'] ?: 'application/octet-stream';
    $safeInline = $mime === 'application/pdf' || preg_match('#^(image/(png|jpeg|gif|webp)|audio/|video/)#', $mime);
    $inline = $safeInline && !isset($_GET['download']);
    header('Content-Type: ' . ($inline ? $mime : 'application/octet-stream'));
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . rawurlencode($l['attachment_name'] ?: 'file') . '"');
    header('Content-Length: ' . filesize($path));
    while (ob_get_level()) ob_end_clean();
    readfile($path);
    exit;
}

/* ---------- optional on-the-fly translation of the view ---------- */
$subject = $l['subject']; $message = $l['message']; $shown = '';
$tr = $_GET['tr'] ?? '';
if (in_array($tr, ['en', 'rw', 'fr'], true)) {
    $GLOBALS['translate_failed'] = false;
    $subject = translate_text($subject, $tr);
    $message = translate_text($message, $tr);
    $shown = $tr;
}

layout_start($isReceiver ? 'inbox' : 'letters');
$fileUrl = 'view_letter.php?id=' . $id . '&file=1';
$mime = $l['attachment_type'] ?? '';
?>
<nav class="crumbs"><a href="dashboard.php"><?= icon('home', 16) ?> <?= e(t('home')) ?></a><span>›</span><a href="dashboard.php?page=<?= $isReceiver ? 'inbox' : 'letters' ?>"><?= e(t($isReceiver ? 'inbox' : 'my_letters')) ?></a><span>›</span><strong><?= e($subject) ?></strong></nav>
<article class="panel letter-view">
  <div class="lv-head">
    <?= avatar(['full_name' => $l['sender_name'], 'profile_image' => $l['sender_img']], 52) ?>
    <div>
      <div><strong><?= e(t('from')) ?>:</strong> <?= e($l['sender_name']) ?> &nbsp; <strong><?= e(t('to')) ?>:</strong> <?= e($l['receiver_name']) ?></div>
      <small class="muted"><?= e(t('sent_on')) ?> <?= e(fmt_date($l['created_at'])) ?></small>
      <?php if (!$isReceiver): ?>
        <div class="read-status <?= $l['is_read'] ? 'read' : 'unread' ?>"><?= icon($l['is_read'] ? 'checks' : 'check', 16) ?>
          <?= $l['is_read'] ? e(tf('letter_read_on', fmt_date($l['read_at'] ?: $l['created_at']))) : e(t('letter_unread')) ?></div>
      <?php endif; ?>
    </div>
  </div>
  <h1><?= e($subject) ?></h1>
  <?php if ($message !== ''): ?><div class="lv-text"><?= nl2br(e($message)) ?></div><?php endif; ?>

  <?php if ($shown && !empty($GLOBALS['translate_failed'])): ?><div class="alert alert-warn"><?= e(t('warn_translate')) ?></div><?php endif; ?>
  <div class="lv-translate small">
    <?= e(t('show_in')) ?>:
    <a href="view_letter.php?id=<?= $id ?>"><?= e(t('original')) ?></a> ·
    <a href="view_letter.php?id=<?= $id ?>&tr=en">English</a> ·
    <a href="view_letter.php?id=<?= $id ?>&tr=rw">Kinyarwanda</a> ·
    <a href="view_letter.php?id=<?= $id ?>&tr=fr">Français</a>
  </div>

  <?php if ($l['attachment']): ?>
    <div class="attach-box">
      <div class="attach-head"><?= icon('clip', 18) ?> <strong><?= e(t('attachment')) ?>:</strong> <?= e($l['attachment_name']) ?></div>
      <?php if (preg_match('#^image/(png|jpeg|gif|webp)$#', $mime)): ?>
        <img class="attach-img" src="<?= $fileUrl ?>" alt="">
      <?php elseif (strpos($mime, 'audio/') === 0): ?>
        <audio controls src="<?= $fileUrl ?>"></audio>
      <?php elseif (strpos($mime, 'video/') === 0): ?>
        <video controls class="attach-video" src="<?= $fileUrl ?>"></video>
      <?php elseif ($mime === 'application/pdf'): ?>
        <iframe class="pdf-frame" src="<?= $fileUrl ?>" title="PDF"></iframe>
      <?php endif; ?>
      <a class="btn btn-soft" href="<?= $fileUrl ?>&download=1"><?= e(t('download')) ?></a>
    </div>
  <?php endif; ?>

  <?php if ($isReceiver): ?>
    <div class="btn-row">
      <a class="btn btn-primary" href="write_letter.php?to=<?= (int)$l['sender_id'] ?>&reply=<?= $id ?>"><?= icon('send', 18) ?> <?= e(t('reply')) ?></a>
      <a class="btn btn-soft" href="call.php?start=audio&to=<?= (int)$l['sender_id'] ?>"><?= icon('phone', 18) ?> <?= e(t('audio_call')) ?></a>
      <a class="btn btn-soft" href="call.php?start=video&to=<?= (int)$l['sender_id'] ?>"><?= icon('video', 18) ?> <?= e(t('video_call')) ?></a>
    </div>
  <?php endif; ?>
</article>
<?php layout_end(); ?>
