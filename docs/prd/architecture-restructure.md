---
title: MNBT 结构性重构 PRD
description: MNBT 目录归位、分层边界、单入口、API 契约与插件边界的渐进式重构产品需求文档
---

# MNBT 结构性重构 PRD

> 版本：v0.4（规范优先稿）
> 日期：2026-12-15
> 状态：评审中
> 关联文档：[插件开发手册](../development/plugin/guide.md)、[主题引擎进阶](../development/theme/engine.md)、[TDesign 改造计划](../development/plan/tdesign-user-scope.md)
> 修订记录：见第 13 章

## 1. 背景

### 1.1 问题陈述

MNBT 长期以“能跑优先”的方式迭代，V1.79 至 V1.89 期间提交 253 次，功能持续叠加，但结构没有同步收敛。当前主要表现为五类问题：

1. **根目录混放不同性质的内容**：入口（`index.php`）、内核（`MPHX/`）、页面（`admin/`、`user/`、`docker/`）、插件（`plugins/`）、第三方 Python（`bt_plugins/`）、魔方模块（`mf_modules/`）、静态资源（`imsetes/`）、上传数据（`filecx/`）、SQL 脚本（`update/`）、安装器（`install/`）、邮件依赖（`mail/vendor/`）全部平铺在一层，没有“什么该放哪”的约定。
2. **命名不可读**：`sy.php`（首页）、`wjxz.php`（文件下载）、`idcdl.php`（一键登录）、`fn.php`（表单处理）、`cx/dd/gg/zj.php`（程序/订单/公告/主机）、`sqlgl.php`（SQL 管理）、`webgl.php`（网站管理）等拼音缩写；`add.php`、`list.php`、`test.php` 之类无意义泛名；同一业务在 `admin/api/`、`user/api/`、`api/` 三处各有入口。
3. **边界缺失**：1,104 个函数只有 17 个类；349 处 `global $` 让函数真实依赖无法从签名看出；157 处 `include/require` 中还有文件中途 include。
4. **请求分发靠 if 链**：204 个 `?gn=` / `$egn` action 分支散落在物理接口文件中，鉴权、CSRF、JSON 响应、日志在各分支重复实现。
5. **API 没有统一契约**：至少 5 套响应包络、5 套鉴权方式并存；除 `/app/v1` 外没有版本号；插件路由各自定义前缀与包络；契约文档分散在 `docs/api` 与各插件目录。

结果是：新增一个接口要翻多个文件，改一处不知道影响谁，隔一段时间回看需要重新推理执行顺序，评审无法判断写法对错。

### 1.2 现状度量（基线）

统计口径：排除 `vendor/` 与 `mail/vendor/`，统计时间 2026-12-11。

| 指标 | 基线值 | 说明 |
| --- | --- | --- |
| PHP 文件 / 行数 | 309 / 52,894 | 不含 vendor |
| 前端 SPA 源码 | 97 文件 / 19,457 行 | Vue 3，免构建（vue3-sfc-loader） |
| 其中插件 | 153 文件 / 34,262 行（65%） | 17 个一方插件 |
| 内核 `MPHX/` | 23 文件 / 8,090 行 | 含 `plugin.php` 1,512 行、`bt_api.php` 1,466 行 |
| 函数 / 类 | 1,104 个函数定义，17 个 class | 约 98% 为过程式 |
| `global $` | 349 处 | 隐式上下文 |
| `?gn=` / `$egn` action 分支 | 204 处 | admin 91、user 71、api 26、docker 16 |
| `include/require` | 157 处 | 含文件中途 include（如 `admin/api/cx.php:220`） |
| 预处理调用 / 拼接查询 | 703 / 49 | SQL 主路径已参数化 |
| `daddslashes()` | 181 处 | 与预处理混用 |
| 物理接口文件 | 30 个 | `admin/api`、`user/api`、`api` |
| 超过 500 行的 PHP 文件 | 22 个 | 最大 1,996 行（`zjmfmanager_reserve/lib/upstream.php`） |
| 重复实现 | `class DB` 3 份、`showMsg` 10 份 | 复制粘贴 |
| 依赖与构建 | 仅 phpmailer，vendor 入库，无 PSR-4 autoload | 保持上传解压即用的部署形态；`vendor-dir` 为 `mail/vendor` |
| 根目录兼容/遗留文件 | 13 个 | `captcha.php`、`xx.php`、`mail.php`、`jk.php`、`jk_monitor.php`、`docker_cron.php`、`class.php`、`cf_up.php`、`bash.conf.php`、`xy.html`、`_router.php`、`config.bak.php`、`update_forbidden_scan.sql` |
| 更新器能力 | 只覆盖不删除 | 无删除清单；无升级钩子；包校验按固定标记文件判定 |
| 安装器 | 3 文件 / 1,221 行 + 自带 DB 类 | `install/index.php` 697 行、`install/install.api.php` 524 行、`install/db.class.php` 独立实现 |
| PHP 基线 | 7.4 | `composer.json` 声明 `>=7.4`；`MPHX/common.php` 保留 7.3 以下分支 |
| 重复实现（补充） | `sendEmail` 2 份 | 根 `mail.php`、`admin/mail.php` |

### 1.3 API 层现状

统计口径同上；响应写法按调用点计数，存在同一文件多种写法混用。

| 指标 | 基线值 | 说明 |
| --- | --- | --- |
| action 分支 | 204 个 | admin 91、user 71、api 26、docker 16 |
| 物理分发入口 | 4 个 ajax 分发器 + 26 个 api 文件 | `admin/ajax.php`、`user/ajax.php`、`api/api.php`、`docker/ajax.php` |
| 已注册插件路由 | 110 条 | `mnbt_register_route`，前缀与鉴权由插件自行声明 |
| 响应包络种类 | 至少 5 种 | `Response` 包络、`qk` 包络、裸 `json_encode`、`{"code":"文本"}`、`app/v1` 包络（含 `meta`） |
| 响应写法调用点 | `json_exit` 309、`json_exit_success` 97、`json_exit_error` 267、`exit(json_encode())` 99、裸 JSON 字符串 54 | 合计 800+ |
| `qk` 字段 | 38 处显式 + 所有 success/error 助手隐式注入 | 通用文档未定义，仅作历史兼容 |
| 统一 `Response` 类直接调用 | 2 处 | 类存在，但主路径绕过它 |
| 鉴权方式 | 5 套 | Session、`admin_token`/`user_token` Cookie、外部 API 密钥对、Bearer、路由 `auth=null + csrfExempt` |
| 版本化 | 仅 `/app/v1` | 其余 `/shop/*`、`/site/api/*`、`/realname/api/*`、`?gn=` 均无版本 |
| HTTP 语义 | 业务接口统一 POST `?gn=`，多数固定 200 | 仅 33 处 `http_response_code`，多用于异常兜底 |
| 契约文档 | 分散 | `docs/api/*` 描述旧协议；插件契约在各自 `docs/`（如 `mobile_bridge/docs/api-contract.md`） |

补充事实：

- `admin/ajax.php` 会在每个请求中 `require_once` 全部 13 个 api 文件，任一分支都可能执行；`user/ajax.php` 同理。
- 外部 API（`api/api.php`）使用独立的 `api_json_exit()` 包络与 `100/200/300` 错误码，且魔方对接模块按错误文案分支；1.81 起的 `mnbt_api_compat_mode()` 兼容层与 1.84 动作已在 V1.90 清理移除，现仅固定保留 1.81 契约。
- `mobile_bridge` 已经定义了较完整的契约（`/app/v1`、Bearer、`meta`、数值错误码），但它只是插件私有实现，没有成为全站标准。

### 1.4 根因

不是“缺少框架”，而是缺少四样东西：

- **没有边界**：内核、模块、插件、主题之间没有依赖方向约定。
- **没有单一入口**：请求从物理文件进入，路由、鉴权、响应、日志无法收敛。
- **没有回归网**：关键链路（支付、开通、密钥）没有行为锁定，任何人不敢动结构。
- **分发机制不可演进**：更新器只覆盖不删除、包校验写死旧路径、迁移链目录写死，结构每前进一步都会先卡在升级通道上。

因此本 PRD 不采用“换框架”或“整体重写”，而是通过渐进式手术补齐边界、入口、回归网与分发机制。

## 2. 目标与非目标

### 2.1 目标

1. 建立**四层单向依赖**的目标结构：入口 → 模块 → 内核，插件与主题只依赖内核，内核不反向依赖任何业务代码。
2. 收敛为**一个 Web 入口 + 一张路由表**；内部旧路径一次性迁移，不保留长期 shim（分级见 §4.9）。
3. 统一**模块标准切面**：Controller（HTTP）/ Service（业务）/ Repository（数据）/ Views（视图），并给出可复制的样板模块。
4. **命名规范化**：文件、目录、类、路由、SQL、视图、资源全部有可检查规则（§4.10），拼音与泛名文件清零。
5. 建立**结构门禁**（脚本 + 静态检查 + PR 清单），阻止技术债回流。
6. 关键链路具备**行为锁定测试**，使结构改造可验证、可回滚。
7. 统一 **API 契约**：单一响应包络、命名空间错误码、版本化路由与分通道鉴权。
8. **分发机制与结构同步演进**：更新器具备删除与升级钩子能力，迁移链路径迁移可回退。
9. **安装器重构**：环境检测（PHP ≥ 8.2、扩展、权限）→ 数据库 → 管理员 → 站点配置 → 迁移 → 完成；无 CLI、幂等、可续跑。
10. **运行时基线提升到 PHP 8.2**：语法、扩展、弃用清理与安装器硬校验同批落地。
11. **兼容面收敛**：只保留有外部消费方的 A 类契约（§4.9），其余旧实现直接迁移或删除。

### 2.2 非目标

