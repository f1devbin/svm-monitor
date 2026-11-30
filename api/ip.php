<?php
require_once __DIR__ . '/../lib/response.php';
require_once __DIR__ . '/../lib/geo.php';

$ifaces = [];
$json = json_decode((string)shell_exec('ip -j addr show 2>/dev/null'), true) ?: [];
foreach ($json as $link) {
    $up = in_array('UP', $link['flags'] ?? [], true);
    foreach ($link['addr_info'] ?? [] as $a) {
        $ifaces[] = [
            'interface' => $link['ifname'],
            'ip' => $a['local'] . '/' . $a['prefixlen'],
            'type' => $a['family'] === 'inet6' ? 'ipv6' : 'ipv4',
            'scope' => $a['scope'] ?? '',
            'up' => $up,
        ];
    }
}
$e4 = external_ip(4);
$e6 = external_ip(6);
json_response([
    'interfaces' => $ifaces,
    'external_ipv4' => $e4,
    'external_ipv6' => $e6,
    'geo_external' => $e4 ? geo_lookup($e4) : null,
]);
