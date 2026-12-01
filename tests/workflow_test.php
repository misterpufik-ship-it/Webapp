<?php
require __DIR__ . '/../public_html/api/workflow.php';
require __DIR__ . '/../public_html/api/translate_engine.php';
function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
$state = ['sessions' => ['preview1' => ['role' => 'owner', 'status' => 'preview']], 'messages' => []];
try { workflow_send($state, 'partner', 'preview1', 'request1', 'Текст'); throw new Exception('Wrong role accepted'); } catch (RuntimeException $e) { check($e->getMessage() === 'preview_required', 'Wrong error'); }
check(count($state['messages']) === 0, 'Unapproved text delivered');
workflow_send($state, 'owner', 'preview1', 'request1', 'Мой отредактированный текст');
check($state['messages'][0]['text'] === 'Мой отредактированный текст', 'Edited text lost');
workflow_send($state, 'owner', 'preview1', 'request1', 'Мой отредактированный текст');
check(count($state['messages']) === 1, 'Retry duplicated message');
try { workflow_send($state, 'owner', 'preview1', 'request2', 'Другой текст'); throw new Exception('Sent preview reused'); } catch (RuntimeException $e) { check($e->getMessage() === 'preview_required', 'Wrong reuse error'); }
$q = translate_normalize_llm_result(['clarification_needed' => true, 'clarification_question' => 'Инициатива или время?'], '', '');
check($q !== null && $q['clarification_needed'], 'Clarification-only model response rejected');
check(translate_normalize_llm_result(['messages' => []], '', '') === null, 'Invalid generation accepted');
check(!workflow_ready(null), 'Missing profile accepted');
$private = translate_sanitize_recipient(['questionnaire' => ['block_a' => ['A6_hard_topics' => 'secret', 'A7_support_example' => 'private example'], 'block_b' => ['B3_missing_now' => 'private need']]]);
check(!str_contains(json_encode($private), 'private') && !str_contains(json_encode($private), 'secret'), 'Private context leaked');
echo "8 workflow checks passed\n";
