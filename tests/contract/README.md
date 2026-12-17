# API 契约基线（P2-0）

本目录存放路由清单基线、A1/A2/A9 冻结用例与 P0 核心链路 HTTP 用例，供重构期间回归比对。
用例执行器为 `tools/run-contracts.php`，路由/基线生成器为 `tools/route-inventory.php`。
API 文档生成器为 `tools/gen-api-docs.php`：由 `Router::routes(null)` 生成 `docs/api/generated/overview.md` 与 `docs/api/generated/routes.md`，`--check` 只校验不写文件（文档与路由表一致且 `method+path` 100% 覆盖，缺路由/多路由/内容漂移均非 0 退出），供覆盖率门禁与 CI 使用。
阶段 2 P2-6 起：SPA 只消费统一包络（`http.js` 的 `parseResult` 仅解析 `{success,code,msg,data,meta}`，并保留 `response=text` 原生文本通道）；A9 插件页内 AJAX 由 iframe 内直接消费，不经过 SPA 解析层。结构门禁 `tools/check-structure.php`（S1~S24）同时覆盖旧响应助手/旧 gn/字符串码值残留、核心路由审计（复用 `RouteAuditCore`）、API 文档 100% 覆盖校验（复用 `ApiDocRenderer::checkDocs`）、幂等/开放通道关键文件与全新安装 schema 同步、A1 入口边界。

## 目录结构

- `normalize.php`：纯函数归一化工具（按路径数组归一易变字段，另含时间戳/id/token/绝对路径助手）
- `routes-core-baseline.json`：核心路由清单基线（由 `php tools/route-inventory.php --write` 生成，来源 `Router::routes(null)`）
- `plugin-routes-baseline.json`：插件静态注册基线（`mnbt_register_route()` / `mnbt_register_ajax()`，含 count 与逐条参数）
- `cases/*.json`：
  - `a1_api_freeze.json`：A1 `api/api.php` 冻结检查（固定 1.81 的 8 个 gn 动作、码值/文案、`mn_vs` 检查、业务映射到 `HostProvisionService`、未混入 1.84 动作/统一包络）及 HTTP 用例
  - `a2_app_v1.json`：A2 `/app/v1` 包络冻结检查（`success/code/msg/redirect/data/meta`、`meta.api=app/v1`、不引用内核包络类）及配对失败分支
  - `a9_plugin_routes.json`：插件路由基线固定计数（110/71）与 `/v1` 前缀禁令、`mobile_bridge` 路由、核心基线关键路由、A1/A2 冻结入口静态检查
  - `p0_core_flows.json`：admin/user 登录、CSRF 拒绝、`/v1/user/pay`、`/v1/admin/hosts`（内部 `/v1` 已按 P2-2 统一包络断言；1.84 Docker 外部用例已移除）
  - `p2_4_open_channel.json`：`/v1/open/ping` 签名鉴权静态检查与无头 1000/401、缺头、错误签名/过期时间戳 1100/403、正确签名成功（环境缺失 SKIP）
  - `p2_4_idempotency.json`：写操作幂等键静态检查与非法键 2000/400、同 `X-Request-Id` 首跑/重放、同键不同参数 3100/409 冲突（需数据库与 v190 迁移，缺失 SKIP）
  - `p3_open_docker.json`：Docker `/v1/open/docker/*`（D1–D13）静态检查（路由、密钥绑定节点、旧字段禁令、状态机/脱敏、`MN_open_key` schema/repair/v190 迁移同步）与 HTTP 用例（无签名 1000/401、坏签名/过期时间戳/节点不一致 1100/403、账号校验 2000/400、不存在 3000/404、签名验证正例；签名类用例需现算环境变量，缺失 SKIP）
  - `p3_open_hosts.json`：Host `/v1/open/hosts/*`（H1–H11）静态检查（路由、channel=host 与 `MN_bt.btdh` 节点绑定、旧字段禁令、统一包络/错误码映射、与 A1 共用 `HostProvisionService`、脱敏）与 HTTP 用例（无签名 1000/401、坏签名/过期时间戳/节点不一致 1100/403、username 校验 2000/400、不存在 3000/404、连接验证正例与幂等重放；签名类用例需现算环境变量，缺失 SKIP）
  - `p3_open_keys.json`：后台开放密钥管理（K1–K5）静态检查（5 条 admin 路由与幂等元数据、列表不返回 secret/secret_cipher、创建与轮换仅返回一次性明文并加密存储、模块路由注册与 `MN_open_key` schema/repair/迁移同步）及未登录列表 1000/401 用例

