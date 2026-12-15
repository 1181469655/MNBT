# V1 接口完善开发计划

> 目标：在不破坏 A 类冻结契约（A1 `api/api.php`、A2 `/app/v1`、A9 插件路由）的前提下，把外部对接所需的 `/v1/open` 通道补齐为可正式承载魔方财务（idcsmart_common）虚拟主机与 Docker 子模块的开放 API，并同步完成契约文档、回归用例与子模块迁移。Docker 在 MNBT 1.81 中不存在，`api/docker.php` 不属于冻结契约，不保留兼容壳。

## 文档信息

| 项目 | 内容 |
| --- | --- |
| 文档版本 | v0.1 |
| 创建日期 | 2026-12-15 |
| 状态 | 规划中（待评审） |
| 关联架构决策 | `docs/prd/architecture-restructure.md`：R13、R15、R16、R17、R21，Q8、Q9 |
| 关联规范 | `docs/api/generated/overview.md`、`tests/contract/README.md` |
| 当前基线 | 内部 `/v1` 已收敛（191 条核心路由）；`/v1/open` 仅 `GET /v1/open/ping`；`/v1/ext` 仅有路径映射、尚无内核路由 |

---

## 1. 背景与现状审计

### 1.1 已完成能力

| 能力 | 现状 | 证据 |
| --- | --- | --- |
| 统一响应包络 | `success/code/msg/data/meta`，数值错误码，HTTP 状态映射 | `src/Http/Response.php`、`src/Http/ErrorCode.php` |
| 内部 `/v1` 路由 | 191 条核心路由：`admin` 94、`user` 75、`docker` 18、`public` 3 | `docs/api/generated/routes.md` |
| 写操作幂等键 | `X-Request-Id` / `request_id`，指纹冲突返回 `3100` | `src/Http/Idempotency.php` |
| open 签名鉴权 | HMAC-SHA256、`±300` 秒时间窗、`hash_equals`、fail-closed | `src/Http/OpenAuth.php` |
| scope 网关 | `admin/user/docker/open/ext/public` 路径推断与鉴权入口 | `src/Http/ScopeGateway.php` |
| 路由文档生成 | `tools/gen-api-docs.php`，`--check` 校验 100% 覆盖 | `docs/api/generated/overview.md` |
| 契约回归 | A1/A2/A9 冻结用例、内部链路、open ping、幂等用例 | `tests/contract/cases/` |
| A 类兼容 | `api/api.php`（A1 永久保留，兼容 MNBT 1.81）；`api/docker.php` 为旧 Docker 入口，非 1.81 契约，计划随迁移下线 | `api/api.php`、`src/Modules/Docker/Open/ProvisionEndpoint.php` |

### 1.2 缺口清单

| 编号 | 缺口 | 影响 |
| --- | --- | --- |
| G1 | `/v1/open` 无任何业务接口（仅 ping） | 魔方子模块只能继续调用 `api/api.php` / `api/docker.php`，无法使用新通道 |
| G2 | open 密钥只有环境变量 / `config.php` 静态配置，无节点绑定、无后台管理、无轮换 | 无法给不同节点/渠道发放独立凭据，泄露后只能改配置重启 |
| G3 | 业务逻辑与旧响应耦合 | 虚拟主机业务内联在 `api/api.php`；Docker 的 `AccountActions`/`QueryActions` 直接 `respond()+exit`；缺少统一业务服务层，A1 兼容壳与 Docker 新通道尚未收口 |
| G4 | open 契约覆盖不足 | 只有 ping 的鉴权用例；无业务成功/失败、幂等、脱敏、越权用例；`routes-core-baseline.json` 仍是旧快照（189 条） |
| G5 | 子模块未适配新通道 | `integrations/ZJMF_CBAP/module/{mnbthost,mnbtdocker}` 无签名、无 `request_id`、按旧 `code=200/100` 分支 |
| G6 | `/v1/ext` 未落地（Q9） | 新插件公开接口尚无内核托管能力（独立工作流，不阻塞 G1~G5） |

### 1.3 约束

