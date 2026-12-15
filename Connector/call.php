<?php
require_once 'layout.php';
require_once 'call_lib.php';
$me = require_login();

/* ---- start a new call: call.php?start=audio|video&to[]=5&to[]=9  (or to=5,9) ---- */
if (isset($_GET['start'])) {
    $to = $_GET['to'] ?? [];
    if (!is_array($to)) $to = explode(',', (string)$to);
    $cid = call_start($me, $_GET['start'], $to);
    if (!$cid) { flash(t('err_call_user'), 'err'); header('Location: dashboard.php?page=search'); exit; }
    header('Location: call.php?id=' . $cid);
    exit;
}

$cid = (int)($_GET['id'] ?? 0);
$call = row('SELECT * FROM calls WHERE id=?', 'i', $cid);
$mine = $call ? call_participant($cid, $me['id']) : null;
if (!$call || !$mine) { flash(t('err_call_user'), 'err'); header('Location: dashboard.php?page=calls'); exit; }
call_join($cid, $me['id']);          // pressing "Answer" (or refreshing the page) lands here and (re)joins
call_cleanup($cid);
$call = row('SELECT * FROM calls WHERE id=?', 'i', $cid);
$mine = call_participant($cid, $me['id']);
if ($call['status'] !== 'active' || $mine['status'] !== 'joined') {
    flash(t('call_ended'), 'warn');
    header('Location: dashboard.php?page=calls');
    exit;
}

$isVideo = $call['type'] === 'video';
$strings = [
    'https' => t('call_need_https'), 'denied' => t('call_perm_denied'), 'you' => t('you'),
    'ringing' => t('ringing'), 'connecting' => t('connecting'), 'connected' => t('connected'),
    'mute' => t('mute'), 'unmute' => t('unmute'), 'camOff' => t('camera_off'), 'camOn' => t('camera_on'),
    'ended' => t('call_ended'), 'waiting' => t('waiting_others'), 'invite' => t('invite'), 'noUsers' => t('no_results'),
    'timerWaiting' => t('timer_waiting'), 'st_invited' => t('st_invited'), 'st_joined' => t('st_joined'), 'st_declined' => t('st_declined'), 'st_missed' => t('st_missed'), 'st_left' => t('st_left'),
];
head_open(t('calls'), 'callroom');
?>
<div id="room" class="room" data-call="<?= $cid ?>" data-me="<?= (int)$me['id'] ?>" data-type="<?= e($call['type']) ?>"
     data-t="<?= e(json_encode($strings, JSON_UNESCAPED_UNICODE)) ?>" data-back="dashboard.php?page=calls">
  <header class="room-top">
    <div class="room-title">
      <span class="live-dot"></span>
      <strong><?= e($isVideo ? t('video_call') : t('audio_call')) ?></strong>
      <span class="room-status" id="roomStatus"><?= e(t('calling')) ?></span>
    </div>
    <div class="room-timer" title="<?= e(t('duration')) ?>"><?= icon('clock', 16) ?> <span id="callTimer">00:00</span></div>
    <?= clock_html() ?>
  </header>

  <main class="stage" id="stage" aria-live="polite">
    <div class="tile tile-me" id="tile-me">
      <video id="localVideo" autoplay playsinline muted></video>
      <div class="tile-avatar"><?= avatar($me, 96) ?></div>
      <div class="tile-name"><?= e($me['full_name']) ?> (<?= e(t('you')) ?>)</div>
    </div>
  </main>

  <div class="room-help" id="roomHelp"><?= icon('info', 18) ?> <span><?= e(t('call_tip')) ?></span></div>
  <div class="room-error hidden" id="roomError" role="alert"></div>

  <aside class="add-panel hidden" id="addPanel">
    <div class="add-head"><strong><?= icon('users', 18) ?> <?= e(t('add_person')) ?></strong>
      <button type="button" class="icon-x" id="addClose" aria-label="<?= e(t('cancel')) ?>"><?= icon('x', 18) ?></button></div>
    <p class="muted small"><?= e(t('add_person_help')) ?></p>
    <input type="search" id="addSearch" placeholder="<?= e(t('search_name')) ?>">
    <ul id="addList" class="add-list"></ul>
  </aside>

  <footer class="controls">
    <button type="button" class="ctl" id="btnMute"><?= icon('mic', 24) ?><span><?= e(t('mute')) ?></span></button>
    <?php if ($isVideo): ?>
      <button type="button" class="ctl" id="btnCam"><?= icon('video', 24) ?><span><?= e(t('camera_off')) ?></span></button>
    <?php endif; ?>
    <button type="button" class="ctl" id="btnAdd"><?= icon('plus', 24) ?><span><?= e(t('add_person')) ?></span></button>
    <button type="button" class="ctl ctl-end" id="btnEnd"><?= icon('phoneoff', 24) ?><span><?= e(t('end_call')) ?></span></button>
  </footer>

  <div class="ended-overlay hidden" id="endedBox">
    <div class="ended-card"><?= icon('phoneoff', 40) ?><h2><?= e(t('call_ended')) ?></h2>
      <a class="btn btn-primary" href="dashboard.php?page=calls"><?= e(t('calls')) ?></a></div>
  </div>
</div>
<div class="room-foot"><?= site_contact() ?></div>
<script src="script.js"></script>
<script src="call.js"></script>
</body></html>
