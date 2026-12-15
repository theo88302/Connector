<?php
// Database connection + shared helpers. Included by every page.
require_once __DIR__ . '/config.php';
date_default_timezone_set(APP_TIMEZONE);
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);   // Lax blocks cross-site form posts
    session_start();
}
mysqli_report(MYSQLI_REPORT_OFF);
define('UPLOAD_DIR', __DIR__ . '/uploads/');
// true  = anyone can search, write to and call anyone (children, sponsors, in any combination)
// false = children can only contact sponsors and sponsors only children
const ALLOW_ANY_CONTACT = true;   // (see config.php for all other settings)
// Call rings for this many seconds before it is marked "missed"
const RING_SECONDS = 45;

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die('Database connection failed. Start MySQL and import sql/dribbble.sql first.');
}
$conn->set_charset('utf8mb4');
$conn->query("SET time_zone = '" . MYSQL_OFFSET . "'");   // same clock as PHP

require_once __DIR__ . '/translations.php';

/* ---------- tiny query helpers (always prepared statements) ---------- */
function db($sql, $types = '', ...$p) {
    global $conn;
    $st = $conn->prepare($sql);
    if (!$st) return false;
    if ($types !== '') $st->bind_param($types, ...$p);
    $st->execute();
    return $st;
}
function rows($sql, $types = '', ...$p) {
    $st = db($sql, $types, ...$p);
    return $st ? $st->get_result()->fetch_all(MYSQLI_ASSOC) : [];
}
function row($sql, $types = '', ...$p) {
    $r = rows($sql, $types, ...$p);
    return $r[0] ?? null;
}

/* ---------- session / auth ---------- */
function current_user() {
    static $u = false;
    if ($u === false) {
        $u = empty($_SESSION['uid']) ? null : row('SELECT * FROM users WHERE id=?', 'i', $_SESSION['uid']);
    }
    return $u;
}
function require_login() {
    $u = current_user();
    if (!$u) { header('Location: login.php'); exit; }
    if (empty($_SESSION['lang'])) $_SESSION['lang'] = $u['language'];
    // presence: opening any page counts as being active
    if (!$u['last_seen'] || time() - strtotime($u['last_seen']) > 30) touch_presence($u['id']);
    return $u;
}
function require_lang() {
    if (empty($_SESSION['lang'])) { header('Location: language.php'); exit; }
}
function login_user($id) {
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$id;
    unset($_SESSION['pending_uid'], $_SESSION['test_code']);
}
function flash($msg, $type = 'ok') { $_SESSION['flash'] = [$msg, $type]; }

