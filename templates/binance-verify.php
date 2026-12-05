<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

function reply_json(int $status, array $body): void {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    reply_json(405, ['status' => 'error', 'message' => 'Method not allowed']);
}

$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) reply_json(400, ['status' => 'error', 'message' => 'Invalid JSON request']);

$orderId = trim((string)($input['order_id'] ?? ''));
$amountRaw = $input['expected_amount'] ?? null;
if ($orderId === '' || strlen($orderId) > 128 || preg_match('/[\x00-\x1F\x7F]/', $orderId)) {
    reply_json(400, ['status' => 'error', 'message' => 'A valid Order ID is required']);
}
if (!is_numeric($amountRaw)) reply_json(400, ['status' => 'error', 'message' => 'A valid USDT amount is required']);
$amount = (float)$amountRaw;
if (!is_finite($amount) || $amount <= 0 || $amount > 1000000) {
    reply_json(400, ['status' => 'error', 'message' => 'USDT amount is outside the allowed range']);
}

if (!defined('KNIGHT_BINANCE_PROXY')) define('KNIGHT_BINANCE_PROXY', true);
$config = require __DIR__ . '/binance-config.php';
$apiUrl = (string)($config['verify_api_url'] ?? '');
$apiKey = (string)($config['verify_api_key'] ?? '');
if ($apiUrl === '' || $apiKey === '') reply_json(500, ['status' => 'error', 'message' => 'Payment verification is not configured']);

$payload = json_encode([
    'order_id' => $orderId,
    'expected_amount' => number_format($amount, 8, '.', ''),
    'currency' => 'USDT'
], JSON_UNESCAPED_SLASHES);

$upstreamBody = false;
$upstreamStatus = 502;
if (function_exists('curl_init')) {
    $ch = curl_init($apiUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 18,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-API-Key: ' . $apiKey
        ]
    ]);
    $upstreamBody = curl_exec($ch);
    $curlError = curl_error($ch);
    $upstreamStatus = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($upstreamBody === false) reply_json(502, ['status' => 'error', 'message' => 'Verification service unavailable']);
} else {
    $context = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\nAccept: application/json\r\nX-API-Key: " . $apiKey . "\r\n",
        'content' => $payload,
        'timeout' => 18,
        'ignore_errors' => true
    ]]);
    $upstreamBody = @file_get_contents($apiUrl, false, $context);
    if ($upstreamBody === false) reply_json(502, ['status' => 'error', 'message' => 'Verification service unavailable']);
    if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) $upstreamStatus = (int)$m[1];
}

$decoded = json_decode((string)$upstreamBody, true);
if (!is_array($decoded)) reply_json(502, ['status' => 'error', 'message' => 'Invalid response from verification service']);
if ($upstreamStatus < 100 || $upstreamStatus > 599) $upstreamStatus = 502;
reply_json($upstreamStatus, $decoded);
