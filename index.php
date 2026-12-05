<?php
const API_KEY = '123456';
// Ссылки в шапке: путь — на этом сервере, :порт — тот же хост, другой порт
$links = [];
if (is_dir(__DIR__ . '/pma')) $links['phpMyAdmin'] = '/pma/';
foreach (['Syncthing' => [8384, '/'], 'Transmission' => [9091, '/transmission/web/']] as $name => [$port, $path]) {
    $fp = @fsockopen('127.0.0.1', $port, $e, $s, 0.2);
    if ($fp) { fclose($fp); $links[$name] = ':' . $port . $path; }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="api-key" content="<?= API_KEY ?>">
<title><?= htmlspecialchars(gethostname()) ?> Monitor</title>
<link rel="stylesheet" href="/css/style.css?v=4">
</head>
<body>
<div class="top-bar">
    <span class="hostname" id="topHostname">—</span>
    <nav class="top-menu">
<?php foreach ($links as $name => $href): ?>
        <a href="<?= htmlspecialchars($href) ?>" data-port-link="<?= $href[0] === ':' ? '1' : '' ?>" target="_blank"><?= htmlspecialchars($name) ?></a>
<?php endforeach; ?>
    </nav>
    <span id="topOs">—</span>
    <span id="topUptime">—</span>
    <span class="boot-tiles" title="Трафик основного интерфейса с момента загрузки">
        <span class="boot-tile rx"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v16M5 12l7 7 7-7"/></svg><span><span class="bt-label">Received</span><span class="bt-val" id="bootRx">—</span></span></span>
        <span class="boot-tile tx"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21V5M5 12l7-7 7 7"/></svg><span><span class="bt-label">Sent</span><span class="bt-val" id="bootTx">—</span></span></span>
    </span>
    <span class="time-block"><span id="topTime">—</span> <span id="staleMark" class="stale" hidden title="Сервер не отвечает">⚠ нет связи</span></span>
</div>

<div class="main-grid">
    <div class="col">
        <div class="card"><div class="card-title">System Resources</div><div id="sysResources">Загрузка…</div></div>
        <div class="card"><div class="card-title">CPU Cores</div><div id="cpuCores" class="cores-grid"></div></div>
        <div class="card"><div class="card-title">IP Addresses</div><div id="ipList">Загрузка…</div></div>
        <div class="card"><div class="card-title">Stack &amp; Network</div><div id="stackNetInfo">Загрузка…</div></div>
        <div class="card">
            <div class="card-title">Speedtest <span class="hint">автоматически каждый час в :30</span></div>
            <div id="speedtestInfo">Загрузка…</div>
            <button id="speedtestBtn">Run Speedtest</button>
        </div>
        <div class="card"><div class="card-title">Active Sessions</div><div id="sessionsInfo">Загрузка…</div></div>
        <div class="card"><div class="card-title">Client Info</div><div id="clientInfo">Загрузка…</div></div>
    </div>

    <div class="col">
        <div class="card">
            <div class="card-title">Network Traffic <span class="hint" id="trafficIface"></span></div>
            <div class="speed-now">
                <div class="speed-box"><div class="dir rx">↓ Приём</div><div class="num rx" id="rxNow">—</div><div class="peak" id="rxPeak"></div></div>
                <div class="speed-box"><div class="dir tx">↑ Отдача</div><div class="num tx" id="txNow">—</div><div class="peak" id="txPeak"></div></div>
            </div>
            <canvas id="trafficChart"></canvas>
            <div class="sub" style="margin-top:2px">График — последние 5 минут, обновление каждые 2 с</div>
            <div id="trafficTotals"></div>
        </div>
        <div class="card"><div class="card-title">Active Connections</div><div id="connList">Загрузка…</div></div>
        <div class="card">
            <div class="card-title">ARP Scan</div>
            <div class="arpscan-input">
                <input type="text" id="customSubnet" placeholder="192.168.1.0/24">
                <button id="addSubnetBtn" style="margin-top:0">+</button>
            </div>
            <div class="arpscan-tabs" id="arpscanTabs"></div>
            <div id="arpscanResult" class="arpscan-list"></div>
            <button id="arpScanBtn">Scan</button>
        </div>
<?php if (is_file('/var/lib/mesh-bridge/state.json')): ?>
        <div class="card"><div class="card-title">Meshtastic <span class="hint" id="meshHint"></span></div><div id="meshInfo">Загрузка…</div></div>
<?php endif; ?>
        <div class="card"><div class="card-title">Services</div><div id="servicesGrid" class="services-grid"></div></div>
        <div class="card"><div class="card-title">Top Processes <span class="hint">% одного ядра, как в top</span></div><div id="topProcs"></div></div>
        <div class="card">
            <div class="card-title">Logs</div>
            <div id="logsInfo">Загрузка…</div>
            <button id="clearLogsBtn" class="danger">Clear web server error log</button>
        </div>
    </div>
</div>
<script>
// ссылки на другой порт того же хоста
document.querySelectorAll('[data-port-link="1"]').forEach(a => a.href = location.protocol + '//' + location.hostname + a.getAttribute('href'));
</script>
<script src="/js/app.js?v=5"></script>
</body>
</html>
