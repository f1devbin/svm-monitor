<?php
/** GET — последние строки журналов ошибок; POST — очистить журнал ошибок nginx. */
require_once __DIR__ . '/../lib/response.php';

const LINES = 10;
const NGINX_LOG = '/var/log/nginx/error.log';

function tail_file(string $path, int $n): ?array
{
    if (!is_readable($path)) return null;
    $out = shell_exec('tail -n ' . $n . ' ' . escapeshellarg($path) . ' 2>/dev/null');
    return $out === null || trim($out) === '' ? [] : explode("\n", rtrim($out));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_writable(NGINX_LOG)) json_error('Нет прав на запись ' . NGINX_LOG, 403);
    $fp = fopen(NGINX_LOG, 'r+');
    if (!$fp || !ftruncate($fp, 0)) json_error('Не удалось очистить журнал');
    fclose($fp);
    json_response(['cleared' => NGINX_LOG]);
}

$logs = ['nginx' => tail_file(NGINX_LOG, LINES)];
foreach (glob('/var/log/php*-fpm.log') as $f) $logs[basename($f, '.log')] = tail_file($f, LINES);
json_response($logs);
