<?php
// Call logic shared by call.php, call_api.php and check_new_messages.php.
// Calls use WebRTC in the browser; this PHP/MySQL layer only does ringing + signalling.
require_once __DIR__ . '/dbconnection.php';

function avatar_url($u) {
    $f = $u['profile_image'] ?? '';
    $path = UPLOAD_DIR . 'profiles/' . $f;
    return ($f !== '' && is_file($path)) ? 'uploads/profiles/' . $f . '?v=' . filemtime($path) : null;
}

// Participant row of $uid in call $cid (or null if the person is not part of it).
function call_participant($cid, $uid) {
    return row('SELECT * FROM call_participants WHERE call_id=? AND user_id=?', 'ii', $cid, $uid);
}

function call_end($cid) {
    db("UPDATE calls SET status='ended', ended_at=NOW() WHERE id=? AND status='active'", 'i', $cid);
    db("UPDATE call_participants SET status='left' WHERE call_id=? AND status='joined'", 'i', $cid);
    db("UPDATE call_participants SET status='missed' WHERE call_id=? AND status='invited'", 'i', $cid);
}

// Marks unanswered invitations as missed, drops people whose browser stopped answering,
// and ends the call when fewer than two people are in it and nobody is still being rung.
function call_cleanup($cid) {
    db("UPDATE call_participants SET status='missed' WHERE call_id=? AND status='invited' AND invited_at < DATE_SUB(NOW(), INTERVAL " . RING_SECONDS . " SECOND)", 'i', $cid);
    db("UPDATE call_participants SET status='left' WHERE call_id=? AND status='joined' AND last_seen IS NOT NULL AND last_seen < DATE_SUB(NOW(), INTERVAL 20 SECOND)", 'i', $cid);
    $c = row("SELECT SUM(status='joined') j, SUM(status='invited') i FROM call_participants WHERE call_id=?", 'i', $cid);
    // nobody left in the call (caller hung up while it was still ringing) or only one person and nobody ringing => end it.
    // call_end() turns everybody who was still ringing into a MISSED call.
    if ((int)$c['j'] === 0 || ((int)$c['j'] < 2 && (int)$c['i'] === 0)) call_end($cid);
}

// $invitees = user ids. Returns the new call id, or 0 if nobody valid was invited.
function call_start($host, $type, array $invitees) {
    global $conn;
    $valid = [];
    foreach (array_unique(array_map('intval', $invitees)) as $id) {
        $o = row('SELECT id, role, is_verified FROM users WHERE id=?', 'i', $id);
        if ($o && can_contact($host, $o)) $valid[] = $id;
    }
    if (!$valid) return 0;
    $type = $type === 'video' ? 'video' : 'audio';
    $st = db("INSERT INTO calls (host_id, type, status, created_at) VALUES (?,?,'active',NOW())", 'is', $host['id'], $type);
    $cid = $st->insert_id;
    db("INSERT INTO call_participants (call_id,user_id,status,join_seq,invited_at,last_seen) VALUES (?,?, 'joined',1,NOW(),NOW())", 'ii', $cid, $host['id']);
    foreach ($valid as $id) {
        db("INSERT INTO call_participants (call_id,user_id,status,invited_at) VALUES (?,?, 'invited',NOW())", 'ii', $cid, $id);
    }
    return (int)$cid;
}

function call_join($cid, $uid) {
    $call = row("SELECT * FROM calls WHERE id=? AND status='active'", 'i', $cid);
    $p = call_participant($cid, $uid);
    if (!$call || !$p || $p['status'] === 'declined') return false;
    // A fresh join_seq on every (re)join: the newest arrival always starts the connections, so refreshing the page reconnects cleanly.
    $seq = (int)row('SELECT COALESCE(MAX(join_seq),0)+1 n FROM call_participants WHERE call_id=?', 'i', $cid)['n'];
    db("UPDATE call_participants SET status='joined', join_seq=?, last_seen=NOW() WHERE call_id=? AND user_id=?", 'iii', $seq, $cid, $uid);
    // the call "starts" (timer 00:00) the moment a second person is in it
    if ((int)row("SELECT COUNT(*) c FROM call_participants WHERE call_id=? AND status='joined'", 'i', $cid)['c'] >= 2) {
        db('UPDATE calls SET answered_at=NOW() WHERE id=? AND answered_at IS NULL', 'i', $cid);
    }
    return true;
}

function call_decline($cid, $uid) {
    db("UPDATE call_participants SET status='declined' WHERE call_id=? AND user_id=? AND status='invited'", 'ii', $cid, $uid);
    call_cleanup($cid);
}

