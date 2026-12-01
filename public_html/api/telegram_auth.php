<?php
declare(strict_types=1);

function telegram_verify(string $raw, string $token, ?int $now = null): ?array
{
    if ($raw === '' || strlen($raw) > 16384 || $token === '') return null;
    $fields = [];
    foreach (explode('&', $raw) as $part) {
        $entry = explode('=', $part, 2);
        if (count($entry) !== 2) return null;
        $key = urldecode($entry[0]);
        if (array_key_exists($key, $fields)) return null;
        $fields[$key] = urldecode($entry[1]);
    }
    $hash = $fields['hash'] ?? '';
    unset($fields['hash']);
    ksort($fields, SORT_STRING);
    $lines = [];
    foreach ($fields as $key => $value) $lines[] = $key . '=' . $value;
    $secret = hash_hmac('sha256', $token, 'WebAppData', true);
    if (!hash_equals(hash_hmac('sha256', implode("\n", $lines), $secret), $hash)) return null;
    $date = $fields['auth_date'] ?? '';
    $now ??= time();
    if (!ctype_digit($date) || (int)$date > $now + 30 || $now - (int)$date > 3600) return null;
    $user = json_decode($fields['user'] ?? '', true);
    if (!is_array($user) || !is_int($user['id'] ?? null) || $user['id'] <= 0) return null;
    return ['id' => $user['id'], 'first_name' => (string)($user['first_name'] ?? '')];
}