1. **A1（`api/api.php`）对外契约冻结，但不保留旧业务实现**：`api/api.php` 的路径、参数、`code`（`100/200/300`）、错误文案、`mn_vs` 校验、1.81 兼容模式对外表现保持冻结；但它只作为**兼容性外壳**保留，内部把 `gn` 与参数映射到与新 `/v1/open` 接口相同的统一业务服务，**不保留第二套旧业务实现**。新能力只进 `/v1/open`（Q8）。
2. **`api/docker.php` 不保留兼容壳**：Docker 在 MNBT 1.81 中不存在，该入口不属于 1.81 兼容契约，也不纳入 A1 冻结范围；Docker 只保留新的 `/v1/open/docker/*` 接口，`api/docker.php` 与旧 `ProvisionEndpoint` 兼容输出在 Docker 子模块 v2 切换时删除。
3. **A1/A2/A9 对外契约冻结**：A1 仅指 `api/api.php`（含 MNBT 1.81 兼容）；Docker 旧入口 `api/docker.php` 不在冻结范围。
4. **路由表是唯一事实来源**：新增接口必须登记路由元数据，由 `tools/gen-api-docs.php` 生成文档，不手工维护第二份清单。
5. **新通道包络唯一**：`/v1/open/*` 只输出统一 JSON 包络，不输出 `qk`、字符串 `code` 或裸 JSON。
6. **不新增 `?gn=` 业务接口**：新接口一律 REST 风格路径 + HTTP 方法语义。

---

## 2. 目标与非目标

### 2.1 目标

- `/v1/open` 提供虚拟主机（11 个动作）与 Docker（13 个动作）的完整开源生命周期接口，共 **24 条新核心路由**（加现有 ping 共 25 条 open 路由）。
- 全部 open 写接口接入统一幂等键；成功/失败均返回统一包络与数值错误码；错误信息脱敏。
- open 密钥支持「渠道 + 节点」绑定、后台管理、轮换与启停，兼容现有 `MNBT_OPEN_KEYS` / `config['open_keys']`。
- 路由文档 100% 自动覆盖；A1（主机）/A2/A9 回归零失败；Docker 仅以 `/v1/open` 新通道验收；新通道契约用例覆盖鉴权、校验、业务错误、幂等与越权。
- 两个魔方子模块升级到可走 `/v1/open` 的版本（v2.x），旧版 v1.x 仍可通过 A1 正常工作。

### 2.2 非目标

- 不删除、不改写 A1 `api/api.php` 与 A2/A9 既有入口及错误文案；`api/docker.php` 不属于 A1 冻结范围，按下线方案处理。
- 不重构内部 `/v1` 已有 191 条路由（仅按需抽取可复用辅助类）。
- 不新增虚拟主机/Docker 之外的外部业务能力。
- `/v1/ext`（Q9）不在本期交付内，列为后续独立计划（见 §8）。

---

## 3. 总体设计

### 3.1 通道与路由约定

- 前缀：`/v1/open/{resource}`，`scope = open`，`auth = open`；由 `ScopeGateway` 统一执行 `OpenAuth` 鉴权。
- 路径同时支持 `https://host/v1/open/...`（需 rewrite）与 `https://host/index.php?_r=/v1/open/...`（免 rewrite）。
- 路由注册位置：
  - 虚拟主机：`src/Modules/Host/routes.php`
  - Docker：`src/Modules/Docker/routes.php`
  - open 密钥管理（后台）：归入对应管理模块路由
- 方法语义：`GET` 查询、`POST` 创建/动作、`PUT` 全量修改、`DELETE` 删除。
- 路径中的 `username` 需做白名单校验（建议 `^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$`），防注入与歧义。
- 静态路径（如 `verify`）注册顺序/优先级高于动态段（如 `{username}`），或使用不同 HTTP 方法避免冲突。

### 3.2 响应与错误码映射

沿用 `src/Http/ErrorCode.php` 命名空间：

| 场景 | 新通道 `code` | HTTP | 说明 |
| --- | --- | --- | --- |
| 成功 | `0` | 200 | `data` 保留业务字段 |
| 缺少签名头 | `1000` | 401 | 未知/未认证 |
| 签名/时间戳/密钥无效、节点不匹配、越权 | `1100` | 403 | 不泄露具体哪一项密钥错误 |
| 参数缺失/格式错误 | `2000` | 400 | 字段错误放 `data.errors` |
| 资源不存在（账号/主机/套餐） | `3000` | 404 | — |
| 重复创建/幂等键冲突 | `3100` | 409 | 替换旧 `code=100` 的重复类提示 |
| 业务规则拒绝（状态不允许等） | `4000` | 409 | 如暂停主机开机、非 paused 恢复 |
| 本机处理异常 | `5000` | 500 | 不暴露堆栈 |
| 上游（宝塔/Docker）失败 | `5100` | 502 | 原上游文案脱敏后放入 `msg` |