- 不整体迁移到 Laravel / ThinkPHP 等全栈框架。
- 不做一次性重写，不冻结功能迭代。
- 不引入 ORM（保持 MySQL 5.6 兼容与无 CLI 迁移的分发形态）。
- 不引入 npm/Vite 构建链（tdesign 免构建是刻意设计）。
- 不做整仓格式化（避免破坏 `git blame`）。
- 不改动业务规则、计费逻辑、宝塔 API 协议与主题视觉。
- **不保留没有外部消费方的兼容层**：内部旧 shim、双写字段、旧拼音路径一律按 §4.9 的 B/C 类处理。
- **不再兼容 PHP 7.4 及以下**（基线见 §8）。

### 2.3 关键决策记录

| 决策 | 结论 | 依据 |
| --- | --- | --- |
| 是否换框架 | 不换 | 隐式契约、插件/主题引擎、上传解压部署形态与新框架冲突；成本高于重写 |
| 是否整体重写 | 不重写 | 34,262 行插件是业务沉淀，重写期功能停摆且细节易丢失 |
| 是否上 ORM | 不上 | 703 处已参数化，换 ORM 收益低；MySQL 5.6 与无 CLI 迁移约束强 |
| 改造方式 | 渐进式，但“移动即完成” | 无外部消费方的路径直接迁移并在同版本切换，不留 shim；每步一个提交可回滚 |
| 前端是否引入构建 | 不引入 | 保持免构建加载器与现有主题契约 |
| 兼容如何取舍 | 按 §4.9 分 A/B/C 三类 | 只有外部消费方（魔方、APP、插件市场、主题、支付回调、用户 cron）才需要兼容 |
| 更新包如何删除旧文件 | 新增删除清单 + 升级钩子脚本 | 旧更新器只覆盖不删除；目录迁移必须能清旧文件、迁配置与数据 |
| 包校验是否要保留旧路径 | 不需要 | `mnbt_updater_zip_looks_like_site()` 只要求四个标记路径**任一命中**，根 `index.php` 保留即可通过；不因此保留 `MPHX/`、`admin/ajax.php` 的 shim |
| 迁移链是否换目录 | 换，引擎、更新器、安装器、打包同步改 | `update/` 是 `MPHX/migrations.php` + `MN_dbver` 的活跃输入，不是散落脚本 |
| 生成型配置 `cf_up.php` | 并入 `config.php`，由升级钩子迁移后删除 | 6 处 include + 更新器读写，长期双文件没有价值；钩子可一次性迁移 |
| 上传目录 | 统一 `runtime/upload/` | 与 `.gitignore` 现有条目一致，避免第三种写法 |
| PHP 基线 | 8.2（安装器硬校验，测试到 8.4） | 8.2 是仍受安全支持的版本下限；可用枚举、只读属性、构造器提升、`never` 等收敛代码 |
| 安装器 | 重构为 `src/Installer/*`，删除自带 DB 类 | 现有 1,221 行胖实现 + 独立 DB 类 + 无环境校验，是首装失败的主要来源 |
| 内部接口切换 | 一次性（前后端同版本发布） | SPA 与后端同包发布，长期双写只增加维护成本 |
| 运维入口 | 不新建 `ops/` 目录 | `/jk.php` 等是用户宝塔计划任务里的外部地址，保留薄入口即可；其余运维能力进 `/v1/ops` |

## 3. 用户与场景

| 角色 | 场景 | 诉求 |
| --- | --- | --- |
| 项目维护者 | 修复缺陷、增加功能 | 一次需求只改一处；改动影响面可判断 |
| 二次开发者 / 外包 | 接手定制开发 | 目录即说明书，命名可读，依赖方向明确 |
| 插件作者 | 开发与维护插件 | 只依赖稳定公开 API，不被内核内部实现绑定 |
| 部署者（IDC / 运维） | 上传 zip、运行安装向导、在线升级 | 不需要 CLI 与构建步骤；PHP ≥ 8.2 与扩展在向导首步即可判定；升级不破坏数据 |

## 4. 目标架构

### 4.1 分层与依赖

- **入口层**：`index.php`（唯一 Web 入口）、`install/`（安装期入口，逻辑在 `src/Installer`）、`xx.php`（外部版本探测契约，薄文件）、`jk.php`/`jk_monitor.php`/`docker_cron.php`（外部定时任务契约，薄文件，只做签名校验与调度）。
- **模块层**：`src/Modules/*`，按业务划分（Hosting、Billing、Provisioning、Docker 等）。
- **内核层**：`src/Kernel`、`src/Http`、`src/Database`、`src/Security`、`src/Support`。
- **扩展层**：`plugins/`（插件）、`templates/`（主题）。

依赖方向：模块 → 内核；插件 → 内核；主题只被视图层使用。内核不得 `require` 任何模块、插件或主题文件。

### 4.2 目录结构

```
index.php                 # 唯一 Web 入口：bootstrap + dispatch
xx.php                    # 版本探测（A 类外部契约，薄文件）
jk.php                    # 定时任务入口（A 类外部契约，薄文件）
jk_monitor.php            # 监控入口（A 类外部契约，薄文件）
docker_cron.php           # Docker 定时任务（A 类外部契约，薄文件）
install/                  # 安装向导入口 + 静态资源（逻辑在 src/Installer）
docs/                     # 文档站点（不参与运行时）
tools/                    # 开发、打包、版本与一次性脚本（不参与生产）
src/
  Kernel/                 # bootstrap、容器、配置、异常
  Http/                   # Router、Request、Response、Middleware
  Database/               # 连接、Query、Repository 基类
  Security/               # CSRF、密钥、密码、登录态
  Support/                # 日志、邮件、校验、工具
  Installer/              # 安装步骤：环境检测、数据库、管理员、站点、Schema、完成
  Legacy/                 # 仅 A 类外部协议适配（只翻译、零业务、只减不增）
  Modules/
    Hosting/              # Http/ Service/ Repository/ routes.php Views/
    Billing/
    Program/              # 一键部署程序（原 admin/api/cx.php）
    Provisioning/         # 宝塔 API 适配
    Docker/
    Site/
plugins/                  # 插件：只依赖 src/ 公开 API
templates/                # 主题：只有视图与静态资源
assets/                   # 静态资源（原 imsetes/）
integrations/             # mf_modules（魔方）；bt_plugins 待评估（Q2）
runtime/                  # 日志、缓存、上传、生成配置（禁止提交，禁止直连）
  config/                 # 生成型配置（合并原 cf_up.php）
  upload/                 # 统一上传目录（替代 filecx/uploads）
database/
  schema.sql              # 唯一初始结构（安装器与迁移共用）
  migrations/             # 迁移链（替代 update/*.sql，见 §4.8）
```

**根目录文件处置**（除 A 类契约入口外，根目录不再新增文件）：

| 文件 | 性质 | 处置 | 同步改动 |
| --- | --- | --- | --- |
| `xx.php` | 版本探测 | 保留路径，逻辑迁 `src`；A 类 | 外部安装器会请求该地址 |
| `jk.php`、`jk_monitor.php`、`docker_cron.php` | HMAC 定时任务 | 保留路径，逻辑迁 `src/Modules/Ops`；A 类 | 用户宝塔计划任务里已配置该地址 |
| `captcha.php` | 验证码端点 | 删除，改走 `/v1/public/captcha` | `_spa_boot.php` 与登录接口同版本改绝对基址 |
| `mail.php`、`admin/mail.php` | 重复 `sendEmail` | 删除，统一 `src/Support/Mailer` | `jk.php` 与各调用方同提交改引用 |
| `class.php` | 纯兼容壳（仅 include `bt_api.php`） | 删除 | 先做引用扫描 |
| `cf_up.php` | 生成型站点配置 | 并入 `config.php`（`$mn_conf`），升级钩子迁移后删除 | 更新器、`repair`、安装器同提交改读写 |
| `bash.conf.php` | bash 脚本模板常量 | 迁 `src/Support/Shell` | `bt_api.php:1423` 的 ROOT 路径 include |
| `xy.html` | 安装页协议静态页 | 迁 `assets/` | `install/index.php` 的 iframe 地址 |
| `_router.php` | PHP 内置服务器路由（仅开发） | 迁 `tools/` | 生产不加载 |
| `config.bak.php`、`update_forbidden_scan.sql` | 遗留备份与重复 SQL | 删除 | 确认无引用 |
| `filecx/` | 上传数据目录 | `runtime/upload/` | 升级钩子迁数据；更新器保护该目录 |

### 4.3 模块标准切面

每个模块必须可独立阅读，结构固定：

```
Modules/Hosting/
├── Http/HostController.php      # 只做参数校验、调用 Service、返回 Response
├── Service/HostService.php      # 业务规则、事务边界
├── Repository/HostRepository.php# 只碰 SQL / 外部 API 客户端
├── routes.php                   # 本模块路由注册
└── Views/                       # 本模块视图（或委托主题渲染）
```

约束：

- Controller 不写 SQL，不 `global`。
- Repository 不写业务分支，不输出 HTML。
- View 不含业务函数与 SQL。
- 跨模块调用只走 Service 接口或事件，不直接 `require` 其他模块文件。

### 4.4 现有目录映射

