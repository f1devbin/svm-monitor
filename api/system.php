<?php
require_once __DIR__ . '/../lib/response.php';

const SAMPLE_US = 300000;       // окно замера CPU
const STATIC_TTL = 600;         // кэш редко меняющихся данных
const NET_TTL    = 30;          // кэш задержки до внешних узлов и статуса WARP
// Службы, которые показываем, если они установлены
const WANT_UNITS = ['nginx', 'mariadb', 'ssh', 'cron', 'syncthing', 'syncthing@root', 'vnstat',
                    'warp-svc', 'smbd', 'transmission-daemon', 'libvirtd', 'docker'];

function sh(string $cmd): string
{
    $out = shell_exec($cmd . ' 2>/dev/null');
    return is_string($out) ? trim($out) : '';
}

function cache_get(string $key, int $ttl, callable $fn)
{
    $file = sys_get_temp_dir() . "/svm_{$key}.json";
    if (is_file($file) && time() - filemtime($file) < $ttl) {
        $v = json_decode((string)file_get_contents($file), true);
        if ($v !== null) return $v;
    }
    $v = $fn();
    @file_put_contents($file, json_encode($v), LOCK_EX);
    return $v;
}

/** Счётчики /proc/stat: 'cpu' — суммарно, 'cpuN' — по ядрам. [busy, total] */
function cpu_counters(): array
{
    $res = [];
    foreach (file('/proc/stat') as $line) {
        if (!preg_match('/^(cpu\d*)\s+(.+)$/', $line, $m)) continue;
        $v = array_map('intval', preg_split('/\s+/', trim($m[2])));
        $v = array_slice(array_pad($v, 8, 0), 0, 8);      // user..steal, без guest
        $idle = $v[3] + $v[4];
        $res[$m[1]] = [array_sum($v) - $idle, array_sum($v)];
    }
    return $res;
}

/** Время CPU каждого процесса в тиках: pid => [ticks, rss_pages, ppid] */
function proc_counters(): array
{
    $res = [];
    foreach (glob('/proc/[0-9]*/stat') as $f) {
        $s = @file_get_contents($f);
        if ($s === false) continue;
        $p = strrpos($s, ')');                             // имя может содержать пробелы и скобки
        $rest = explode(' ', substr($s, $p + 2));
        // поля после ")" : 0=state 1=ppid ... 11=utime 12=stime ... 21=rss
        $res[(int)$s] = [(int)$rest[11] + (int)$rest[12], (int)$rest[21], (int)$rest[1]];
    }
    return $res;
}

function pct(array $a, array $b): float
{
    $dt = $b[1] - $a[1];
    return $dt > 0 ? round(($b[0] - $a[0]) / $dt * 100, 1) : 0.0;
}

$clk = (int)sh('getconf CLK_TCK') ?: 100;
$page = (int)sh('getconf PAGESIZE') ?: 4096;

// ─── CPU и процессы: один общий замер ────────────────────────────────
$c1 = cpu_counters(); $p1 = proc_counters(); $t1 = microtime(true);
usleep(SAMPLE_US);
$c2 = cpu_counters(); $p2 = proc_counters(); $t2 = microtime(true);

$cpu = isset($c1['cpu'], $c2['cpu']) ? pct($c1['cpu'], $c2['cpu']) : 0.0;
$cores = [];
foreach ($c2 as $k => $v) {
    if ($k !== 'cpu' && isset($c1[$k])) $cores[] = ['core' => (int)substr($k, 3), 'usage' => pct($c1[$k], $v)];
}
usort($cores, fn($a, $b) => $a['core'] <=> $b['core']);

$mem = [];
foreach (file('/proc/meminfo') as $l) {
    if (preg_match('/^(\w+):\s+(\d+)/', $l, $m)) $mem[$m[1]] = (int)$m[2];   // кБ
}
$memTotal = $mem['MemTotal'] ?? 0;
$memAvail = $mem['MemAvailable'] ?? 0;
$swapTotal = $mem['SwapTotal'] ?? 0;
$swapFree = $mem['SwapFree'] ?? 0;

$self = getmypid();
$top = [];
$elapsed = max(0.001, $t2 - $t1);
foreach ($p2 as $pid => [$ticks, $rss, $ppid]) {
    if ($pid === $self || !isset($p1[$pid])) continue;
    $cpuP = ($ticks - $p1[$pid][0]) / $clk / $elapsed * 100;       // % одного ядра, как в top
    $memP = $memTotal > 0 ? $rss * $page / 1024 / $memTotal * 100 : 0;
    if ($cpuP < 0.05 && $memP < 1) continue;
    $name = trim((string)@file_get_contents("/proc/$pid/comm"));
    if ($name === '') continue;
    $top[] = [
        'pid' => $pid,
        'name' => ($ppid === 2 || $pid === 2) ? "[$name]" : $name,  // потоки ядра — в скобках
        'cpu' => round($cpuP, 1),
        'mem' => round($memP, 1),
    ];
}
usort($top, fn($a, $b) => [$b['cpu'], $b['mem']] <=> [$a['cpu'], $a['mem']]);
$top = array_slice($top, 0, 12);

// ─── Диск, температура, аптайм ───────────────────────────────────────
$diskTotal = (float)disk_total_space('/');
$diskFree = (float)disk_free_space('/');
$inodes = null;
if (preg_match('/\n\S+\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)%/', sh('df -i /'), $m)) {
    $inodes = ['total' => (int)$m[1], 'used' => (int)$m[2], 'percent' => (int)$m[4]];
}

