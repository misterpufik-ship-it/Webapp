<?php
declare(strict_types=1);
require_once __DIR__ . '/telegram_auth.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['ok' => false]);
    exit;
}
// Domain directory: outside public_html, within the hosting PHP access boundary.
$path = dirname(__DIR__, 3) . '/.couples-miniapp/telegram.php';
$config = is_file($path) ? require $path : [];
$token = (string)($config['bot_token'] ?? '');
if ($token === '') {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'telegram_not_configured']);
    exit;
}
$body = json_decode(file_get_contents('php://input', false, null, 0, 20000) ?: '', true);
$raw = is_array($body) ? ($body['init_data'] ?? null) : null;
$user = is_string($raw) ? telegram_verify($raw, $token) : null;
if ($user === null) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'invalid_telegram_data']);
    exit;
}
echo json_encode(['ok' => true, 'user' => $user], JSON_UNESCAPED_UNICODE);
