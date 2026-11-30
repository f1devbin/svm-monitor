<?php
/** Замер скорости (Ookla CLI) и запись в monitor.speedtests. Запуск: cron раз в час или кнопка на дашборде. */
require_once __DIR__ . '/../lib/db.php';

const SPEEDTEST = '/usr/local/bin/speedtest';

if (PHP_SAPI !== 'cli') exit;                       // только из командной строки
if (!is_executable(SPEEDTEST)) { fwrite(STDERR, "нет " . SPEEDTEST . "\n"); exit(1); }

$out = shell_exec(SPEEDTEST . ' --accept-license --accept-gdpr -f json 2>/dev/null');
$d = $out ? json_decode($out, true) : null;
@unlink(sys_get_temp_dir() . '/svm_speedtest.lock');
if (!$d || ($d['type'] ?? '') !== 'result') { fwrite(STDERR, "замер не удался\n"); exit(1); }

$sn = $d['server']['name'] ?? '';
$sh = $d['server']['host'] ?? '';
$ping = (float)($d['ping']['latency'] ?? 0);
$dl = ($d['download']['bandwidth'] ?? 0) * 8 / 1e6;  // байт/с → Мбит/с
$ul = ($d['upload']['bandwidth'] ?? 0) * 8 / 1e6;
$jitter = (float)($d['ping']['jitter'] ?? 0);
$loss = (float)($d['packetLoss'] ?? 0);

$st = get_db()->prepare('INSERT INTO speedtests (server_name, server_host, ping_ms, download_mbps, upload_mbps, jitter_ms, packet_loss) VALUES (?, ?, ?, ?, ?, ?, ?)');
$st->bind_param('ssddddd', $sn, $sh, $ping, $dl, $ul, $jitter, $loss);
$st->execute();
echo sprintf("ok: %.0f ms, ↓%.1f ↑%.1f Mbit/s (%s)\n", $ping, $dl, $ul, $sn);
