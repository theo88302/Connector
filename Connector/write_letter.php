<?php
require_once 'layout.php';
$me = require_login();

// Pressing Reply marks the letter you are answering as read (removes the NEW badge).
if (!empty($_GET['reply'])) {
    db('UPDATE letters SET is_read=1, read_at=IFNULL(read_at, NOW()) WHERE id=? AND receiver_id=?', 'ii', (int)$_GET['reply'], $me['id']);
}
$to = (int)($_GET['to'] ?? 0);
$recipient = $to ? row('SELECT id, role, is_verified, full_name, username, profile_image, last_seen FROM users WHERE id=?', 'i', $to) : null;
if ($recipient && !can_contact($me, $recipient)) $recipient = null;
$people = [];
if (!$recipient) {
    foreach (rows('SELECT id, role, is_verified, full_name, username FROM users WHERE is_verified=1 AND id<>? ORDER BY full_name LIMIT 300', 'i', $me['id']) as $p) {
        if (can_contact($me, $p)) $people[] = $p;
    }
}
$voiceMode = !empty($_GET['voice']);

$replySubject = '';
if (!empty($_GET['reply'])) {
    $orig = row('SELECT subject FROM letters WHERE id=? AND (receiver_id=? OR sender_id=?)', 'iii', (int)$_GET['reply'], $me['id'], $me['id']);
    if ($orig) $replySubject = (stripos($orig['subject'], 'Re:') === 0 ? '' : 'Re: ') . $orig['subject'];
} elseif ($voiceMode) {
    $replySubject = '🎙 ' . t('voice_btn');
}

layout_start('write');
page_head(t('write_letter'), 'help_write', 'send');
?>
<form method="post" action="send_letter.php" enctype="multipart/form-data" class="form panel" id="letterForm">
  <?php if ($recipient): ?>
    <div class="to-box"><?= avatar($recipient, 52) ?><div><small class="muted"><?= e(t('to')) ?></small><br><strong><?= e($recipient['full_name']) ?></strong> <?= role_pill($recipient['role']) ?><br><?= presence_html($recipient) ?></div>
      <div class="to-calls">
        <a class="btn btn-soft btn-sm" href="chat.php?with=<?= (int)$recipient['id'] ?>"><?= icon('chat', 16) ?> <?= e(t('chat_btn')) ?></a>
        <a class="btn btn-soft btn-sm" href="call.php?start=audio&to=<?= (int)$recipient['id'] ?>"><?= icon('phone', 16) ?> <?= e(t('audio_call')) ?></a>
        <a class="btn btn-soft btn-sm" href="call.php?start=video&to=<?= (int)$recipient['id'] ?>"><?= icon('video', 16) ?> <?= e(t('video_call')) ?></a>
      </div></div>
    <input type="hidden" name="to" value="<?= (int)$recipient['id'] ?>">
  <?php else: ?>
    <div class="field"><label><?= e(t('choose_recipient')) ?> *</label>
      <select name="to" required>
        <option value="">—</option>
        <?php foreach ($people as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['full_name']) ?> (@<?= e($p['username']) ?> · <?= e(t($p['role'])) ?>)</option><?php endforeach; ?>
      </select>
      <small><a href="dashboard.php?page=search"><?= icon('search', 14) ?> <?= e(t('search_who')) ?></a></small></div>
  <?php endif; ?>

  <div class="field"><label><?= e(t('subject')) ?> *</label>
    <input type="text" name="subject" required maxlength="255" value="<?= e($replySubject) ?>"></div>

  <div class="field"><label><?= e(t('message_optional')) ?></label>
    <textarea name="message" rows="8"></textarea></div>

  <div class="field voice-box <?= $voiceMode ? 'highlight' : '' ?>"><label><?= icon('mic', 18) ?> <?= e(t('record_voice')) ?></label>
    <small><?= e(t('voice_help')) ?></small>
    <div class="btn-row">
      <button type="button" class="btn btn-primary" id="recStart"><?= icon('mic', 18) ?> <?= e(t('record_voice')) ?></button>
      <button type="button" class="btn btn-danger hidden" id="recStop">⏹ <?= e(t('stop_recording')) ?></button>
      <span id="recStatus" class="rec-status muted" data-text="<?= e(t('recording')) ?>"></span>
      <span id="recTime" class="rec-time hidden">00:00</span>
    </div>
    <input type="file" name="voice" id="voiceInput" class="hidden">
    <audio id="voicePreview" controls class="hidden"></audio>
    <button type="button" class="btn btn-ghost btn-sm hidden" id="recAgain"><?= e(t('record_again')) ?></button>
  </div>

  <div class="field"><label><?= icon('clip', 18) ?> <?= e(t('attach_file')) ?></label>
    <input type="file" name="attachment" id="attachInput">
    <div id="attachPreview" class="attach-preview"></div>
  </div>

  <div class="field"><label><?= e(t('translate_to')) ?></label>
    <select name="translate_to">
      <option value="none"><?= e(t('no_translation')) ?></option>
      <option value="en">English</option>
      <option value="rw">Kinyarwanda</option>
      <option value="fr">Français</option>
    </select>
    <small><?= e(t('translate_hint')) ?></small></div>

  <div class="btn-row">
    <button class="btn btn-primary btn-lg" type="submit" id="sendBtn" data-sending="<?= e(t('sending')) ?>"><?= icon('send', 20) ?> <?= e(t('send')) ?></button>
    <a class="btn btn-soft btn-lg" href="dashboard.php"><?= e(t('cancel')) ?></a>
  </div>
</form>
<?php layout_end(); ?>
