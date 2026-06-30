# notify-webhook-php

一个轻量 PHP 通知 Webhook 服务。通过统一 HTTP 接口接收通知内容，校验 Token 后发送到飞书、邮件等通知渠道。

## 功能

- 统一 Webhook 入口：`webhook.php`
- Token 校验，校验失败不会发送通知
- 支持飞书应用消息
- 支持 SMTP 邮件
- 支持单次请求选择通知渠道
- 支持默认收件人和请求指定收件人
- 飞书支持姓名、邮箱、open_id、user_id、union_id、chat_id 等收件人写法

## 目录结构

```text
.
├── webhook.php
├── config.example.json
├── config.json
├── src/
│   └── notify-webhook-php/
│       ├── common.php
│       ├── email.php
│       └── feishu.php
└── cache/
```

说明：

- `webhook.php`：统一 Webhook 入口。
- `src/notify-webhook-php/`：通知发送代码。
- `config.example.json`：配置示例。
- `config.json`：真实配置文件，需要自己从示例复制创建，不提交到 Git。
- `cache/`：飞书用户缓存目录，运行时生成，不提交到 Git。

## 配置

复制示例配置：

```bash
cp config.example.json config.json
```

修改 `config.json`：

```json
{
  "webhook": {
    "token": "change-this-webhook-token",
    "allow_cors": true
  },
  "channels": {
    "feishu": true,
    "email": true
  },
  "feishu_app": {
    "app_id": "cli_xxxxxxxxxxxxxxxx",
    "app_secret": "your-feishu-app-secret",
    "recipients": [
      "name:侯镇坤",
      "email:user@example.com",
      "open_id:ou_xxxxxxxxxxxxxxxx",
      "chat_id:oc_xxxxxxxxxxxxxxxx"
    ],
    "cache_file": "cache/feishu_users.csv"
  },
  "email": {
    "smtp_host": "smtp.example.com",
    "smtp_port": 465,
    "smtp_user": "your-smtp-user@example.com",
    "smtp_password": "your-smtp-password",
    "from_name": "Notify Webhook",
    "recipients": [
      "user@example.com"
    ],
    "max_retries": 2
  }
}
```

## 启动本地服务

在项目根目录执行：

```bash
php -S 127.0.0.1:8080
```

接口地址：

```text
POST http://127.0.0.1:8080/webhook.php
```

## Token 校验

请求必须提供正确 Token。支持三种方式，推荐使用请求头。

使用 `Authorization`：

```text
Authorization: Bearer change-this-webhook-token
```

使用 `X-Webhook-Token`：

```text
X-Webhook-Token: change-this-webhook-token
```

也可以放在 JSON 里：

```json
{
  "token": "change-this-webhook-token"
}
```

## 请求体

发送到默认启用渠道：

```json
{
  "title": "测试通知",
  "message": "这是一条 Webhook 通知。"
}
```

指定单个渠道：

```json
{
  "channel": "feishu",
  "title": "测试通知",
  "message": "这是一条飞书通知。"
}
```

指定多个渠道：

```json
{
  "channels": ["feishu", "email"],
  "title": "测试通知",
  "message": "这是一条飞书和邮件通知。"
}
```

指定飞书收件人：

```json
{
  "channel": "feishu",
  "title": "测试通知",
  "message": "这是一条飞书通知。",
  "feishu_recipients": ["name:侯镇坤", "email:user@example.com"]
}
```

指定邮件收件人：

```json
{
  "channel": "email",
  "title": "测试通知",
  "message": "这是一封邮件。",
  "email_recipients": ["user@example.com"]
}
```

## curl 示例

```bash
curl -sS -X POST "http://127.0.0.1:8080/webhook.php" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer change-this-webhook-token" \
  --data '{"channels":["feishu","email"],"title":"测试通知","message":"这是一条 Webhook 通知。"}'
```

## 返回示例

成功：

```json
{
  "success": true,
  "message": "通知已发送：feishu、email",
  "results": {
    "feishu": true,
    "email": true
  },
  "success_channels": ["feishu", "email"],
  "failed_channels": []
}
```

Token 错误：

```json
{
  "success": false,
  "message": "Token 验证失败"
}
```

部分渠道失败：

```json
{
  "success": false,
  "message": "通知发送失败：email；已发送：feishu",
  "results": {
    "feishu": true,
    "email": false
  },
  "success_channels": ["feishu"],
  "failed_channels": ["email"]
}
```

## 飞书收件人写法

```json
[
  "name:侯镇坤",
  "email:user@example.com",
  "open_id:ou_xxxxxxxxxxxxxxxx",
  "user_id:user_xxxxxxxxxxxxxxxx",
  "union_id:on_xxxxxxxxxxxxxxxx",
  "chat_id:oc_xxxxxxxxxxxxxxxx"
]
```

也支持对象写法：

```json
[
  { "type": "name", "id": "侯镇坤" },
  { "type": "email", "id": "user@example.com" },
  { "type": "open_id", "id": "ou_xxxxxxxxxxxxxxxx" }
]
```

## 依赖

需要 PHP 开启以下能力：

- `curl`：用于调用飞书开放平台接口。
- `openssl`：用于 SMTP TLS 或 SMTPS。

不依赖 Composer。
