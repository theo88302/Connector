<?php
require_once 'call_lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$uid = (int)($_SESSION['uid'] ?? 0);
if (!$uid) { http_response_code(401); echo json_encode(['error' => 'login']); exit; }
if (!empty($_GET['active'])) touch_presence($uid);      // heartbeat: the person is really using the site right now
session_write_close();
// unread letters + newest letter id (sound / auto-reload) + unread chat messages + a call that is ringing + missed calls
echo json_encode(['unread' => unread_count($uid), 'latest_id' => latest_incoming_id($uid),
                  'chat' => ['unread' => chat_unread($uid), 'latest' => chat_latest($uid)],
                  'call' => call_incoming($uid), 'missed' => call_missed_info($uid)]);