/* ---------- validation ---------- */
function valid_username($u) {
    // letters + numbers + at least one special character, no spaces, 4-30 chars
    return (bool)preg_match('/^(?=\S*[A-Za-z])(?=\S*\d)(?=\S*[^A-Za-z0-9])\S{4,30}$/', $u);
}
function normalize_contact($v) {
    $v = trim($v);
    return strpos($v, '@') !== false ? strtolower($v) : preg_replace('/[\s-]/', '', $v);
}
// Detailed contact check. Returns ['ok'=>bool, 'type'=>'email'|'phone', 'value'=>normalised, 'err'=>translation key].
// $method forces the type the person picked ('email' or 'phone'); '' = detect automatically.
function check_contact($raw, $method = '') {
    $raw = trim($raw);
    $isEmail = $method === 'email' || ($method === '' && strpos($raw, '@') !== false);
    if ($raw === '') return ['ok' => false, 'type' => $isEmail ? 'email' : 'phone', 'value' => '', 'err' => 'err_required'];

    if ($isEmail) {
        $v = strtolower($raw);
        if (!filter_var($v, FILTER_VALIDATE_EMAIL) || preg_match('/\.\./', $v)) return ['ok' => false, 'type' => 'email', 'value' => $v, 'err' => 'err_email_format'];
        [$local, $domain] = explode('@', $v, 2);
        $disposable = ['mailinator.com','10minutemail.com','guerrillamail.com','tempmail.com','temp-mail.org','yopmail.com','trashmail.com','sharklasers.com','throwawaymail.com','fakeinbox.com','maildrop.cc','getnada.com'];
        if (in_array($domain, $disposable, true)) return ['ok' => false, 'type' => 'email', 'value' => $v, 'err' => 'err_email_disposable'];
        // the domain must really exist and be able to receive mail
        if (!(checkdnsrr($domain, 'MX') || checkdnsrr($domain, 'A'))) return ['ok' => false, 'type' => 'email', 'value' => $v, 'err' => 'err_email_domain'];
        if (preg_match('/^(test|fake|abc|asdf|qwerty|none|no)$/', $local)) return ['ok' => false, 'type' => 'email', 'value' => $v, 'err' => 'err_email_fake'];
        return ['ok' => true, 'type' => 'email', 'value' => $v, 'err' => ''];
    }

    // phone: strip spaces, dashes, brackets; 00… -> +…; Rwanda local 07… -> +2507…
    $v = preg_replace('/[\s().-]/', '', $raw);
    if (strpos($v, '00') === 0) $v = '+' . substr($v, 2);
    if (preg_match('/^07\d{8}$/', $v)) $v = '+250' . substr($v, 1);
    if (preg_match('/^7\d{8}$/', $v)) $v = '+250' . $v;
    if (!preg_match('/^\+[1-9]\d{7,14}$/', $v)) return ['ok' => false, 'type' => 'phone', 'value' => $v, 'err' => 'err_phone_format'];
    $digits = substr($v, 1);
    if (preg_match('/^(\d)\1+$/', $digits) || strpos('0123456789012345678', substr($digits, -8)) !== false
        || strpos('9876543210987654321', substr($digits, -8)) !== false) return ['ok' => false, 'type' => 'phone', 'value' => $v, 'err' => 'err_phone_fake'];
    if (strpos($v, '+250') === 0 && !preg_match('/^\+2507[2389]\d{7}$/', $v)) return ['ok' => false, 'type' => 'phone', 'value' => $v, 'err' => 'err_phone_rw'];
    return ['ok' => true, 'type' => 'phone', 'value' => $v, 'err' => ''];
}
// Backwards-compatible helper: returns 'email', 'phone' or false.
function valid_contact($v) { $r = check_contact($v); return $r['ok'] ? $r['type'] : false; }
function valid_dob($d, $m, $y) {
    return ctype_digit("$d$m$y") && checkdate((int)$m, (int)$d, (int)$y) && strtotime("$y-$m-$d") < time();
}
function age_from($dob) { return (new DateTime($dob))->diff(new DateTime())->y; }

