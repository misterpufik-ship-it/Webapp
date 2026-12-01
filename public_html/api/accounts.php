<?php
declare(strict_types=1);
require_once __DIR__ . '/telegram_auth.php';
require_once __DIR__ . '/pair_storage.php';

function account_private_dir(): string {
    return defined('ACCOUNT_TEST_DIR') ? ACCOUNT_TEST_DIR : dirname(__DIR__, 3) . '/.couples-miniapp';
}
function account_pair_lock(string $code) {
    $dir = account_private_dir();
    if (!is_dir($dir) && !mkdir($dir, 0700, true)) throw new RuntimeException('storage_unavailable');
    $handle = fopen($dir . '/pair-' . hash('sha256', $code) . '.lock', 'c+');
    if (!$handle || !flock($handle, LOCK_EX)) throw new RuntimeException('storage_unavailable');
    return $handle;
}

function account_transaction(callable $fn): mixed {
    $dir = account_private_dir();
    if (!is_dir($dir) && !mkdir($dir, 0700, true)) throw new RuntimeException('storage_unavailable');
    $lock = fopen($dir . '/accounts.lock', 'c+');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('storage_unavailable');
    try {
        $file = $dir . '/accounts.json';
        $data = is_file($file) ? json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) : [];
        $data += ['accounts' => [], 'tokens' => [], 'telegram' => [], 'pairs' => [], 'links' => [], 'attempts' => []];
        $before = $data;
        $result = $fn($data);
        if ($data !== $before) {
            $tmp = tempnam($dir, 'accounts-');
            try {
                chmod($tmp, 0600);
                $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                if (file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, $file)) throw new RuntimeException('storage_unavailable');
            } finally { if (is_file($tmp)) unlink($tmp); }
        }
        return $result;
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}

function account_token(): string { return (string)($_SERVER['HTTP_X_ACCOUNT_TOKEN'] ?? ''); }
function account_id(array $data, string $token): ?string {
    $item = $data['tokens'][hash('sha256', $token)] ?? null;
    return $item && $item['expires'] > time() ? $item['id'] : null;
}
function account_new(array &$data, string $name = ''): string {
    $id = bin2hex(random_bytes(16));
    $data['accounts'][$id] = ['name' => $name, 'code' => '', 'role' => '', 'telegram_id' => null];
    return $id;
}
function account_issue_token(array &$data, string $id): string {
    $token = bin2hex(random_bytes(32));
    $data['tokens'][hash('sha256', $token)] = ['id' => $id, 'expires' => time() + 365 * 86400];
    return $token;
}
function account_verified_telegram(mixed $raw): ?array {
    $path = dirname(__DIR__, 3) . '/.couples-miniapp/telegram.php';
    $config = is_file($path) ? require $path : [];
    return is_string($raw) ? telegram_verify($raw, (string)($config['bot_token'] ?? '')) : null;
}
function account_require(array $data): string {
    $id = account_id($data, account_token());
    if (!$id) throw new RuntimeException('Вход устарел. Закрой и снова открой приложение.');
    return $id;
}
function account_invite(array &$data, string $code): string {
    if (empty($data['pairs'][$code]['invite']) || ($data['pairs'][$code]['expires'] ?? 0) < time()) {
        $data['pairs'][$code]['invite'] = bin2hex(random_bytes(16));
        $data['pairs'][$code]['expires'] = time() + 7 * 86400;
    }
    return $data['pairs'][$code]['invite'];
}
function account_view(array &$data, string $id): array {
    $a = $data['accounts'][$id];
    $pair = $a['code'] ? pair_load($a['code']) : null;
    return ['name' => $pair ? (string)($pair[$a['role'] . '_name'] ?? $a['name']) : $a['name'], 'telegram_linked' => !empty($a['telegram_id']),
        'pair' => $pair ? pair_public_status($pair) + ['role' => $a['role']] : null,
        'profile' => $pair ? ($pair[$a['role'] . '_profile'] ?? null) : null,
        'invite' => $pair ? account_invite($data, $a['code']) : null];
}
function account_link_issue(array &$data, string $id, string $kind): string {
    foreach ($data['links'] as $key => $link) if ($link['expires'] < time() || ($link['id'] === $id && $link['kind'] === $kind)) unset($data['links'][$key]);
    $token = bin2hex(random_bytes(16));
    $data['links'][hash('sha256', $token)] = ['id' => $id, 'kind' => $kind, 'expires' => time() + 600];
    return $token;
}
function account_link_redeem(array &$data, string $token, string $kind, ?array $telegram, ?string $current): string {
    $key = hash('sha256', $token);
    $link = $data['links'][$key] ?? null;
    if (!$link || $link['kind'] !== $kind || $link['expires'] < time()) throw new RuntimeException('Ссылка истекла или уже использована. Создай новую.');
    $id = $link['id'];
    if ($current && $current !== $id && $data['accounts'][$current]['code'] !== '') throw new RuntimeException('У тебя уже есть другая пара. Привязка остановлена, данные сохранены.');
    if ($kind === 'telegram') {
        if (!$telegram) throw new RuntimeException('Открой личную ссылку внутри Telegram.');
        $tgId = (string)$telegram['id'];
        $existing = $data['telegram'][$tgId] ?? null;
        if ($existing && $existing !== $id && $data['accounts'][$existing]['code'] !== '') throw new RuntimeException('Этот Telegram уже связан с другой парой.');
        if (!empty($data['accounts'][$id]['telegram_id']) && (string)$data['accounts'][$id]['telegram_id'] !== $tgId) throw new RuntimeException('К этому профилю уже привязан другой Telegram.');
        $data['accounts'][$id]['telegram_id'] = $tgId;
        $data['telegram'][$tgId] = $id;
    }
    unset($data['links'][$key]);
    return $id;
}
function account_authorize_pair(array $data, string $id, string $code, ?string $role = null): void {
    $a = $data['accounts'][$id];
    if ($a['code'] !== $code || ($role !== null && $a['role'] !== $role)) throw new RuntimeException('Нет доступа к этому участнику пары.');
}
function account_create_pair(array &$data, string $id, string $name): array {
    $a = $data['accounts'][$id];
    if ($a['code'] !== '') return pair_public_status(pair_load($a['code'])) + ['role' => $a['role'], 'invite' => account_invite($data, $a['code'])];
    if ($name === '') throw new RuntimeException('Укажи имя.');
    do { $code = strtoupper(substr(bin2hex(random_bytes(4)), 0, 6)); } while (pair_exists($code));
    $pair = pair_create_record($code, $name);
    if (!$pair) throw new RuntimeException('Не удалось создать пару.');
    $data['accounts'][$id] = array_replace($a, ['code' => $code, 'role' => 'owner', 'name' => $name]);
    $data['pairs'][$code] = ['owner' => $id, 'partner' => null];
    return pair_public_status($pair) + ['role' => 'owner', 'invite' => account_invite($data, $code)];
}
function account_join(array &$data, string $id, string $code, string $name): array {
    $pairLock = account_pair_lock($code);
    if ($data['accounts'][$id]['code'] === $code) return pair_public_status(pair_load($code)) + ['role' => $data['accounts'][$id]['role'], 'invite' => account_invite($data, $code)];
    if ($data['accounts'][$id]['code'] !== '') throw new RuntimeException('У тебя уже есть пара. Случайное приглашение её не заменит.');
    if (empty($data['pairs'][$code])) throw new RuntimeException('Это старая пара. Сначала перенеси её из браузера, где заполнена анкета.');
    if (!empty($data['pairs'][$code]['partner'])) throw new RuntimeException('В этой паре уже есть второй участник.');
    $pair = pair_load($code);
    if (!$pair) throw new RuntimeException('Пара не найдена.');
    if (!empty($pair['partner_name'])) throw new RuntimeException('Место партнёра уже занято старой анкетой. Нужен перенос её владельцем.');
    $pair['partner_name'] = $name;
    if (!pair_save($pair)) throw new RuntimeException('Не удалось сохранить пару.');
    $data['pairs'][$code]['partner'] = $id;
    $data['accounts'][$id] = array_replace($data['accounts'][$id], ['code' => $code, 'role' => 'partner', 'name' => $name]);
    return pair_public_status($pair) + ['role' => 'partner', 'invite' => account_invite($data, $code)];
}

