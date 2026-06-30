<?php

require_once __DIR__ . '/common.php';

function nw_send_email_messages($config, $subject, $body, $recipients = null) {
    $email = $config['email'] ?? [];
    $recipients = $recipients ?? ($email['recipients'] ?? []);

    if (empty($recipients)) {
        nw_log('未配置邮件收件人，跳过邮件通知');
        return true;
    }

    foreach (['smtp_host', 'smtp_port', 'smtp_user', 'smtp_password'] as $key) {
        if (empty($email[$key])) {
            nw_log('邮件配置缺少 ' . $key . '，跳过邮件通知');
            return true;
        }
    }

    $recipients = nw_normalize_list($recipients);
    $maxRetries = max(1, intval($email['max_retries'] ?? 2));
    $allOk = true;

    foreach ($recipients as $recipient) {
        $recipient = trim(strval($recipient));
        if ($recipient === '') {
            continue;
        }

        for ($i = 1; $i <= $maxRetries; $i++) {
            $sendResult = nw_send_email_message($email, $recipient, $subject, $body);

            if ($sendResult === true) {
                nw_log('邮件发送成功: ' . $recipient);
                continue 2;
            }

            nw_log('邮件发送失败 ' . $recipient . ' 第 ' . $i . ' 次: ' . $sendResult);
            if ($i < $maxRetries) {
                sleep(2);
            }
        }

        $allOk = false;
    }

    return $allOk;
}

function nw_send_email_message($email, $to, $subject, $body) {
    $host = $email['smtp_host'];
    $port = intval($email['smtp_port']);
    $user = $email['smtp_user'];
    $pass = $email['smtp_password'];
    $fromName = trim(strval($email['from_name'] ?? 'Notify Webhook'));
    $isSmtps = ($port === 465);
    $errno = 0;
    $errstr = '';

    if ($isSmtps) {
        $context = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
        $sock = @stream_socket_client('tls://' . $host . ':' . $port, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $context);
    } else {
        $sock = @fsockopen($host, $port, $errno, $errstr, 10);
    }

    if (!$sock) {
        return '连接 SMTP 失败: ' . $errstr . ' (' . $errno . ')';
    }

    if (!nw_smtp_read($sock, '220')) return 'SMTP 未就绪';

    fwrite($sock, "EHLO notify-webhook\r\n");
    if (!nw_smtp_read($sock, '250')) return 'EHLO 失败';

    if (!$isSmtps) {
        fwrite($sock, "STARTTLS\r\n");
        if (!nw_smtp_read($sock, '220')) return 'STARTTLS 失败';

        if (!stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            return 'TLS 握手失败';
        }

        fwrite($sock, "EHLO notify-webhook\r\n");
        if (!nw_smtp_read($sock, '250')) return 'EHLO(2) 失败';
    }

    fwrite($sock, "AUTH LOGIN\r\n");
    if (!nw_smtp_read($sock, '334')) return 'AUTH 请求失败';

    fwrite($sock, base64_encode($user) . "\r\n");
    if (!nw_smtp_read($sock, '334')) return 'AUTH 用户名失败';

    fwrite($sock, base64_encode($pass) . "\r\n");
    if (!nw_smtp_read($sock, '235')) return 'AUTH 密码失败';

    fwrite($sock, 'MAIL FROM:<' . $user . ">\r\n");
    if (!nw_smtp_read($sock, '250')) return 'MAIL FROM 失败';

    fwrite($sock, 'RCPT TO:<' . $to . ">\r\n");
    if (!nw_smtp_read($sock, '250')) return 'RCPT TO 失败';

    fwrite($sock, "DATA\r\n");
    if (!nw_smtp_read($sock, '354')) return 'DATA 失败';

    $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
    $msg = 'From: ' . $encodedFromName . ' <' . $user . ">\r\n";
    $msg .= 'To: ' . $to . "\r\n";
    $msg .= 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\n";
    $msg .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $msg .= 'Date: ' . date('r') . "\r\n";
    $msg .= "\r\n";
    $msg .= $body . "\r\n";
    $msg .= ".\r\n";

    fwrite($sock, $msg);
    if (!nw_smtp_read($sock, '250')) return '邮件发送失败';

    fwrite($sock, "QUIT\r\n");
    nw_smtp_read($sock, '221');
    fclose($sock);

    return true;
}

function nw_smtp_read($sock, $expectCode) {
    $response = '';
    while ($line = fgets($sock, 515)) {
        $response .= $line;
        if (substr($line, 3, 1) === ' ') break;
    }

    $code = intval(substr($response, 0, 3));
    return $code === intval($expectCode);
}
