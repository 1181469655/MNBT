# API 契约基线（P2-0）

本目录存放路由清单基线、A1/A2/A9 冻结用例与 P0 核心链路 HTTP 用例，供重构期间回归比对。
用例执行器为 `tools/run-contracts.php`，路由/基线生成器为 `tools/route-inventory.php`。

## 目录结构

- `normalize.php`：纯函数归一化工具（按路径数组归一易变字段，另含时间戳/id/token/绝对路径助手）
- `routes-core-baseline.json`：核心路由清单基线（由 `php tools/route-inventory.php --write` 生成，来源 `Router::routes(null)`）
- `plugin-routes-baseline.json`：插件静态注册基线（`mnbt_register_route()` / `mnbt_register_ajax()`，含 count 与逐条参数）
- `cases/*.json`：
  - `a1_api_freeze.json`：A1 `api/api.php` 冻结检查（8 个 gn 入口、码值/文案、兼容模式、`mn_vs` 检查）及 HTTP 用例
  - `a2_app_v1.json`：A2 `/app/v1` 包络冻结检查（`success/code/msg/redirect/data/meta`、`meta.api=app/v1`）及配对失败分支
  - `a9_plugin_routes.json`：插件路由基线存在性/计数范围、`mobile_bridge` 路由、核心基线关键路由
  - `p0_core_flows.json`：admin/user 登录、CSRF 拒绝、`/v1/user/pay`、`/v1/admin/hosts`、`/api/docker.php?gn=kt`

## 运行

```bash
# 生成/刷新基线（需要 PHP >= 8.2 与项目依赖）
php tools/route-inventory.php
php tools/route-inventory.php --write

# 运行全部契约用例（无环境配置时静态用例 PASS，HTTP 用例明确 SKIP）
php tools/run-contracts.php

# 只跑某个用例/文件（按 id 或文件名子串匹配）
php tools/run-contracts.php --only=a1_api

# 指定站点地址（也可用环境变量 MNBT_BASE_URL）
php tools/run-contracts.php --base=http://127.0.0.1:8080
```

退出码：存在 FAIL 返回 1，否则 0（PASS/SKIP 不视为失败）。

## 用例字段

用例文件为 JSON 数组（也支持单个对象或 `{"cases":[...]}`），每个用例：

```json
{
  "id": "p0-core-csrf-reject",
  "channel": "internal",
  "note": "说明与前置条件",
  "requires": ["ENV_NAME"],
  "static_checks": [
    {"file": "api/api.php", "contains": ["..."], "not_contains": ["..."], "regex": ["/.../"]},
    {"file": "tests/contract/plugin-routes-baseline.json", "json_checks": [
      {"path": "count.register_route", "min": 100, "max": 130},
      {"path": "register_route", "where": {"plugin": "mobile_bridge"}, "min": 1}
    ]}
  ],
  "request": {
    "method": "POST",
    "path": "/v1/admin/session",
    "form": {"user": "${MNBT_ADMIN_USER}"},
    "json": {},
    "headers": {"X-CSRF-Token": "${MNBT_ADMIN_CSRF}"},
    "cookie": "PHPSESSID=...; MNBT_CSRF_TOKEN=..."
  },
  "expect": {
    "http": 403,
    "shape": "success",
    "fields": {"success": false, "code": 1100},
    "headers": {"Content-Type": "application/json"},
    "body_contains": ["..."],
    "body_not_contains": ["..."],
    "dbDelta": {"MN_zj": 1}
  },
  "normalize": ["meta.ts", "meta.request_id"]
}
```

- `shape`：`success`/`envelope`/`error`（success/code/msg/data/meta）、`a1`（success/code/msg）、
  `a2`（success/code/msg/redirect/data/meta）、`legacy`（success/code/msg/redirect），也可直接给字段数组。
- `fields`：递归子集断言；支持 `"data.id"` 点号路径；先按 `normalize` 路径替换为 `<normalized>` 再断言。
- `static_checks`：离线检查文件存在、`contains`/`not_contains`/`regex`；`json_checks` 支持 `path`、`where` 过滤、`equals`/`min`/`max`。
- `request` 字符串中可使用 `${ENV_NAME}` 占位符；任一占位符/`requires` 缺失即 SKIP。

## 环境变量与 SKIP 语义

- HTTP 用例：未配置 `--base` 且无 `MNBT_BASE_URL`，或 PHP 缺少 curl 扩展时 SKIP；站点不可达也 SKIP（不伪造 PASS）。
- `dbDelta`：缺少 `MNBT_DB_HOST` / `MNBT_DB_NAME`（或 mysqli 扩展）时 SKIP。
- 常用环境变量：
  - 通用：`MNBT_BASE_URL`
  - 数据库：`MNBT_DB_HOST`、`MNBT_DB_PORT`、`MNBT_DB_USER`、`MNBT_DB_PASS`、`MNBT_DB_NAME`
  - A1：`MNBT_API_KEY`、`MNBT_API_BH`、`MNBT_API_KEYE`、`MNBT_API_USER`
  - 登录/会话：`MNBT_ADMIN_USER`、`MNBT_ADMIN_PASS`、`MNBT_USER_USERNAME`、`MNBT_USER_PASS`；
    登录前会话用 `MNBT_ADMIN_LOGIN_COOKIE`/`MNBT_ADMIN_CSRF`、`MNBT_USER_LOGIN_COOKIE`/`MNBT_USER_CSRF`；
    已登录会话用 `MNBT_ADMIN_SESSION_COOKIE`/`MNBT_ADMIN_SESSION_CSRF`、`MNBT_USER_SESSION_COOKIE`/`MNBT_USER_SESSION_CSRF`
  - 主机开通：`MNBT_BT_NODE_ID`、`MNBT_NEW_HOST_USER`、`MNBT_NEW_HOST_PASS`
  - 用户支付下单：`MNBT_PAY_TYPE`、`MNBT_PAY_PROGRAM_ID`
  - Docker 开通：`MNBT_DOCKER_NODE_ID`、`MNBT_DOCKER_KEYE`、`MNBT_DOCKER_USER`、`MNBT_DOCKER_PASS`

## 约定与注意

- 阶段 1 的 `/v1` 登录、主机开通等旧接口仍返回 `legacy` 形状（`success/code/msg/redirect`，code 可为中文文案）；
  A1 `/api/api.php` 与 Docker 外部 API 固定返回 `a1` 形状；`/app/v1` 返回 `a2` 形状；新通道统一 `success` 形状。
- 写操作 HTTP 用例（主机开通、Docker 开通）会对真实环境产生数据变更，需在可重置的测试库/节点上运行。
- 登录正例假设测试站未开启登录验证码；若开启，需按当前接口补充 `captchaVerification`（内置）或 `captchaToken`（插件）字段。
- 静态用例不依赖站点与数据库，可在任意开发机离线运行；HTTP 用例在未配置环境时只输出 SKIP。
