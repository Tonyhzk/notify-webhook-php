# 当前项目简介

独立 PHP 通知 Webhook 服务，用于通过 HTTP POST 调用发送飞书应用消息和 SMTP 邮件。

# 目录结构

- `src/`：通知发送核心代码。
- `webhook.php`：Webhook 入口文件。
- `config.example.json`：配置示例。
- `cache/`：飞书用户缓存目录，运行时生成，不提交。
- `0_Doc/`：项目文档。
- `1_Script/`：辅助脚本。

# Git 服务器

- 平台：GitHub（https://github.com/Tonyhzk）
- 认证方式：SSH（已配置 SSH Key）
- 默认分支：main

# 工作习惯

- 真实配置保存在 `config.json`，不提交到 Git。
- 对外示例配置使用 `config.example.json`。
- 本地预览可在项目根目录启动 PHP 内置服务。
- 小更新也要同步更新 `VERSION` 和 `CHANGELOG.md`。

# Webhook 使用方式

启动本地服务：

```bash
php -S 127.0.0.1:8080 -t src/notify-webhook-php
```

调用入口：

```text
POST http://127.0.0.1:8080/webhook.php
```

请求必须带 Token，推荐使用请求头：

```text
Authorization: Bearer <webhook.token>
```

请求体基础字段：

```json
{
  "title": "通知标题",
  "message": "通知内容"
}
```

渠道选择规则：

- 不传 `channel` 或 `channels` 时，使用 `config.json` 里的 `default_channels`。
- `channel` 用于指定单个渠道，例如 `"feishu"`。
- `channels` 用于指定多个渠道，例如 `["feishu", "email"]`。
- 当前支持 `feishu` 和 `email`。

只发飞书：

```json
{
  "channel": "feishu",
  "title": "飞书通知",
  "message": "只发送到飞书。"
}
```

只发邮件：

```json
{
  "channel": "email",
  "title": "邮件通知",
  "message": "只发送到邮件。"
}
```

同时发送飞书和邮件：

```json
{
  "channels": ["feishu", "email"],
  "title": "多渠道通知",
  "message": "同时发送到飞书和邮件。"
}
```

可在请求里临时指定收件人：

```json
{
  "channel": "feishu",
  "title": "指定收件人",
  "message": "发送到指定飞书用户。",
  "feishu_recipients": ["name:Tony坤少"]
}
```

```json
{
  "channel": "email",
  "title": "指定收件人",
  "message": "发送到指定邮箱。",
  "email_recipients": ["user@example.com"]
}
```

返回结果会明确列出成功和失败渠道：

```json
{
  "success": false,
  "message": "通知发送失败：feishu；已发送：email",
  "results": {
    "feishu": false,
    "email": true
  },
  "success_channels": ["email"],
  "failed_channels": ["feishu"]
}
```

# 添加新通知渠道流程

1. 在 `src/notify-webhook-php/` 下新增渠道文件，例如 `wechat.php`。
2. 渠道文件内实现一个发送函数，函数参数保持与现有渠道一致：`$config`、`$title`、`$message`、收件人配置。
3. 在 `webhook.php` 顶部 `require_once` 新渠道文件。
4. 在 `webhook.php` 的 `nw_channel_handlers()` 中注册新渠道名和对应处理函数。
5. 在 `config.example.json` 中添加新渠道的配置示例，并按需把渠道名加入 `default_channels`。
6. 在 `README.md` 中补充新渠道的配置、请求示例和返回说明。
7. 修改后运行 PHP 语法检查，并用本地 PHP 服务测试 Webhook 请求。

# 必读文档

- `README.md`：使用说明。
- `CHANGELOG.md`：更新日志。
