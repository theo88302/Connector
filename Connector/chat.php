<?php
require_once 'layout.php';
$me = require_login();

// one chat bubble (the same markup is built again in chat.js for new messages)
function chat_bubble($m, $meId) {
    $mine = (int)$m['sender_id'] === (int)$meId;
    $ticks = '';
    if ($mine) {
        $ticks = '<span class="ticks ' . ($m['is_read'] ? 'read' : 'sent') . '" data-tick="' . (int)$m['id'] . '">'
               . icon($m['is_read'] ? 'checks' : 'check', 16) . '<em>' . e($m['is_read'] ? t('msg_read') : t('msg_sent')) . '</em></span>';
    }
    $body = !empty($m['attachment'])
        ? '<audio controls preload="none" src="chat_api.php?action=file&id=' . (int)$m['id'] . '"></audio>'
        : '<span class="txt">' . nl2br(e($m['body'])) . '</span>';
    return '<div class="msg ' . ($mine ? 'me' : 'them') . '" data-id="' . (int)$m['id'] . '"><div class="bubble">' . $body
         . '<span class="meta">' . e(date('H:i', strtotime($m['created_at']))) . $ticks . '</span></div></div>';
}

$withId = (int)($_GET['with'] ?? 0);
$other = $withId ? row('SELECT id, role, is_verified, full_name, username, profile_image, last_seen FROM users WHERE id=?', 'i', $withId) : null;
if ($other && !can_contact($me, $other)) $other = null;

