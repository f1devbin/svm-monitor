<?php
/** GET — последние строки журналов ошибок веб-сервера; POST — очистить журналы ошибок. */
require_once __DIR__ . '/../lib/response.php';

const LINES = 10;

/**
 * Журналы ошибок установленных веб-серверов (nginx и/или apache2).
 * Не завязываемся на конкретный сервер: отдаём те, что реально существуют.
 */
function web_error_logs(): array
{
    $map = [
        'nginx'   => '/var/log/nginx/error.log',
        'apache2' => '/var/log/apache2/error.log',
        'httpd'   => '/var/log/httpd/error_log',
    ];
    $logs = [];
    foreach ($map as $name => $path) {
        if (is_file($path)) $logs[$name] = $path;
    }
    // Apache2 с несколькими vhost-журналами (напр. error.log + *.error.log).
    foreach (glob('/var/log/apache2/*error.log') ?: [] as $f) {
        $logs['apache2:' . basename($f)] = $f;
    }
    return $logs;
}

function tail_file(string $path, int $n): ?array
{
    if (!is_readable($path)) return null;
    $out = shell_exec('tail -n ' . $n . ' ' . escapeshellarg($path) . ' 2>/dev/null');
    return $out === null || trim($out) === '' ? [] : explode("\n", rtrim($out));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cleared = [];
    $blocked = [];
    foreach (web_error_logs() as $path) {
        if (!is_writable($path)) { $blocked[] = $path; continue; }
        $fp = @fopen($path, 'r+');
        if ($fp && @ftruncate($fp, 0)) { fclose($fp); $cleared[] = $path; } else { $blocked[] = $path; }
    }
    if (!$cleared) {
        json_error('Нет прав на запись журналов: ' . implode(', ', $blocked ?: ['журналы не найдены']), 403);
    }
    json_response(['cleared' => $cleared, 'skipped' => $blocked]);
}

$logs = [];
foreach (web_error_logs() as $name => $path) $logs[$name] = tail_file($path, LINES);
foreach (glob('/var/log/php*-fpm.log') ?: [] as $f) $logs['php-fpm'] = tail_file($f, LINES);
json_response($logs);
