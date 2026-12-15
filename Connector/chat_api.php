<?php
require_once 'dbconnection.php';
header('Cache-Control: no-store');
$me = current_user();
if (!$me) { http_response_code(401); header('Content-Type: application/json'); echo json_encode(['error' => 'login']); exit; }
$action = $_REQUEST['action'] ?? '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';

function jout($a) { header('Content-Type: application/json; charset=utf-8'); echo json_encode($a); exit; }
function msg_json($m, $meId) {
    return ['id' => (int)$m['id'], 'mine' => (int)$m['sender_id'] === (int)$meId, 'body' => $m['body'], 'voice' => !empty($m['attachment']),
            'time' => date('H:i', strtotime($m['created_at'])), 'read' => (bool)$m['is_read']];
}
function partner($me, $id) {
    $o = row('SELECT id, role, is_verified, last_seen FROM users WHERE id=?', 'i', (int)$id);
    return ($o && can_contact($me, $o)) ? $o : null;
}

/* ---- play a voice message (with Range support so Safari/iPhone can play it) ---- */
if ($action === 'file') {
    $m = row('SELECT * FROM messages WHERE id=? AND (sender_id=? OR receiver_id=?)', 'iii', (int)($_GET['id'] ?? 0), $me['id'], $me['id']);
    $path = $m ? UPLOAD_DIR . 'chat/' . $m['attachment'] : '';
    if (!$m || !$m['attachment'] || !is_file($path)) { http_response_code(404); exit; }
    session_write_close();
    $size = filesize($path); $start = 0; $end = $size - 1;
    if (!empty($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $r)) {
        if ($r[1] !== '') $start = (int)$r[1];
        if ($r[2] !== '') $end = min((int)$r[2], $size - 1);
        if ($r[1] === '' && $r[2] !== '') { $start = max(0, $size - (int)$r[2]); $end = $size - 1; }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Type: ' . ($m['attachment_type'] ?: 'audio/webm'));
    header('Accept-Ranges: bytes'); header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . ($end - $start + 1));
    while (ob_get_level()) ob_end_clean();
    $f = fopen($path, 'rb'); fseek($f, $start); $left = $end - $start + 1;
    while ($left > 0 && !feof($f)) { $chunk = fread($f, min(8192, $left)); echo $chunk; $left -= strlen($chunk); }
    fclose($f); exit;
}

session_write_close();

switch ($action) {
    case 'send':        // text message
        if (!$post) jout(['error' => 'post']);
        $o = partner($me, $_POST['to'] ?? 0);
        $body = trim($_POST['body'] ?? '');
        if (!$o || $body === '') jout(['error' => 'bad']);
        $st = db('INSERT INTO messages (sender_id, receiver_id, body, created_at) VALUES (?,?,?,NOW())', 'iis', $me['id'], $o['id'], mb_substr($body, 0, 2000));
        db('DELETE FROM typing_status WHERE user_id=? AND to_id=?', 'ii', $me['id'], $o['id']);
        touch_presence($me['id']);
        jout(['ok' => true, 'message' => msg_json(row('SELECT * FROM messages WHERE id=?', 'i', $st->insert_id), $me['id'])]);

    case 'send_voice':  // recorded voice message
        if (!$post) jout(['error' => 'post']);
        $o = partner($me, $_POST['to'] ?? 0);
        $f = $_FILES['voice'] ?? null;
        if (!$o || !$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] < 200 || $f['size'] > 20 * 1024 * 1024) jout(['error' => 'bad']);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) ?: '';
        if (!preg_match('#^(audio/|video/webm|video/ogg|application/ogg)#', $mime)) jout(['error' => 'type']);
        $dir = UPLOAD_DIR . 'chat/'; if (!is_dir($dir)) mkdir($dir, 0755, true);
        $ext = strpos($mime, 'ogg') !== false ? 'ogg' : (strpos($mime, 'mp4') !== false || strpos($mime, 'm4a') !== false ? 'm4a' : (strpos($mime, 'wav') !== false ? 'wav' : 'webm'));
        $name = bin2hex(random_bytes(14)) . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], $dir . $name)) jout(['error' => 'save']);
        $st = db('INSERT INTO messages (sender_id, receiver_id, attachment, attachment_type, created_at) VALUES (?,?,?,?,NOW())', 'iiss', $me['id'], $o['id'], $name, $mime);
        db('DELETE FROM typing_status WHERE user_id=? AND to_id=?', 'ii', $me['id'], $o['id']);
        jout(['ok' => true, 'message' => msg_json(row('SELECT * FROM messages WHERE id=?', 'i', $st->insert_id), $me['id'])]);

    case 'typing':      // state = typing | recording | idle
        if (!$post) jout(['error' => 'post']);
        $o = partner($me, $_POST['to'] ?? 0);
        if (!$o) jout(['error' => 'bad']);
        $state = $_POST['state'] ?? 'idle';
        if ($state === 'typing' || $state === 'recording') {
            db('INSERT INTO typing_status (user_id, to_id, state, updated_at) VALUES (?,?,?,NOW()) ON DUPLICATE KEY UPDATE state=VALUES(state), updated_at=NOW()', 'iis', $me['id'], $o['id'], $state);
            touch_presence($me['id']);
        } else db('DELETE FROM typing_status WHERE user_id=? AND to_id=?', 'ii', $me['id'], $o['id']);
        jout(['ok' => true]);

    case 'poll':        // new messages + read ticks + "typing…" + presence of the other person
        $o = partner($me, $_GET['with'] ?? 0);
        if (!$o) jout(['error' => 'bad']);
        $since = (int)($_GET['since'] ?? 0);
        if (!empty($_GET['visible'])) {     // the chat is open and visible => what they sent me is now read
            db('UPDATE messages SET is_read=1, read_at=NOW() WHERE sender_id=? AND receiver_id=? AND is_read=0', 'ii', $o['id'], $me['id']);
            touch_presence($me['id']);
        }
        $new = array_map(fn($m) => msg_json($m, $me['id']),
            rows('SELECT * FROM messages WHERE id>? AND ((sender_id=? AND receiver_id=?) OR (sender_id=? AND receiver_id=?)) ORDER BY id LIMIT 100', 'iiiii', $since, $me['id'], $o['id'], $o['id'], $me['id']));
        $reads = array_map('intval', array_column(rows('SELECT id FROM messages WHERE sender_id=? AND receiver_id=? AND is_read=1 ORDER BY id DESC LIMIT 60', 'ii', $me['id'], $o['id']), 'id'));
        $t = row("SELECT state FROM typing_status WHERE user_id=? AND to_id=? AND updated_at > DATE_SUB(NOW(), INTERVAL 6 SECOND)", 'ii', $o['id'], $me['id']);
        jout(['messages' => $new, 'reads' => $reads, 'typing' => $t['state'] ?? null,
              'presence' => ['on' => (bool)is_online($o['last_seen']), 'text' => presence_text($o['last_seen'])]]);
}
jout(['error' => 'unknown']);