| 现有 | 目标 | 迁移方式 |
| --- | --- | --- |
| `MPHX/` | `src/Kernel`、`src/Http`、`src/Database`、`src/Security`、`src/Support` | 按职责拆分；同版本切换全部调用方，不保留 `require` shim |
| `admin/*.php`、`user/*.php` | `src/Modules/*/Http` + 视图 | 按 §4.10 重命名并归位；旧拼音路径不保留跳转 |
| `admin/api/*`、`user/api/*`、`api/*` | 对应模块 Controller | 30 个端点按业务合并，`$egn` 分支拆为方法；`cx.php` 归 `Program` |
| `app_plugins/` | `plugins/` | 目录从 `app_plugins/` 更名为 `plugins/`，市场/公开路径为 `/plugins/{slug}/`（A 类）；内部启用 PSR-4 |
| `templates/` | 保持 | 仅约束“视图不含业务逻辑”；`theme.json` 与渲染契约不变（A 类） |
| `install/` | 入口保留 + `src/Installer` | 完整重构（§4.11）；删除自带 `db.class.php`，安装期复用 `src/Database` |
| `imsetes/` | `assets/` | 先改引用再改名；服务器加 `/imsetes/* → /assets/*` 永久重写规则（第三方主题引用兜底） |
| `filecx/` | `runtime/upload/` | 升级钩子迁数据；更新器加入保护 |
| `update/*.sql` | `database/migrations/` | 引擎、更新器、安装器、打包同步改；双路径扫描一个大版本（§4.8） |
| `install/install.sql` | `database/schema.sql` | 初始结构与迁移链共用一份，禁止两处维护 |
| `cf_up.php` | `runtime/config/`（并入 `config.php`） | 升级钩子迁移后删除；读取兼容只保留一个版本 |
| `bt_plugins/`、`mf_modules/` | `integrations/` | `mf_modules` 直接迁；`bt_plugins` 先评估节点部署路径（Q2） |
| 根 `mail.php`、`admin/mail.php` | `src/Support/Mailer` | 删除重复实现，调用方同提交改引用 |

### 4.5 结构硬规则

| 编号 | 规则 | 检查方式 |
| --- | --- | --- |
| S1 | 依赖只能指向内核；内核不反向依赖 | 检查 `src/Kernel`、`src/Http`、`src/Database`、`src/Security`、`src/Support` 是否引用 `Modules`/`plugins`/`templates` |
| S2 | 新增接口必须注册路由，禁止新增物理接口文件 | 目录新增白名单 + 路由表比对 |
| S3 | 命名使用业务英文，禁止拼音缩写 | 新增文件命名白名单正则 |
| S4 | 模块之间不互相 `require` | 跨模块 include 扫描 |
| S5 | 新代码禁止 `global`、`daddslashes`、拼接 SQL | 静态扫描（仅对新增/修改文件） |
| S6 | 视图层禁止 SQL 与业务函数 | 视图目录扫描 `SELECT`、`$DB->` |
| S7 | 禁止新增 >300 行文件；存量 >500 行文件只减不增 | 行数统计 |
| S8 | 所有接口必须注册路由并输出统一包络 | 路由表比对 + 响应中间件 |
| S9 | 错误码必须落在命名空间内，禁止用文本充当 `code` | 控制器与路由扫描 |
| S10 | 新接口必须带版本前缀，禁止新增 `?gn=` action | URL 规则检查 |
| S11 | 旧协议只允许存在于 `src/Legacy/`，禁止写 SQL、业务判断与新功能 | Legacy 目录扫描 |
| S12 | 依赖单向：`Legacy → v1`，`v1` 不得依赖 `Legacy` | 反向引用扫描 |
| S13 | `src/Legacy/` 只减不增（文件数、action 数、行数），新增需显式豁免 | 行数与映射表统计 |
| S14 | `src/`、`database/`、`runtime/` 不可被 Web 直接访问 | HTTP 探测 403 + 保护规则随包下发 |
| S15 | 发布包必须携带删除清单，清单与实际移除文件一一对应 | 打包脚本比对 + 升级演练残留检查 |
| S16 | 任何结构迁移必须先登记 §4.7 副作用清单中的受影响项 | PR 清单逐项勾选，未登记不得迁移 |
| S17 | 文件与目录命名必须符合 §4.10；禁止拼音、泛名（`list/add/set/test`）与 `_new/_old/_bak` 后缀 | 命名白名单正则 + 重命名清单比对 |
| S18 | 除 §4.9 的 A 类清单外，禁止新增 shim、兼容分支与双写字段 | PR 需引用 A 类编号，否则拒绝 |
| S19 | 安装器不得自带 DB 连接、环境检测与 SQL 拼接，必须复用 `src/Database` 与 `src/Installer` | 安装器目录扫描 |
| S20 | 代码必须能在 PHP 8.2 下通过 `php -l` 且无 8.2 弃用告警（动态属性、`${}` 插值、`utf8_encode`、`strftime` 等） | 8.2 运行时 lint + 弃用日志扫描 |

### 4.6 API 契约

#### 4.6.1 通道划分

| 通道 | 前缀 | 鉴权 | 用途 |
| --- | --- | --- | --- |
| 内部 SPA | `/v1/{scope}/{resource}` | Cookie + CSRF | admin / user / docker 前端 |
| 移动端 | `/app/v1/{action}` | Bearer 设备令牌 | 已冻结契约，只加不改 |
| 开放 API | `/v1/open/{resource}` | 密钥 + 签名 | 魔方模块等外部对接 |
| 插件公开 | `/v1/ext/{plugin}/{resource}` | 按插件声明 | 替代 `/site/api/*`、`/realname/api/*` 等自定义前缀 |
| 公开端点 | `/v1/public/{resource}` | 无鉴权 + 限流 | 验证码、健康检查等无需登录的能力 |

路径形态同时支持两种：`/v1/...`（需 Web 服务器 rewrite）与 `index.php?_r=/v1/...`（无需 rewrite，与插件路由引擎一致）。内部 SPA 由 `_spa_boot.php` 注入绝对基址并默认走 `_r` 形态；`/v1` 前缀刻意避开现有物理目录 `api/`，避免目录优先匹配与防火墙规则冲突。

#### 4.6.2 请求约定

- 方法语义固定：GET 查询、POST 创建、PUT/PATCH 更新、DELETE 删除；文件上传使用 `multipart/form-data`。
- 版本号必须在路径中；分页统一 `page`、`per_page`，排序统一 `sort`、`order`。
- 写操作（下单、支付、开通）支持幂等键 `request_id`，重复提交返回同一结果。
- 禁止新增 `?gn=` 查询参数式业务接口；存量接口随所属模块一次性迁入路由表，不保留 shim。

#### 4.6.3 响应包络

新通道使用同一结构，`Content-Type` 固定 `application/json; charset=UTF-8`，错误也必须是 JSON：

```json
{
  "success": true,
  "code": 0,
  "msg": "ok",
  "data": {},
  "meta": { "request_id": "…", "ts": 0 }
}
```

- `data` 无内容时为 `null`；字段级校验错误放在 `data.errors`。
- 业务代码只产出这一种包络；A 类通道（A1 `api/api.php`、A2 `/app/v1`、A9 插件既有路由）保留原形状，由适配器转换。
- 新通道的 HTTP 状态码与错误段一致；A1 维持原有状态码与码值，不中途改变。
- 内部 `?gn=` 通道属于 B 类：同版本切换为上述包络，不保留旧包络、旧 `Content-Type` 与字符串 `code`。

#### 4.6.4 错误码命名空间

| 区段 | 含义 | HTTP |
| --- | --- | --- |
| `0` | 成功 | 200 |
| `1000-1999` | 未认证 / 无权限 | 401 / 403 |
| `2000-2999` | 参数校验失败 | 400 / 422 |
| `3000-3999` | 资源不存在 / 冲突 | 404 / 409 |
| `4000-4999` | 业务规则拒绝 | 200 或 409 |
| `5000-5999` | 服务端或依赖异常 | 500 / 502 |
| `9000-9999` | 插件自定义（须在插件文档登记） | 按语义 |

#### 4.6.5 约束

- 路由表是唯一事实来源，接口文档由路由表生成，禁止手工维护第二份清单。
- 外部 API 错误文案冻结（魔方对接模块按文案分支），修改必须走兼容模式与回归用例。
- 存量 `api/api.php` 保留为 A 类兼容入口，新能力只进 `/v1/open`。
- 插件路由必须声明鉴权类型（public / auth / csrfExempt），由中间件统一执行。
- **内部通道一次性切换**：SPA 与后端同包发布，不保留 `qk`、字符串 `code`、`text/html` 的长期双写；切换期只在代码内保留一个回滚开关（`action → handler`），不保留旧字段。
- 旧通道仅限 §4.9 的 A 类清单；其余旧实现一律按 B/C 类迁移或删除，不得进入 `src/Legacy/`。

### 4.7 入口收敛副作用清单

入口与目录一旦变更，下列耦合点会同步失效。每次迁移必须先对照本表登记影响项（S16），逐项给出改动与用例。

| 副作用 | 现状证据 | 失效表现 | 处理方式 |
| --- | --- | --- | --- |
| `$sitepath`/`$siteurl` 依赖 `SCRIPT_NAME` | `MPHX/common.php:60-62`；42 处引用、12 个文件，含 `user/pay.php:44` 支付回调与 3 个支付插件 bootstrap | 走 `index.php?_r=` 后基址算空，支付回调与跳转地址错误 | R21 由路由层注入 `base_url(scope)`；`$sitepath` 按 scope 解析；先加回调地址断言用例 |
| SPA 相对基址 | `templates/tdesign/admin/_spa_boot.php:19-20`（`ajaxBase './ajax.php'`、`captchaUrl '../captcha.php'`） | 页面搬目录、删除 `captcha.php` 后请求 404 | 阶段 1 绝对化并改走 `/v1/public/captcha`，与页面搬迁同批 |
| 更新器无删除能力 | `MPHX/github_updater.php:896` 逐条目覆盖 | 旧文件与旧目录永久残留 | 删除清单 + 升级钩子；先发布带该能力的版本（§4.8.1、§4.8.2） |
| 更新器包校验 | `MPHX/github_updater.php:874` 四个标记路径**任一命中**即通过 | 只要根 `index.php` 保留，结构迁移不会被拒 | 无需为校验保留旧目录 shim；把 `src/Kernel/bootstrap.php` 补入标记集合（§4.8.4） |
| 生成型配置根路径 | `cf_up.php` 被 `github_updater.php:137`、`admin/api/repair.php:53`、`admin/index.php:5`、`install/install.api.php:5` 读写 | 移目录或删文件后更新、修复、安装报错 | 升级钩子并入 `config.php`；四处同批改读写，读取兼容只保留一个版本 |
| 安装器与结构耦合 | `install/install.api.php` 直接写 SQL、写 `cf_up.php`、自带 DB 类 | 目录/Schema 一变，首装即失败 | 与安装器重构同批（§4.11），Schema 统一到 `database/schema.sql` |
| PHP 内置服务器路由 | `_router.php` 仅开发用，按物理路径 require | 与统一路由表语义重复 | 迁 `tools/`，生产不加载 |
| 伪静态依赖 | `/v1/...` 需 rewrite；`index.php?_r=/v1/...` 免 rewrite | 不同部署环境行为不一致 | 内部 SPA 默认 `_r`；对外文档同时写明两种形态 |
| PHP 8.2 语义差异 | 动态属性、`${}` 插值、`utf8_encode`、`strftime`、隐式 nullable | 8.2 下弃用告警甚至报错 | 阶段 0 全量扫描并修复；`php -l` 固定 8.2（S20） |