错误脱敏要求：返回体与日志中不得出现系统 API 密钥、调用密钥、签名 secret、密码；上游原始响应中的敏感字段替换为 `***`；鉴权失败日志只记录 key id / 节点 / 账号，不记录 secret。

### 3.3 鉴权与密钥模型

保持现有 `OpenAuth` 签名协议不变（`X-MNBT-Key` / `X-MNBT-Timestamp` / `X-MNBT-Signature`，签名串 `"$method\n$path\n$timestamp\n$rawBody"`，`GET /v1/open/ping` 用例继续通过），在此基础上扩展：

1. **鉴权上下文**：新增 `OpenAuth::credential(Request $request): ?array`（或等价方法），返回 `key_id`、绑定渠道（`host`/`docker`）、绑定节点、权限等；`failure()`/`verify()` 保持原签名与错误码语义。
2. **密钥来源与优先级**：
   - 原有环境变量 `MNBT_OPEN_KEYS` 与 `$config['open_keys']` 继续支持（无序/系统级 key，兼容 ping 与过渡期）；
   - 新增数据库密钥表 `MN_open_key`（名称可按命名规范调整）：
     | 字段 | 说明 |
     | --- | --- |
     | `id` | 主键 |
     | `key_id` | 唯一，公开标识（`X-MNBT-Key`） |
     | `secret_cipher` | `mnbt_secret_encrypt()` 密文；校验时解密 |
     | `name` | 备注名（如「魔方财务-主机节点A」） |
     | `channel` | `host` / `docker` |
     | `node_ref` | 绑定节点（主机为 `MN_bt.btdh`，Docker 为 `MN_docker_node.id`） |
     | `status` | `1` 启用 / `0` 禁用 |
     | `last_used_at` / `created_at` | 审计字段 |
   - 密钥首次创建时返回一次明文 secret，之后不可回显。
3. **节点绑定校验**：open 业务接口不再接收 `mn_bh/mn_key/mn_keye/mn_vs`；节点由密钥绑定信息确定。若请求体携带 `node` 且与绑定不一致，返回 `1100`。
4. **后台密钥管理接口**（admin scope，走现有 Cookie + CSRF）：
   - `GET /v1/admin/open-keys` 列表
   - `POST /v1/admin/open-keys` 创建（返回一次性 secret）
   - `PUT /v1/admin/open-keys/{id}` 修改名称/启停
   - `POST /v1/admin/open-keys/{id}/rotate` 轮换 secret（旧 secret 立即失效）
   - `DELETE /v1/admin/open-keys/{id}` 删除
5. **过渡兼容**：若某版本暂不做数据库密钥管理，可用 config 方式维护「key → {secret, channel, node_ref}」；迁移模块前必须切换为正式密钥管理。

### 3.4 A1 兼容壳：行为映射到新接口，不保留旧实现

原则：**兼容性保留在入口映射层，业务行为只实现一份**。A1 `api/api.php` 不再是独立实现，而是把旧的 `gn` + 旧参数映射为新 open 操作（进程内调用同一服务/处理器，不再走一次 HTTP 自请求），再把统一结果映射回 A1 旧响应。**Docker 侧不设兼容壳**：1.81 没有 Docker，`api/docker.php` 不属于兼容契约，Docker 只保留 `/v1/open/docker/*` 新接口。

```
A1 主机客户端 ──> api/api.php（A1 兼容壳，保留 1.81 行为）
                   ├─ 旧鉴权 / mn_vs / 1.81 兼容判断
                   ├─ 旧 gn + 参数 ──映射──> 统一业务操作（与 /v1/open 相同）
                   └─ 统一结果 ──适配──> 旧 {success, code:100|200|300, msg, data}
/v1/open 客户端 ──> OpenController（签名鉴权）
                   └─ 新参数 ──> 同一业务操作 ──> 统一包络 {success, code, msg, data, meta}

Docker 客户端 ──> /v1/open/docker/*（唯一通道，无 A1 兼容壳）
```

