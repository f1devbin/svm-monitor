<?php
/**
 * Сессии входа: текущие — из `who`, история — в таблице monitor.sessions.
 * При каждом запросе открытые в БД сессии, которых больше нет в `who`, закрываются.
 */
require_once __DIR__ . '/../lib/response.php';
require_once __DIR__ . '/../lib/db.php';

$db = get_db();

$current = [];
foreach (explode("\n", trim((string)shell_exec('who 2>/dev/null'))) as $line) {
    // anonymous pts/0 2026-09-30 18:40 (192.168.100.12)
    if (!preg_match('/^(\S+)\s+(\S+)\s+(\d{4}-\d\d-\d\d \d\d:\d\d)(?:\s+\(([^)]*)\))?/', $line, $m)) continue;
    $user = $m[1];
    if (ctype_digit($user) && function_exists('posix_getpwuid')) $user = posix_getpwuid((int)$user)['name'] ?? $user;  // who иногда пишет UID
    $from = $m[4] ?? '';
    $ip = ($from === '' || str_starts_with($from, ':')) ? 'local' : $from;
    $current["$user@$ip"] = ['username' => $user, 'ip' => $ip];
}

$open = [];
foreach ($db->query('SELECT id, username, ip FROM sessions WHERE logout_time IS NULL')->fetch_all(MYSQLI_ASSOC) as $r) {
    $open[$r['username'] . '@' . $r['ip']] = (int)$r['id'];
}
$close = $db->prepare('UPDATE sessions SET logout_time = NOW() WHERE id = ?');
foreach ($open as $key => $id) {
    if (!isset($current[$key])) { $close->bind_param('i', $id); $close->execute(); }
}
$add = $db->prepare('INSERT INTO sessions (username, ip, login_time) VALUES (?, ?, NOW())');
foreach ($current as $key => $s) {
    if (!isset($open[$key])) { $add->bind_param('ss', $s['username'], $s['ip']); $add->execute(); }
}

json_response([
    'active' => $db->query('SELECT username, ip, login_time FROM sessions WHERE logout_time IS NULL ORDER BY login_time DESC')->fetch_all(MYSQLI_ASSOC),
    'history' => $db->query('SELECT username, ip, login_time, logout_time FROM sessions WHERE logout_time IS NOT NULL ORDER BY logout_time DESC LIMIT 20')->fetch_all(MYSQLI_ASSOC),
]);