// "End Call": the person leaves. If that leaves fewer than two people, the call ends for everybody.
function call_leave($cid, $uid) {
    db("UPDATE call_participants SET status='left' WHERE call_id=? AND user_id=? AND status IN ('joined','invited')", 'ii', $cid, $uid);
    call_cleanup($cid);
}

function call_invite($cid, $me, $userId) {
    $mine = call_participant($cid, $me['id']);
    $call = row("SELECT * FROM calls WHERE id=? AND status='active'", 'i', $cid);
    $o = row('SELECT id, role, is_verified FROM users WHERE id=?', 'i', $userId);
    if (!$call || !$mine || $mine['status'] !== 'joined' || !can_contact($me, $o)) return false;
    $p = call_participant($cid, $userId);
    if ($p && in_array($p['status'], ['joined', 'invited'], true)) return true;
    if ($p) db("UPDATE call_participants SET status='invited', invited_at=NOW() WHERE call_id=? AND user_id=?", 'ii', $cid, $userId);
    else db("INSERT INTO call_participants (call_id,user_id,status,invited_at) VALUES (?,?, 'invited',NOW())", 'ii', $cid, $userId);
    return true;
}

// Everything the call room needs on each poll (every ~1.5 s).
function call_state($cid, $uid, $since) {
    call_cleanup($cid);
    $call = row('SELECT id, host_id, type, status, IF(answered_at IS NULL, NULL, TIMESTAMPDIFF(SECOND, answered_at, NOW())) elapsed FROM calls WHERE id=?', 'i', $cid);
    $me = call_participant($cid, $uid);
    if (!$call || !$me) return ['error' => 'not_found'];
    if ($call['status'] === 'active' && $me['status'] === 'joined') {
        db('UPDATE call_participants SET last_seen=NOW() WHERE call_id=? AND user_id=?', 'ii', $cid, $uid);
    }
    $people = [];
    foreach (rows('SELECT cp.user_id id, cp.status, cp.join_seq, u.full_name name, u.username, u.profile_image
                   FROM call_participants cp JOIN users u ON u.id=cp.user_id WHERE cp.call_id=? ORDER BY cp.join_seq, cp.id', 'i', $cid) as $r) {
        $people[] = ['id' => (int)$r['id'], 'status' => $r['status'], 'join_seq' => (int)$r['join_seq'], 'name' => $r['name'],
                     'username' => $r['username'], 'avatar' => avatar_url($r)];
    }
    $signals = rows('SELECT id, from_id, type, payload FROM call_signals WHERE call_id=? AND to_id=? AND id>? ORDER BY id LIMIT 200', 'iii', $cid, $uid, $since);
    return ['call' => $call, 'me' => ['status' => $me['status'], 'join_seq' => (int)$me['join_seq']], 'participants' => $people, 'signals' => $signals];
}

// The newest call that is ringing for this user right now (or null).
function call_incoming($uid) {
    // let calls whose caller hung up / disappeared end now, so they show up as missed
    foreach (rows("SELECT call_id FROM call_participants WHERE user_id=? AND status='invited'", 'i', $uid) as $r) call_cleanup((int)$r['call_id']);
    db("UPDATE call_participants SET status='missed' WHERE user_id=? AND status='invited' AND invited_at < DATE_SUB(NOW(), INTERVAL " . RING_SECONDS . " SECOND)", 'i', $uid);
    $r = row("SELECT c.id, c.type, u.full_name name, u.profile_image,
                     (SELECT COUNT(*) FROM call_participants x WHERE x.call_id=c.id AND x.status IN ('joined','invited')) people
              FROM call_participants cp JOIN calls c ON c.id=cp.call_id JOIN users u ON u.id=c.host_id
              WHERE cp.user_id=? AND cp.status='invited' AND c.status='active' ORDER BY c.id DESC LIMIT 1", 'i', $uid);
    if (!$r) return null;
    return ['id' => (int)$r['id'], 'type' => $r['type'], 'name' => $r['name'], 'avatar' => avatar_url($r), 'group' => (int)$r['people'] > 2];
}

// Details for the "missed call" toast: how many are unseen and who called last.
function call_missed_info($uid) {
    $n = missed_count($uid);
    if (!$n) return ['count' => 0, 'name' => null];
    $r = row("SELECT u.full_name FROM call_participants cp JOIN calls c ON c.id=cp.call_id JOIN users u ON u.id=c.host_id
              WHERE cp.user_id=? AND cp.status='missed' AND cp.missed_seen=0 ORDER BY c.id DESC LIMIT 1", 'i', $uid);
    return ['count' => $n, 'name' => $r['full_name'] ?? null];
}