### 4.8 分发机制改造

结构迁移依赖分发机制先具备五项能力，否则阶段 3、4 的验收无法达成。

#### 4.8.1 删除清单

- 发布包携带删除清单（`update_manifest.json` 的 `deleted` 段或包内 `deleted.txt`）。
- 解压完成后按清单逐项删除；删除前写入 `runtime/temp/update_tmp/backup`，失败可回滚。
- 删除范围只限清单条目，禁止按目录递归清理，防止误删用户数据。
- 打包脚本校验“仓库中已不存在但清单未登记”的文件为零（对应 S15）。

#### 4.8.2 升级钩子脚本

- 包内 `upgrade/{version}.php`，由更新器在解压后、迁移 SQL 前执行一次；执行记录写入升级状态文件，重复执行幂等。
- 用途固定为四类：目录/文件迁移（`filecx/` → `runtime/upload/`）、配置合并（`cf_up.php` → `config.php`）、旧数据回填、安装期结构兼容。
- 安全约束：只执行包内白名单路径；不输出、不依赖会话；失败即中止升级并保留备份；脚本文件在升级完成后按清单删除。
- 有了钩子，`config.php` 合并、上传目录迁移不需要跨版本兼容层。

#### 4.8.3 迁移链路径迁移

- `update/` → `database/migrations/`，同步修改 `MPHX/migrations.php` 的扫描目录、更新器 `migrate` 步骤、安装器 Schema 步骤与打包脚本。
- 兼容期两个目录并存并都参与扫描，`update/` 只读；命令与文件名规则见 §4.10。
- `install/install.sql` 合并进 `database/schema.sql`，新装与升级共用一份初始结构。

#### 4.8.4 包校验

- `mnbt_updater_zip_looks_like_site()` 现在是四个标记路径**任一命中**即通过，因此只要根 `index.php` 保留，新结构包不会被旧更新器拒绝。
- 标记集合补充 `src/Kernel/bootstrap.php`；不为此保留 `MPHX/`、`admin/ajax.php` 的长期 shim。
- 升级顺序仍为两步：先发布“带删除清单与升级钩子”的版本，再发布“动目录与删除旧文件”的版本。

#### 4.8.5 Web 访问保护

- 随包下发 `.htaccess` 与 nginx 片段，覆盖 `src/`、`database/`、`runtime/`；安装器与更新器都要写入。
- 发布门禁增加 403 探测（对应 S14），避免迁移 SQL 与源码被当作静态文件下载。

### 4.9 兼容分级

判定规则只有一条：**消费方不在本包里、且我们无法同版本升级它**，才算需要兼容；其余一律迁移或删除。

| 类别 | 判定 | 处理 | 典型条目 |
| --- | --- | --- | --- |
| A 外部契约 | 外部消费方无法同版本升级 | 必须兼容，登记编号，改动需契约用例 | 魔方、APP、插件市场、主题、支付回调、用户 cron、远程版本探测、数据与密文 |
| B 一次性迁移 | 消费方是本包内代码 | 同版本前后端一起改，不保留 shim/双写；只保留代码级回滚开关 | 内部 `?gn=`、页面路径、`MPHX/`、`cf_up.php`、`filecx/`、`update/`、`install/` |
| C 直接删除 | 无消费方 | 删除，或在 `tools/` 保留一次性脚本 | `class.php`、`test.php`、`config.bak.php`、`update_forbidden_scan.sql`、重复 `sendEmail` |

**A 类清单**（新增任何兼容代码必须引用编号）：

| 编号 | 契约 | 冻结内容 | 验证方式 |
| --- | --- | --- | --- |
| A1 | 外部 API `api/api.php` | 协议、错误文案、`100/200/300` 码、`mn_vs` 校验 | 魔方模块回归 |
| A2 | 移动端 `/app/v1` | `success/code/msg/data/meta`、错误码表、Bearer | 契约快照 |
| A3 | 插件市场 `/plugins/{slug}/` | 路径、`plugin.json`、安装/启用流程 | 市场安装演练 |
| A4 | 主题契约 | `theme.json`、`mnbt_render`、主题覆盖机制 | 主题渲染快照 |
| A5 | 支付回调地址 | 各支付插件的 notify/return URL 与签名参数 | 支付回调用例 |
| A6 | 用户定时任务 | `/jk.php`、`/jk_monitor.php`、`/docker_cron.php` 路径与 HMAC 协议 | 任务调用演练 |
| A7 | 版本探测 `/xx.php` | 响应字段 `code`、`vs` | 安装器远程探测 |
| A8 | 数据与密钥 | 表名、字段、密文前缀、登录 Cookie 名 | 升级演练 + 密钥解密用例 |
| A9 | 插件公开路由 | `/shop/*`、`/site/api/*`、`/realname/api/*` 等既有路径 | 插件自身版本内验证 |

**B 类迁移原则**：同一次发布内完成“改名/移动 + 全部调用方改造 + 删除旧文件”；不写 301、不写 shim、不保留旧字段。回滚靠提交回滚，不靠兼容层。

### 4.10 文件与命名规范

| 对象 | 规则 | 示例 |
| --- | --- | --- |
| 命名空间目录 | PascalCase，与命名空间一致 | `src/Modules/Hosting/` |
| 类文件 | 一个文件一个类，文件名 = 类名 + 角色后缀 | `HostController.php`、`HostService.php`、`HostRepository.php`、`BillingMiddleware.php`、`PaymentException.php` |
| 方法命名 | camelCase，动词开头；布尔用 `is/has/can` | `createOrder()`、`isExpired()` |
| 路由 | `/v1/{scope}/{resource}`，resource 用复数 kebab-case | `/v1/admin/host-orders` |
| 视图 | snake_case | `host_detail.php` |
| 前端组件 | PascalCase；组合式函数 `useXxx` | `HostList.vue`、`useHostFilter.js` |
| 静态资源 | kebab-case | `host-card.css` |
| 迁移 SQL | `v{版本号}_{snake_case}.sql`，与 `MN_dbver` 游标一致 | `v190_rename_host_table.sql` |
| 插件 | 目录 slug 用 snake_case（市场契约）；内部类 PascalCase | `plugins/mobile_bridge/` |
| 配置键 / 环境变量 | snake_case / UPPER_SNAKE | `$conf['mail_host']` |
| 禁止 | 拼音、泛名（`list/add/set/test/tmp`）、`_new/_old/_bak`、大小写混写 | — |

**拼音文件重命名清单**（阶段 3 一次一个模块完成）：

| 现状 | 业务含义 | 目标 |
| --- | --- | --- |
| `admin/sy.php`、`user/sy.php` | 首页 | `Modules/Dashboard/Http/DashboardController.php` |
| `admin/wjxz.php` | 文件下载 | `Modules/Files/Http/DownloadController.php` |
| `user/idcdl.php` | 一键登录 | `Modules/Auth/Http/SsoController.php` |
| `user/fn.php` | 表单处理函数库 | `Modules/Provisioning/Support/FormBuilder.php` |
| `admin/api/cx.php` | 一键部署程序（`cx` = 程序） | `Modules/Program/Http/ProgramController.php` |
| `admin/api/zj.php` | 主机 | `Modules/Hosting/Http/HostController.php` |
| `admin/api/dd.php` | 订单 | `Modules/Billing/Http/OrderController.php` |
| `admin/api/gg.php` | 公告 + 系统信息 | `Modules/Announcement/*` + `src/Ops/SystemInfoController.php` |
| `user/sqlgl.php` | SQL 管理 | `Modules/Database/Http/SqlManageController.php` |
| `user/webgl.php` | 网站管理 | `Modules/Site/Http/SiteManageController.php` |
| `admin/add.php`、`admin/list.php` | 各种添加 / 列表（泛名） | 按业务拆入对应模块，不再存在 |
| `user/test.php` | 测试残留 | 删除 |

### 4.11 安装器重构

现状：`install/index.php` 697 行向导 + `install/install.api.php` 524 行逻辑 + 独立 `install/db.class.php`，无 PHP 版本与扩展校验，SQL 与配置写入散落。

目标结构：

```
install/
  index.php            # 薄入口：引导 + 步骤分发（保留 /install/ 访问路径）
  assets/              # 向导静态资源（原 index.install.css/js）
src/Installer/
  EnvironmentCheck.php # PHP >= 8.2、扩展、目录可写、Web 服务器提示
  DatabaseStep.php     # 连接测试、建库/选库、账号权限校验
  AdminStep.php        # 管理员账号与密码强度
  SiteStep.php         # 站点 URL/端口/安装目录（原 cf_up.php 内容写入 config.php）
  SchemaStep.php       # 执行 database/schema.sql + 迁移链
  FinishStep.php       # 生成 config.php、密钥、install.lock
  InstallerState.php   # 步骤状态、幂等、中断续跑
```

