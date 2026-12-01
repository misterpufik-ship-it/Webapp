<?php
declare(strict_types=1);
require_once __DIR__ . '/../public_html/api/telegram_auth.php';
$token = '12345:test-token';
$now = 1800000000;
function signed_data(array $fields, string $token): string {
    ksort($fields, SORT_STRING);
    $lines = [];
    foreach ($fields as $key => $value) $lines[] = "$key=$value";
    $fields['hash'] = hash_hmac('sha256', implode("\n", $lines), hash_hmac('sha256', $token, 'WebAppData', true));
    return http_build_query($fields);
}
function check(bool $condition): void {
    if (!$condition) throw new RuntimeException('Telegram validation test failed');
}
$fields = ['auth_date' => (string)$now, 'user' => json_encode(['id' => 42, 'first_name' => 'Анна'])];
$raw = signed_data($fields, $token);
check(telegram_verify($raw, $token, $now)['id'] === 42);
check(telegram_verify($raw, 'wrong-token', $now) === null);
check(telegram_verify($raw, $token, $now + 3601) === null);
check(telegram_verify($raw, $token, $now - 31) === null);
check(telegram_verify($raw . '&user=spoofed', $token, $now) === null);
check(telegram_verify(str_replace('1800000000', '1800000001', $raw), $token, $now) === null);
check(telegram_verify(signed_data(['auth_date' => (string)$now, 'user' => '{}'], $token), $token, $now) === null);
echo "7 Telegram validation checks passed\n";
