<?php
/** ARP Scan: список подсетей (arpscan.json) и сканирование через sudo-обёртку svm-scan. */
require_once __DIR__ . '/../lib/response.php';

$config = __DIR__ . '/arpscan.json';
$load = fn() => json_decode((string)@file_get_contents($config), true) ?: ['192.168.100.0/24'];
$save = function (array $s) use ($config) { file_put_contents($config, json_encode(array_values($s)), LOCK_EX); };
$valid = fn($s) => is_string($s) && preg_match('#^(\d{1,3})\.(\d{1,3})\.(\d{1,3})\.(\d{1,3})/(\d{1,2})$#', $s, $m)
    && max($m[1], $m[2], $m[3], $m[4]) <= 255 && $m[5] >= 16 && $m[5] <= 32;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_response($load());

$in = json_decode((string)file_get_contents('php://input'), true) ?: [];
$action = $in['action'] ?? '';
$subnet = $in['subnet'] ?? null;
if (in_array($action, ['scan', 'add_subnet'], true) && !$valid($subnet)) {
    json_error('Некорректная подсеть (нужно вида 192.168.1.0/24, маска 16–32)', 400);
}

switch ($action) {
    case 'scan':
        $out = (string)shell_exec('sudo /usr/local/sbin/svm-scan arp ' . escapeshellarg($subnet) . ' 2>/dev/null');
        $devices = [];
        foreach (explode("\n", $out) as $line) {
            if (preg_match('/^(\d{1,3}(?:\.\d{1,3}){3})\s+([0-9a-f:]{17})\s+(.*)$/i', trim($line), $m)) {
                $devices[$m[1]] = ['ip' => $m[1], 'mac' => $m[2], 'vendor' => trim($m[3])];   // дубли ответов — один раз
            }
        }
        $devices = array_values($devices);
        usort($devices, fn($a, $b) => ip2long($a['ip']) <=> ip2long($b['ip']));
        json_response($devices);
    case 'add_subnet':
        $s = $load();
        if (!in_array($subnet, $s, true)) { $s[] = $subnet; $save($s); }
        json_response($s);
    case 'remove_subnet':
        $s = array_filter($load(), fn($x) => $x !== $subnet);
        $save($s);
        json_response(array_values($s));
}
json_error('Неизвестное действие', 400);
