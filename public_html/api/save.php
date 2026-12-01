<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/pair_storage.php';
require_once __DIR__ . '/accounts.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Save-Token, X-Account-Token');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method']);
    exit;
}

$config = app_db_config();
if ($config === null || !app_db_ready()) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'db_not_configured']);
    exit;
}

$token = (string) ($config['save_token'] ?? '');
if ($token !== '') {
    $hdr = $_SERVER['HTTP_X_SAVE_TOKEN'] ?? '';
    if (!hash_equals($token, (string) $hdr)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'forbidden']);
        exit;
    }
}

$raw = file_get_contents('php://input');
if ($raw === false || $raw === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'empty']);
    exit;
}

$data = json_decode($raw, true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid_json']);
    exit;
}

$displayName = trim((string) ($data['display_name'] ?? ''));
if ($displayName === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'no_name']);
    exit;
}

$questionnaire = $data['questionnaire'] ?? null;
if (!is_array($questionnaire)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'no_questionnaire']);
    exit;
}

$pairCode = trim((string) ($data['pair_code'] ?? ''));
$pairCode = $pairCode !== '' ? strtoupper(preg_replace('/[^A-Z0-9]/', '', $pairCode) ?? '') : '';
$pairRole = (string) ($data['pair_role'] ?? '');
if ($pairRole !== '' && !in_array($pairRole, ['owner', 'partner'], true)) {
    $pairRole = '';
}

try {
    account_transaction(function (&$accounts) use ($pairCode, $pairRole) {
        account_authorize_pair($accounts, account_require($accounts), $pairCode, $pairRole);
    });
} catch (RuntimeException $e) {
    http_response_code(403); echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE); exit;
}

$pairRequestLock = account_pair_lock($pairCode);
$json = json_encode($data, JSON_UNESCAPED_UNICODE);
if ($json === false) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'encode']);
    exit;
}

$db = app_db();
if ($db === null) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'db_connect']);
    exit;
}

$stmt = $db->prepare(
    'INSERT INTO questionnaire_submissions (display_name, pair_code, pair_role, payload_json, ip_hash) VALUES (?, ?, ?, ?, ?)',
);
$ipHash = hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
$pairCodeParam = $pairCode !== '' ? $pairCode : null;
$pairRoleParam = $pairRole !== '' ? $pairRole : null;
$stmt->bind_param('sssss', $displayName, $pairCodeParam, $pairRoleParam, $json, $ipHash);
$ok = $stmt->execute();
if (!$ok) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'insert']);
    exit;
}

$id = $stmt->insert_id;
$stmt->close();

if ($pairCode !== '' && $pairRole !== '') {
    $existing = pair_load($pairCode);
    if ($existing !== null) {
        if ($pairRole === 'owner') {
            $existing['owner_name'] = $displayName;
            $existing['owner_profile'] = $data;
        } else {
            $existing['partner_name'] = $displayName;
            $existing['partner_profile'] = $data;
        }
        $existing['updated_at'] = gmdate('c');
        pair_save($existing);
    }
}

$db->close();

echo json_encode([
    'ok' => true,
    'id' => $id,
    'pair_code' => $pairCodeParam,
    'storage' => pair_storage_backend(),
], JSON_UNESCAPED_UNICODE);