## 运行

```bash
# 结构门禁（含 S21~S24 路由元数据/文档覆盖/旧兼容残留/关键文件检查）与路由审计
php tools/check-structure.php
php tools/audit-routes.php

# 生成/刷新基线（需要 PHP >= 8.2 与项目依赖）
php tools/route-inventory.php
php tools/route-inventory.php --write

# 生成/校验 API 参考文档（--check 不写文件，不一致非 0 退出）
php tools/gen-api-docs.php
php tools/gen-api-docs.php --check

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

## `/v1/open` 通道签名鉴权（P2-4 / R15）

开放 API 前缀 `/v1/open/*`（scope=`open`），新插件公开接口按 Q9 使用 `/v1/ext/{plugin}/{resource}`（scope=`ext`，仅路径映射，内核鉴权随后续任务落地）。open 鉴权由 `ScopeGateway` → `OpenAuth` 统一执行，失败输出统一 JSON 包络：缺少认证头 `code=1000`（HTTP 401），密钥/时间戳/签名/未配置密钥等失败 `code=1100`（HTTP 403）。

请求头：

- `X-MNBT-Key`：密钥标识
- `X-MNBT-Timestamp`：Unix 秒，允许与服务器时间偏差 ±300 秒
- `X-MNBT-Signature`：十六进制小写 HMAC-SHA256，签名串为 `"$method\n$path\n$timestamp\n$rawBody"`，其中 `$method` 大写、`$path` 为规范化路径（不含查询串与站点子目录前缀）、`$rawBody` 为原始请求体：

```bash
ts=$(date +%s)
sig=$(printf 'GET\n/v1/open/ping\n%s\n' "$ts" | openssl dgst -sha256 -hmac "$MNBT_OPEN_TEST_SECRET" -r | cut -d' ' -f1)
curl -H "X-MNBT-Key: $MNBT_OPEN_TEST_KEY" -H "X-MNBT-Timestamp: $ts" -H "X-MNBT-Signature: $sig" http://127.0.0.1:8080/v1/open/ping
```

密钥配置（禁止硬编码）：

- 环境变量 `MNBT_OPEN_KEYS`：JSON 对象，`{"{key}":"{secret}",...}` 或结构化条目 `{"{key}":{"secret":"...","channel":"docker","node_ref":"1","status":1}}`
- 或站点 `config.php` 中的 `$config['open_keys'] = ['{key}' => '{secret}']` / 结构化条目
- 或数据库表 `MN_open_key`（`secret_cipher` 由 `mnbt_secret_encrypt()` 加密；随包 schema/repair 建表，在线升级走迁移 `database/migrations/v190_idempotency_keys.sql`（1.90 未发版期间增量合并）），同 key_id 以环境变量/配置优先
- 两处都未配置有效密钥时 fail-closed，所有 open 请求一律拒绝（1100）

## `/v1/open/docker/*` 开放通道（V1 Docker 切片）

Docker 外部接口只保留 `/v1/open/docker/*`（D1–D13），不再提供 `api/docker.php` 兼容入口，也不接收 `mn_bh`/`mn_key`/`mn_keye`/`mn_vs` 字段。节点由密钥绑定信息决定：

- 密钥必须配置 `channel=docker` 且 `node_ref` 为启用的 `MN_docker_node.id`；未绑定/通道不符/节点停用/请求携带 `node` 与绑定不一致均返回 `1100/403`
- 跨节点账号操作（账号 `ssbt` 与绑定节点不一致）返回 `1100/403`
- 路径 `username` 白名单 `^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$`，密码不少于 6 位，日期为 `Y-m-d` 或 `0`/`0000-00-00`，非法参数返回 `2000/400` 且字段错误在 `data.errors`
- 业务错误映射：账号/套餐不存在 `3000/404`、重复开通/幂等冲突 `3100/409`、状态机拒绝（非 paused 恢复、非 active 或未建容器操作容器）`4000/409`、本地失败 `5000/500`、上游失败 `5100/502`（消息脱敏）
- D3/D10 只读；其余 11 条写路由 `idempotent=true`，支持 `X-Request-Id` 幂等键（首跑/重放/冲突语义同上）

现算测试签名示例（服务端密钥需绑定 `channel=docker` 与有效 `node_ref`）：

```bash
# 路径中的 username 需替换为实际值；查询串不参与签名
sig_get() { printf 'GET\n%s\n%s\n\n' "$1" "$MNBT_OPEN_DOCKER_TIMESTAMP" | openssl dgst -sha256 -hmac "$MNBT_OPEN_DOCKER_SECRET" -r | cut -d' ' -f1; }
export MNBT_OPEN_DOCKER_TIMESTAMP=$(date +%s)
export MNBT_OPEN_DOCKER_SIGNATURE_AB=$(sig_get /v1/open/docker/accounts/ab)
export MNBT_OPEN_DOCKER_SIGNATURE_VERIFY=$(printf 'POST\n/v1/open/docker/accounts/verify\n%s\n\n' "$MNBT_OPEN_DOCKER_TIMESTAMP" | openssl dgst -sha256 -hmac "$MNBT_OPEN_DOCKER_SECRET" -r | cut -d' ' -f1)
```

- Docker 测试环境变量：`MNBT_OPEN_DOCKER_KEY`、`MNBT_OPEN_DOCKER_TIMESTAMP`、`MNBT_OPEN_DOCKER_SIGNATURE_AB`（`GET /v1/open/docker/accounts/ab`）、`MNBT_OPEN_DOCKER_SIGNATURE_VERIFY`（`POST /v1/open/docker/accounts/verify`）、`MNBT_OPEN_DOCKER_SIGNATURE_MISSING`（`GET /v1/open/docker/accounts/contract-missing`）；缺任一对应变量即 SKIP

## `/v1/open/hosts/*` 开放通道（V1 Host 切片）

虚拟主机外部接口只保留 `/v1/open/hosts/*`（H1–H11），与 1.81 A1 `api/api.php` 共用 `HostProvisionService` 业务实现，不接收 `mn_bh`/`mn_key`/`mn_keye`/`mn_vs` 字段。节点由密钥绑定信息决定：

- 密钥必须配置 `channel=host` 且 `node_ref` 为启用的 `MN_bt.btdh`；未绑定/通道不符/节点不存在或停用/请求携带 `node` 与绑定不一致均返回 `1100/403`
- 跨节点主机操作（主机 `ssbt` 与绑定节点不一致）返回 `1100/403`；主机不存在返回 `3000/404`
- 路径 `username` 白名单 `^[A-Za-z0-9][A-Za-z0-9._-]{5,63}$`（首字符字母数字，长度 6-64），密码不少于 6 位，日期为 `Y-m-d` 或 `0`/`0000-00-00`，非法参数返回 `2000/400` 且字段错误在 `data.errors`
- 单位口径与 A1 一致：`webdx`/`sqldx`/`websize`/`sqlsize` 为 MB，`sizemax`/`ll` 为 GB；H8 可选字段缺省不覆盖（旧 `zjmode` 为全量覆盖）
- 业务错误映射：重复开通 `3100/409`、本地失败 `5000/500`、上游失败（PHP 版本/建站/到期时间/删除/站点启停）`5100/502`（消息脱敏）
- H3 只读且不返回密码等敏感字段；其余 10 条写路由 `idempotent=true`，支持 `X-Request-Id` 幂等键

现算测试签名示例（服务端密钥需绑定 `channel=host` 与有效 `MN_bt.btdh`）：

```bash
sig_get() { printf 'GET\n%s\n%s\n\n' "$1" "$MNBT_OPEN_HOST_TIMESTAMP" | openssl dgst -sha256 -hmac "$MNBT_OPEN_HOST_SECRET" -r | cut -d' ' -f1; }
export MNBT_OPEN_HOST_TIMESTAMP=$(date +%s)
export MNBT_OPEN_HOST_SIGNATURE_AB=$(sig_get /v1/open/hosts/ab)
export MNBT_OPEN_HOST_SIGNATURE_VERIFY=$(printf 'POST\n/v1/open/hosts/verify\n%s\n\n' "$MNBT_OPEN_HOST_TIMESTAMP" | openssl dgst -sha256 -hmac "$MNBT_OPEN_HOST_SECRET" -r | cut -d' ' -f1)
```

- Host 测试环境变量：`MNBT_OPEN_HOST_KEY`、`MNBT_OPEN_HOST_TIMESTAMP`、`MNBT_OPEN_HOST_SIGNATURE_AB`（`GET /v1/open/hosts/ab`）、`MNBT_OPEN_HOST_SIGNATURE_VERIFY`（`POST /v1/open/hosts/verify`）、`MNBT_OPEN_HOST_SIGNATURE_MISSING`（`GET /v1/open/hosts/contract-missing`）；缺任一对应变量即 SKIP

## 后台开放密钥管理（K1–K5）

后台 `admin` scope（Cookie + CSRF）管理 `MN_open_key`：

- `GET /v1/admin/open-keys`：密钥列表，只返回 `id`/`key_id`/`name`/`channel`/`node_ref`/`status`/`last_used_at`/`created_at`，永不返回 `secret`/`secret_cipher`
- `POST /v1/admin/open-keys`：创建密钥，校验 `name`、`channel`（`host`/`docker`）与 `node_ref` 对应节点存在；`secret` 仅本次响应返回一次明文，库内保存 `mnbt_secret_encrypt()` 密文
- `PUT /v1/admin/open-keys/{id}`：仅允许修改 `name`/`status`
- `POST /v1/admin/open-keys/{id}/rotate`：轮换 `secret`，新明文仅返回一次；鉴权每次请求读取数据库密钥，旧 secret 立即失效
- `DELETE /v1/admin/open-keys/{id}`：删除密钥后立即失效

## 写操作幂等键（P2-4 / R13）

仅对 `response=json` 且路由声明 `idempotent=true` 的写方法（POST/PUT/PATCH/DELETE）生效；未携带幂等键或旧路由未标记时行为不变。

- 幂等键：请求头 `X-Request-Id` 优先，回退请求体/查询参数 `request_id`；长度 1~128，字符白名单 `[A-Za-z0-9._:-]`，非法返回 `code=2000`（HTTP 400）
- 定位与指纹：`(scope, method, path, request_id)` 唯一；请求指纹为 `sha256("METHOD\nPATH\n规范化查询串\n原始请求体")`
- 语义：首次执行后若返回 `Response`（含数组自动包络）且 HTTP 状态 `<500` 则落库；同键同指纹重放直接输出首次状态码与 JSON（不执行 handler）；同键不同指纹返回 `code=3100`（HTTP 409，`幂等键冲突：相同 request_id 的请求参数不一致`）；5xx 与异常不缓存
- 存储：表 `MN_idempotency_keys`；全新安装由 `database/schema.sql` 直接建表（`SchemaStep::standardTables()` 已登记该表），旧库修复走 `database/repair.sql`，在线升级走迁移 `database/migrations/v190_idempotency_keys.sql`（随 `MN_dbver` 迁移链自动应用，无需登记清单）
- TTL：默认 86400 秒，可用环境变量 `MNBT_IDEMPOTENCY_TTL` 或 `$config['idempotency_ttl']` 覆盖；过期记录惰性删除并低概率批量清理
- 容错：数据库不可用或表不存在时 fail-open（写 `error_log` 后继续正常执行，不阻塞业务）

## 环境变量与 SKIP 语义

- HTTP 用例：未配置 `--base` 且无 `MNBT_BASE_URL`，或 PHP 缺少 curl 扩展时 SKIP；站点不可达也 SKIP（不伪造 PASS）。
- `dbDelta`：缺少 `MNBT_DB_HOST` / `MNBT_DB_NAME`（或 pdo_mysql 扩展）时 SKIP。
- 常用环境变量：
  - 通用：`MNBT_BASE_URL`
  - 数据库：`MNBT_DB_HOST`、`MNBT_DB_PORT`、`MNBT_DB_USER`、`MNBT_DB_PASS`、`MNBT_DB_NAME`
  - A1：`MNBT_API_KEY`、`MNBT_API_BH`、`MNBT_API_KEYE`、`MNBT_API_USER`
  - 登录/会话：`MNBT_ADMIN_USER`、`MNBT_ADMIN_PASS`、`MNBT_USER_USERNAME`、`MNBT_USER_PASS`；
    登录前会话用 `MNBT_ADMIN_LOGIN_COOKIE`/`MNBT_ADMIN_CSRF`、`MNBT_USER_LOGIN_COOKIE`/`MNBT_USER_CSRF`；
    已登录会话用 `MNBT_ADMIN_SESSION_COOKIE`/`MNBT_ADMIN_SESSION_CSRF`、`MNBT_USER_SESSION_COOKIE`/`MNBT_USER_SESSION_CSRF`
  - 主机开通：`MNBT_BT_NODE_ID`、`MNBT_NEW_HOST_USER`、`MNBT_NEW_HOST_PASS`
  - 用户支付下单：`MNBT_PAY_TYPE`、`MNBT_PAY_PROGRAM_ID`
  - 开放 API 签名：`MNBT_OPEN_TEST_KEY`、`MNBT_OPEN_TEST_TIMESTAMP`、`MNBT_OPEN_TEST_SIGNATURE`（由测试人员按上文命令现算，时间戳需在 ±300 秒内；缺任一即 SKIP）
  - Docker 开放 API 签名：`MNBT_OPEN_DOCKER_KEY`、`MNBT_OPEN_DOCKER_TIMESTAMP`、`MNBT_OPEN_DOCKER_SIGNATURE_AB`/`MNBT_OPEN_DOCKER_SIGNATURE_VERIFY`/`MNBT_OPEN_DOCKER_SIGNATURE_MISSING`（按上文命令现算；缺少对应变量即 SKIP）
  - Host 开放 API 签名：`MNBT_OPEN_HOST_KEY`、`MNBT_OPEN_HOST_TIMESTAMP`、`MNBT_OPEN_HOST_SIGNATURE_AB`/`MNBT_OPEN_HOST_SIGNATURE_VERIFY`/`MNBT_OPEN_HOST_SIGNATURE_MISSING`（按上文命令现算；缺少对应变量即 SKIP）
  - 幂等键用例：复用 `MNBT_ADMIN_CSRF`、`MNBT_ADMIN_LOGIN_COOKIE` 与数据库 `MNBT_DB_HOST`/`MNBT_DB_NAME`（缺会话或数据库环境即 SKIP；冲突用例带 `dbDelta` 断言并需已应用 v190 迁移）

## 约定与注意

- `routes-core-baseline.json` 由 `tools/route-inventory.php --write` 生成，当前为 count=220（包含 P2-3 元数据补齐、P2-4 `/v1/open/ping`、Docker open D1–D13、Host open H1–H11 与后台开放密钥管理 K1–K5）；路由或响应元数据变更后，需在具备 PHP >= 8.2 的环境执行 `php tools/route-inventory.php --write` 重新生成（勿手工编辑该基线）。
- P2-6 前端响应解析：`templates/tdesign/spa/src/shared/api/http.js` 仅接受统一包络 `{success,code,msg,data,meta}`（`code` 为数字），`parseResult` 返回 `{ok,message,data,raw}`；除 `response=text` 原生文本通道（如 `/v1/user/site/rewrite`）外不再兼容旧 `qk`/字符串 `code`/A~E 数据载荷形态。A9 插件 AJAX 由插件页面 iframe 直接调用，不走 SPA `parseResult`。
- 结构门禁 PHP 复验命令（需 PHP >= 8.2）：`php tools/check-structure.php`、`php tools/audit-routes.php`、`php tools/gen-api-docs.php --check`、`php tools/route-inventory.php --write`、`php tools/run-contracts.php`。
- 阶段 2 P2-2 之后内部 `/v1` 接口统一返回 `success` 形状（`success/code/msg/data/meta`，`code` 为数字）；A1 `/api/api.php`（固定 1.81 主机契约）返回 `a1` 形状；`/app/v1` 返回 `a2` 形状；新 `/v1/open` 通道统一 `success` 形状。
- 写操作 HTTP 用例（主机开通/暂停/删除等）会对真实环境产生数据变更，需在可重置的测试库/节点上运行。
- 登录正例假设测试站未开启登录验证码；若开启，需按当前接口补充 `captchaVerification`（内置）或 `captchaToken`（插件）字段。
- 静态用例不依赖站点与数据库，可在任意开发机离线运行；HTTP 用例在未配置环境时只输出 SKIP。
