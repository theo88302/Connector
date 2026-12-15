<?php
require_once 'layout.php';
$me = require_login();
$page = $_GET['page'] ?? 'home';
if (!in_array($page, ['home', 'inbox', 'letters', 'search', 'calls', 'profile', 'settings', 'edit'], true)) $page = 'home';

/* =================== form actions (POST) =================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['action'] ?? '';

    if ($a === 'update_profile') {
        $name = trim($_POST['full_name'] ?? '');
        $un   = trim($_POST['username'] ?? '');
        $g    = ($_POST['gender'] ?? '') === 'female' ? 'female' : 'male';
        $country = mb_substr(trim($_POST['country'] ?? ''), 0, 60);
        $bio  = mb_substr(trim($_POST['bio'] ?? ''), 0, 255);
        $contact = $me['contact_info'];
        $err = null;
        if ($name === '') $err = t('err_name_required');
        elseif (!valid_username($un)) $err = t('err_username');
        elseif (row('SELECT id FROM users WHERE username=? AND id<>?', 'si', $un, $me['id'])) $err = tf('err_username_taken', $un, $un . random_int(10, 99) . '!');
        if (!$err && $me['role'] === 'sponsor') {
            $c = check_contact($_POST['contact_info'] ?? '');
            if ($c['ok']) $contact = $c['value']; else $err = t($c['err']);
        }
        if ($err) { flash($err, 'err'); header('Location: dashboard.php?page=settings'); exit; }
        // an empty bio removes the note from profile and search cards
        db('UPDATE users SET full_name=?, username=?, gender=?, country=?, bio=?, contact_info=? WHERE id=?', 'ssssssi',
           $name, $un, $g, $country === '' ? null : $country, $bio === '' ? null : $bio, $contact, $me['id']);
        flash(t('saved'));
        header('Location: dashboard.php?page=profile'); exit;
    }

    if ($a === 'change_password') {
        $cur = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        if (!password_verify($cur, $me['password'])) flash(t('err_wrong_pass'), 'err');
        elseif (strlen($new) < 6) flash(t('err_password'), 'err');
        else {
            db('UPDATE users SET password=? WHERE id=?', 'si', password_hash($new, PASSWORD_DEFAULT), $me['id']);
            flash(t('saved'));
        }
        header('Location: dashboard.php?page=settings'); exit;
    }

    if ($a === 'change_image') {
        $img = save_profile_image();
        if ($img) {
            delete_profile_image($me['profile_image']);
            db('UPDATE users SET profile_image=? WHERE id=?', 'si', $img, $me['id']);
            flash(t('saved'));
        } else flash(t('err_upload'), 'err');
        header('Location: dashboard.php?page=profile'); exit;   // show the new picture on the profile page
    }

    if ($a === 'delete_account') {
        if (!password_verify($_POST['password'] ?? '', $me['password'])) {
            flash(t('err_wrong_pass'), 'err');
            header('Location: dashboard.php?page=settings'); exit;
        }
        foreach (rows('SELECT attachment FROM letters WHERE sender_id=?', 'i', $me['id']) as $f) {
            if ($f['attachment'] && is_file(UPLOAD_DIR . 'letters/' . $f['attachment'])) @unlink(UPLOAD_DIR . 'letters/' . $f['attachment']);
        }
        foreach (rows('SELECT attachment FROM messages WHERE sender_id=? AND attachment IS NOT NULL', 'i', $me['id']) as $f) {
            if (is_file(UPLOAD_DIR . 'chat/' . $f['attachment'])) @unlink(UPLOAD_DIR . 'chat/' . $f['attachment']);
        }
        delete_profile_image($me['profile_image']);
        db('DELETE FROM users WHERE id=?', 'i', $me['id']);   // letters and calls removed by ON DELETE CASCADE
        $lang = $_SESSION['lang'];
        $_SESSION = [];
        session_destroy(); session_start(); session_regenerate_id(true);
        $_SESSION['lang'] = $lang;
        header('Location: login.php'); exit;
    }

    if ($a === 'edit_letter' || $a === 'delete_letter') {
        $id = (int)($_POST['id'] ?? 0);
        $l = row('SELECT * FROM letters WHERE id=? AND sender_id=?', 'ii', $id, $me['id']);   // only the author
        if ($l && $a === 'edit_letter') {
            $s = trim($_POST['subject'] ?? ''); $m = trim($_POST['message'] ?? '');
            if ($s === '' || ($m === '' && !$l['attachment'])) { flash(t('err_required'), 'err'); header('Location: dashboard.php?page=edit&id=' . $id); exit; }
            db('UPDATE letters SET subject=?, message=? WHERE id=?', 'ssi', mb_substr($s, 0, 255), $m, $id);
            flash(t('saved'));
        } elseif ($l) {
            if ($l['attachment'] && is_file(UPLOAD_DIR . 'letters/' . $l['attachment'])) @unlink(UPLOAD_DIR . 'letters/' . $l['attachment']);
            db('DELETE FROM letters WHERE id=?', 'i', $id);
            flash(t('deleted'));
        }
        header('Location: dashboard.php?page=letters'); exit;
    }
    header('Location: dashboard.php'); exit;
}

/* =================== helpers for the views =================== */
function letter_card($l, $person, $mode) {
    $excerpt = $l['message'] !== '' ? mb_strimwidth(strip_tags($l['message']), 0, 100, '…') : '🎙 ' . ($l['attachment_name'] ?? '');
    $new = $mode === 'in' && !$l['is_read'];
    ?>
    <article class="letter <?= $new ? 'unread' : '' ?>">
      <?= avatar($person, 52) ?>
      <div class="letter-body">
        <div class="letter-top">
          <strong><?= e($mode === 'in' ? t('from') : t('to')) ?>: <?= e($person['full_name']) ?></strong>
          <?php if ($new): ?><span class="pill"><?= e(t('new_badge')) ?></span><?php endif; ?>
          <?php if ($l['attachment']): ?><span class="clip" title="<?= e(t('attachment')) ?>"><?= icon('clip', 16) ?></span><?php endif; ?>
        </div>
        <div class="letter-subject"><?= e($l['subject']) ?></div>
        <div class="letter-excerpt"><?= e($excerpt) ?></div>
        <div class="letter-meta"><?= icon('clock', 14) ?> <?= e(t('sent_on')) ?> <?= e(fmt_date($l['created_at'])) ?></div>
        <?php if ($mode === 'out'): ?>
          <div class="read-status <?= $l['is_read'] ? 'read' : 'unread' ?>"><?= icon($l['is_read'] ? 'checks' : 'check', 16) ?>
            <?= $l['is_read'] ? e(tf('letter_read_on', fmt_date($l['read_at'] ?: $l['created_at']))) : e(t('letter_unread')) ?></div>
        <?php endif; ?>
      </div>
      <div class="letter-actions">
        <a class="btn btn-soft btn-sm" href="view_letter.php?id=<?= (int)$l['id'] ?>"><?= e(t('view')) ?></a>
        <?php if ($mode === 'in'): ?>
          <a class="btn btn-primary btn-sm" href="write_letter.php?to=<?= (int)$l['sender_id'] ?>&reply=<?= (int)$l['id'] ?>"><?= e(t('reply')) ?></a>
        <?php else: ?>
          <a class="btn btn-soft btn-sm" href="dashboard.php?page=edit&id=<?= (int)$l['id'] ?>"><?= e(t('edit')) ?></a>
          <form method="post" data-confirm="<?= e(t('confirm_delete')) ?>">
            <input type="hidden" name="action" value="delete_letter"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
            <button class="btn btn-danger btn-sm" type="submit"><?= e(t('delete')) ?></button>
          </form>
        <?php endif; ?>
      </div>
    </article>
    <?php
}

