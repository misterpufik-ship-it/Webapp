<?php
declare(strict_types=1);
require_once __DIR__ . '/accounts.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit; }
try {
    $body = json_decode(file_get_contents('php://input', false, null, 0, 100000) ?: '', true);
    if (!is_array($body)) throw new RuntimeException('Некорректный запрос.');
    $telegram = account_verified_telegram($body['init_data'] ?? null);
    if (!empty($body['init_data']) && !$telegram) throw new RuntimeException('Проверка Telegram не пройдена. Открой приложение заново.');
    $result = account_transaction(function (&$data) use ($body, $telegram) {
        $action = $body['action'] ?? 'bootstrap';
        $token = account_token();
        $id = account_id($data, $token);
        if ($action === 'bootstrap') {
            if ($telegram) {
                $tgId = (string)$telegram['id'];
                $tgAccount = $data['telegram'][$tgId] ?? null;
                if (!$tgAccount) {
                    $tgAccount = account_new($data, $telegram['first_name']);
                    $data['telegram'][$tgId] = $tgAccount;
                    $data['accounts'][$tgAccount]['telegram_id'] = $tgId;
                }
                if ($id !== $tgAccount) { $id = $tgAccount; $token = account_issue_token($data, $id); }
            } elseif (!$id) { $id = account_new($data); $token = account_issue_token($data, $id); }
        } elseif ($action === 'redeem_link') {
            $kind = $body['kind'] ?? '';
            if (!in_array($kind, ['telegram', 'browser'], true)) throw new RuntimeException('Неверный тип ссылки.');
            $id = account_link_redeem($data, (string)($body['link'] ?? ''), $kind, $telegram, $id);
            $token = account_issue_token($data, $id);
        } elseif ($action === 'issue_link') {
            $id = account_require($data);
            $kind = $body['kind'] ?? 'telegram';
            if (!in_array($kind, ['telegram', 'browser'], true)) throw new RuntimeException('Неверный тип ссылки.');
            if ($kind === 'telegram' && !empty($data['accounts'][$id]['telegram_id'])) throw new RuntimeException('Telegram уже привязан.');
            $link = account_link_issue($data, $id, $kind);
            return ['ok' => true, 'link' => $link, 'kind' => $kind];
        } elseif ($action === 'migrate') {
            $id = account_require($data);
            if ($data['accounts'][$id]['code'] !== '') throw new RuntimeException('Профиль уже связан с парой.');
            $name = mb_substr(trim((string)($body['display_name'] ?? '')), 0, 80);
            $questionnaire = $body['questionnaire'] ?? null;
            if (!is_array($questionnaire)) throw new RuntimeException('Нет сохранённой анкеты для переноса.');
            // Legacy code/role are not credentials. Copy local answers to a NEW pair.
            $created = account_create_pair($data, $id, $name);
            $pair = pair_load($created['code']);
            $pair['owner_profile'] = ['version' => 2, 'display_name' => $name, 'pair_code' => $created['code'], 'pair_role' => 'owner', 'questionnaire' => $questionnaire];
            if (!pair_save($pair)) throw new RuntimeException('Не удалось сохранить анкету.');
        } elseif ($action === 'me') { $id = account_require($data); }
        else throw new RuntimeException('Неизвестное действие.');
        return ['ok' => true, 'token' => $token, 'account' => account_view($data, $id)];
    });
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (RuntimeException $e) {
    http_response_code(409);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Не удалось сохранить профиль. Попробуй позже.'], JSON_UNESCAPED_UNICODE);
}
