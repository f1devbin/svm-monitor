<?php
/**
 * Трафик сетевых интерфейсов.
 * Счётчики /proc/net/dev обнуляются при перезагрузке → это и есть «с момента загрузки».
 * Текущую скорость считает браузер по разнице двух опросов (поле ts — время сервера).
 * vnstat (если установлен) даёт итоги за сегодня и за месяц, кэш 60 с.
 */
require_once __DIR__ . '/../lib/response.php';

const VNSTAT_TTL = 60;
const SKIP_IFACE = '/^(lo|veth|docker|br-|virbr)/';

$ifaces = [];
foreach (file('/proc/net/dev') as $line) {
    if (!preg_match('/^\s*([^:\s]+):\s*(.+)$/', $line, $m)) continue;
    if (preg_match(SKIP_IFACE, $m[1])) continue;
    $v = preg_split('/\s+/', trim($m[2]));
    $state = trim((string)@file_get_contents("/sys/class/net/{$m[1]}/operstate"));
    $speed = (int)@file_get_contents("/sys/class/net/{$m[1]}/speed");   // Мбит/с линка, -1 если нет
    $ifaces[] = [
        'name' => $m[1],
        'up' => $state === 'up' || $state === 'unknown',                // у tun/WARP состояние unknown
        'link_mbps' => $speed > 0 ? $speed : null,
        'rx' => (float)$v[0], 'tx' => (float)$v[8],                     // float: на 32-битном PHP int переполняется
        'rx_err' => (int)$v[2], 'tx_err' => (int)$v[10],
        'rx_drop' => (int)$v[3], 'tx_drop' => (int)$v[11],
    ];
}
// основной интерфейс — через который идёт маршрут по умолчанию
$main = trim((string)shell_exec("ip route show default 2>/dev/null | awk '{for(i=1;i<NF;i++) if(\$i==\"dev\"){print \$(i+1); exit}}'"));

$vnstat = null;
if ($main !== '' && is_executable('/usr/bin/vnstat')) {
    $file = sys_get_temp_dir() . '/svm_vnstat_' . md5($main) . '.json';
    if (is_file($file) && time() - filemtime($file) < VNSTAT_TTL) {
        $vnstat = json_decode((string)file_get_contents($file), true);
    } else {
        $pick = function (string $mode, string $key) use ($main) {
            $j = json_decode((string)shell_exec('vnstat --json ' . $mode . ' 1 -i ' . escapeshellarg($main) . ' 2>/dev/null'), true);
            $row = $j['interfaces'][0]['traffic'][$key][0] ?? null;
            return $row ? ['rx' => (float)$row['rx'], 'tx' => (float)$row['tx']] : null;
        };
        $vnstat = ['today' => $pick('d', 'day'), 'month' => $pick('m', 'month')];
        @file_put_contents($file, json_encode($vnstat), LOCK_EX);
    }
}

json_response([
    'ts' => microtime(true),
    'uptime_seconds' => (int)(float)file_get_contents('/proc/uptime'),
    'main' => $main,
    'interfaces' => $ifaces,
    'vnstat' => $vnstat,
]);
