<?php
// Shared layout helpers: icons, public (auth) shell, logged-in shell, page headers.
require_once __DIR__ . '/dbconnection.php';

function icon($n, $s = 20) {
    static $p = [
        'home'   => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'send'   => '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
        'chat'   => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'user'   => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'users'  => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'clip'   => '<path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/>',
        'gear'   => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'lock'   => '<rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'mail'   => '<path d="M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/><polyline points="22,6 12,13 2,6"/>',
        'phone'  => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'phoneoff'=> '<path d="M10.68 13.31a16 16 0 0 0 3.41 2.6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7 2 2 0 0 1 1.72 2v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.42 19.42 0 0 1-3.33-2.67m-2.67-3.34a19.79 19.79 0 0 1-3.07-8.63A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91"/><line x1="23" y1="1" x2="1" y2="23"/>',
        'video'  => '<polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2" ry="2"/>',
        'mic'    => '<path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/>',
        'plus'   => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'check'  => '<polyline points="20 6 9 17 4 12"/>',
        'x'      => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
        'left'   => '<line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/>',
        'right'  => '<line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>',
        'info'   => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>',
        'clock'  => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'copy'   => '<rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
        'calendar'=> '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'eye'    => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        'eyeoff' => '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>',
        'checks' => '<path d="M1.5 12.5l4.5 4.5L15 8"/><path d="M9 13l3.5 3.5L22 7"/>',
        'camera' => '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/>',
    ];
    return '<svg class="ico" width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$n] ?? '') . '</svg>';
}

// Show / hide password button with proper eye icons (script.js switches between the two).
function eye_btn($id) {
    return '<button type="button" class="eye" data-eye="' . e($id) . '" aria-label="' . e(t('show_password')) . '" aria-pressed="false">'
         . '<span class="eye-on">' . icon('eye', 22) . '</span><span class="eye-off">' . icon('eyeoff', 22) . '</span></button>';
}

function logo_img($file, $class) {
    return '<img class="' . $class . '" src="assets/' . $file . '" alt="Connector" onerror="this.style.display=\'none\'">';
}

function head_open($title, $bodyClass, $extra = '') {
    ?><!DOCTYPE html>
<html lang="<?= e(cur_lang()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="assets/favicon.png">
<title><?= e($title) ?> · Connector</title>
<link rel="stylesheet" href="style.css?v=<?= @filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="<?= e($bodyClass) ?>" <?= $extra ?>>
<?php
}

function show_flash() {
    if (!empty($_SESSION['flash'])) {
        [$m, $type] = $_SESSION['flash'];
        unset($_SESSION['flash']);
        $ic = ['ok' => 'check', 'err' => 'x', 'warn' => 'info'][$type] ?? 'info';
        echo '<div class="alert alert-' . e($type) . '" role="alert">' . icon($ic, 20) . '<div>' . e($m) . '</div></div>';
    }
}

// A friendly "what is this page?" box shown under the page title.
function help_box($text, $label = null) {
    echo '<div class="help-box">' . icon('info', 20) . '<div><strong>' . e($label ?? t('tip')) . ':</strong> ' . e($text) . '</div></div>';
}

// Breadcrumbs + title + help text for logged-in pages.
function page_head($title, $helpKey = '', $iconName = '') {
    echo '<nav class="crumbs" aria-label="' . e(t('you_are_here')) . '"><a href="dashboard.php">' . icon('home', 16) . ' ' . e(t('home')) . '</a><span>›</span><strong>' . e($title) . '</strong></nav>';
    echo '<h1 class="page-title">' . ($iconName ? '<span class="title-ico">' . icon($iconName, 24) . '</span>' : '') . e($title) . '</h1>';
    if ($helpKey) help_box(t($helpKey));
}

// Contact line shown in the footer of EVERY page (details are in config.php).
function site_contact() {
    return '<div class="site-contact"><strong>' . e(t('footer_contact')) . ':</strong>'
        . '<a href="mailto:' . e(DEV_EMAIL) . '">' . icon('mail', 15) . ' ' . e(DEV_EMAIL) . '</a>'
        . '<a href="tel:' . e(preg_replace('/\s+/', '', DEV_PHONE)) . '">' . icon('phone', 15) . ' ' . e(DEV_PHONE) . '</a>'
        . '<span>' . icon('user', 15) . ' ' . e(t('footer_dev')) . ': <b>' . e(DEV_NAME) . '</b></span></div>';
}

function lang_switcher($back) {
    $out = '<div class="lang-switch" role="group" aria-label="Language">';
    foreach (['en' => 'EN', 'rw' => 'RW', 'fr' => 'FR'] as $c => $l) {
        $out .= '<a class="' . (cur_lang() === $c ? 'on' : '') . '" href="set_language.php?lang=' . $c . '&back=' . urlencode($back) . '">' . $l . '</a>';
    }
    return $out . '</div>';
}

function clock_html() {
    return '<div class="clock" title="' . e(t('date_time')) . '">' . icon('clock', 18)
        . '<div><div id="clockTime" class="clock-time">--:--:--</div><div id="clockDate" class="clock-date"></div></div></div>';
}

