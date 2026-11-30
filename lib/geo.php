<?php
/**
 * Геоданные IP через ip-api.com (бесплатно, лимит 45 запросов/мин).
 * Кэш на диске 24 ч; новых запросов не больше GEO_BUDGET за один вызов API.
 */
const GEO_TTL = 86400;
const GEO_BUDGET = 8;

function geo_normalize_ip(string $ip): string
{
    $ip = trim($ip, '[]');
    return stripos($ip, '::ffff:') === 0 ? substr($ip, 7) : $ip;   // IPv4, отображённый в IPv6
}

function geo_is_public(string $ip): bool
{
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
}

function geo_lookup(string $ip): ?array
{
    static $budget = GEO_BUDGET;
    if (!geo_is_public($ip)) return null;
    $file = sys_get_temp_dir() . '/svm_geo_' . md5($ip) . '.json';
    if (is_file($file) && time() - filemtime($file) < GEO_TTL) {
        return json_decode((string)file_get_contents($file), true) ?: null;
    }
    if ($budget-- <= 0) return null;
    $ctx = stream_context_create(['http' => ['timeout' => 2]]);
    $raw = @file_get_contents("http://ip-api.com/json/{$ip}?fields=status,country,city,isp,org", false, $ctx);
    $d = $raw ? json_decode($raw, true) : null;
    if (($d['status'] ?? '') !== 'success') return null;
    $geo = ['country' => $d['country'] ?? '', 'city' => $d['city'] ?? '', 'isp' => $d['isp'] ?: ($d['org'] ?? '')];
    @file_put_contents($file, json_encode($geo), LOCK_EX);
    return $geo;
}

/** Внешний IP сервера — кэш 5 мин, чтобы не дёргать сторонний сервис на каждое обновление. */
function external_ip(int $family): ?string
{
    $file = sys_get_temp_dir() . "/svm_extip{$family}.json";
    if (is_file($file) && time() - filemtime($file) < 300) {
        return json_decode((string)file_get_contents($file), true);
    }
    $ip = trim((string)shell_exec("curl -{$family} -s --max-time 3 https://icanhazip.com 2>/dev/null"));
    $flag = $family === 6 ? FILTER_FLAG_IPV6 : FILTER_FLAG_IPV4;
    $ip = filter_var($ip, FILTER_VALIDATE_IP, $flag) ? $ip : null;
    @file_put_contents($file, json_encode($ip), LOCK_EX);
    return $ip;
}
