<?php
require_once 'call_lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$me = current_user();
if (!$me) { http_response_code(401); echo json_encode(['error' => 'login']); exit; }
session_write_close();   // do not block other requests while polling

$action = $_REQUEST['action'] ?? '';
$cid = (int)($_REQUEST['call_id'] ?? 0);
$post = $_SERVER['REQUEST_METHOD'] === 'POST';

function out($a) { echo json_encode($a); exit; }

switch ($action) {
    case 'state':
        out(call_state($cid, $me['id'], (int)($_GET['since'] ?? 0)));

    case 'signal':
        if (!$post) out(['error' => 'post']);
        $to = (int)($_POST['to'] ?? 0);
        $type = $_POST['type'] ?? '';
        $payload = $_POST['payload'] ?? '';
        $mine = call_participant($cid, $me['id']);
        $theirs = call_participant($cid, $to);
        if (!$mine || !$theirs || $mine['status'] !== 'joined' || !in_array($type, ['offer', 'answer', 'candidate'], true) || strlen($payload) > 60000) out(['error' => 'bad']);
        db('INSERT INTO call_signals (call_id, from_id, to_id, type, payload, created_at) VALUES (?,?,?,?,?,NOW())', 'iiiss', $cid, $me['id'], $to, $type, $payload);
        out(['ok' => true]);

    case 'answer':
        if (!$post) out(['error' => 'post']);
        out(['ok' => call_join($cid, $me['id'])]);

    case 'decline':
        if (!$post) out(['error' => 'post']);
        call_decline($cid, $me['id']);
        out(['ok' => true]);

    case 'leave':
        if (!$post) out(['error' => 'post']);
        call_leave($cid, $me['id']);
        out(['ok' => true]);

    case 'invite':
        if (!$post) out(['error' => 'post']);
        out(['ok' => call_invite($cid, $me, (int)($_POST['user_id'] ?? 0))]);

    case 'users':     // people that can still be added to this call
        $q = '%' . trim($_GET['q'] ?? '') . '%';
        $list = [];
        $found = rows("SELECT u.id, u.full_name, u.username, u.role, u.profile_image, u.is_verified FROM users u
                       WHERE u.is_verified=1 AND u.id<>? AND (u.full_name LIKE ? OR u.username LIKE ?)
                         AND u.id NOT IN (SELECT user_id FROM call_participants WHERE call_id=? AND status IN ('joined','invited'))
                       ORDER BY u.full_name LIMIT 30", 'issi', $me['id'], $q, $q, $cid);
        foreach ($found as $u) {
            if (!can_contact($me, $u)) continue;
            $list[] = ['id' => (int)$u['id'], 'name' => $u['full_name'], 'username' => $u['username'], 'role' => $u['role'], 'avatar' => avatar_url($u)];
        }
        out(['users' => $list]);
}
out(['error' => 'unknown']);
