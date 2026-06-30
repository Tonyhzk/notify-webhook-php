<?php

function nw_load_config($file) {
    if (!is_file($file)) {
        return null;
    }

    $json = file_get_contents($file);
    $config = json_decode($json, true);

    return is_array($config) ? $config : null;
}

function nw_config_file() {
    $envFile = getenv('NOTIFY_WEBHOOK_CONFIG');
    if ($envFile) {
        return $envFile;
    }

    return __DIR__ . '/config.json';
}

function nw_json_response($success, $message, $statusCode = 200, $data = []) {
    http_response_code($statusCode);

    echo json_encode(array_merge([
        'success' => $success,
        'message' => $message
    ], $data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function nw_log($message) {
    if (PHP_SAPI === 'cli') {
        echo '[' . date('Y-m-d H:i:s') . '] ' . $message . "\n";
    }
}

function nw_normalize_list($value) {
    if ($value === null || $value === '') {
        return [];
    }

    return is_array($value) ? $value : [$value];
}
