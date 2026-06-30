<?php

require_once __DIR__ . '/common.php';

function nw_send_feishu_messages($config, $subject, $body, $recipients = null) {
    $feishu = $config['feishu_app'] ?? null;
    if (!$feishu || empty($feishu['app_id']) || empty($feishu['app_secret'])) {
        nw_log('未配置飞书应用，跳过飞书通知');
        return true;
    }

    $feishu['recipients'] = $recipients ?? ($feishu['recipients'] ?? []);
    if (empty($feishu['recipients'])) {
        nw_log('未配置飞书收件人，跳过飞书通知');
        return true;
    }

    $token = nw_get_feishu_tenant_access_token($feishu);
    if (!$token) {
        return false;
    }

    $cacheFile = $feishu['cache_file'] ?? (__DIR__ . '/cache/feishu_users.csv');
    if (!str_starts_with($cacheFile, '/')) {
        $cacheFile = __DIR__ . '/' . $cacheFile;
    }

    $cache = nw_load_feishu_user_cache($cacheFile);
    $allOk = true;
    $text = $subject . "\n\n" . $body;

    foreach ($feishu['recipients'] as $recipient) {
        $target = nw_resolve_feishu_recipient($token, $recipient, $cache, $cacheFile);
        if (!$target) {
            nw_log('飞书收件人未找到: ' . nw_feishu_recipient_label($recipient));
            $allOk = false;
            continue;
        }

        $sendResult = nw_send_feishu_app_message($token, $target['id'], $target['type'], $text);
        if ($sendResult === true) {
            nw_log('飞书应用通知发送成功: ' . nw_feishu_recipient_label($recipient));
            continue;
        }

        nw_log('飞书应用通知发送失败 ' . nw_feishu_recipient_label($recipient) . ': ' . $sendResult);
        $allOk = false;
    }

    return $allOk;
}