function account_pair_request(array $body): ?array {
    return account_transaction(function (&$data) use ($body) {
        $id = account_require($data);
        $action = (string)($body['action'] ?? '');
        if ($action === 'create') {
            return ['ok' => true, 'pair' => account_create_pair($data, $id, mb_substr(trim((string)($body['display_name'] ?? '')), 0, 80))];
        }
        if ($action === 'join') {
            $name = mb_substr(trim((string)($body['display_name'] ?? '')), 0, 80);
            if ($name === '') throw new RuntimeException('Укажи имя.');
            $code = strtoupper((string)($body['code'] ?? ''));
            $invite = (string)($body['invite'] ?? '');
            if ($invite !== '') {
                $code = '';
                foreach ($data['pairs'] as $candidate => $pair) if (($pair['invite'] ?? '') === $invite && ($pair['expires'] ?? 0) > time()) { $code = $candidate; break; }
            }
            // Persist attempts separately before the main transaction (see pair.php).
            if ($code === '') throw new RuntimeException('Приглашение истекло. Попроси новую ссылку.');
            return ['ok' => true, 'pair' => account_join($data, $id, $code, $name)];
        }
        $code = strtoupper((string)($body['code'] ?? ''));
        account_authorize_pair($data, $id, $code, isset($body['role']) ? (string)$body['role'] : null);
        return null;
    });
}
function account_join_limit(): void {
    $allowed = account_transaction(function (&$data) {
        $key = hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        foreach ($data['attempts'] as $k => $v) if ($v['until'] < time()) unset($data['attempts'][$k]);
        $entry = $data['attempts'][$key] ?? ['count' => 0, 'until' => time() + 3600];
        $entry['count']++;
        $data['attempts'][$key] = $entry;
        return $entry['count'] <= 30;
    });
    if (!$allowed) throw new RuntimeException('Слишком много попыток. Попробуй через час.');
}
