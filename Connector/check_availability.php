<?php
// Live "is this free?" check used by the registration form. Returns JSON.
require_once 'dbconnection.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$field = $_GET['field'] ?? '';
$value = trim($_GET['value'] ?? '');
$out = ['state' => 'idle', 'message' => ''];
if ($field === 'username' && valid_username($value)) {
    $taken = (bool)row('SELECT id FROM users WHERE username=?', 's', $value);
    $out = $taken ? ['state' => 'bad', 'message' => t('avail_username_taken')] : ['state' => 'ok', 'message' => t('avail_ok')];
} elseif ($field === 'child_number') {
    $value = strtoupper($value);
    if (preg_match('/^RW-388-\d{3}$/', $value)) {
        $taken = (bool)row('SELECT id FROM users WHERE child_number=?', 's', $value);
        $out = $taken ? ['state' => 'bad', 'message' => t('avail_child_taken')] : ['state' => 'ok', 'message' => t('avail_ok')];
    }
} elseif ($field === 'contact') {
    $r = check_contact($value, $_GET['method'] ?? '');
    $out = $r['ok'] ? ['state' => 'ok', 'message' => '✓ ' . $r['value']] : ['state' => 'bad', 'message' => '✗ ' . t($r['err'])];
}
echo json_encode($out);