function nw_get_feishu_tenant_access_token($feishu) {
    $response = nw_feishu_post_json('https://open.feishu.cn/open-apis/auth/v3/tenant_access_token/internal', [
        'app_id' => $feishu['app_id'],
        'app_secret' => $feishu['app_secret']
    ]);

    if (($response['code'] ?? -1) !== 0 || empty($response['tenant_access_token'])) {
        nw_log('飞书 token 获取失败: ' . json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return null;
    }

    return $response['tenant_access_token'];
}

function nw_resolve_feishu_recipient($token, $recipient, &$cache, $cacheFile) {
    $parsed = nw_parse_feishu_recipient($recipient);
    if ($parsed === null) {
        return null;
    }

    if ($parsed['type'] !== 'name') {
        return $parsed;
    }

    $cacheKey = 'name:' . $parsed['id'];
    $openId = $cache[$cacheKey] ?? ($cache[$parsed['id']] ?? '');
    if ($openId === '') {
        $openId = nw_resolve_feishu_open_id_by_name($token, $parsed['id']);
        if ($openId !== '') {
            $cache[$cacheKey] = $openId;
            nw_save_feishu_user_cache($cacheFile, $cache);
        }
    }

    if ($openId === '') {
        return null;
    }

    return [
        'type' => 'open_id',
        'id' => $openId
    ];
}

function nw_parse_feishu_recipient($recipient) {
    if (is_array($recipient)) {
        $type = strtolower(trim(strval($recipient['type'] ?? '')));
        $id = trim(strval($recipient['id'] ?? ($recipient['value'] ?? '')));
        if ($type === '' && isset($recipient['name'])) {
            $type = 'name';
            $id = trim(strval($recipient['name']));
        }
        if ($type === '' && isset($recipient['email'])) {
            $type = 'email';
            $id = trim(strval($recipient['email']));
        }
        return nw_normalize_feishu_recipient($type, $id);
    }

    $value = trim(strval($recipient));
    if ($value === '') {
        return null;
    }

    if (preg_match('/^(open_id|user_id|union_id|email|chat_id|name):(.+)$/i', $value, $matches)) {
        return nw_normalize_feishu_recipient(strtolower($matches[1]), trim($matches[2]));
    }

    if (str_contains($value, '@')) {
        return ['type' => 'email', 'id' => $value];
    }

    if (preg_match('/^ou_[A-Za-z0-9]+$/', $value)) {
        return ['type' => 'open_id', 'id' => $value];
    }

    if (preg_match('/^oc_[A-Za-z0-9]+$/', $value)) {
        return ['type' => 'chat_id', 'id' => $value];
    }

    return ['type' => 'name', 'id' => $value];
}

function nw_normalize_feishu_recipient($type, $id) {
    if ($id === '') {
        return null;
    }

    $allowedTypes = ['open_id', 'user_id', 'union_id', 'email', 'chat_id', 'name'];
    if (!in_array($type, $allowedTypes, true)) {
        return null;
    }

    return [
        'type' => $type,
        'id' => $id
    ];
}

function nw_feishu_recipient_label($recipient) {
    if (is_array($recipient)) {
        if (isset($recipient['name'])) return strval($recipient['name']);
        if (isset($recipient['email'])) return strval($recipient['email']);
        if (isset($recipient['id'])) return strval($recipient['id']);
        if (isset($recipient['value'])) return strval($recipient['value']);
        return json_encode($recipient, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    return strval($recipient);
}

function nw_resolve_feishu_open_id_by_name($token, $name) {
    $scopeResponse = nw_feishu_get_json('https://open.feishu.cn/open-apis/contact/v3/scopes', $token);
    $userIds = $scopeResponse['data']['user_ids'] ?? [];
    if (($scopeResponse['code'] ?? -1) !== 0 || empty($userIds)) {
        nw_log('飞书可用范围读取失败: ' . json_encode($scopeResponse, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return '';
    }

    foreach ($userIds as $openId) {
        $userResponse = nw_feishu_get_json('https://open.feishu.cn/open-apis/contact/v3/users/' . rawurlencode($openId) . '?user_id_type=open_id', $token);
        $user = $userResponse['data']['user'] ?? null;
        if (($userResponse['code'] ?? -1) !== 0 || !$user) {
            continue;
        }

        if (($user['name'] ?? '') === $name) {
            return $user['open_id'] ?? $openId;
        }
    }

    return '';
}

function nw_send_feishu_app_message($token, $receiveId, $receiveIdType, $text) {
    $response = nw_feishu_post_json('https://open.feishu.cn/open-apis/im/v1/messages?receive_id_type=' . rawurlencode($receiveIdType), [
        'receive_id' => $receiveId,
        'msg_type' => 'text',
        'content' => json_encode(['text' => $text], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    ], $token);

    if (($response['code'] ?? -1) !== 0) {
        return json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    return true;
}

function nw_load_feishu_user_cache($cacheFile) {
    if (!file_exists($cacheFile)) {
        return [];
    }

    $handle = fopen($cacheFile, 'r');
    if (!$handle) {
        return [];
    }

    $cache = [];
    while (($row = fgetcsv($handle, null, ',', '"', '\\')) !== false) {
        if (count($row) >= 2 && $row[0] !== '') {
            $cache[$row[0]] = $row[1];
        }
    }
    fclose($handle);

    return $cache;
}

function nw_save_feishu_user_cache($cacheFile, $cache) {
    $dir = dirname($cacheFile);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $handle = fopen($cacheFile, 'w');
    if (!$handle) {
        return;
    }

    foreach ($cache as $name => $openId) {
        fputcsv($handle, [$name, $openId], ',', '"', '\\');
    }
    fclose($handle);
}

function nw_feishu_post_json($url, $payload, $token = null) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, array_filter([
        'Content-Type: application/json; charset=utf-8',
        $token ? 'Authorization: Bearer ' . $token : null
    ]));
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        return ['code' => -1, 'msg' => $error];
    }

    return json_decode($response, true) ?: ['code' => -1, 'msg' => '响应解析失败', 'raw' => $response];
}

function nw_feishu_get_json($url, $token) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json; charset=utf-8'
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        return ['code' => -1, 'msg' => $error];
    }

    return json_decode($response, true) ?: ['code' => -1, 'msg' => '响应解析失败', 'raw' => $response];
}