约束：

- 无 CLI、无 `composer install`；每步幂等，中断可续跑，重复安装被 `install.lock` 拦截。
- PHP < 8.2 或缺扩展时在首步直接给出可读结论（缺哪个、怎么装），不进入下一步。
- Schema 只从 `database/schema.sql` 读取，禁止安装器内联 SQL；后续增量走迁移链。
- 安装期数据库连接复用 `src/Database`，连接参数由 `InstallerState` 提供；删除 `install/db.class.php`。
- 安装完成自动校验：管理员登录、首页渲染、迁移游标 = 当前版本。
- 环境检测代码与更新器的升级前预检共用（同一份 `EnvironmentCheck`）。

## 5. 需求范围与优先级

| 编号 | 需求 | 优先级 | 验收标准 |
| --- | --- | --- | --- |
| R1 | 目标骨架与自动加载 | P0 | `composer.json` 声明 `php >=8.2` 并增加 `autoload.psr-4`，重新生成 `mail/vendor/composer/autoload_*.php` 入库；解压即用，无 CLI 步骤 |
| R2 | 全局访问器 | P0 | 提供配置、数据库、当前用户访问器；新代码不写 `global` |
| R3 | 结构硬规则与门禁脚本 | P0 | S1~S20 可由脚本检查并在本地执行（CI 就绪后接入） |
| R4 | 样板模块 | P0 | 分两级验证：`webhook_notify` 验钩子适配（3 文件、0 路由），`user_info` 验路由五件套（44 文件、11 路由） |
| R5 | 单入口与路由表 | P1 | `index.php` 统一分发；内部旧路径同版本切换，不保留 shim；§4.7 清单全部有对应用例 |
| R6 | 统一响应与中间件 | P1 | 鉴权、CSRF、JSON 响应、异常、日志各只有一处实现 |
| R7 | 接口按业务合并 | P1 | 30 个物理接口文件收敛进路由表，不再新增物理文件 |
| R8 | 页面搬迁与命名规范 | P1 | `admin/`、`user/` 页面按模块迁移；拼音与泛名文件清零；命名符合 §4.10 |
| R9 | 数据访问收敛 | P2 | `daddslashes` 清零；拼接 SQL 清零；`class DB` 合并为一份，安装器改用同一实现 |
| R10 | 视图与业务分离 | P2 | 视图目录无 SQL、无业务函数 |
| R11 | 关键链路行为锁定 | P1（与 R5 并行） | 支付、开通、密钥迁移三条链路具备可重复执行的回归用例 |
| R12 | 分发兼容保障 | P0 起持续 | A 类契约（§4.9）全部有回归；升级后无旧文件残留；B 类不产生兼容层 |
| R13 | API 统一响应与错误码 | P1 | 新通道包络、`Content-Type`、HTTP 状态一致；内部通道一次性切换，不做长期双写 |
| R14 | 路由表与插件路由审计 | P1 | 110 条插件路由登记，鉴权类型与包络对齐；`?gn=` 不再新增 |
| R15 | API 版本化与通道拆分 | P1 | 内部 `/v1`、外部 `/v1/open`、移动端 `/app/v1` 冻结 |
| R16 | 外部 API 兼容 | P1 | `api/api.php` 旧协议与错误文案保留，魔方模块不改代码可用 |
| R17 | API 契约文档与测试 | P2 | 100% 路由有契约文档；成功/失败分支均有契约测试 |
| R18 | 旧协议隔离与下线 | P0 起持续 | `src/Legacy/` 只承载 A 类适配，零业务、单向依赖、只减不增 |
| R19 | 更新器删除清单与升级钩子 | P0 | 包可声明删除文件并执行一次性升级脚本；升级后无残留、配置与上传目录已迁移 |
| R20 | 迁移链路径迁移 | P0 | `update/` 与 `database/migrations/` 并存一个大版本；老站与新装升级均能跑通迁移 |
| R21 | Scope 与鉴权网关 | P1 | admin/user/docker/open/mobile 五类 scope 由单处判定，路由只声明不实现；§4.7 基址由该层注入 |
| R22 | Web 访问防护与目录直连封禁 | P0 | `src/`、`database/`、`runtime/` 直连返回 403，规则随安装包与更新包下发 |
| R23 | 安装器重构 | P0 | 向导拆为 7 个步骤；PHP 8.2/扩展首步硬校验；Schema 单一来源；幂等可续跑；删除自带 DB 类 |
| R24 | PHP 8.2 基线 | P0 | 全仓 8.2 可运行、无弃用告警；安装器与升级预检拒绝低版本；测试覆盖 8.2 ~ 8.4 |
| R25 | 命名规范与重命名执行 | P0 规则 / P1 迁移 | §4.10 规则落地为门禁；拼音与泛名文件按清单清零 |
| R26 | 兼容面收敛 | P0 起持续 | A 类清单固定且全部有编号；B/C 类条目不得新增 shim 或双写 |

## 6. 分期交付

### 阶段 0：基线、安装器与分发能力（P0）

**范围**：R1、R2、R3、R4、R12、R19、R20、R22、R23、R24、R25（规则部分）、R26。

- **PHP 8.2 基线**：`composer.json` 声明 `php >=8.2`；`MPHX/common.php` 版本守卫与 7.3 分支清理；修复动态属性、`${}` 插值、`utf8_encode`、`strftime`、隐式 nullable 等弃用点；`php -l` 固定 8.2；扩展清单（pdo_mysql、mbstring、openssl、curl、zip、fileinfo、gd）。
- 建立 `src/` 目录与 PSR-4 自动加载：`composer.json` 增加 `autoload.psr-4`，重新生成并提交 `mail/vendor/composer/autoload_*.php`。
- 新增配置、数据库、当前用户三个访问器，内部读写现有全局变量。
- 落地 S1~S20 检查脚本与 PR 清单；§4.10 命名规则、A 类兼容清单进 PR 模板。
- 样板模块分两级：`webhook_notify`（3 文件、0 路由）验钩子适配；`user_info`（44 文件、11 路由）验五件套。
- **安装器重构**（§4.11）：7 步向导、PHP 8.2 与扩展首步硬校验、`database/schema.sql` 单一来源、幂等续跑、删除自带 `db.class.php`。
- **更新器能力**：删除清单 + 升级钩子（§4.8.1、§4.8.2），标记集合补 `src/Kernel/bootstrap.php`；先发布这一版，再动目录。
- **迁移链迁移**：`update/` → `database/migrations/`，引擎、更新器、安装器、打包同步改，双路径只读兜底一个大版本。
- **Web 访问防护**：下发 `src/`、`database/`、`runtime/` 的 deny 规则并加入 403 探测。

**验收**：PHP 8.2 下全新安装一次通过（含缺扩展提示）；用测试包验证删除清单与升级钩子可执行且无残留；门禁可运行并拦截违规；样板模块可独立阅读。

**回滚**：骨架、访问器、门禁为纯新增；安装器与更新器按提交回退；删除清单与升级钩子在无清单包时为空操作。

### 阶段 1：单入口与接口收敛（P1）

**范围**：R5、R6、R7、R11、R21。

- 前置：R21 scope 网关与 `base_url(scope)` 注入、SPA 基址绝对化、`captcha.php` 改走 `/v1/public/captcha`，并补齐 §4.7 用例。
- `index.php` 承担 bootstrap + dispatch，路由表登记存量接口；旧物理入口文件**同批删除**（B 类），不保留 shim。
- 鉴权、CSRF、JSON 响应、异常处理、操作日志收敛为中间件/统一入口。
- 30 个物理接口按业务合并为模块 Controller，`$egn` 分支拆为方法。
- 支付、开通、密钥迁移三条链路建立行为锁定用例（HTTP 请求/响应 + 数据库快照），并断言支付回调基址正确。

**验收**：除 A 类薄入口（`xx.php`、`jk*.php`、`docker_cron.php`）外，根目录与 `admin/`、`user/` 不再有旧的物理接口文件；同一接口的鉴权与响应只有一处实现；关键链路用例可重复执行。

**回滚**：按提交回退；开关只切换 handler 新旧，不保留旧文件与旧字段。

### 阶段 2：API 契约统一与版本化（P1）

**范围**：R13、R14、R15、R16。

- 落地响应中间件：统一包络、`Content-Type`、HTTP 状态码；内部通道同版本一次性切换，不做 `qk`/字符串 `code` 双写。
- 路由表审计：204 个 action 按业务重构为路由；110 条插件路由补充鉴权类型与包络声明。
- 通道拆分：内部 `/v1`、外部 `/v1/open`；`api/api.php` 与 `/app/v1` 作为 A1/A2 保留兼容入口；内部 SPA 默认 `index.php?_r=/v1/...`。
- 外部 API 文案冻结清单与 1.81 兼容模式回归；下单、支付、开通等写操作补幂等键。
- 契约文档由路由表生成，补齐成功与失败分支用例。

**验收**：新通道响应包络只剩 1 种；内部 0 个 `?gn=`；A1/A2 回归通过；路由文档覆盖率 100%。

**回滚**：整包回退；不通过保留旧字段实现“兼容”。

### 阶段 3：模块搬迁与重命名（P1）

**范围**：R8、R25。

顺序：低风险插件页 → 用户端页面 → 管理端页面 → 支付与开通链路。

- 按 §4.10 清单与命名规则重命名，一次一个模块、一个 commit，附迁移前后对照。
- 旧路径**直接删除**，不写 301、不写 shim；书签与外部链接只对 A 类路径负责。
- 视图从页面文件中剥离，业务函数迁入 Service。

