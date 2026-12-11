<?php
// TEMPORARY DEBUG SCRIPT -- delete this file once you've noted the IDs
// you need. It exposes data from your KeyCRM account to anyone who knows
// this URL, so it should not stay live long-term.

// 2026-12-06: added a key-diagnostics section at the top (length + a
// masked preview, never the full key) and defensive trim() -- this is
// to help pin down a recurring "Unauthenticated." error from KeyCRM even
// after the key was (re)added to Render's environment variables, without
// requiring a new key to be generated. A stray leading/trailing space or
// newline from copy-pasting the key would silently break auth while
// looking "set" everywhere else.
$rawApiKey = getenv('KEYCRM_API_KEY');
$apiKey = trim((string) $rawApiKey);
if ($apiKey === '') {
    die('KEYCRM_API_KEY is not set as an environment variable.');
}

header('Content-Type: text/plain; charset=utf-8');

echo "=== ДІАГНОСТИКА КЛЮЧА (нічого секретного тут не показано) ===\n";
echo "Довжина значення з Render (як є, без обрізки): " . strlen((string)$rawApiKey) . " символів\n";
echo "Довжина після trim() (прибрані пробіли/переноси рядків з країв): " . strlen($apiKey) . " символів\n";
if (strlen((string)$rawApiKey) !== strlen($apiKey)) {
    echo "!!! УВАГА: у значенні з Render є зайві пробіли/переноси рядків на початку або в кінці -- саме це могло ламати авторизацію.\n";
}
echo "Перші 4 символи: " . substr($apiKey, 0, 4) . "\n";
echo "Останні 4 символи: " . substr($apiKey, -4) . "\n";
echo "Чи є всередині пробіли/переноси рядків (не повинно бути жодного): " . (preg_match('/\s/', $apiKey) ? "ТАК -- проблема!" : "ні") . "\n\n";

function kc($path) {
    global $apiKey;
    $ch = curl_init('https://openapi.keycrm.app/v1' . $path);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $apiKey,
        'Accept: application/json',
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return [$code, $raw, $err];
}

echo "=== СТАТУСИ ВОРОНКИ (lead pipeline) ===\n";
[$code, $raw, $err] = kc('/pipelines/1/statuses');
echo "HTTP $code" . ($err ? " (curl error: $err)" : "") . "\n" . substr($raw, 0, 3000) . "\n\n";

echo "=== СТАТУСИ ЗАМОВЛЕНЬ (order module) ===\n";
foreach (['/order/status', '/order-status', '/order/statuses'] as $path) {
    [$code, $raw, $err] = kc($path);
    echo "--- $path -> HTTP $code" . ($err ? " (curl error: $err)" : "") . " ---\n";
    echo substr($raw, 0, 3000) . "\n\n";
}
