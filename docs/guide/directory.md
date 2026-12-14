---
title: 目录结构
description: MNBT 源码目录结构说明
---

# 目录结构

MNBT 采用模块化目录组织：`admin/`（管理后台）、`user/`（用户控制面板）、`src/`（核心框架，PSR-4 `MNBT\` 自动加载）、`templates/`（前端主题）、`plugins/`（PHP 业务插件）、`api/`（外部 API 接口）等。

```
├── admin/                    # 管理后台
│   ├── index.php             # 管理后台规范入口（SPA 壳，hash 路由承载仪表盘/设置/主机/程序等）
│   ├── login.php             # 管理员登录
│   ├── ajax.php              # 路由入口 → 10 个模块文件
│   ├── api/                  # AJAX 模块
│   │   ├── bt.php            # 宝塔节点（增删改查/状态检测/域名处理）
│   │   ├── zj.php            # 主机管理（开通/暂停/删除/配额/开通）
│   │   ├── ym.php            # 域名管理
│   │   ├── dd.php            # 订单管理
│   │   ├── gg.php            # 公告管理
│   │   ├── cx.php            # 宝塔状态/支付信息查询
│   │   ├── node.php          # MNBT 节点管理
│   │   ├── login.php         # 登录
│   │   ├── repair.php        # 系统修复
│   │   ├── setting.php       # 系统设置
│   │   ├── plugin.php        # 插件管理 AJAX
│   │   └── log.php           # 操作日志
│   ├── plugin.php            # 插件管理页 / 插件页面入口
│   └── update.php            # 系统更新
│
├── user/                     # 用户控制面板
│   ├── index.php             # 用户面板规范入口（SPA 壳，hash 路由承载各页面）
│   ├── login.php             # 用户登录
│   ├── monitor.php           # 监控任务管理（URL + 资源监控）
│   ├── monitor_log.php       # 监控检测日志
│   ├── notice.php            # 通知日志（到期/流量/监控告警）
│   ├── ajax.php              # 路由入口 → 11 个模块文件
│   ├── api/                  # AJAX 模块
│   │   ├── login.php         # 登录/退出
│   │   ├── domain.php        # 域名管理
│   │   ├── file.php          # 文件管理
│   │   ├── cache.php         # 缓存配置
│   │   ├── site.php          # 站点配置（Gzip/密码/伪静态等）
│   │   ├── ssl.php           # SSL 证书
│   │   ├── monitor.php       # 监控任务 CRUD + 通知已读
│   │   ├── deploy.php        # 一键部署
│   │   ├── database.php      # 数据库管理
│   │   └── other.php         # 其他功能（重置密码/邮箱绑定）
│   ├── ftp.php               # 在线文件管理
│   ├── mysql.php             # SQL 管理面板
│   └── plugin.php            # 插件页面入口（支付发起见 /v1/user/pay）
│
├── src/                      # 核心框架（PSR-4: MNBT\）
│   ├── Kernel/               # 内核引导与公共函数
│   │   ├── bootstrap.php     # 自动加载注册（MNBT\ PSR-4 + 两棵 vendor 树）
│   │   ├── Common.php        # 全局初始化（数据库/配置/错误日志/入口引导）
│   │   ├── Functions.php     # 工具函数（json_exit/logjl/send_post 等）
│   │   └── Version.php       # 版本号 $WEBQB / $SQLQB 与 PHP 安全版本判定
│   ├── Database/             # 数据库层
│   │   ├── Connection.php    # PDO 连接复用
│   │   ├── Database.php      # 统一 PDO DB 类（MySQL 复用 Connection::pdo / SQLite）
│   │   ├── Db.php            # 全局 $DB 访问器（MNBT\Database\Db）
│   │   └── Migrations.php    # 迁移引擎（MN_dbver 游标驱动）
│   ├── Security/             # 安全与认证
│   │   ├── Secret.php        # 敏感字段加解密（AES-256-GCM）
│   │   ├── Member.php        # 登录认证（Cookie Token）
│   │   ├── DockerMember.php  # Docker 独立用户认证
│   │   ├── CurrentUser.php   # 当前登录用户访问器
│   │   ├── Webscan.php       # WAF 防护
│   │   └── WebscanCache.php  # WAF 规则缓存
│   ├── Support/              # 通用支撑库
│   │   ├── BtApi.php         # 宝塔 API 操作类（100+ 方法，12 功能区）
│   │   ├── BtDocker.php      # 宝塔 Docker API 封装
│   │   ├── BtProxy.php       # 宝塔反向代理 API 封装
│   │   ├── BtPhp.php         # 节点 PHP 版本管理
│   │   ├── Monitor.php       # 监控函数库（自动建表/URL 检测/资源百分比/SSRF 防护/邮件通知）
│   │   ├── Node.php          # MNBT 节点函数库
│   │   ├── Crontab.php       # 定时任务函数库
│   │   ├── DatabaseBackup.php # 数据库备份函数库
│   │   ├── Updater.php       # 系统在线更新引擎
│   │   ├── Theme.php         # 主题加载引擎（render / 切换 / 回退）
│   │   ├── Plugin.php        # PHP 业务插件引擎（钩子 / AJAX / 配置）
│   │   ├── Payment.php       # 支付公共函数（订单结算）
│   │   ├── Response.php      # 统一响应处理类
│   │   ├── Captcha.php / Config.php / Mailer.php / SiteConfig.php
│   │   └── Shell/            # 节点侧 Shell / Nginx / PHP-FPM 模板
│   ├── Http/                 # 统一 HTTP 层（Router / Response / ErrorCode / Idempotency / OpenAuth / ScopeGateway）
│   ├── Modules/              # /v1 业务模块（按域划分，各含 routes.php 与 Http 控制器）
│   ├── Installer/            # 安装向导后端步骤
│   └── Legacy/               # A1/A2/A9 兼容适配层（仅存量冻结契约）
│
├── templates/                # 前端主题（用户端 + 管理端视图）
│   ├── README.md             # 主题系统说明
│   ├── THEME_DEV.md          # 主题开发手册
│   ├── active_user_theme     # 当前用户端主题名
│   ├── active_admin_theme    # 当前管理端主题名
│   └── tdesign/              # 默认主题（Vue3 SPA，缺页兜底）
│       ├── theme.json
│       ├── user/             # 用户控制面板视图
│       └── admin/            # 管理后台视图
│
├── plugins/              # PHP 业务插件（非宝塔 Python 插件）
│   ├── README.md             # 插件开发说明
│   ├── PLUGIN_DEV.md         # 插件开发手册
│   ├── hello_demo/           # 官方示例（菜单 / AJAX / 配置）
│   ├── home_demo/            # 首页接管 + 通用路由示例（P2）
│   ├── epay/                 # 易支付插件（P3，从核心迁移）
│   └── alipay_official/      # 支付宝官方 API 插件（P3，PC + 当面付）
│
├── api/                      # 外部 API 接口
│   ├── api.php               # RESTful API 入口
│   └── node.php              # MNBT 节点 API
│
├── install/                  # 安装向导
│   ├── index.php             # 安装步骤页面
│   ├── install.api.php       # 安装接口（检测 PHP 是否已修复 php2shell，未修复需勾选风险确认，不拦截版本）
│   └── install.sql           # 完整数据库表结构（含监控表/节点表/违禁词扫描表/插件表）
│
├── jk.php                    # 域名/文件监控
├── jk_monitor.php            # 监控计划任务执行脚本（URL检测/资源阈值/到期提醒）
├── config.php                # 数据库与站点配置文件（$dbconfig、$mnbt_secret_key、$mn_conf；仅安装生成，不入库）
├── composer.json             # Composer（vendor-dir: mail/vendor）
├── mail/                     # PHPMailer 6.x 邮件库
├── assets/                   # 公共静态资源（CSS/JS/字体/图标/CodeMirror/FullCalendar/上传 logo/xy.html 用户协议页）
├── integrations/             # 第三方对接模块（魔方财务 servers/mnbthost、mnbtdocker）
├── tools/                    # 开发与门禁脚本（router.php 为 PHP 内置服务器开发路由）
├── plugins/                  # MNBT 节点插件（宝塔侧 Python）
├── runtime/                  # 运行时文件
│   ├── logs/                 # PHP 错误日志
│   └── upload/               # 一键部署程序包与临时上传（不入库，Web 禁止直连）
```

> 说明：上图为源码目录结构描述，其中提到的 `README.md`、`THEME_DEV.md`、`PLUGIN_DEV.md` 等文件位于对应源码目录内，主题开发与插件开发文档已迁移至本文档站，可分别在「主题开发」与「插件开发」章节查阅。