| 模块 | 现状 | 改造方案 |
| --- | --- | --- |
| Host | 业务逻辑全部内联在 `api/api.php`（313 行，含 1.81 兼容分支） | 将业务抽取为 `HostProvisionService`（建议 `src/Modules/Host/Open/HostProvisionService.php`），作为 `/v1/open` 与 A1 的唯一实现；`api/api.php` 缩减为兼容壳，只保留旧鉴权、`gn` 映射、1.81 兼容差异适配（如 `mnbt_api_compat_mode()` 控制的判断/提示差异）与旧响应码/文案转换，不再承载独立业务流程 |
| Docker | `AccountActions` / `QueryActions` 直接 `ctx->respond()` 并 `exit` | 抽出 Docker 统一业务服务，作为 `/v1/open` 的唯一实现；新增 `DockerOpenController` 输出 `Response` 包络；删除 `ProvisionEndpoint` 旧兼容输出与 `api/docker.php`，子模块 v2 同步切换至 `/v1/open`，不做旧形状兼容 |

约束：

- **不得出现双实现**：A1 兼容壳内不得复制业务分支；发现旧逻辑与新逻辑不一致时，以业务服务为准，在壳层做参数/结果映射（包括 1.81 兼容差异），不能靠修改 A1 壳内的业务流程解决。Docker 侧直接删除旧输出适配，避免保留影子实现。
- **对外行为等价**：A1（主机）的旧 `code`、错误文案、`mn_vs` 校验、1.81 兼容表现由契约用例锁定，映射后必须全部等价；Docker 旧入口无等价性兼容要求。
- **校验顺序**：每次抽取/映射后必须跑 `a1_api_freeze.json`、`p0_core_flows.json`，并确保 `api/api.php` 中不再残留业务实现（可通过静态检查限制新增业务分支）；Docker 以 `/v1/open/docker/*` 契约用例验收，并移除依赖 `api/docker.php` 的旧静态检查。

### 3.5 幂等性

- 所有 open 写路由（`POST`/`PUT`/`DELETE`）声明 `'idempotent' => true`，由 `Router` + `Idempotency` 自动生效；查询路由不带。
- 子模块每次生命周期调用生成稳定 `X-Request-Id`（重试复用同一 ID）；同键同指纹返回首次响应，不重复执行；同键不同参数返回 `3100`。
- 5xx 不缓存，允许上游失败后重试；幂等表不可用时 fail-open（沿用现状）。
- 各接口幂等语义：`CreateAccount` 重复用户名返回 `3100`（或按 `username` 已存在返回冲突）；`Terminate` 对不存在账号返回成功或 `3000` 需在接口契约中固定一种（推荐：存在则删，成功 `0`；不存在返回 `3000`，由子模块按幂等成功处理，与旧行为兼容）。

### 3.6 路由元数据与文档

每条 open 路由必须提供：

```php
[
    'scope' => 'open',
    'auth' => 'open',
    'summary' => '中文摘要',
    'tags' => ['open', 'hosts'], // 或 ['open', 'docker'] / ['open', 'keys']
    'errors' => [1000, 1100, 2000, 3000, 3100, 4000, 5000, 5100], // 按实际裁剪
    'idempotent' => true, // 写操作
]
```

完成后执行 `php tools/gen-api-docs.php` 重新生成 `docs/api/generated/*.md`，并 `php tools/route-inventory.php --write` 刷新路由基线（需 PHP >= 8.2 环境）。

---

## 4. 接口清单

### 4.1 虚拟主机（mnbthost，对应 `api/api.php?gn=`）

| # | Method | Path | 旧 gn | 请求体字段 | 成功 `data` | 幂等 |
| --- | --- | --- | --- | --- | --- | --- |
| H1 | POST | `/v1/open/hosts/verify` | `cfif` | 无 | `{"connected":true,"node":"..."}` | 是 |
| H2 | POST | `/v1/open/hosts` | `kt` | `username`、`password`、`dqtime`、`webdx`、`sqldx`、`sizemax`、`ymbds` | `{"username":"..."}` | 是 |
| H3 | GET | `/v1/open/hosts/{username}` | `ztcx` | — | `{"user":{...},"quota":{...},"node":{...}}`（字段与旧 ztcx 一致） | 否 |
| H4 | POST | `/v1/open/hosts/{username}/suspend` | `zt` | 无 | `{"status":"suspended"}` | 是 |
| H5 | POST | `/v1/open/hosts/{username}/unsuspend` | `jc` | 无 | `{"status":"active"}` | 是 |
| H6 | DELETE | `/v1/open/hosts/{username}` | `tz` | 无 | `{"deleted":true}` | 是 |
| H7 | POST | `/v1/open/hosts/{username}/renew` | `xf` | `setdate` | `{"datae":"Y-m-d 或 0000-00-00"}` | 是 |
| H8 | PUT | `/v1/open/hosts/{username}/quota` | `zjmode` | `websize`、`sqlsize`、`ll`（均为可选，缺省不覆盖） | `{"updated":true}` | 是 |
| H9 | POST | `/v1/open/hosts/{username}/password` | `czmm` | `password`（>=6 位） | `{"updated":true}` | 是 |
| H10 | POST | `/v1/open/hosts/{username}/start` | `start` | 无 | `{"running":true}` | 是 |
| H11 | POST | `/v1/open/hosts/{username}/stop` | `stop` | 无 | `{"running":false}` | 是 |

