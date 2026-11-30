<?php
require_once __DIR__ . '/../lib/response.php';
require_once __DIR__ . '/../lib/geo.php';

const MAX_ROWS = 30;

$out = (string)shell_exec("ss -Htn state established 2>/dev/null | awk '{print \$NF}'");
$counts = [];
foreach (explode("\n", trim($out)) as $peer) {
    if ($peer === '') continue;
    $ip = geo_normalize_ip(preg_replace('/:\d+$/', '', $peer));   // срезать порт, затем [ ] и ::ffff:
    $ip = preg_replace('/%.*$/', '', $ip);                         // fe80::1%br0 → fe80::1
    if ($ip === '' || $ip === '127.0.0.1' || $ip === '::1') continue;  // сам с собой
    $counts[$ip] = ($counts[$ip] ?? 0) + 1;
}
arsort($counts);

$rows = []; $ext = 0; $loc = 0;
foreach ($counts as $ip => $n) {
    $public = geo_is_public($ip);
    if ($public) $ext += $n; else $loc += $n;
    $rows[] = ['ip' => $ip, 'count' => $n, 'is_local' => !$public];
}
// внешние выше локальных, внутри — по числу соединений
usort($rows, fn($a, $b) => [$a['is_local'], -$a['count']] <=> [$b['is_local'], -$b['count']]);
$rows = array_slice($rows, 0, MAX_ROWS);
foreach ($rows as &$r) {
    $r['geo'] = $r['is_local'] ? null : geo_lookup($r['ip']);
}
unset($r);

json_response(['total_external' => $ext, 'total_local' => $loc, 'connections' => $rows]);