// Температура: зона процессора (cpu / soc / x86_pkg_temp); неправдоподобные значения — мимо
$temp = null;
foreach (glob('/sys/class/thermal/thermal_zone*') as $z) {
    $type = trim((string)@file_get_contents("$z/type"));
    $raw = @file_get_contents("$z/temp");
    if ($raw === false) continue;
    $t = (int)$raw; $t = abs($t) > 1000 ? $t / 1000 : $t;
    if ($t < -20 || $t > 150) continue;
    $isCpu = (bool)preg_match('/cpu|soc|pkg/i', $type);
    if ($temp === null || $isCpu) $temp = ['type' => $type, 'temp' => round($t, 1)];
    if ($isCpu) break;
}

$upSec = (int)(float)file_get_contents('/proc/uptime');
$uptime = sprintf('%s%dh %dm', intdiv($upSec, 86400) ? intdiv($upSec, 86400) . 'd ' : '', intdiv($upSec % 86400, 3600), intdiv($upSec % 3600, 60));

// ─── Редко меняющееся: ОС, версии, список существующих служб ────────
$static = cache_get('static', STATIC_TTL, function () {
    $os = sh('lsb_release -ds') ?: (parse_ini_file('/etc/os-release')['PRETTY_NAME'] ?? php_uname('s'));
    $stack = [
        ['label' => 'OS / Kernel', 'value' => $os . ' / ' . php_uname('r')],
        ['label' => 'PHP', 'value' => 'PHP ' . PHP_VERSION],
    ];
    if (preg_match('#nginx/([\d.]+)#', sh('nginx -v 2>&1'), $m)) $stack[] = ['label' => 'Nginx', 'value' => $m[1]];
    $ports = sh("ss -tlnH 2>/dev/null | awk '{print \$4}' | grep -oE '[0-9]+$' | sort -nu | paste -sd ',' -");
    if ($ports) $stack[] = ['label' => 'Listening TCP', 'value' => str_replace(',', ', ', $ports)];
    if (preg_match('/(?:Distrib |from )([\d.]+-MariaDB)/', sh('mariadb --version') ?: sh('mysql --version'), $m)) {
        $stack[] = ['label' => 'MariaDB', 'value' => $m[1]];
    }
    $want = WANT_UNITS;
    foreach (glob('/etc/php/*/fpm') as $d) $want[] = 'php' . basename(dirname($d)) . '-fpm';
    $units = []; $enabled = [];
    foreach ($want as $u) {
        if (sh('systemctl show -p LoadState --value ' . escapeshellarg($u)) !== 'loaded') continue;
        $units[] = $u;
        $enabled[$u] = in_array(sh('systemctl is-enabled ' . escapeshellarg($u)), ['enabled', 'static', 'alias', 'indirect'], true);
    }
    return ['hostname' => gethostname(), 'os' => $os, 'kernel' => php_uname('r'), 'stack' => $stack,
            'units' => $units, 'enabled' => $enabled];
});

$services = [];
if ($static['units']) {
    $states = explode("\n", sh('systemctl is-active ' . implode(' ', array_map('escapeshellarg', $static['units']))));
    foreach ($static['units'] as $i => $u) {
        $active = ($states[$i] ?? '') === 'active';
        // не запущена и не в автозапуске (шаблон syncthing@root, лишний php8.4-fpm) — не показываем
        if (!$active && (str_contains($u, '@') || !($static['enabled'][$u] ?? true))) continue;
        $services[$u] = $active ? 'running' : 'stopped';
    }
}
if (!isset($services['syncthing']) && !isset($services['syncthing@root']) && sh('pgrep -x syncthing')) {
    $services['syncthing'] = 'running';                            // запущен как пользовательская служба
}

// ─── Сеть: шлюз, DNS, задержка TCP-подключения (без root), WARP ─────
$gateway = sh("ip route show default | awk '{print \$3; exit}'");
$dns = [];
foreach (@file('/etc/resolv.conf') ?: [] as $l) {
    if (preg_match('/^\s*nameserver\s+(\S+)/', $l, $m)) $dns[] = $m[1];
}
$net = cache_get('latency', NET_TTL, function () {
    $res = ['latency' => [], 'warp' => null];
    foreach (['Cloudflare' => '1.1.1.1', 'Google' => '8.8.8.8'] as $name => $host) {
        $t = microtime(true);
        $fp = @fsockopen($host, 443, $errno, $errstr, 1.0);
        $res['latency'][$name] = $fp ? round((microtime(true) - $t) * 1000, 1) : null;
        if ($fp) fclose($fp);
    }
    if (is_executable('/usr/bin/warp-cli')) {
        $st = sh('timeout 3 /usr/bin/warp-cli --accept-tos status');
        $res['warp'] = preg_match('/Status update:\s*(\w+)/i', $st, $m) ? $m[1] : 'unknown';
    }
    return $res;
});
json_response([
    'hostname' => $static['hostname'], 'os' => $static['os'], 'kernel' => $static['kernel'],
    'cpu' => $cpu, 'cpu_cores' => count($cores), 'cpu_per_core' => $cores,
    'load' => sys_getloadavg(), 'cpu_temp' => $temp,
    'ram_total' => $memTotal, 'ram_used' => $memTotal - $memAvail,
    'swap_total' => $swapTotal, 'swap_used' => $swapTotal - $swapFree,
    'disk_total' => $diskTotal, 'disk_used' => $diskTotal - $diskFree, 'inodes' => $inodes,
    'uptime' => $uptime, 'uptime_seconds' => $upSec,
    'gateway' => $gateway, 'dns' => $dns, 'latency' => $net['latency'], 'warp' => $net['warp'],
    'stack' => $static['stack'], 'services' => $services,
    'top_processes' => $top,
]);
