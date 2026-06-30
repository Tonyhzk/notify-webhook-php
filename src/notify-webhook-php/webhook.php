<?php

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/feishu.php';
require_once __DIR__ . '/email.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Webhook-Token');
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    nw_json_response(false, '只支持 POST 请求', 405);
}

$config = nw_load_config(nw_config_file());
if (!$config) {
    nw_json_response(false, '配置文件不存在或解析失败', 500);
}

if (($config['webhook']['allow_cors'] ?? false) === true) {
    header('Access-Control-Allow-Origin: *');
}

$payload = json_decode(file_get_contents('php://input'), true);
if (!is_array($payload)) {
    nw_json_response(false, '请求体必须是 JSON 对象', 400);
}

$expectedToken = trim(strval($config['webhook']['token'] ?? ''));
if ($expectedToken === '') {
    nw_json_response(false, '未配置 Webhook Token', 500);
}

if (!nw_verify_webhook_token($expectedToken, $payload)) {
    nw_json_response(false, 'Token 验证失败', 401);
}

$title = trim(strval($payload['title'] ?? ($payload['subject'] ?? 'Webhook 通知')));
$message = $payload['message'] ?? ($payload['text'] ?? ($payload['body'] ?? ''));
if (is_array($message)) {
    $message = json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
} else {
    $message = trim(strval($message));
}

if ($title === '') {
    nw_json_response(false, 'title 不能为空', 400);
}

if ($message === '') {
    nw_json_response(false, 'message 不能为空', 400);
}

$channels = nw_normalize_channels($payload['channels'] ?? ($payload['channel'] ?? null), $config);
if (empty($channels)) {
    nw_json_response(false, '未启用通知渠道', 400);
}

$results = [];
$allOk = true;
$handlers = nw_channel_handlers();

foreach ($channels as $channel) {
    $ok = $handlers[$channel]($config, $title, $message, $payload);
    $results[$channel] = $ok;
    $allOk = $allOk && $ok;
}

$successChannels = array_keys(array_filter($results));
$failedChannels = array_keys(array_filter($results, function ($ok) {
    return !$ok;
}));

if (!$allOk) {
    nw_json_response(false, '通知发送失败：' . implode('、', $failedChannels) . '；已发送：' . (empty($successChannels) ? '无' : implode('、', $successChannels)), 502, [
        'results' => $results,
        'success_channels' => $successChannels,
        'failed_channels' => $failedChannels
    ]);
}

nw_json_response(true, '通知已发送：' . implode('、', $successChannels), 200, [
    'results' => $results,
    'success_channels' => $successChannels,
    'failed_channels' => $failedChannels
]);

function nw_verify_webhook_token($expectedToken, $payload) {
    $providedToken = '';

    $headers = function_exists('getallheaders') ? getallheaders() : [];
    foreach ($headers as $name => $value) {
        $lowerName = strtolower($name);
        if ($lowerName === 'x-webhook-token') {
            $providedToken = trim(strval($value));
            break;
        }
        if ($lowerName === 'authorization' && preg_match('/^Bearer\s+(.+)$/i', trim(strval($value)), $matches)) {
            $providedToken = trim($matches[1]);
            break;
        }
    }

    if ($providedToken === '') {
        $providedToken = trim(strval($_GET['token'] ?? ($payload['token'] ?? '')));
    }

    return $providedToken !== '' && hash_equals($expectedToken, $providedToken);
}

function nw_channel_handlers() {
    return [
        'feishu' => function ($config, $title, $message, $payload) {
            $recipients = $payload['feishu_recipients'] ?? ($payload['recipients']['feishu'] ?? ($payload['recipients'] ?? null));
            return nw_send_feishu_messages($config, $title, $message, $recipients);
        },
        'email' => function ($config, $title, $message, $payload) {
            $recipients = $payload['email_recipients'] ?? ($payload['recipients']['email'] ?? null);
            return nw_send_email_messages($config, $title, $message, $recipients);
        }
    ];
}

function nw_normalize_channels($requestedChannels, $config) {
    if ($requestedChannels === null || $requestedChannels === '') {
        $requestedChannels = $config['default_channels'] ?? [];
    }

    $handlers = nw_channel_handlers();
    $channels = nw_normalize_list($requestedChannels);
    $channels = array_values(array_unique(array_map(function ($channel) {
        return strtolower(trim(strval($channel)));
    }, $channels)));

    return array_values(array_filter($channels, function ($channel) use ($handlers) {
        return isset($handlers[$channel]);
    }));
}
