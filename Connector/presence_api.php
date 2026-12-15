<?php
// Returns "Online" / "Active 20 min ago" for the people shown on the current page (refreshed every 20 s by notifications.js).
require_once 'dbconnection.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
if (empty($_SESSION['uid'])) { http_response_code(401); echo '{}'; exit; }
session_write_close();
$ids = array_slice(array_unique(array_filter(array_map('intval', explode(',', $_GET['ids'] ?? '')))), 0, 60);
$out = [];
foreach ($ids as $id) {
    $u = row('SELECT last_seen FROM users WHERE id=?', 'i', $id);
    if ($u) $out[$id] = ['on' => (bool)is_online($u['last_seen']), 'text' => presence_text($u['last_seen'])];
}
echo json_encode($out);
