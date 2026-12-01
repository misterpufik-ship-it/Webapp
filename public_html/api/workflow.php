<?php
declare(strict_types=1);

// Sessions, approvals and delivered messages share one lock per pair.
function workflow_transaction(string $code, callable $fn): array {
    $dir = __DIR__ . '/storage/workflow';
    if (!is_dir($dir) && !mkdir($dir, 0700, true)) throw new RuntimeException('storage_unavailable');
    $handle = fopen($dir . '/' . $code . '.json', 'c+');
    if (!$handle || !flock($handle, LOCK_EX)) throw new RuntimeException('storage_unavailable');
    try {
        $raw = stream_get_contents($handle);
        $state = json_decode($raw ?: '{}', true) ?: [];
        $state += ['sessions' => [], 'messages' => []];
        $result = $fn($state);
        $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        rewind($handle);
        if (!ftruncate($handle, 0) || fwrite($handle, $json) !== strlen($json) || !fflush($handle)) throw new RuntimeException('write_failed');
        return $result;
    } finally { flock($handle, LOCK_UN); fclose($handle); }
}

function workflow_ready(?array $profile): bool {
    $a = $profile['questionnaire']['block_a'] ?? [];
    foreach (['A1_upset_need','A2_request_style','A3_love_signals','A4_conflict_style','A5_triggers','A6_hard_topics','A7_support_example','A8_communication_goal'] as $key) {
        $value = $a[$key] ?? null;
        if (is_string($value) && trim($value) !== '') continue;
        if (is_array($value) && (!empty($value['selected']) || trim((string) ($value['custom'] ?? '')) !== '' || (!array_key_exists('selected', $value) && array_is_list($value) && count($value) > 0))) continue;
        return false;
    }
    return true;
}

function workflow_send(array &$state, string $role, string $sessionId, string $requestId, string $text): array {
    foreach ($state['messages'] as $message) {
        if ($message['role'] === $role && $message['request_id'] === $requestId) {
            if ($message['text'] !== $text || $message['session_id'] !== $sessionId) throw new RuntimeException('request_conflict');
            return ['messages' => $state['messages']];
        }
    }
    $session = $state['sessions'][$sessionId] ?? null;
    if (!$session || $session['role'] !== $role || $session['status'] !== 'preview') throw new RuntimeException('preview_required');
    $state['messages'][] = ['id' => bin2hex(random_bytes(16)), 'role' => $role, 'text' => $text, 'at' => gmdate('c'), 'request_id' => $requestId, 'session_id' => $sessionId];
    $state['sessions'][$sessionId]['status'] = 'sent';
    return ['messages' => $state['messages']];
}