/* ---------- pages shown before login ---------- */
function auth_start($title, $opts = []) {
    head_open($title, 'auth');
    $logged = (bool)current_user();
    ?>
<header class="pub-nav">
  <a class="pub-brand" href="index.php"><?= logo_img('logo.png', 'pub-logo') ?></a>
  <nav>
    <a href="how_it_works.php"><?= e(t('how_it_works')) ?></a>
    <?php if ($logged): ?>
      <a class="btn btn-primary btn-sm" href="dashboard.php"><?= e(t('home')) ?></a>
    <?php else: ?>
      <a href="login.php"><?= e(t('login')) ?></a>
      <a class="btn btn-primary btn-sm" href="language.php"><?= e(t('register')) ?></a>
    <?php endif; ?>
  </nav>
</header>
<?php
    echo '<div class="auth-wrap"><div class="auth-card' . (!empty($opts['wide']) ? ' wide' : '') . '">';
    echo '<div class="auth-logo-wrap">' . logo_img('logo.png', 'auth-logo') . '</div>';
    if (!empty($opts['switcher'])) {
        echo '<div class="auth-top">' . lang_switcher($opts['switcher']) . '</div>';
    }
    if (!empty($opts['step'])) {
        $labels = [t('choose_language'), t('choose_role'), t('register')];
        echo '<ol class="steps" aria-label="' . e(t('step')) . ' ' . (int)$opts['step'] . '/3">';
        foreach ($labels as $i => $lb) {
            $n = $i + 1;
            echo '<li class="' . ($n < $opts['step'] ? 'done' : ($n === (int)$opts['step'] ? 'now' : '')) . '"><b>' . ($n < $opts['step'] ? '✓' : $n) . '</b><span>' . e($lb) . '</span></li>';
        }
        echo '</ol>';
    }
    show_flash();
}
function auth_end() {
    echo '</div><div class="foot">' . site_contact() . '<p>' . icon('calendar', 14) . ' <span id="clockInline"></span> &nbsp;·&nbsp; &copy; ' . date('Y') . ' Connector. ' . e(t('footer')) . '</p></div></div>';
    echo '<script src="script.js"></script></body></html>';
}

