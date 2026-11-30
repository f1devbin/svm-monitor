<?php
function json_response($data = [], $status = 'ok', $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => $status, 'timestamp' => time(), 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}
function json_error($message = 'Error', $code = 500) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'error', 'timestamp' => time(), 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}
