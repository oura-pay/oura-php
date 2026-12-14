<?php
// Router for `php -S`: logs each request to a file and answers what tests/scenario.json says.
$dir = sys_get_temp_dir() . '/ourapayment-php-tests';
$scenario = json_decode((string) @file_get_contents($dir . '/scenario.json'), true) ?: [];
$log = $dir . '/requests.jsonl';
$headers = function_exists('getallheaders') ? getallheaders() : [];
file_put_contents($log, json_encode([
    'method' => $_SERVER['REQUEST_METHOD'],
    'uri' => $_SERVER['REQUEST_URI'],
    'headers' => array_change_key_case($headers, CASE_LOWER),
    'body' => file_get_contents('php://input'),
]) . "\n", FILE_APPEND);
$n = count(file($log));
$reply = $scenario['replies'][min($n, count($scenario['replies'])) - 1] ?? ['status' => 200, 'body' => []];
http_response_code($reply['status']);
header('Content-Type: application/json');
foreach ($reply['headers'] ?? [] as $k => $v) {
    header($k . ': ' . $v);
}
echo json_encode($reply['body']);