**验收**：`admin/`、`user/` 下拼音与泛名文件清零；命名门禁通过；单模块内不再跨目录 `require`；页面渲染与迁移前一致。

**回滚**：单模块提交回退；不做路径级兼容。

### 阶段 4：清理与固化（P2）

**范围**：R9、R10、R12、R17、R18、R26。

- `daddslashes` 与拼接 SQL 清零；`class DB` 合并为一份 PDO 封装，安装器复用；重复 JS/工具函数抽公共。
- 22 个 >500 行文件按“Controller + Service + View”拆分。
- 用删除清单清空旧目录与迁移残留（`MPHX/`、`update/`、`filecx/`、`cf_up.php`、`mail.php`、`captcha.php`、`class.php` 等）。
- `src/Legacy/` 只保留 A1、A2、A9 适配；内部 `?gn=` 适配层与旧包络还原逻辑删除。
- 门禁升级为强制：S13“只减不增”、S15“删除清单完整”、S17“命名规范”、S18“无额外兼容层”必过。

**验收**：第 7 节指标全部达标；仓库无拼音/泛名文件与旧目录；Legacy 条目仅剩 A 类；结构检查为必过项。

## 7. 验收指标

| 指标 | 基线 | 阶段 0 目标 | 阶段 4 目标 | 采集方式 |
| --- | --- | --- | --- | --- |
| `global $` | 349 | 新增为 0 | 存量 < 100 | 静态扫描 |
| `daddslashes()` | 181 | 新增为 0 | 0 | 静态扫描 |
| 拼接 SQL | 49 | 新增为 0 | 0 | 静态扫描 |
| 物理接口文件 | 30 | 不新增 | 0（全部走路由；A6/A7 薄入口除外） | 目录统计 |
| `?gn=` / `$egn` 分支 | 204 | 不新增 | 0 | 静态扫描 |
| API 响应包络种类（业务代码） | 5 | 不新增 | 1（A 类通道由适配器还原） | 控制器扫描 + 适配器审计 |
| 未版本化新接口 | 允许 | 0 | 0（A 类仅保留适配） | URL 规则检查 |
| 非数值错误码接口 | 大量 | 不新增 | 0 | `code` 字段扫描 |
| 路由契约文档覆盖 | 分散 | 建立路由清单 | 100% | 路由表生成 |
| 外部 API 回归 | 无 | 建立用例 | 稳定通过 | 契约测试 |
| `src/Legacy/` 规模 | 未建立 | 建立基线 | 仅 A1/A2/A9 | 行数与 action 统计 |
| 拼音 / 泛名文件 | 17 | 不新增 | 0 | 命名白名单（§4.10） |
| >500 行 PHP 文件 | 22 | 不新增 | ≤ 5 | 行数统计 |
| 重复实现 | DB 类 3 份 / showMsg 10 份 / sendEmail 2 份 | 不新增 | 各 1 份 | 人工审计 |
| 新增接口平均改动文件数 | 待抽样（先测 3 个近期需求） | 建立基线 | 较基线下降 50% | 需求抽样（只统计新增接口涉及的代码文件） |
| 新增代码静态检查 | 无 | PHPStan 基线可运行 | 新增代码 level 5 无错误 | 本地脚本（CI 就绪后接入） |
| 关键链路回归 | 无 | 三条链路用例可执行 | 稳定重复执行 | 测试脚本 |
| 敏感目录直连 | 未防护 | 规则下发 | 0 个可直连 | 升级演练 + HTTP 403 探测 |
| 发布包删除清单覆盖 | 无 | 机制建立 | 100% 被移除文件在清单内 | 打包脚本比对 |
| §4.7 副作用清单未处理项 | 未建立 | 建立清单 | 0 | 清单逐项核对 |
| PHP 8.2 弃用告警 | 未统计 | 0（新增/修改文件） | 0 | 8.2 运行时日志扫描（S20） |
| 安装器 PHP/扩展校验 | 无 | 首步硬校验 | 100% 场景有可读提示 | 安装矩阵演练（8.2~8.4） |
| 安装器首次安装成功率 | 未知 | 建立基线 | 100%（矩阵内） | 安装演练记录 |
| 安装器独立 DB 实现 | 1 份 | 0 | 0 | 目录扫描（S19） |
| 非 A 类兼容实现 | 大量 | 0 新增 | 0 | 代码扫描 + A 类编号引用核对 |

## 8. 兼容性约束

| 约束 | 要求 |
| --- | --- |
| 部署形态 | 上传 zip + 安装向导；不得要求 CLI、`composer install`、构建步骤 |
| PHP | **最低 8.2**（安装器与升级预检硬校验）；测试覆盖 8.2 ~ 8.4；不再兼容 7.4 |
| PHP 扩展 | 必需 `pdo_mysql`、`mbstring`、`openssl`、`curl`、`zip`；验证码需 `gd`；文件与日志需 `fileinfo` |
| MySQL | 兼容 5.6 ~ 8.x；不引入依赖新版本特性的 ORM/迁移工具 |
| 安装向导 | 保留 `/install/` 路径；无 CLI；步骤幂等可续跑；Schema 唯一来源 `database/schema.sql` |
| 在线更新 | 删除只按发布包清单执行，不得删除 `runtime/upload`、`config.php` 与用户数据；升级钩子只执行包内白名单脚本 |
| 更新器包校验 | 四个标记路径任一命中即通过；根 `index.php` 保留即可；标记集合补充 `src/Kernel/bootstrap.php` |
| 生成型配置 | 原 `cf_up.php` 内容并入 `config.php` 的 `$mn_conf`，由升级钩子迁移；读取兼容只保留一个版本 |
| 定时任务入口 | `/jk.php`、`/jk_monitor.php`、`/docker_cron.php` 的路径与 HMAC 协议不变（A6）；实现迁 `src`，入口保留薄文件 |
| 上传目录 | 统一 `runtime/upload/`；存量数据由升级钩子从 `filecx/uploads/` 迁移；更新器不得删除该目录 |
| Web 访问保护 | `src/`、`database/`、`runtime/` 必须返回 403，保护规则随安装包与更新包下发 |
| 插件市场 | `/plugins/{slug}/` 路径与 `plugin.json` 契约不变（A3） |
| 主题契约 | `theme.json`、`mnbt_render`、主题覆盖机制不变（A4） |
| URL 兼容 | 只保障 A 类路径（A3~A7、A9）；B 类旧路径同版本删除，不承诺兼容 |
| 内部接口 | `?gn=` 与旧字段（`qk`、字符串 `code`）不做跨版本兼容，前后端同版本切换 |
| 外部 API | `api/api.php` 协议与错误文案冻结；魔方模块无需改代码（A1） |
| 移动端 | `/app/v1` 契约冻结，只加字段不删字段（A2） |
| 插件路由 | 110 条既有插件路由保留（A9）；新接口只进 `/v1/ext/*` |
| 会话与安全 | CSRF、密钥加密格式、登录态 Cookie 行为不变（A8） |

## 9. 风险与对策

| 风险 | 影响 | 对策 |
| --- | --- | --- |
| 隐式 include 顺序被打破 | 运行期报错、行为漂移 | 迁移前先加行为用例；同模块内一次改完，不跨批混改 |
| 插件直接读写全局变量 | 新访问器与旧代码不一致 | 访问器双向读写 `$GLOBALS`，迁移期不做数据副本 |
| 一次性删除旧入口 | 遗漏调用点导致 404/白屏 | 全仓引用扫描 + 每模块迁移前后对照 + 关键链路用例 |
| 第三方主题/插件兼容 | 生态破坏 | A3/A4/A9 契约冻结，只加能力不改签名 |
| 无降级窗口的切换 | 线上回归面集中 | 按模块提交、按通道发布；回滚靠整包回退而非兼容层 |
| 静态分析在旧代码上噪音大 | 门禁失效 | 仅对 `src/` 与新增/修改文件生效，存量按模块逐步纳入 |
| 主机 PHP < 8.2 | 无法安装或升级 | 安装器/更新器首步硬校验 + 发版说明 + 升级前预检 |
| PHP 8.2 弃用点遗漏 | 运行期告警或 500 | S20 扫描 + 8.2 运行日志归零 + 8.2/8.3/8.4 测试 |
| 安装器重构导致首装失败 | 新站无法部署 | 安装矩阵演练（8.2~8.4 × MySQL 5.7/8.0 × 根目录/子目录）+ 幂等续跑 |
| 升级钩子执行任意代码 | 供应链风险 | 只执行包内白名单脚本；沿用现有域名/zip 校验；钩子文件进清单 |
| 关键链路用例不稳定 | 不敢重构 | 用例基于固定数据快照与外部接口打桩，先覆盖失败分支 |
| 修改响应包络导致前端白屏 | 页面不可用 | 前后端同版本切换 + 关键页面用例；内部不保留双写 |
| 外部模块按错误文案分支 | 对接中断 | 文案冻结清单 + 1.81 兼容模式回归（A1） |
| 204 个 action 一次迁移回归面过大 | 缺陷集中爆发 | 按业务分批，每批附回归清单；开关只控 handler |
| 插件自定义前缀难以统一 | 契约继续分裂 | 新接口只进 `/v1/ext/*`；旧路由按 A9 保留到插件大版本 |
| 旧更新器没有删除能力 | 旧目录与旧文件永久残留 | 双步升级：先发带删除清单与升级钩子的版本，再发结构版；升级演练检查残留 |
| 目录迁移后旧文件残留 | 双份代码、blame 混乱 | 删除清单 + 升级演练残留检查（S15） |
| 迁移链路径变更漏改一处 | 升级不执行 SQL，库结构与代码不一致 | `update/` 与 `database/migrations/` 双路径扫描并存一个大版本，发布前跑迁移回归 |
| 敏感目录可直连 | 源码与表结构泄露 | S14 + 403 探测纳入发布门禁 |
| 入口收敛后基址算错 | 支付回调、跳转地址错误 | 先注入 scope 基址并加断言语例（§4.7），再动入口 |

