---
title: 目录结构
description: MNBT 源码目录结构说明
---

# 目录结构

MNBT V1.90 采用「唯一入口 `index.php` + 模块化内核 `src/` + 版本化 `/v1` API」组织：`admin/`、`user/`、`docker/` 仅保留薄页面入口，业务实现在 `src/Modules/*`；`api/` 只保留 A 类固定地址薄入口；视图主题位于 `templates/`，PHP 业务插件位于 `plugins/`。

```
├── index.php                 # 唯一 Web 入口（核心 /v1 路由 → 插件路由 → 首页接管 → 用户端跳转）
├── xx.php                    # A 类兼容入口（A7）
├── jk.php                    # 域名/文件监控入口
├── jk_monitor.php            # 监控计划任务执行脚本（A6）
├── docker_cron.php           # Docker 定时任务脚本（A6）
├── update_manifest.json      # 在线更新删除清单（结构门禁 S15 校验）
├── composer.json             # Composer（PSR-4: MNBT\ → src/，vendor-dir: mail/vendor）
│
├── admin/                    # 管理端薄页面入口（视图统一由主题加载）
│   ├── index.php / login.php # 仪表盘 / 登录页入口
│   ├── ajax.php              # 兼容 AJAX 入口（转发至内核路由）
│   ├── docker.php / node.php # 节点与 Docker 相关入口
│   ├── pay_settings.php      # 支付设置
│   ├── plugin.php            # 插件管理/插件页面入口
│   ├── tutorial.php          # 教程与监控
│   └── update.php            # 系统更新
│
├── user/                     # 用户端薄页面入口
│   ├── index.php / login.php # 用户面板 / 登录页入口
│   ├── ajax.php              # 兼容 AJAX 入口（转发至内核路由）
│   ├── ftp.php / mysql.php   # 在线文件管理 / 数据库管理
│   ├── crontab.php           # 定时任务
│   ├── site_stats.php        # 站点统计
│   ├── monitor.php / monitor_log.php # 监控任务与日志
│   ├── notice.php            # 通知日志
│   └── plugin.php            # 用户端插件页面入口
│
├── docker/                   # Docker 控制台薄页面入口
│   ├── head.php              # 公共引导（加载内核/Docker 支撑库/独立认证）
│   └── console.php 等        # console/appstore/proxy/image/volume/compose/login/index
│
├── api/                      # 外部固定地址薄入口
│   ├── api.php               # A1：MNBT 1.81 兼容 8 个主机动作
│   └── node.php              # MNBT 节点固定地址薄入口（转发至 Node 模块）
│
├── src/                      # 核心框架（PSR-4: MNBT\）
│   ├── Kernel/               # 自动加载、全局初始化、公共函数、版本与 PHP 安全基线
│   ├── Http/                 # Request/Response/Router/ErrorCode/Idempotency/OpenAuth/ScopeGateway
│   ├── Database/             # PDO 连接复用、统一 DB 类、迁移引擎
│   ├── Modules/              # /v1 业务模块（各含 routes.php 与 Http 控制器）
│   │   ├── Auth / BtNode / Dashboard / Docker / Files / Host
│   │   ├── Node / Ops / Order / Plugin / Program
│   │   ├── Provisioning / Settings / Updater / User
│   │   └── routes.php        # 聚合所有模块路由
│   ├── Security/             # 敏感字段密文、登录态、Docker 独立认证、WAF
│   ├── Support/              # 宝塔 API、Docker/Proxy、监控、主题、插件引擎、支付、更新器等
│   └── Installer/            # 安装向导后端步骤
│
├── templates/                # 前端主题
│   ├── active_user_theme     # 当前用户端主题名
│   ├── active_admin_theme    # 当前管理端主题名
│   ├── active_docker_theme   # 当前 Docker 端主题名
│   └── tdesign/              # 默认主题（Vue 3 SPA，vue3-sfc-loader 免构建）
│       ├── theme.json / theme.php
│       ├── admin/ user/ docker/ # 各端 PHP 入口壳、插件页 head 壳与 _spa_boot.php
│       ├── assets/           # td-boot.js 及各端公共样式
│       └── spa/src/          # 免构建 SPA 源码（admin/user/docker/shared 等）
│
├── plugins/                  # PHP 业务插件（与宝塔节点 Python 插件分离）
│   ├── alipay_official / epay / balance / user_info
│   ├── hosting_shop / docker_shop / domain_shop / qmzl_domain
│   ├── shop_frontend / official_site / auto_deploy / resource_pool
│   ├── realname / mobile_bridge / geetest_captcha / zjmfmanager_reserve / webhook_notify
│   └── ...                   # 每个插件含 plugin.json、bootstrap.php 及各自视图/逻辑
│
├── bt_plugins/               # 宝塔节点侧 Python 插件
│   └── mnbt_connector/       # MNBT 节点连接器
│
├── integrations/             # 第三方对接模块
│   ├── ZJMF_CBAP/module/mnbthost/
│   └── zjmf_finance/mnbthost/
│
├── database/                 # 数据库结构、迁移与修复数据
│   ├── schema.sql            # 全新安装初始结构唯一来源
│   ├── repair.sql            # 旧库修复补齐脚本（缺表/缺项）
│   ├── upgrade_columns.php   # 各版本增量列定义（随发版追加）
│   ├── legacy/               # 历史版本升级 SQL（如 v179_to_v181.sql）
│   └── migrations/           # 在线升级迁移脚本（MN_dbver 游标驱动）
│
├── install/                  # 安装向导入口
│   ├── index.php             # 向导页面
│   ├── install.api.php       # 安装接口
│   ├── assets/               # 向导静态资源
│   └── nginx_deny.conf       # 敏感目录 Web 直连防护（随包下发）
│
├── assets/                   # 公共静态资源（CSS/JS/字体/图标/CodeMirror/vendor/xy.html 等）
├── upgrade/                  # 版本升级钩子（如 1900.php）
├── runtime/                  # 运行时日志与上传（禁止 Web 直连）
│   ├── logs/                 # PHP 错误日志
│   └── upload/               # 一键部署程序包与临时上传
├── mail/                     # PHPMailer 6.x 邮件库（vendor-dir）
├── vendor/                   # 第三方依赖（验证码等）
├── tools/                    # 开发与门禁脚本（check-structure.php、router.php 等）
├── tests/contract/           # 契约用例与静态/HTTP 验证
└── docs/                     # 项目文档站点（VitePress）
```

> 说明：`config.php`、`install/install.lock` 与 `runtime/upload/` 中的运行数据由安装/运行过程生成，不入库；`tools/structure-baseline.json` 记录结构门禁基线。