单位口径与旧接口一致：`webdx`/`sqldx`/`websize`/`sqlsize` 为 MB，`sizemax`/`ll` 为 GB，`dqtime`/`setdate` 为 `Y-m-d` 或 `0`（永久）。

### 4.2 Docker（mnbtdocker，历史对应 `api/docker.php?gn=`，迁移后不再保留旧入口）

| # | Method | Path | 旧 gn | 请求体字段 | 成功 `data` | 幂等 |
| --- | --- | --- | --- | --- | --- | --- |
| D1 | POST | `/v1/open/docker/accounts/verify` | `cfif` | 无 | `{"connected":true,"node":"..."}` | 是 |
| D2 | POST | `/v1/open/docker/accounts` | `kt` | `username`、`password`、`dqtime`、`plan_id`、`email` | `{"username":"..."}` | 是 |
| D3 | GET | `/v1/open/docker/accounts/{username}` | `ztcx` | — | `{"user":{...},"container":{...}\|null,"node":{...}}` | 否 |
| D4 | POST | `/v1/open/docker/accounts/{username}/suspend` | `zt` | 无 | `{"status":"paused"}` | 是 |
| D5 | POST | `/v1/open/docker/accounts/{username}/unsuspend` | `jc` | 无 | `{"status":"active"}` | 是 |
| D6 | DELETE | `/v1/open/docker/accounts/{username}` | `tj` | 无 | `{"deleted":true}` | 是 |
| D7 | POST | `/v1/open/docker/accounts/{username}/renew` | `xf` | `setdate` | `{"datae":"...","status":"..."}` | 是 |
| D8 | PUT | `/v1/open/docker/accounts/{username}/plan` | `bg` | `plan_id` | `{"plan_id":1}` | 是 |
| D9 | POST | `/v1/open/docker/accounts/{username}/password` | `czmm` | `password`（>=6 位） | `{"updated":true}` | 是 |
| D10 | GET | `/v1/open/docker/accounts/{username}/usage` | `sy` | — | `{"disk_usage":0,"disk_max":0,"disk_max_mb":0,"unit":"bytes","quota_reached":false}` | 否 |
| D11 | POST | `/v1/open/docker/accounts/{username}/container/start` | `start` | 无 | `{"container_status":"running"}` | 是 |
| D12 | POST | `/v1/open/docker/accounts/{username}/container/stop` | `stop` | 无 | `{"container_status":"stopped"}` | 是 |
| D13 | POST | `/v1/open/docker/accounts/{username}/container/restart` | `restart` | 无 | `{"container_status":"running"}` | 是 |

说明：
- D3/D10 返回字段保持与旧 `ztcx`/`sy` 一致，降低子模块迁移成本。
- Docker 账户状态机与旧实现一致：暂停失败不改 `qk`；恢复仅允许 `paused`；删除先删容器再删用户行；续费按 `expired`/`pruned`/`paused` 分支处理。

### 4.3 公共与密钥管理

| # | Method | Path | 说明 |
| --- | --- | --- | --- |
| O1 | GET | `/v1/open/ping` | 已有，保持不动 |
| K1 | GET | `/v1/admin/open-keys` | 密钥列表（不返回 secret） |
| K2 | POST | `/v1/admin/open-keys` | 创建密钥，响应返回一次明文 secret |
| K3 | PUT | `/v1/admin/open-keys/{id}` | 修改名称/启停 |
| K4 | POST | `/v1/admin/open-keys/{id}/rotate` | 轮换 secret |
| K5 | DELETE | `/v1/admin/open-keys/{id}` | 删除密钥 |