/* ---------------- list of conversations ---------------- */
if (!$other) {
    $uid = $me['id'];
    $chats = rows("SELECT u.id, u.role, u.full_name, u.username, u.profile_image, u.last_seen,
        (SELECT m.body FROM messages m WHERE (m.sender_id=u.id AND m.receiver_id=?) OR (m.sender_id=? AND m.receiver_id=u.id) ORDER BY m.id DESC LIMIT 1) last_body,
        (SELECT m.attachment FROM messages m WHERE (m.sender_id=u.id AND m.receiver_id=?) OR (m.sender_id=? AND m.receiver_id=u.id) ORDER BY m.id DESC LIMIT 1) last_att,
        (SELECT m.created_at FROM messages m WHERE (m.sender_id=u.id AND m.receiver_id=?) OR (m.sender_id=? AND m.receiver_id=u.id) ORDER BY m.id DESC LIMIT 1) last_time,
        (SELECT COUNT(*) FROM messages m WHERE m.sender_id=u.id AND m.receiver_id=? AND m.is_read=0) unread
      FROM users u WHERE u.id IN (SELECT IF(sender_id=?, receiver_id, sender_id) FROM messages WHERE sender_id=? OR receiver_id=?)
      ORDER BY last_time DESC", 'iiiiiiiiii', $uid, $uid, $uid, $uid, $uid, $uid, $uid, $uid, $uid, $uid);
    layout_start('chat');
    page_head(t('chats'), 'chats_help', 'chat');
    ?>
    <div class="btn-row"><a class="btn btn-primary btn-lg" href="dashboard.php?page=search"><?= icon('plus', 20) ?> <?= e(t('start_chat')) ?></a></div>
    <?php if (!$chats): ?><div class="empty"><?= icon('chat', 40) ?><p><?= e(t('no_chats')) ?></p></div><?php endif; ?>
    <ul class="chat-list">
      <?php foreach ($chats as $c): ?>
        <li><a href="chat.php?with=<?= (int)$c['id'] ?>" class="<?= $c['unread'] ? 'unread' : '' ?>">
          <?= avatar($c, 56) ?>
          <div class="cl-body">
            <div class="cl-top"><strong><?= e($c['full_name']) ?></strong> <?= role_pill($c['role']) ?> <small class="muted cl-time"><?= e(date('d M H:i', strtotime($c['last_time']))) ?></small></div>
            <div class="cl-last"><?= $c['last_att'] ? icon('mic', 14) . ' ' . e(t('voice_message')) : e(mb_strimwidth((string)$c['last_body'], 0, 70, '…')) ?></div>
            <?= presence_html($c) ?>
          </div>
          <?php if ($c['unread']): ?><span class="chat-badge" style="display:inline-flex"><?= (int)$c['unread'] ?></span><?php endif; ?>
        </a></li>
      <?php endforeach; ?>
    </ul>
    <?php
    layout_end();
    exit;
}

/* ---------------- one conversation ---------------- */
db('UPDATE messages SET is_read=1, read_at=NOW() WHERE sender_id=? AND receiver_id=? AND is_read=0', 'ii', $other['id'], $me['id']);
$msgs = rows('SELECT * FROM (SELECT * FROM messages WHERE (sender_id=? AND receiver_id=?) OR (sender_id=? AND receiver_id=?) ORDER BY id DESC LIMIT 100) t ORDER BY id',
             'iiii', $me['id'], $other['id'], $other['id'], $me['id']);
$lastId = $msgs ? (int)end($msgs)['id'] : 0;
$strings = ['typing' => t('is_typing'), 'recording' => t('is_recording'), 'sent' => t('msg_sent'), 'read' => t('msg_read'),
            'rec' => t('you_recording'), 'voice' => t('voice_message')];
layout_start('chat');
?>
<nav class="crumbs"><a href="dashboard.php"><?= icon('home', 16) ?> <?= e(t('home')) ?></a><span>›</span><a href="chat.php"><?= e(t('chats')) ?></a><span>›</span><strong><?= e($other['full_name']) ?></strong></nav>
<section class="chat" id="chat" data-with="<?= (int)$other['id'] ?>" data-me="<?= (int)$me['id'] ?>" data-last="<?= $lastId ?>"
         data-t="<?= e(json_encode($strings, JSON_UNESCAPED_UNICODE)) ?>">
  <header class="chat-head">
    <a class="icon-btn" href="chat.php" aria-label="<?= e(t('back')) ?>"><?= icon('left', 20) ?></a>
    <?= avatar($other, 48) ?>
    <div class="chat-who">
      <strong><?= e($other['full_name']) ?></strong> <?= role_pill($other['role']) ?>
      <div class="chat-status" id="chatStatus"><?= presence_html($other) ?></div>
      <div class="chat-live hidden" id="chatLive"></div>
    </div>
    <div class="chat-actions">
      <a class="btn btn-soft btn-sm" href="call.php?start=audio&to=<?= (int)$other['id'] ?>"><?= icon('phone', 16) ?></a>
      <a class="btn btn-soft btn-sm" href="call.php?start=video&to=<?= (int)$other['id'] ?>"><?= icon('video', 16) ?></a>
    </div>
  </header>

  <div class="chat-body" id="chatBody" aria-live="polite">
    <?php if (!$msgs): ?><div class="chat-empty" id="chatEmpty"><?= e(t('chat_hello')) ?></div><?php endif; ?>
    <?php foreach ($msgs as $m) echo chat_bubble($m, $me['id']); ?>
  </div>

  <div class="rec-bar hidden" id="recBar">
    <span class="rec-dot"></span><strong id="recLabel"><?= e(t('you_recording')) ?></strong><span id="recClock">00:00</span>
    <button type="button" class="btn btn-ghost btn-sm" id="recCancel"><?= icon('x', 16) ?> <?= e(t('cancel')) ?></button>
    <button type="button" class="btn btn-primary btn-sm" id="recSend"><?= icon('send', 16) ?> <?= e(t('chat_send')) ?></button>
  </div>
  <form class="chat-form" id="chatForm" autocomplete="off">
    <textarea id="chatInput" rows="1" maxlength="2000" placeholder="<?= e(t('chat_placeholder')) ?>"></textarea>
    <button type="button" class="btn btn-soft chat-mic" id="chatMic" aria-label="<?= e(t('record_voice')) ?>"><?= icon('mic', 22) ?></button>
    <button type="submit" class="btn btn-primary chat-send" aria-label="<?= e(t('chat_send')) ?>"><?= icon('send', 20) ?></button>
  </form>
</section>
<script src="chat.js"></script>
<?php layout_end(); ?>