/* ---------- avatar / profile picture ---------- */
function avatar($u, $size = 40, $class = '') {
    $s = (int)$size;
    $file = $u['profile_image'] ?? '';
    $path = UPLOAD_DIR . 'profiles/' . $file;
    if ($file !== '' && is_file($path)) {
        // ?v=filemtime = cache busting, so a new picture shows immediately
        return '<img class="avatar ' . $class . '" style="width:' . $s . 'px;height:' . $s . 'px" src="uploads/profiles/'
            . e($file) . '?v=' . filemtime($path) . '" alt="">';
    }
    $l = mb_strtoupper(mb_substr($u['full_name'] ?? '?', 0, 1));
    return '<span class="avatar avatar-letter ' . $class . '" style="width:' . $s . 'px;height:' . $s . 'px;font-size:'
        . round($s / 2.2) . 'px">' . e($l) . '</span>';
}
// Accepts $_FILES['profile_image'] or a base64 camera snapshot in $_POST['camera_data'].
// Returns the stored file name, or null if nothing valid was provided.
function save_profile_image() {
    $dir = UPLOAD_DIR . 'profiles/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $data = null;
    if (!empty($_FILES['profile_image']['tmp_name']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
        $data = file_get_contents($_FILES['profile_image']['tmp_name']);
    } elseif (!empty($_POST['camera_data']) && preg_match('#^data:image/(png|jpeg);base64,#', $_POST['camera_data'])) {
        $data = base64_decode(substr($_POST['camera_data'], strpos($_POST['camera_data'], ',') + 1), true);
    }
    if (!$data || strlen($data) > 8 * 1024 * 1024) return null;
    $info = @getimagesizefromstring($data);
    if (!$info) return null;
    $map = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
    if (!isset($map[$info[2]])) return null;
    $name = bin2hex(random_bytes(10)) . '.' . $map[$info[2]];
    file_put_contents($dir . $name, $data);
    return $name;
}
function delete_profile_image($file) {
    if ($file && is_file(UPLOAD_DIR . 'profiles/' . $file)) @unlink(UPLOAD_DIR . 'profiles/' . $file);
}

/* ---------- letters ---------- */
function unread_count($uid) {
    return (int)(row('SELECT COUNT(*) c FROM letters WHERE receiver_id=? AND is_read=0', 'i', $uid)['c'] ?? 0);
}
function latest_incoming_id($uid) {
    return (int)(row('SELECT COALESCE(MAX(id),0) m FROM letters WHERE receiver_id=?', 'i', $uid)['m'] ?? 0);
}
function fmt_date($ts) { return date('d M Y, H:i', strtotime($ts)); }

/* ---------- who can contact whom ---------- */
function can_contact($me, $other) {
    if (!$other || (int)$other['id'] === (int)$me['id'] || empty($other['is_verified'])) return false;
    return ALLOW_ANY_CONTACT || $me['role'] !== $other['role'];
}
function role_pill($role) { return '<span class="role-pill role-' . e($role) . '">' . e(t($role)) . '</span>'; }

/* ---------- missed calls ---------- */
// Number of missed calls the person has not looked at yet (shown as a red badge on "Calls").
function missed_count($uid) {
    return (int)(row("SELECT COUNT(*) c FROM call_participants WHERE user_id=? AND status='missed' AND missed_seen=0", 'i', $uid)['c'] ?? 0);
}

/* ---------- presence (online / "Active 20 min ago") ---------- */
function touch_presence($uid) { db('UPDATE users SET last_seen=NOW() WHERE id=?', 'i', $uid); }
function ago_text($sec) {
    if ($sec < 60) return t('ago_now');
    if ($sec < 3600) return tf('ago_min', (int)floor($sec / 60));
    if ($sec < 86400) return tf('ago_hour', (int)floor($sec / 3600));
    return tf('ago_day', (int)floor($sec / 86400));
}
function is_online($lastSeen) { return $lastSeen && (time() - strtotime($lastSeen)) <= ONLINE_SECONDS; }
function presence_text($lastSeen) {
    if (!$lastSeen) return t('offline_never');
    if (is_online($lastSeen)) return t('online');
    return tf('active_ago', ago_text(max(0, time() - strtotime($lastSeen))));
}
// A little coloured dot + text. data-presence lets notifications.js refresh it every 20 seconds.
function presence_html($u) {
    $on = is_online($u['last_seen'] ?? null);
    return '<span class="presence ' . ($on ? 'is-on' : 'is-off') . '" data-presence="' . (int)$u['id'] . '"><i class="pdot"></i><span class="ptxt">' . e(presence_text($u['last_seen'] ?? null)) . '</span></span>';
}

/* ---------- chat ---------- */
function chat_unread($uid) { return (int)(row('SELECT COUNT(*) c FROM messages WHERE receiver_id=? AND is_read=0', 'i', $uid)['c'] ?? 0); }
function chat_latest($uid) { return (int)(row('SELECT COALESCE(MAX(id),0) m FROM messages WHERE receiver_id=?', 'i', $uid)['m'] ?? 0); }