---

## 5. 任务分解（WBS）

| 编号 | 任务 | 主要文件/产物 | 依赖 | 预估 |
| --- | --- | --- | --- | --- |
| T0-1 | 固化旧行为基线（含 1.81 兼容差异用例）：运行并确认 A1/Docker 契约与核心链路用例 | `tests/contract/cases/a1_api_freeze.json`、`p0_core_flows.json` | — | 0.5 人日 |
| T0-2 | 刷新路由基线并补旧 open 契约说明 | `tests/contract/routes-core-baseline.json`（`route-inventory.php --write`） | PHP 8.2 环境 | 0.5 人日 |
| T1-1 | 扩展 `OpenAuth` 鉴权上下文（key → channel/node 绑定），保留 `verify/failure` 与 ping 行为 | `src/Http/OpenAuth.php`、`src/Http/ScopeGateway.php` | — | 1 人日 |
| T1-2 | 新增 open 密钥表与迁移/首装/修复 SQL | `database/schema.sql`、`install/repair_tables.sql`、`database/migrations/v191_open_keys.sql`（编号按发版确定） | T1-1 | 0.5 人日 |
| T1-3 | 后台密钥管理接口与路由 | `src/Modules/OpenKey/Http/OpenKeyController.php`、`src/Modules/OpenKey/routes.php`、`src/Modules/routes.php` | T1-2 | 1.5 人日 |
| T1-4 | open 通道公共辅助（节点/账号校验、错误映射、脱敏、日志） | `src/Modules/Host/Open/`、`src/Modules/Docker/Open/` 公共方法 | T1-1 | 1 人日 |
| T2-1 | 实现 Host 统一业务服务，并将 `api/api.php` 改为 A1 兼容壳（旧 `gn`/参数/响应映射 + 1.81 兼容差异适配，不保留旧业务实现） | `src/Modules/Host/Open/HostProvisionService.php`、`api/api.php` | T1-4 | 2 人日 |
| T2-2 | 实现 11 条虚拟主机 open 路由与控制器（与 A1 兼容壳共用 T2-1 服务） | `src/Modules/Host/Http/OpenHostController.php`、`src/Modules/Host/routes.php` | T2-1 | 1.5 人日 |
| T2-3 | Host open 契约用例（鉴权/成功/校验/不存在/冲突/幂等/脱敏） | `tests/contract/cases/p3_open_hosts.json` | T2-2 | 1.5 人日 |
| T3-1 | 抽出 Docker 统一业务服务，删除 `AccountActions`/`QueryActions` 的 `respond()+exit` 耦合与 `ProvisionEndpoint` 旧兼容输出，下线 `api/docker.php`（不保留兼容壳） | `src/Modules/Docker/Open/*.php`、`api/docker.php` | T1-4 | 2 人日 |
| T3-2 | 实现 13 条 Docker open 路由与控制器（Docker 唯一入口） | `src/Modules/Docker/Http/OpenDockerController.php`、`src/Modules/Docker/routes.php` | T3-1 | 1.5 人日 |
| T3-3 | Docker open 契约用例 | `tests/contract/cases/p3_open_docker.json` | T3-2 | 1.5 人日 |
| T4-1 | 重新生成 API 文档与路由基线，跑完整门禁 | `docs/api/generated/*.md`、`tests/contract/routes-core-baseline.json` | T2/T3 | 0.5 人日 |
| T4-2 | 文档补充：`docs/integration/idcsmart-*.md` 增加 open 通道与密钥配置说明 | `docs/integration/idcsmart-hosting.md`、`idcsmart-docker.md` | T4-1 | 0.5 人日 |
| T5-1 | 子模块 v2：签名请求、`X-Request-Id`、`/v1/open` 路径映射、包络解析与错误码映射 | `integrations/ZJMF_CBAP/module/mnbthost/`、`mnbtdocker/` | T2/T3 | 2 人日 |
| T5-2 | 子模块 v2 使用说明与升级/回滚指引（旧 v1 继续走 A1） | 各模块 `使用说明.md`、`docs/integration/` | T5-1 | 0.5 人日 |
| T6-1 | `/v1/ext` 内核支持（独立后续计划）：ext 路由注册契约、ScopeGateway ext 鉴权、审计与文档 | `src/Http/Router.php`、`ScopeGateway.php`、`src/Modules/Plugin/` | 另行排期 | 另计 |

