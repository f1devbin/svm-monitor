<?php
require_once __DIR__ . '/../lib/response.php';
require_once __DIR__ . '/../lib/geo.php';

// Прокси нет — доверяем только REMOTE_ADDR (X-Forwarded-For подделывается клиентом)
$ip = geo_normalize_ip($_SERVER['REMOTE_ADDR'] ?? '');
$public = geo_is_public($ip);

$ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
$os = 'Unknown'; $osv = ''; $device = 'Desktop';
if (preg_match('/Android\s([\d.]+)/i', $ua, $m)) { $os = 'Android'; $osv = $m[1]; $device = preg_match('/Mobile/i', $ua) ? 'Phone' : 'Tablet'; }
elseif (preg_match('/iPhone OS ([\d_]+)/i', $ua, $m)) { $os = 'iOS'; $osv = str_replace('_', '.', $m[1]); $device = 'Phone'; }
elseif (preg_match('/iPad/i', $ua)) { $os = 'iPadOS'; $device = 'Tablet'; }
elseif (preg_match('/Windows NT ([\d.]+)/i', $ua, $m)) { $os = 'Windows'; $osv = ['10.0' => '10/11', '6.3' => '8.1', '6.1' => '7'][$m[1]] ?? $m[1]; }
elseif (preg_match('/Mac OS X ([\d_]+)/i', $ua, $m)) { $os = 'macOS'; $osv = str_replace('_', '.', $m[1]); }
elseif (preg_match('/Linux/i', $ua)) { $os = 'Linux'; }

$browser = 'Unknown'; $bv = '';
foreach (['Edg' => 'Edge', 'OPR' => 'Opera', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Version' => 'Safari'] as $tok => $name) {
    if (preg_match('#' . $tok . '/([\d.]+)#', $ua, $m)) { $browser = $name; $bv = $m[1]; break; }
}
$lang = '';
if (!empty($_SERVER['HTTP_ACCEPT_LANGUAGE'])) $lang = trim(explode(';', explode(',', $_SERVER['HTTP_ACCEPT_LANGUAGE'])[0])[0]);

json_response([
    'ip' => $ip,
    'network' => $public ? 'internet' : 'lan',
    'geo' => $public ? geo_lookup($ip) : null,
    'browser' => $browser, 'browser_version' => $bv,
    'os' => $os, 'os_version' => $osv, 'device_type' => $device, 'language' => $lang,
]);
