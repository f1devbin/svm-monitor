<?php
/** Meshtastic: состояние нод и последние сообщения из state.json моста mesh-bridge. */
require_once __DIR__ . '/../lib/response.php';

const MESH_STATE = '/var/lib/mesh-bridge/state.json';

$raw = @file_get_contents(MESH_STATE);
if ($raw === false) json_error('Мост mesh-bridge не запущен', 404);
$d = json_decode($raw, true);
if (!is_array($d)) json_error('Повреждён state.json', 500);

$d['stale'] = time() - (int)($d['updated'] ?? 0) > 180;   // мост пишет раз в минуту
$d['messages'] = array_reverse(array_slice($d['messages'] ?? [], -10));
json_response($d);