合计约 20 人日（不含 T6）。

---

## 6. 里程碑与交付节奏

| 里程碑 | 包含任务 | 交付物 | 退出标准 |
| --- | --- | --- | --- |
| M0 基线 | T0-1、T0-2 | 旧契约全绿、基线快照更新 | `run-contracts.php` 无 FAIL；A1 文案/码值零变化 |
| M1 开放通道底座 | T1-1 ~ T1-4 | OpenAuth 上下文、密钥表与管理 API、公共校验 | 旧 ping 用例仍通过；密钥 CRUD/轮换可用；错误脱敏用例通过 |
| M2 虚拟主机 open | T2-1 ~ T2-3 | 11 条 host 路由与测试 | host open 契约全绿；`api/api.php` 已切为兼容映射壳且 A1 host 回归通过 |
| M3 Docker open | T3-1 ~ T3-3 | 13 条 docker 路由与测试，旧入口下线 | docker open 契约全绿；`api/docker.php` 旧入口已移除且无遗留静态检查；Docker 子模块 v2 同步切换 |
| M4 文档与门禁 | T4-1、T4-2 | 自动生成文档、门禁通过、集成文档 | `gen-api-docs.php --check`、`check-structure.php`、`audit-routes.php` 全绿 |
| M5 子模块迁移 | T5-1、T5-2 | 子模块 v2 + 文档 | v2 走 open 全链路通过；v1 走 A1 仍可用 |

---

## 7. 测试与验收

### 7.1 新增契约用例

- `tests/contract/cases/p3_open_hosts.json`
- `tests/contract/cases/p3_open_docker.json`
- 如需要补充公共鉴权/密钥管理用例：`tests/contract/cases/p3_open_keys.json`

每个接口至少覆盖：

1. **鉴权**：无头 `1000/401`；签名错误/时间戳过期/密钥禁用/节点不匹配 `1100/403`；正确签名 `0/200`。
2. **参数校验**：缺字段、长度不合法、非白名单 `username`、非法 `plan_id`/日期 → `2000/400`。
3. **资源与冲突**：不存在账号/主机 → `3000/404`；重复创建 → `3100/409`；状态不允许 → `4000/409`。
4. **上游失败**：上游返回失败 → `5100/502`，错误消息脱敏且不含 secret。
5. **幂等**：同 `X-Request-Id` 重放返回首次结果且无二次副作用；同键改参数 → `3100/409`；5xx 不缓存。
6. **越权**：用绑定节点 A 的密钥操作节点 B 的账号 → `1100/403`（旧接口 1.81 兼容模式下可能放宽，但新接口必须严格校验）。

### 7.2 回归与门禁

```bash
# 需 PHP >= 8.2 环境执行
php tools/run-contracts.php
php tools/gen-api-docs.php --check
php tools/route-inventory.php --write   # 仅更新基线时执行
php tools/audit-routes.php
php tools/check-structure.php
```

- A1 `api/api.php`（主机）、A2 `/app/v1`、A9 插件路由回归零失败；Docker 旧入口 `api/docker.php` 已删除，仅以 `/v1/open/docker/*` 契约用例验证。
- `docs/api/generated/*.md` 覆盖率 100%，与路由表无漂移。
- `check-structure.php` S1~S24 全绿（含路由元数据、文档覆盖、旧兼容残留检查）。

### 7.3 验收清单

- [ ] `/v1/open` 新增 24 条业务路由，全部 `scope=open`、`auth=open`、元数据完整。
- [ ] 所有写接口声明 `idempotent=true` 并通过重放/冲突用例。
- [ ] open 密钥支持绑定渠道与节点，后台可创建/轮换/启停，secret 不明文回显。
- [ ] 所有失败响应符合错误码命名空间；响应与日志无 secret/密码泄露。
- [ ] A1（`api/api.php`）/A2/A9 契约用例全部 PASS；`api/api.php` 仅作为 A1 兼容壳完成 `gn`/参数/响应映射（含 1.81 兼容差异），内部不保留独立旧业务实现，且与新 `/v1/open` 共用同一业务服务。
- [ ] Docker 不保留 `api/docker.php` 兼容壳，旧入口已删除；Docker 仅通过 `/v1/open/docker/*` 验收，子模块 v2 已同步切换。
- [ ] 自动生成路由文档已更新，基线已刷新，全部门禁通过。
- [ ] `mnbthost`、`mnbtdocker` v2 可通过 `/v1/open` 完成开通/暂停/恢复/续费/改密/状态/删除全链路。

