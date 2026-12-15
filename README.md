# 梦奈宝塔主机系统 (MNBT) V1.90

基于宝塔面板 API 的虚拟主机分销管理系统，采用**唯一入口 + 模块化内核 + 版本化 `/v1` API** 架构，支持多节点宝塔面板统一管理、用户自主开通主机、一键部署网站程序、在线文件管理、Gzip/缓存配置、URL/资源监控告警、违禁词扫描、**可切换前端主题**、**PHP 业务插件**等功能。

![PHP](https://img.shields.io/badge/PHP-%E2%89%A58.2.35%2F8.3.36%2F8.4.27%2F8.5.12-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-5.6%20~%208.x-4479A1?logo=mysql&logoColor=white)
![License](https://img.shields.io/badge/license-Commercial-blue)
![Version](https://img.shields.io/badge/version-1.90-green)

---

## 核心特性

- ✅ **多节点管理**：同时管理多台宝塔面板（Linux/Windows）
- ✅ **一键部署**：可视化配置部署流程，10 种自动化操作，支持模板导入导出
- ✅ **监控告警**：URL 监控（状态码/内容匹配）+ 资源监控（空间/流量）+ 到期提醒 + 邮件通知
- ✅ **SSL 证书**：Let's Encrypt 一键申请/续签
- ✅ **单入口与模块化架构**：唯一 Web 入口 `index.php`，业务按 `src/Modules/*` 划分，内部接口统一收敛到版本化 `/v1/*` 路由与 JSON 包络
- ✅ **统一 PDO 数据访问**：`src/Database` 单一 PDO 封装与连接复用，全量参数化查询，无 `daddslashes()` 与 SQL 字符串拼接
- ✅ **对外协议兼容**：A1 `api/api.php`、A2 `/app/v1` 移动端桥接、A9 插件既有路由冻结兼容，节点/Docker 保留薄入口
- ✅ **MySQL 8.x 兼容**：兼容 MySQL 8 默认严格模式（sql_mode）与 caching_sha2_password 认证
- ✅ **完善的操作日志**：所有关键操作可追溯
- ✅ **可切换前端主题**：用户端 / 管理端独立皮肤，缺页回退 tdesign
- ✅ **PHP 业务插件**：`plugins/` 目录插件，钩子 / AJAX / 菜单 / 路由 / 配置（与宝塔节点 Python 插件分离）

---

## 环境要求

| 依赖 | 版本要求 |
|------|---------|
| PHP | 最低 **PHP 8.2**；建议使用已修复 php2shell 的版本 **≥ 8.2.35 / 8.3.36 / 8.4.27 / 8.5.12**（推荐 8.4.27+；安装向导会对未修复版本给出警示并要求显式确认风险） |
| MySQL | 5.6 ~ 8.x（含 MySQL 8.0+） |
| Web 服务器 | Nginx / Apache（需将未命中静态文件的动态请求重写至 `index.php`） |
| 宝塔面板 | Linux 版 / Windows 版 |
| PHP 扩展 | 必需：curl、pdo_mysql、mbstring、openssl、json、fileinfo；建议：zip、gd |

> ⚠️ **安全说明（php2shell）**：PHP 官方 2026 年修复的 CVE-2026-109618 / CVE-2026-109619（CVSS 9.2）可被未认证攻击者通过构造的 multipart POST 请求远程执行代码，**仅 8.2.35 / 8.3.36 / 8.4.27 / 8.5.12 及更高版本包含补丁**。本面板代码与依赖基线为 PHP ≥ 8.2（见 `composer.json`），不再支持 PHP 7.4 / 8.0 / 8.1；对 8.2 及以上但尚未包含补丁的版本，安装向导会标成警示态并要求勾选「我已知悉当前 PHP 未修复 php2shell，风险自负，继续安装」后才放行。
>
> 暂时无法升级的服务器，必须先做临时缓解：在面板自身 `php.ini` 中设置 `session.upload_progress.enabled = 0`（租户站点侧的 PHP-FPM 池模板虽已写入同名指令，但当前版本没有下发通道，仍需在节点上手工追加后 reload，见 `docs/guide/security.md`），升级完成后请及时复核。
>
> 上面的补丁版本是运行环境的安全建议；低于 PHP 8.2 则同时不满足代码与依赖的最低要求。

---

## 快速开始

```bash
# 1. 上传代码并解压至网站目录，设置网站运行目录为 /

# 2. 浏览器打开 http://your-domain/install 运行安装向导
#    （环境检测 → 数据库配置 → 站点与管理员 → 初始化数据库）

# 3. 登录管理后台 http://your-domain/admin（安装向导中设置的管理员账号）

# 4. 后台 → 宝塔管理 → 添加宝塔（填写面板地址、端口、API 密钥）
#    宝塔面板需开启 API 接口：面板设置 → API 接口 → 开启

# 5. 配置默认建站目录与监控计划任务（每分钟访问 /jk_monitor.php?t=<unix>&sign=<HMAC签名>，命令见后台「教程与监控」；兼容旧 ?my= 但已弃用）
```

详细安装步骤见 **完整文档** 中的「使用指南 → 安装部署」。

---

## 架构概览

- **唯一 Web 入口**：`index.php` 负责 bootstrap 与分发，依次为「核心 `/v1` 路由 → 插件通用路由 → 未命中 `/v1` 返回 JSON 404 → 首页接管 → 默认跳转用户面板」。
- **统一 API 层**：`src/Http` 提供 `Request` / `Response` / `Router` / `ErrorCode` / `ScopeGateway` / `OpenAuth` / `Idempotency`，核心路由按业务域拆分在 `src/Modules/*/routes.php`，内部接口统一返回 `success/code/msg/data/meta` 包络，写操作支持 `Request-Id` 幂等键，开放通道 `/v1/open/*` 使用密钥签名鉴权。
- **兼容边界**：外部 A1 `api/api.php`、移动端 A2 `/app/v1`、插件既有路由 A9 保持冻结兼容；`api/node.php` 与 `api/docker.php` 仅作为固定地址薄入口转发到对应模块。
- **目录约定**：

```
src/
├── Kernel/       内核引导、公共函数、版本与 PHP 安全基线
├── Http/         请求/响应、路由表、统一错误码、幂等与开放鉴权
├── Database/     PDO 连接复用、统一 DB 类、迁移引擎
├── Modules/      Auth / BtNode / Docker / Files / Host / Node / Ops / Order / Plugin / Program / Settings / Updater / User
├── Security/     敏感字段密文、登录态、WAF
├── Support/      宝塔 API、监控、主题、插件引擎、更新器、支付等支撑库
├── Installer/    安装向导后端步骤
└── Legacy/       A 类冻结契约适配（仅存量）
plugins/            PHP 业务插件（原 app_plugins/）
templates/tdesign/  默认主题（Vue 3 SPA，免构建）
assets/             公共静态资源（原 imsetes/，旧 /imsetes/* 自动重定向）
integrations/       第三方对接模块（原 mf_modules/）
database/migrations/ 版本化 SQL 迁移（原 update/）
runtime/            运行时日志与上传（禁止 Web 直连）
```

---

## 完整文档见 docs/

| 文档 | 说明 |
|------|------|
| [使用指南](docs/guide/intro.md) | 项目简介、功能概览、安装部署、目录结构、数据库、宝塔对接、Docker、监控、常见问题、安全说明 |
| [API 参考](docs/api/overview.md) | 接口通用约定、自动生成的路由文档、后台/用户/外部对接/插件对接接口文档 |
| [主题开发](docs/development/theme/index.md) | 前端主题系统与主题开发手册 |
| [插件开发](docs/development/plugin/index.md) | PHP 业务插件系统与插件开发手册 |
| [集成对接](docs/integration/idcsmart-hosting.md) | IDC 系统集成对接 |
| [架构重构 PRD](docs/prd/architecture-restructure.md) | 单入口、模块化、统一 API 与结构门禁设计 |
| [更新日志](docs/guide/changelog.md) | 版本更新记录 |

---

## 许可证

本项目采用**宽松许可证**，版权归 [梦奈云](https://github.com/1181469655/MNBT) 所有。

✅ **允许**：商业用途、二次开发、分发传播。

⚠️ **要求**：保留原作者版权声明；修改后的文件需注明修改内容。

---

## 联系方式

- **官方 QQ 群**：994752422
- **技术支持**：1181469655@qq.com
- **商务合作**：1181469655@qq.com
- **问题反馈**：[GitHub Issues](https://github.com/1181469655/MNBT/issues)

---

<div align="center">

**MNBT** © 2022-2026 梦奈云 版权所有

Made with ❤️ by [梦奈云](https://github.com/1181469655/MNBT)

</div>