/* =================== views =================== */
// Missed calls: read them first, then mark them as seen (so the red badge goes away once the person opens "Calls")
$missedNew = missed_count($me['id']);
$missedList = [];
if ($page === 'calls') {
    $missedList = rows("SELECT c.id, c.type, c.created_at, u.id host_id, u.full_name host_name, cp.missed_seen
                        FROM call_participants cp JOIN calls c ON c.id=cp.call_id JOIN users u ON u.id=c.host_id
                        WHERE cp.user_id=? AND cp.status='missed' ORDER BY c.id DESC LIMIT 10", 'i', $me['id']);
    db("UPDATE call_participants SET missed_seen=1 WHERE user_id=? AND status='missed'", 'i', $me['id']);
}

layout_start($page);

if ($page === 'home') {
    $sent = (int)row('SELECT COUNT(*) c FROM letters WHERE sender_id=?', 'i', $me['id'])['c'];
    $callsMade = (int)row('SELECT COUNT(*) c FROM call_participants WHERE user_id=?', 'i', $me['id'])['c'];
    $unread = unread_count($me['id']);
    $steps = [
        [t('gs_picture'), !empty($me['profile_image']), 'dashboard.php?page=settings'],
        [t('gs_bio'),     !empty($me['bio']),           'dashboard.php?page=settings'],
        [t('gs_find'),    $sent > 0 || $callsMade > 0,  'dashboard.php?page=search'],
        [t('gs_letter'),  $sent > 0,                    'write_letter.php'],
        [t('gs_call'),    $callsMade > 0,               'dashboard.php?page=search'],
    ];
    $doneCount = count(array_filter($steps, fn($s) => $s[1]));
    if (!empty($_GET['welcome'])): ?>
      <div class="alert alert-ok big"><?= icon('check', 24) ?><div>🎉 <?= e(t('welcome')) ?>, <strong><?= e($me['username']) ?></strong>! <?= e(t('welcome_msg')) ?></div></div>
    <?php endif; ?>
    <?php if ($missedNew > 0): ?>
      <div class="alert alert-err"><?= icon('phoneoff', 20) ?><div><strong><?= e(tf('missed_alert', $missedNew)) ?></strong>
        <a class="btn btn-soft btn-sm" href="dashboard.php?page=calls"><?= e(t('view_missed')) ?></a></div></div>
    <?php endif; ?>
    <nav class="crumbs"><strong><?= icon('home', 16) ?> <?= e(t('home')) ?></strong></nav>
    <h1 class="page-title plain"><?= e(t('welcome')) ?>, <?= e($me['full_name']) ?> 👋</h1>
    <?php help_box(t('help_home')); ?>

    <div class="stat-grid">
      <a class="stat" href="dashboard.php?page=inbox"><span class="stat-ico"><?= icon('chat', 26) ?></span><span class="stat-n"><?= $unread ?></span><span><?= e(t('unread_letters')) ?></span></a>
      <a class="stat" href="dashboard.php?page=letters"><span class="stat-ico"><?= icon('send', 26) ?></span><span class="stat-n"><?= $sent ?></span><span><?= e(t('sent_letters')) ?></span></a>
      <a class="stat" href="dashboard.php?page=calls"><span class="stat-ico"><?= icon('video', 26) ?></span><span class="stat-n"><?= $callsMade ?></span><span><?= e(t('calls')) ?></span></a>
    </div>

    <div class="btn-row">
      <a class="btn btn-primary btn-lg" href="write_letter.php"><?= icon('send', 20) ?> <?= e(t('write_now')) ?></a>
      <a class="btn btn-soft btn-lg" href="dashboard.php?page=search"><?= icon('search', 20) ?> <?= e(t('search_who')) ?></a>
      <a class="btn btn-soft btn-lg" href="dashboard.php?page=calls"><?= icon('video', 20) ?> <?= e(t('calls')) ?></a>
    </div>

    <section class="panel">
      <div class="panel-head"><h2><?= e(t('getting_started')) ?></h2><span class="progress-label"><?= $doneCount ?>/<?= count($steps) ?></span></div>
      <div class="progress"><span style="width:<?= (int)($doneCount / count($steps) * 100) ?>%"></span></div>
      <ul class="checklist">
        <?php foreach ($steps as $i => [$label, $done, $href]): ?>
          <li class="<?= $done ? 'done' : '' ?>">
            <span class="check"><?= $done ? icon('check', 16) : ($i + 1) ?></span>
            <span class="cl-text"><?= e($label) ?></span>
            <?php if ($done): ?><small class="muted"><?= e(t('done')) ?></small>
            <?php else: ?><a class="btn btn-soft btn-sm" href="<?= e($href) ?>"><?= e(t('go')) ?> <?= icon('right', 14) ?></a><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
<?php
} elseif ($page === 'inbox') {
    page_head(t('inbox'), 'help_inbox', 'chat');
    $list = rows('SELECT l.*, u.full_name, u.profile_image FROM letters l JOIN users u ON u.id=l.sender_id
                  WHERE l.receiver_id=? ORDER BY l.id DESC', 'i', $me['id']);
    if (!$list) echo '<div class="empty">' . icon('chat', 40) . '<p>' . e(t('no_letters')) . '</p></div>';
    foreach ($list as $l) letter_card($l, $l, 'in');

} elseif ($page === 'letters') {
    page_head(t('my_letters'), 'help_letters', 'send');
    $list = rows('SELECT l.*, u.full_name, u.profile_image FROM letters l JOIN users u ON u.id=l.receiver_id
                  WHERE l.sender_id=? ORDER BY l.id DESC', 'i', $me['id']);
    if (!$list) echo '<div class="empty">' . icon('send', 40) . '<p>' . e(t('no_letters')) . '</p></div>';
    foreach ($list as $l) letter_card($l, $l, 'out');

} elseif ($page === 'search') {
    page_head(t('search_who'), 'help_search', 'search');
    $type = $_GET['type'] ?? '';
    if (!ALLOW_ANY_CONTACT && $type === $me['role']) $type = '';
    if (!in_array($type, ['child', 'sponsor'], true)) {
        // Step 1: choose who to look for
        ?>
        <div class="choose-grid">
          <?php if (ALLOW_ANY_CONTACT || $me['role'] !== 'child'): ?>
          <a class="choose-card" href="dashboard.php?page=search&type=child">
            <span class="choose-ico">🧒</span><strong><?= e(t('find_children')) ?></strong><small><?= e(t('find_children_desc')) ?></small>
            <span class="choose-go"><?= icon('right', 20) ?></span></a>
          <?php endif; ?>
          <?php if (ALLOW_ANY_CONTACT || $me['role'] !== 'sponsor'): ?>
          <a class="choose-card" href="dashboard.php?page=search&type=sponsor">
            <span class="choose-ico">🤝</span><strong><?= e(t('find_sponsors')) ?></strong><small><?= e(t('find_sponsors_desc')) ?></small>
            <span class="choose-go"><?= icon('right', 20) ?></span></a>
          <?php endif; ?>
        </div>
        <?php
    } else {
        // Step 2: results for the chosen type
        $q = trim($_GET['q'] ?? '');
        $like = '%' . $q . '%';
        $people = rows('SELECT id, role, full_name, username, bio, country, profile_image, last_seen FROM users
                        WHERE role=? AND is_verified=1 AND id<>? AND (full_name LIKE ? OR username LIKE ? OR bio LIKE ?)
                        ORDER BY full_name LIMIT 100', 'sisss', $type, $me['id'], $like, $like, $like);
        ?>
        <div class="search-top">
          <span class="type-chip"><?= $type === 'child' ? '🧒 ' . e(t('find_children')) : '🤝 ' . e(t('find_sponsors')) ?></span>
          <a class="btn btn-ghost btn-sm" href="dashboard.php?page=search"><?= icon('left', 16) ?> <?= e(t('change_search')) ?></a>
        </div>
        <form method="get" class="searchbar">
          <input type="hidden" name="page" value="search"><input type="hidden" name="type" value="<?= e($type) ?>">
          <div class="input-wrap"><span class="ii"><?= icon('search', 20) ?></span>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('search_name')) ?>"></div>
          <button class="btn btn-primary" type="submit"><?= icon('search', 18) ?> <span class="hide-sm"><?= e(t('search_who') ? t('go') : '') ?></span></button>
        </form>
        <?php if (!$people): ?><div class="empty"><?= icon('search', 40) ?><p><?= e(t('no_results')) ?></p></div><?php endif; ?>

        <form method="get" action="call.php" id="groupForm">
          <?php if ($people): ?><p class="muted small"><?= icon('users', 16) ?> <?= e(t('select_people')) ?></p><?php endif; ?>
          <div class="people-grid">
            <?php foreach ($people as $p): ?>
              <div class="person">
                <label class="pick" title="<?= e(t('select_people')) ?>"><input type="checkbox" name="to[]" value="<?= (int)$p['id'] ?>" class="pick-box"><span></span></label>
                <?= avatar($p, 84) ?>
                <strong><?= e($p['full_name']) ?></strong>
                <?= role_pill($p['role']) ?>
                <?= presence_html($p) ?>
                <small class="muted">@<?= e($p['username']) ?><?= $p['country'] ? ' · ' . e($p['country']) : '' ?></small>
                <?php if ($p['bio']): ?><p class="bio"><?= e($p['bio']) ?></p><?php endif; ?>
                <div class="person-actions">
                  <a class="btn btn-primary wide" href="chat.php?with=<?= (int)$p['id'] ?>"><?= icon('chat', 16) ?> <?= e(t('chat_btn')) ?></a>
                  <a class="btn btn-soft" href="write_letter.php?to=<?= (int)$p['id'] ?>"><?= icon('send', 16) ?> <?= e(t('write_letter_btn')) ?></a>
                  <a class="btn btn-soft" href="write_letter.php?to=<?= (int)$p['id'] ?>&voice=1"><?= icon('mic', 16) ?> <?= e(t('voice_btn')) ?></a>
                  <a class="btn btn-soft" href="call.php?start=audio&to=<?= (int)$p['id'] ?>"><?= icon('phone', 16) ?> <?= e(t('audio_call')) ?></a>
                  <a class="btn btn-soft" href="call.php?start=video&to=<?= (int)$p['id'] ?>"><?= icon('video', 16) ?> <?= e(t('video_call')) ?></a>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="group-bar hidden" id="groupBar">
            <span><?= icon('users', 20) ?> <strong id="groupCount">0</strong> <?= e(t('selected')) ?></span>
            <button class="btn btn-soft" type="submit" name="start" value="audio"><?= icon('phone', 18) ?> <?= e(t('start_group_audio')) ?></button>
            <button class="btn btn-primary" type="submit" name="start" value="video"><?= icon('video', 18) ?> <?= e(t('start_group_video')) ?></button>
          </div>
        </form>
        <?php
    }

} elseif ($page === 'calls') {
    page_head(t('calls'), 'help_calls', 'video');
    if ($missedList): ?>
    <section class="panel missed-panel">
      <h2><?= icon('phoneoff', 20) ?> <?= e(t('missed_calls')) ?></h2>
      <p class="muted small"><?= e(t('missed_help')) ?></p>
      <ul class="call-list">
        <?php foreach ($missedList as $m): ?>
          <li class="<?= $m['missed_seen'] ? '' : 'is-new' ?>">
            <span class="call-ico missed"><?= icon($m['type'] === 'video' ? 'video' : 'phone', 20) ?></span>
            <div class="call-info">
              <strong><?= e($m['host_name']) ?> <?php if (!$m['missed_seen']): ?><span class="pill pill-red"><?= e(t('new_badge')) ?></span><?php endif; ?></strong>
              <small class="muted"><?= e(t('call_missed')) ?> · <?= e($m['type'] === 'video' ? t('video_call') : t('audio_call')) ?> · <?= e(fmt_date($m['created_at'])) ?></small>
            </div>
            <a class="btn btn-primary btn-sm" href="call.php?start=<?= e($m['type']) ?>&to=<?= (int)$m['host_id'] ?>"><?= icon('phone', 14) ?> <?= e(t('call_back')) ?></a>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
    <?php endif;
    $hist = rows("SELECT c.id, c.type, c.status, c.created_at, cp.status my_status, IF(c.answered_at IS NOT NULL AND c.ended_at IS NOT NULL, TIMESTAMPDIFF(SECOND, c.answered_at, c.ended_at), NULL) dur,
                    (SELECT GROUP_CONCAT(u.full_name SEPARATOR ', ') FROM call_participants x JOIN users u ON u.id=x.user_id WHERE x.call_id=c.id AND x.user_id<>?) names,
                    (SELECT GROUP_CONCAT(x.user_id) FROM call_participants x WHERE x.call_id=c.id AND x.user_id<>?) ids
                  FROM calls c JOIN call_participants cp ON cp.call_id=c.id AND cp.user_id=? ORDER BY c.id DESC LIMIT 15", 'iii', $me['id'], $me['id'], $me['id']);
    ?>
    <div class="btn-row">
      <a class="btn btn-primary btn-lg" href="dashboard.php?page=search"><?= icon('plus', 20) ?> <?= e(t('start_new_call')) ?></a>
    </div>
    <section class="panel">
      <h2><?= icon('clock', 20) ?> <?= e(t('recent_calls')) ?></h2>
      <?php if (!$hist): ?><div class="empty slim"><?= e(t('no_calls')) ?></div><?php endif; ?>
      <ul class="call-list">
        <?php foreach ($hist as $h):
            $live = $h['status'] === 'active' && $h['my_status'] === 'joined';
            $label = $live ? t('st_joined') : ($h['my_status'] === 'missed' ? t('call_missed') : ($h['my_status'] === 'declined' ? t('st_declined') : t('call_ended')));
            ?>
          <li>
            <span class="call-ico <?= $h['my_status'] === 'missed' ? 'missed' : '' ?>"><?= icon($h['type'] === 'video' ? 'video' : 'phone', 20) ?></span>
            <div class="call-info">
              <strong><?= e($h['names'] ?: '—') ?></strong>
              <small class="muted"><?= e($h['type'] === 'video' ? t('video_call') : t('audio_call')) ?> · <?= e(fmt_date($h['created_at'])) ?> · <?= e($label) ?><?php if ($h['dur'] !== null): ?> · <?= e(t('duration_label')) ?> <?= e(gmdate($h['dur'] >= 3600 ? 'G:i:s' : 'i:s', (int)$h['dur'])) ?><?php endif; ?></small>
            </div>
            <?php if ($live): ?><a class="btn btn-primary btn-sm" href="call.php?id=<?= (int)$h['id'] ?>"><?= e(t('go')) ?></a>
            <?php else: ?><a class="btn btn-soft btn-sm" href="call.php?start=<?= e($h['type']) ?>&to=<?= e($h['ids']) ?>"><?= icon('phone', 14) ?> <?= e(t('call_again')) ?></a><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>
<?php
} elseif ($page === 'profile') {
    page_head(t('profile'), 'help_profile', 'user'); ?>
    <div class="profile-card">
      <?= avatar($me, 132, 'avatar-xl') ?>
      <div class="profile-info">
        <h2 class="profile-name"><?= e($me['full_name']) ?></h2>
        <p class="muted">@<?= e($me['username']) ?> · <?= role_pill($me['role']) ?></p>
        <?php if ($me['bio']): ?><p class="bio-big"><?= e($me['bio']) ?></p><?php endif; ?>
        <dl class="details">
          <?php if ($me['role'] === 'child'): ?><dt><?= e(t('child_number')) ?></dt><dd><?= e($me['child_number']) ?></dd>
          <?php else: ?><dt><?= e(t('email_or_phone')) ?></dt><dd><?= e($me['contact_info']) ?></dd><?php endif; ?>
          <dt><?= e(t('gender')) ?></dt><dd><?= e(t($me['gender'])) ?></dd>
          <dt><?= e(t('dob')) ?></dt><dd><?= e(date('d', strtotime($me['dob'])) . ' ' . month_names()[(int)date('n', strtotime($me['dob'])) - 1] . ' ' . date('Y', strtotime($me['dob']))) ?></dd>
          <?php if ($me['country']): ?><dt><?= e(t('country')) ?></dt><dd><?= e($me['country']) ?></dd><?php endif; ?>
        </dl>
        <a class="btn btn-primary" href="dashboard.php?page=settings"><?= icon('gear', 18) ?> <?= e(t('edit_profile')) ?></a>
      </div>
    </div>
<?php
} elseif ($page === 'settings') {
    page_head(t('settings'), 'help_settings', 'gear'); ?>
    <section class="panel">
      <h2><?= icon('user', 20) ?> <?= e(t('edit_profile')) ?></h2>
      <form method="post" class="form">
        <input type="hidden" name="action" value="update_profile">
        <div class="field"><label><?= e(t('full_name')) ?> *</label><input type="text" name="full_name" required maxlength="100" value="<?= e($me['full_name']) ?>"></div>
        <div class="field"><label><?= e(t('username')) ?> *</label><input type="text" name="username" required maxlength="30" value="<?= e($me['username']) ?>"><small><?= e(t('hint_username')) ?></small></div>
        <?php if ($me['role'] === 'child'): ?>
          <div class="field"><label><?= e(t('child_number')) ?></label><input type="text" value="<?= e($me['child_number']) ?>" disabled></div>
        <?php else: ?>
          <div class="field"><label><?= e(t('email_or_phone')) ?> *</label><input type="text" name="contact_info" required value="<?= e($me['contact_info']) ?>"><small><?= e(t('hint_email')) ?></small></div>
        <?php endif; ?>
        <div class="field"><label><?= e(t('gender')) ?></label>
          <div class="radio-row">
            <label class="radio-card"><input type="radio" name="gender" value="male" <?= $me['gender'] === 'male' ? 'checked' : '' ?>> <span>♂ <?= e(t('male')) ?></span></label>
            <label class="radio-card"><input type="radio" name="gender" value="female" <?= $me['gender'] === 'female' ? 'checked' : '' ?>> <span>♀ <?= e(t('female')) ?></span></label>
          </div></div>
        <div class="field"><label><?= e(t('country')) ?></label><input type="text" name="country" maxlength="60" value="<?= e($me['country']) ?>"></div>
        <div class="field"><label><?= e(t('bio')) ?></label><textarea name="bio" rows="3" maxlength="255"><?= e($me['bio']) ?></textarea></div>
        <button class="btn btn-primary" type="submit"><?= icon('check', 18) ?> <?= e(t('save')) ?></button>
      </form>
    </section>

    <section class="panel">
      <h2><?= icon('camera', 20) ?> <?= e(t('change_picture')) ?></h2>
      <form method="post" enctype="multipart/form-data" class="form">
        <input type="hidden" name="action" value="change_image">
        <div class="pic-box"><?= avatar($me, 84) ?><input type="file" name="profile_image" accept="image/*" required></div>
        <button class="btn btn-primary" type="submit"><?= icon('check', 18) ?> <?= e(t('save')) ?></button>
      </form>
    </section>

    <section class="panel">
      <h2><?= icon('lock', 20) ?> <?= e(t('change_password')) ?></h2>
      <form method="post" class="form">
        <input type="hidden" name="action" value="change_password">
        <div class="field"><label><?= e(t('current_password')) ?></label>
          <div class="input-wrap"><span class="ii"><?= icon('lock', 20) ?></span><input type="password" name="current_password" id="pw1" required><?= eye_btn('pw1') ?></div></div>
        <div class="field"><label><?= e(t('new_password')) ?></label>
          <div class="input-wrap"><span class="ii"><?= icon('lock', 20) ?></span><input type="password" name="new_password" id="pw2" required minlength="6"><?= eye_btn('pw2') ?></div>
          <small><?= e(t('hint_password')) ?></small></div>
        <button class="btn btn-primary" type="submit"><?= icon('check', 18) ?> <?= e(t('change_password')) ?></button>
      </form>
    </section>

    <section class="panel danger-panel">
      <h2>⚠️ <?= e(t('danger_zone')) ?></h2>
      <p class="muted"><?= e(t('danger_help')) ?></p>
      <form method="post" class="form" data-confirm="<?= e(t('confirm_delete')) ?>">
        <input type="hidden" name="action" value="delete_account">
        <div class="input-wrap"><span class="ii"><?= icon('lock', 20) ?></span><input type="password" name="password" id="pw3" required placeholder="<?= e(t('password')) ?>"><?= eye_btn('pw3') ?></div>
        <button class="btn btn-danger" type="submit"><?= e(t('delete_account')) ?></button>
      </form>
    </section>
<?php
} elseif ($page === 'edit') {
    page_head(t('edit'), '', 'send');
    $l = row('SELECT * FROM letters WHERE id=? AND sender_id=?', 'ii', (int)($_GET['id'] ?? 0), $me['id']);
    if (!$l) { echo '<div class="empty">404</div>'; }
    else { ?>
    <form method="post" class="form panel">
      <input type="hidden" name="action" value="edit_letter"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
      <div class="field"><label><?= e(t('subject')) ?></label><input type="text" name="subject" required maxlength="255" value="<?= e($l['subject']) ?>"></div>
      <div class="field"><label><?= e(t('message')) ?></label><textarea name="message" rows="10"><?= e($l['message']) ?></textarea></div>
      <div class="btn-row">
        <button class="btn btn-primary" type="submit"><?= icon('check', 18) ?> <?= e(t('save')) ?></button>
        <a class="btn btn-soft" href="dashboard.php?page=letters"><?= e(t('cancel')) ?></a>
      </div>
    </form>
<?php } }
layout_end();