## 10. 兼容与回归方案

### 10.1 原则

| 原则 | 含义 |
| --- | --- |
| 只兼容有外部消费方 | 按 §4.9 分 A/B/C；B 类同版本切换，C 类直接删除 |
| 同包同版本切换 | SPA 与后端同包发布，内部接口不保留长期双写，只保留 handler 开关用于回滚 |
| A 类冻结 | A1~A9 只加不改；任何改动必须有契约用例与冻结清单 |
| 客户端先行（仅 A 类） | 消费方是外部客户端时才需要先升客户端；内部通道不适用 |
| 按接口分级 | 只读 → 普通写 → 资金/开通，逐批切换，每批有回归门禁 |
| 可开关、可影子 | 开关只切换 handler，不产生兼容层；只读接口支持影子比对 |
| 副作用可枚举 | 任何入口或目录变更先按 §4.7 列清单，逐项给出改动、用例与回滚方式（S16） |

### 10.2 兼容矩阵（仅 A 类）

| 编号 | 契约 | 消费方 | 冻结内容 | 兼容策略 | 下线条件 |
| --- | --- | --- | --- | --- | --- |
| A1 | `api/api.php` | 魔方模块 `mf_modules/servers/*` | 错误文案、`code` 取值、参数名、`100/200/300`、`mn_vs` | 行为与文案冻结，只加字段 | 不删除 |
| A2 | `/app/v1` | APP | `success/code/msg/data/meta`、错误码表 | 只加字段，`meta` 只扩不缩 | 插件大版本且旧版本停用 |
| A3 | `/plugins/{slug}/` | 插件市场与已装插件 | 路径、`plugin.json`、启用流程 | 路径与契约不变 | 市场规范大版本 |
| A4 | 主题 | 第三方主题 | `theme.json`、`mnbt_render`、覆盖机制 | 只加能力不改签名 | 主题引擎大版本 |
| A5 | 支付回调 | 支付网关、支付插件 | notify/return URL、签名参数 | URL 与参数不变 | 支付插件大版本 |
| A6 | 定时任务 | 用户宝塔计划任务 | `/jk.php`、`/jk_monitor.php`、`/docker_cron.php` 路径与 HMAC | 路径与协议不变 | 不删除 |
| A7 | `/xx.php` | 外部安装器 | 响应字段 `code`、`vs` | 字段不变 | 不删除 |
| A8 | 数据与密钥 | 数据库、备份、登录态 | 表名、字段、密文前缀、Cookie 名 | 不改格式；必要变更走迁移 + 回滚 SQL | 不适用 |
| A9 | 插件公开路由 | 插件自身前端/主题 | `/shop/*`、`/site/api/*`、`/realname/api/*` 等既有路径 | 旧路径保留，新能力只进 `/v1/ext/*` | 插件大版本 |

B 类（内部 `?gn=`、页面路径、`MPHX/`、`cf_up.php`、`filecx/`、`update/`、`install/`）不在兼容矩阵内：同一次发布内改完调用方并删除旧实现，回滚靠提交回退。

### 10.3 响应与通道细则

1. **先分类再改**：为 204 个 action 打标签——A `qk` 包络、B `success` 包络、C 文本 `code`、D 裸数据（`{total,rows}`、`{ip,dk}`）、E 纯文本。分类用于重构时识别调用方，不再用于长期形状还原。
2. **A1 固定 HTTP 200 与字符串 `code`**：魔方模块按文案与码值分支，切换期不改。
3. **内部通道一次性切换**：`templates/tdesign/spa/src/shared/api/http.js` 的 `parseResult()` 用 `data.code || data.msg` 作为提示文案；同版本把解析器与后端一起改，避免把数值码弹给用户。
4. **新通道统一数值 `code` + 语义 HTTP 状态码**；`data` 无内容为 `null`，校验错误放 `data.errors`。
5. **A 类通道保留原形状**（示例为 A1）：

```json
{
  "code": 200,
  "msg": "ok",
  "data": {}
}
```

6. **Content-Type**：A1 维持原响应头；新通道固定 `application/json; charset=UTF-8`。
7. **鉴权与 CSRF 不变**：Cookie 名、加密方式、`SameSite`、CSRF 校验位置保持原样（A8）；新路由必须复用同一套校验。
8. **插件分发顺序不变**：路由分发前先尝试 `mnbt_plugin_dispatch_ajax()`/`mnbt_plugin_dispatch_route()`，再进入核心路由，否则插件 AJAX 会被核心同名 action 抢走。

### 10.4 回归网

回归网分五层，先能跑，再求全：

| 层级 | 内容 | 作用 | 频率 |
| --- | --- | --- | --- |
| L0 静态 | `php -l`（PHP 8.2）、PHPStan（仅 `src/`）、结构门禁 S1~S20 | 语法、版本与结构不退化 | 每次提交 |
| L1 契约快照 | 每个 action 录制请求/响应，回放比对 | 行为锁定（golden master） | 合并前 |
| L2 数据断言 | 写操作前后数据库快照对比 | 防止“返回成功但没写库/写错表” | 合并前 |
| L3 外部打桩 | 宝塔 API、魔方 API、支付网关 | 让回归可重复、不依赖真实节点 | 合并前 |
| L4 手工清单 | 真实面板、真实支付、文件上传、浏览器 UI | 覆盖无法自动化的路径 | 发布前 |

**用例格式**（存放在 `tests/contract/cases/`，响应存 `tests/contract/expected/`）：

```json
{
  "id": "admin.order.create.ok",
  "channel": "internal",
  "request": {
    "method": "POST",
    "path": "/v1/admin/orders",
    "json": { "plan_id": 1 },
    "cookie": "admin_token"
  },
  "expect": {
    "http": 201,
    "shape": "success",
    "fields": { "success": true, "code": 0 },
    "dbDelta": { "MN_dd": 1 }
  },
  "normalize": ["meta.ts", "meta.request_id", "data.out_trade_no"]
}
```

**归一化规则**（否则快照天天变）：时间戳、随机 token、自增 ID、临时文件名、绝对路径、数组顺序、浮点精度、错误堆栈行号。归一化脚本与用例放在一起，评审时必须能看到“为什么忽略这个字段”。

**覆盖优先级**：

| 级别 | 范围 | 要求 |
| --- | --- | --- |
| P0 | 登录（admin/user/docker）、CSRF 拒绝、余额充值/扣减、支付宝/易支付回调、下单与开通、续费、密钥解密与迁移 | 100% 用例覆盖，含失败分支 |
| P1 | 节点、主机、订单、日志、监控等只读接口 | 形状与关键字段断言 |
| P2 | 文件管理、站点创建/删除、数据库备份/恢复 | 使用假文件系统或打桩，断言副作用 |
| P3 | 仪表盘、统计类 | 只断言结构，不断言数值 |

**数据库策略**：项目存在 MyISAM 表（如 `MN_plugin`），**不能依赖事务回滚**；每个用例组执行前用快照重置数据库，执行后对比关键表行数与关键列。

**录制方式**：在测试环境加一个只记录、不改行为的中间件，把真实请求/响应（脱敏后）落盘生成初始用例；不要手写 204 个 action 的期望值。

### 10.5 切换流程

执行顺序：

1. 录制基线：采集 204 个 action 的代表性请求/响应，完成形状分类（用于识别调用方，不用于长期兼容）。
2. 建回归网：P0 用例先跑通，再补 P1/P2。
3. 同版本切换：一次发布内完成前端解析器、后端包络、路由与旧文件删除；不跨版本双写。
4. 影子比对：切换前最后一版，只读接口在同一请求中双跑新旧处理器，返回旧结果并记录差异；差异率超阈值即停止推进。
5. 分批切换：只读 → 普通写 → 资金与开通；每批一个提交，附回归清单。
6. 收口：删除 handler 开关与旧实现，仓库中不再存在旧路径。

**开关设计**：只在切换窗口内使用 `action → handler(new|legacy)` 与 `shadow(true|false)` 两张映射，默认 `new`；窗口结束后删除映射与旧 handler，开关不长期存在。

**影子限制**：只用于只读接口。写操作、支付回调、开通动作只在测试环境双跑，避免重复扣款或重复开通。

### 10.6 发布门禁与升级演练

| 门禁 | 内容 | 不通过的处理 |
| --- | --- | --- |
| 提交门禁 | PHP 8.2 `php -l`、结构门禁 S1~S20、该模块冒烟 | 阻止提交 |
| 合并门禁 | 受影响模块的契约用例 + DB 断言 + 命名检查 | 阻止合并 |
| 发布门禁 | 全量 P0/P1 用例 + 升级演练 + 安装矩阵 + 403 探测 + 删除清单核对 | 阻止发版 |

**升级演练步骤**（每次发布前必做）：

1. 用旧版本（V1.89）安装并造数：管理员、用户、节点、套餐、订单、插件配置。
2. 上传新包覆盖，运行在线更新器。
3. 校验配置与数据：`config.php` 未被覆盖，`cf_up.php` 已并入并删除，密钥可解密，插件仍启用，主题正常渲染，`runtime/upload` 未被删除。
4. 校验删除清单：`MPHX/`、`update/`、`filecx/`、根 `mail.php`、`class.php`、`captcha.php` 等旧文件均不存在；非清单文件未被误删。
5. 校验直连防护：`/src/`、`/database/migrations/`、`/runtime/` 均返回 403。
6. 校验 A6 定时任务：`/jk.php`、`/jk_monitor.php`、`/docker_cron.php` 可访问且 HMAC 校验通过。
7. 校验迁移链：从旧游标继续执行到目标版本，不重复执行已应用迁移；`MN_dbver` 游标与代码版本一致。
8. 校验 PHP 版本矩阵：8.2、8.3、8.4 各跑一遍首页、登录、下单、支付回调。
9. 回放 P0 用例与手工清单。

