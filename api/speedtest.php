<?php
/** GET — последние замеры скорости; POST — запустить замер в фоне (~30 с). */
require_once __DIR__ . '/../lib/response.php';
require_once __DIR__ . '/../lib/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lock = sys_get_temp_dir() . '/svm_speedtest.lock';
    if (is_file($lock) && time() - filemtime($lock) < 90) json_error('Замер уже идёт', 409);
    touch($lock);
    shell_exec('php ' . escapeshellarg(__DIR__ . '/speedtest_run.php') . ' > /dev/null 2>&1 &');
    json_response(['message' => 'Speedtest started']);
}

$limit = max(1, min(100, (int)($_GET['limit'] ?? 10)));
$res = get_db()->query("SELECT timestamp, server_name, ping_ms, download_mbps, upload_mbps, jitter_ms, packet_loss FROM speedtests ORDER BY timestamp DESC LIMIT $limit");
json_response($res->fetch_all(MYSQLI_ASSOC));