---

## 8. 后续独立工作流：`/v1/ext`（Q9）

不在本期交付范围内，但需在 open 接口落地后启动：

- 定义插件公开路由注册契约（内核托管，`/v1/ext/{plugin}/{resource}`，scope=`ext`）。
- 扩展 `ScopeGateway` 的 `ext` 鉴权解析器与路由审计规则。
- 既有 A9 插件路由保持冻结，不做迁移、不改写。
- 纳入 `tools/audit-routes.php` 与 `docs/api/generated` 文档生成。

---

## 9. 风险与对策

| 风险 | 影响 | 对策 |
| --- | --- | --- |
| 抽取 Host 业务时改坏 A1 对外行为或 1.81 兼容差异 | 魔方旧模块中断 | 先固化 `a1_api_freeze.json` 等回归再重构；1.81 兼容差异集中收敛在 A1 兼容壳的输入/输出映射层，并通过契约用例锁定等价性 |
| Docker `respond()+exit` 改造遗漏或旧入口下线不同步 | Docker 子模块 v1 短暂不可用 | Docker 子模块 v2 与 `api/docker.php` 删除同版本发布；移除依赖旧入口的静态/契约检查，改为新通道契约用例 |
| A1 兼容壳内回流旧业务分支，形成双实现 | 新旧行为漂移、修复遗漏 | 代码评审禁止在 `api/api.php` 内复制业务逻辑；静态检查限制新增业务分支；差异只在映射层处理；Docker 直接删除旧输出适配 |
| open 密钥泄露或越权 | 跨节点操作 | secret 加密存储、仅创建时回显一次、key 绑定 channel+node、错误脱敏、轮换即失效 |
| 幂等键与上游副作用不一致 | 重复开通/删除 | 所有写接口声明幂等；上游失败 5xx 不缓存；子模块重试复用同一 `X-Request-Id` |
| 路由静态段/动态段冲突 | 路由匹配错误 | 静态路径优先或区分 HTTP 方法；补 `Router::match` 单测与文档生成校验 |
| 缺少 PHP 8.2 环境导致文档/基线未刷新 | 门禁失败或漂移 | 在 M4 验收前指定具备 PHP 8.2 的构建环境执行生成与 `--check` |
| 子模块 v2 升级影响存量客户 | 订单开通失败 | v1.x 保持走 A1；v2 以版本/配置切换，先灰度验证再更新文档默认指引 |

---

## 10. 待确认项（默认建议）

| 议题 | 建议默认 | 说明 |
| --- | --- | --- |
| 密钥管理是否本期实现 | 是，DB 表 + 后台 CRUD | 否则子模块只能依赖 `config.php` 静态 key，无法正式分发与轮换 |
| 密钥绑定粒度 | 服务端密钥绑定「渠道 + 节点」 | 避免请求体传节点导致越权；必要时管理端支持一线多节点密钥 |
| 子模块切换方式 | 发布 v2.x 走 open，v1.x 继续 A1 | 符合 A1 永久保留与 Q8 决策 |
| 响应字段命名 | `data` 内沿用旧字段名（`user/quota/container`） | 降低子模块迁移成本，字段只在新增时扩展 |
| `/v1/ext` 排期 | 独立后续计划 | 不阻塞 open 通道与魔方子模块迁移 |

---

## 11. 参考文件

- 架构重构 PRD：`docs/prd/architecture-restructure.md`（§4.6 通道与响应、§5 R13/R15/R16/R17/R21、§5 Q8/Q9、§10 兼容矩阵）
- API 总览与路由：`docs/api/generated/overview.md`、`docs/api/generated/routes.md`
- 鉴权与网关：`src/Http/OpenAuth.php`、`src/Http/ScopeGateway.php`
- 路由与幂等：`src/Http/Router.php`、`src/Http/Idempotency.php`
- A1 主机兼容入口：`api/api.php`
- Docker 旧入口（计划下线，不保留兼容壳）：`api/docker.php`、`src/Modules/Docker/Open/ProvisionEndpoint.php`
- 子模块源码：`integrations/ZJMF_CBAP/module/mnbthost/`、`integrations/ZJMF_CBAP/module/mnbtdocker/`
- 契约测试：`tests/contract/README.md`、`tests/contract/cases/`