### 10.7 兼容与回归指标

| 指标 | 目标 |
| --- | --- |
| A 类契约用例覆盖（A1~A9） | 100%，含失败分支 |
| 写路径数据库断言覆盖 | 100% |
| 只读接口影子差异率 | < 0.1%，且无未解释差异 |
| 迁移批次逃逸缺陷（资金/开通） | 0 |
| 用例抖动率 | < 2% |
| 内部旧通道调用占比 | 切换版本发布后为 0（不跨版本保留） |
| 旧文件残留 | 0（删除清单覆盖 100%） |
| 安装矩阵通过率 | 100%（PHP 8.2~8.4 × MySQL 5.7/8.0 × 根目录/子目录） |
| 套件运行时长 | L1 提交级、L2 合并级、L3 发布级分层 |

### 10.8 回滚策略

- 每次提交只包含一个模块/一个接口的迁移，回滚粒度为该提交或整包。
- 阶段 1 起不保留 shim：回滚通过回退提交恢复旧文件，不依赖线上兼容层。
- handler 开关只用于切换窗口内的灰度，窗口结束即删除；它不是长期兼容机制。
- A 类契约不可回滚，必须保持兼容（A1~A9）。
- 数据层变更走 `database/migrations/` 并提供回滚 SQL；升级钩子执行前自动备份。
- 安装器、更新器、迁移链的改动按发布包整体回退。

## 11. 待决问题

| 编号 | 问题 | 状态与结论 |
| --- | --- | --- |
| Q1 | `docker/` 有独立认证与 scope，是否与 `admin`/`user` 合并进同一套 Modules | 未决：默认由 R21 统一为 scope（admin/user/docker/open/mobile），模块按业务划分而非按端划分 |
| Q2 | `bt_plugins/`（Python 连接器）是否迁入 `integrations/` | 未决：`mf_modules` 直接迁；`bt_plugins` 先评估节点部署路径，未评估完不迁 |
| Q3 | `imsetes/` 是否重命名为 `assets/` | 已决：改名，服务器加 `/imsetes/* → /assets/*` 永久重写（第三方主题兜底） |
| Q4 | 插件内部是否启用 PSR-4 | 已决：启用；`bootstrap.php` 保留为插件入口（A3 的一部分） |
| Q5 | 关键链路回归采用 HTTP 录制还是手工回归清单 | 已决：以 HTTP 录制为主，L4 手工清单补无法自动化的路径 |
| Q6 | 是否保留 `ops/` 目录 | 已决：不建；A6 三个路径保留薄入口，其余运维能力进 `/v1/ops` |
| Q7 | 内部 API 是否长期保留 `?gn=` 兼容层 | 已决：彻底 REST 化，不保留 |
| Q8 | 外部 API 是否统一到 `/v1/open` | 已决：`api/api.php` 作为 A1 永久保留，新能力只进 `/v1/open` |
| Q9 | 插件公开 API 由内核统一前缀托管还是插件自管 | 已决（2026-12-15）：由内核统一前缀托管；新插件公开接口只允许使用 `/v1/ext/{plugin}/{resource}`（scope=`ext`），经内核路由表与 ScopeGateway 鉴权；既有插件路由按 A9 冻结，本阶段不迁移 |
| Q10 | 错误码是否保留字符串兼容 | 已决：新通道数值；A1 按冻结清单保留原码值 |
| Q11 | `cf_up.php` 是否迁入 `runtime/` | 已决：并入 `config.php`，升级钩子迁移后删除 |
| Q12 | 样板模块是否两级 | 已决：`webhook_notify` 验钩子 + `user_info` 验路由 |
| Q13 | PHP 支持上限 | 已决：最低 8.2，测试覆盖到 8.4，不承诺 8.5+ |

未决项只剩 Q1、Q2，均不阻塞阶段 0。目标树与兼容矩阵按已决结论写实，不再标注“暂定”。

**Q9 决策（2026-12-15）**：新插件公开接口统一由内核托管，前缀为 `/v1/ext/{plugin}/{resource}`，scope 为 `ext`，路由只声明、鉴权由 ScopeGateway 统一执行；`/v1/ext/*` 是新插件公开 API 的唯一前缀，不得再新增自定义前缀或 `/v1` 下其它前缀。既有插件路由登记（`mnbt_register_route` 110 条、`mnbt_register_ajax` 71 条，A9）保持冻结，仍由插件引擎按原语义执行，本阶段不迁移、不改写；影响范围为插件公开 API 约定、路由审计（`tools/audit-routes.php`）、ScopeGateway 与后续 `docs/api` 契约文档生成，`ext` scope 的内核支持随后续任务落地。

## 12. 附录：抽样证据

| 现象 | 位置 |
| --- | --- |
| 全局初始化与 include 链 | `MPHX/common.php` |
| 物理文件内中途 include | `admin/api/cx.php:220` |
| 页面文件内含业务函数 | `admin/sy.php:7` |
| 重复 DB 类 | `MPHX/db.class.php`、`install/db.class.php` |
| 重复前端提示函数 | 各插件 `views/*.php` 中共 10 处 `showMsg` |
| 最大单文件 | `plugins/zjmfmanager_reserve/lib/upstream.php`（1,996 行） |
| 插件注册与钩子 | `MPHX/plugin.php` |
| 主题渲染与覆盖 | `MPHX/theme.php:346` |
| API 物理分发器 | `admin/ajax.php:11`、`user/ajax.php:28`、`api/api.php:7` |
| 旧响应包络助手 | `MPHX/function.php:617` |
| 统一 Response 类 | `MPHX/Response.php:4`（直接调用仅 2 处） |
| 插件自定义包络 | `official_site/lib/site.php:27`、`mobile_bridge/lib/envelope.php:37` |
| 裸 JSON 退出 | `user/ajax.php:11` |
| 更新器硬编码包校验路径 | `MPHX/github_updater.php:874`（`MPHX/function.php`、`admin/ajax.php`、`index.php`、`cf_up.php`） |
| 更新器只覆盖不删除 | `MPHX/github_updater.php:896` 逐条目解压，无删除清单 |
| 生成型配置读写点 | `MPHX/github_updater.php:137`、`admin/api/repair.php:53`、`admin/index.php:5`、`install/install.api.php:5` |
| WAF 定时任务白名单 | `MPHX/360safe/360webscan.php:146` |
| SPA 相对基址 | `templates/tdesign/admin/_spa_boot.php:19-20` |
| 支付回调基址依赖 | `MPHX/common.php:60-62`、`user/pay.php:44`（共 42 处引用） |
| 迁移链引擎 | `MPHX/migrations.php`（`MN_dbver` 游标，扫描 `update/update_v*.sql`） |
| 安装器胖实现 | `install/index.php`（697 行）、`install/install.api.php`（524 行）、`install/db.class.php` |
| 重复邮件实现 | 根 `mail.php`、`admin/mail.php` 各一份 `sendEmail` |
| 拼音 action 分布 | `admin/api/cx.php`（`cxtj`/`cxxgjl`/`cxsc`/`listbs`/`cxdc`）、`zj.php`（`addzj`/`listzj`）、`dd.php`（`listdd`）、`gg.php`（`gglist`） |
| 8.2 弃用点 | `MPHX/common.php` 的 `PHP_VERSION_ID >= 70300` 分支、动态属性与 `${}` 插值待扫描 |
| 包校验实际语义 | `MPHX/github_updater.php:876-880`：四个标记路径任一命中即返回 true（非“必须全部存在”） |

## 13. 修订记录

| 版本 | 日期 | 变更 |
| --- | --- | --- |
| v0.1 | 2026-12-11 | 初稿：现状度量、四层目标结构、API 契约、分期交付与回归网 |
| v0.2 | 2026-12-11 | 评审修订：① 新增更新器删除清单与包校验兼容（§4.8、R19、S15），明确双步升级顺序；② 新增迁移链路径迁移方案（§4.8、R20）；③ 新增 Web 直连防护 S14、R22 与 403 探测；④ 新增入口收敛副作用清单 §4.7 与 S16；⑤ 新增 R21 scope 与鉴权网关；⑥ 修正 `Content-Type` 冲突（§4.6.3）；⑦ 目标树标注暂定项并补 `docs/`、`tools/`、根目录遗留文件处置；⑧ 统一上传路径为 `runtime/upload/`；⑨ `install/` 排除出 R9；⑩ 样板模块改为两级验证；⑪ 指标与门禁口径改为可在本地执行 |
| v0.3 | 2026-12-11 | 规范优先修订：① 兼容分级 A/B/C（§4.9），删除无外部消费方的长期 shim 与双写；② 新增命名规范 §4.10 与拼音文件重命名清单；③ 新增安装器重构 §4.11 与 R23；④ PHP 基线提升到 8.2（R24、S20、§8）；⑤ 新增升级钩子脚本与删除清单（§4.8.1、§4.8.2）；⑥ 更正更新器包校验为“任一命中”，取消为校验保留旧目录 shim；⑦ `cf_up.php` 并入 `config.php`、`imsetes` 改名 `assets`、不新建 `ops/`；⑧ 内部通道改为一次性切换，取消跨版本双写；⑨ 重写分期与指标（安装矩阵、旧文件残留、非 A 类兼容实现）；⑩ 待决问题收敛为 Q1/Q2/Q9 |
| v0.4 | 2026-12-15 | 记录 Q9 决策：新插件公开 API 统一由内核托管于 `/v1/ext/{plugin}/{resource}`（scope=`ext`），A9 既有插件路由冻结、本阶段不迁移；未决项收敛为 Q1/Q2 |