/* ---------- logged-in shell (sidebar + topbar + mobile bar) ---------- */
function layout_start($page, $title = '') {
    $u = current_user();
    $unread = unread_count($u['id']);
    $chatN = chat_unread($u['id']);
    $missed = missed_count($u['id']);
    $latest = latest_incoming_id($u['id']);
    $titles = ['home' => t('home'), 'inbox' => t('inbox'), 'letters' => t('my_letters'), 'search' => t('search_who'),
               'profile' => t('profile'), 'settings' => t('settings'), 'calls' => t('calls'), 'write' => t('write_letter')];
    head_open($title ?: ($titles[$page] ?? t('home')), 'app', 'data-page="' . e($page) . '" data-last-id="' . $latest . '" data-uid="' . (int)$u['id'] . '"');
    $nav = [
        ['home',     'home',   t('home')],
        ['chat',     'chat',   t('chats')],
        ['inbox',    'mail',   t('inbox')],
        ['letters',  'send',   t('my_letters')],
        ['search',   'search', t('nav_search')],
        ['calls',    'video',  t('calls')],
        ['profile',  'user',   t('profile')],
        ['settings', 'gear',   t('settings')],
    ];
    $badge = '<span class="inbox-badge" style="display:' . ($unread > 0 ? 'inline-flex' : 'none') . '">' . $unread . '</span>';
    $cbadge = '<span class="chat-badge" style="display:' . ($chatN > 0 ? 'inline-flex' : 'none') . '">' . $chatN . '</span>';
    $mbadge = '<span class="calls-badge" style="display:' . ($missed > 0 ? 'inline-flex' : 'none') . '">' . $missed . '</span>';
    ?>
<aside class="sidebar" id="sidebar" aria-label="<?= e(t('menu')) ?>">
  <div class="side-brand"><?= logo_img('logo.png', 'side-logo') ?></div>
  <a class="btn btn-primary btn-block write-btn" href="write_letter.php"><?= icon('send', 18) ?> <?= e(t('write_now')) ?></a>
  <nav>
    <?php foreach ($nav as [$pg, $ic, $label]): ?>
      <a class="nav-link <?= $page === $pg ? 'active' : '' ?>" href="<?= $pg === 'chat' ? 'chat.php' : 'dashboard.php?page=' . $pg ?>" <?= $page === $pg ? 'aria-current="page"' : '' ?>>
        <span class="nav-ico"><?= icon($ic, 20) ?></span> <span class="nav-label"><?= e($label) ?></span>
        <?= $pg === 'inbox' ? $badge : ($pg === 'calls' ? $mbadge : ($pg === 'chat' ? $cbadge : '')) ?>
      </a>
    <?php endforeach; ?>
  </nav>
  <div class="side-foot">
    <a class="nav-link" href="how_it_works.php"><span class="nav-ico"><?= icon('info', 20) ?></span><span class="nav-label"><?= e(t('how_it_works')) ?></span></a>
    <a class="nav-link nav-logout" href="logout.php"><span class="nav-ico"><?= icon('right', 20) ?></span><span class="nav-label"><?= e(t('logout')) ?></span></a>
  </div>
</aside>

<div class="main">
  <header class="topbar">
    <button class="burger" id="burger" aria-label="<?= e(t('menu')) ?>">&#9776;</button>
    <a class="top-brand" href="dashboard.php">Connector</a>
    <?= clock_html() ?>
    <div class="top-actions">
      <a class="icon-btn" href="chat.php" title="<?= e(t('chats')) ?>"><?= icon('chat', 22) ?><?= $cbadge ?></a>
      <a class="icon-btn" href="dashboard.php?page=inbox" title="<?= e(t('inbox')) ?>"><?= icon('mail', 22) ?><?= $badge ?></a>
      <a class="icon-btn" href="dashboard.php?page=calls" title="<?= e(t('calls')) ?>"><?= icon('video', 22) ?><?= $mbadge ?></a>
      <?= lang_switcher('dashboard.php') ?>
    </div>
    <div class="avatar-wrap">
      <button class="avatar-btn" id="avatarBtn" aria-haspopup="true" aria-label="<?= e($u['full_name']) ?>"><?= avatar($u, 42) ?></button>
      <div class="sheet-backdrop hidden" id="sheetBackdrop"></div>
      <div class="sheet hidden" id="avatarMenu" role="menu">
        <div class="sheet-head"><?= avatar($u, 56) ?><div><strong><?= e($u['full_name']) ?></strong><br><small>@<?= e($u['username']) ?> · <?= e(t($u['role'])) ?></small></div></div>
        <a href="dashboard.php?page=profile" role="menuitem"><?= icon('user', 18) ?> <?= e(t('view_profile')) ?></a>
        <button type="button" id="changePicBtn" role="menuitem"><?= icon('camera', 18) ?> <?= e(t('change_picture')) ?></button>
        <a href="logout.php" role="menuitem" class="danger"><?= icon('right', 18) ?> <?= e(t('logout')) ?></a>
        <button type="button" id="menuCancel" class="muted"><?= e(t('cancel')) ?></button>
      </div>
    </div>
  </header>
  <form id="picForm" method="post" action="dashboard.php" enctype="multipart/form-data" class="hidden">
    <input type="hidden" name="action" value="change_image">
    <input type="file" name="profile_image" id="picInput" accept="image/*">
  </form>
  <main class="content">
    <?php show_flash(); ?>
<?php
}
function layout_end() {
    $u = current_user();
    $missedN = $u ? missed_count($u['id']) : 0;
    $chatN = $u ? chat_unread($u['id']) : 0;
    ?>
  </main>
  <footer class="foot"><?= site_contact() ?>&copy; <?= date('Y') ?> Connector. <?= e(t('footer')) ?></footer>
</div>

<nav class="bottom-nav" aria-label="<?= e(t('menu')) ?>">
  <a href="dashboard.php"><?= icon('home', 22) ?><span><?= e(t('home')) ?></span></a>
  <a href="chat.php" class="bn-inbox"><?= icon('chat', 22) ?><span><?= e(t('chat')) ?></span><span class="chat-badge" style="display:<?= $chatN > 0 ? 'inline-flex' : 'none' ?>"><?= $chatN ?></span></a>
  <a href="write_letter.php" class="bn-write"><?= icon('plus', 26) ?></a>
  <a href="dashboard.php?page=search"><?= icon('search', 22) ?><span><?= e(t('nav_search')) ?></span></a>
  <a href="dashboard.php?page=calls"><?= icon('video', 22) ?><span><?= e(t('calls')) ?></span><span class="calls-badge" style="display:<?= $missedN > 0 ? 'inline-flex' : 'none' ?>"><?= $missedN ?></span></a>
</nav>

<!-- Incoming call popup (shown by notifications.js) -->
<div id="incoming" class="incoming hidden" role="alertdialog" aria-live="assertive"
     data-t-audio="<?= e(t('incoming_audio')) ?>" data-t-video="<?= e(t('incoming_video')) ?>" data-t-sub="<?= e(t('is_calling_you')) ?>">
  <div class="incoming-card">
    <div class="ring-avatar" id="incAvatar"></div>
    <div class="inc-type" id="incType"></div>
    <h2 id="incName"></h2>
    <p id="incSub" class="muted"></p>
    <p id="incHint" class="hint hidden"><?= icon('info', 16) ?> <?= e(t('tap_for_sound')) ?></p>
    <div class="inc-actions">
      <button type="button" id="incDecline" class="call-btn call-end"><?= icon('phoneoff', 24) ?><span><?= e(t('decline')) ?></span></button>
      <a id="incAnswer" class="call-btn call-answer" href="#"><?= icon('phone', 24) ?><span><?= e(t('answer')) ?></span></a>
    </div>
  </div>
</div>

<div id="toast" class="toast hidden" role="status" data-t-missed="<?= e(t('missed_from')) ?>"></div>

<script src="script.js"></script>
<script src="notifications.js"></script>
</body></html>
<?php
}
