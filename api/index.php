<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const API_KEY = '123456';
const ROUTES = [
    'system' => 'system.php', 'traffic' => 'traffic.php', 'netstat' => 'netstat.php',
    'client' => 'client.php', 'ip' => 'ip.php', 'logs' => 'logs.php', 'sessions' => 'sessions.php',
    'speedtest' => 'speedtest.php', 'arpscan' => 'arpscan.php', 'mesh' => 'mesh.php',
];

$key = $_SERVER['HTTP_X_API_KEY'] ?? $_GET['key'] ?? '';
if (!hash_equals(API_KEY, (string)$key)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}
$route = $_GET['route'] ?? '';
if (!isset(ROUTES[$route]) || !is_file(__DIR__ . '/' . ROUTES[$route])) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Unknown route']);
    exit;
}
require __DIR__ . '/' . ROUTES[$route];
