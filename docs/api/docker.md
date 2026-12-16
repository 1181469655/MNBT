---
title: Docker API
description: Docker 容器服务 API（用户控制台、后台管理、容器生命周期）
---

::: warning 存量文档（旧协议 · A 类冻结兼容）
本文档描述重构前的旧接口协议与存量实现，仅作历史与外部契约参考，不再作为新增接口依据。当前内部 `/v1` 接口以统一包络与自动生成的 [API 路由参考](./generated/routes.md)（[生成说明与统一包络](./generated/overview.md)）为准；A1 `api/api.php`、A2 `/app/v1`、A9 插件既有路由仍按旧契约冻结兼容。
:::

# Docker API（V1.83）

> **版本**：V1.83  
> **更新日期**：2026-08-04  
> **适用范围**：MNBT Docker 模块的用户控制台 API、后台管理与容器生命周期（Docker 不提供外部开通 API，第三方对接走 `/v1/open/docker/*`）

> 本文档由原 API.md §8 与 Docker_API.md 合并去重而来。宝塔 Docker API 封装（bt_docker）、认证机制与数据库表结构见 [Docker 控制台与内部实现](./docker-console.md)。

## 1. 架构概述

```
第三方平台 / 插件
    │
    │ POST /v1/open/docker/*（HMAC 签名，见 API 路由参考）
    ▼
┌──────────────────────────────────────────────────┐
│                    MNBT 系统                       │
│                                                    │
│  ┌──────────────────────────────────────────────┐│
│  │     docker/ (用户控制台)                      ││
│  │  ├─ /v1/docker/* (AJAX 路由)                  ││
│  │  ├─ console.php (我的容器)                     ││
│  │  ├─ appstore.php (应用商店)                    ││
│  │  ├─ image.php (镜像管理)                      ││
│  │  ├─ volume.php (存储卷)                       ││
│  │  └─ compose.php (Compose)                     ││
│  └──────────────┬───────────────────────────────┘│
│                 │                                 │
│  ┌──────────────▼───────────────────────────────┐ │
│  │            src/Support/BtDocker.php           │ │
│  │          (宝塔 Docker API 封装)                │ │
│  └──────────────────────┬───────────────────────┘ │
│                         │                          │
│                  MN_docker_* 表                     │
│              (node/user/plan/order)                │
└─────────────────────────┼──────────────────────────┘
                          │
                          │ HTTP API (签名)
                          ▼
              ┌───────────────────────┐
              │   宝塔面板 Docker 模块  │
              │  (独立于网站管理)       │
              └───────────────────────┘
```

**核心概念**：

- **单容器模型**：每个 Docker 账户最多创建一个容器，通过 `MN_docker_user.service_name` + `container_id` 锚定
- **独立认证**：Docker 控制台使用 `docker_token` cookie，与 `admin_token`/`user_token` 完全隔离
- **独立节点**：Docker 节点存于 `MN_docker_node` 表，与 `MN_bt`（网站宝塔节点）解耦

---

## 3. 内部 API（用户控制台）

**入口**：`/v1/docker/*`（`index.php?_r=/v1/docker/...`，P1 起由 `src/Modules/Docker` 的 Console 控制器承载）  
**认证**：`docker_token` cookie（`POST /session` 除外）  
**CSRF**：除 `GET/HEAD/OPTIONS` 外的请求需携带 CSRF Token（`X-CSRF-Token` 头或 `_csrf` 字段），由 `mnbt_csrf_validate_request()` 验证

### 3.0 路由对照

| 方法 | 路径 | 原 `gn` |
|------|------|---------|
| POST | `/v1/docker/session` | `login` |
| DELETE | `/v1/docker/session` | `logout` |
| GET | `/v1/docker/container` | `my_container` |
| POST | `/v1/docker/container/start` | `container_start` |
| POST | `/v1/docker/container/stop` | `container_stop` |
| POST | `/v1/docker/container/restart` | `container_restart` |
| DELETE | `/v1/docker/container` | `container_remove` |
| GET | `/v1/docker/container/ports` | `container_ports` |
| GET | `/v1/docker/apps` | `app_list` |
| POST | `/v1/docker/apps` | `app_create` |
| GET | `/v1/docker/apps/{appname}` | `app_detail` |
| GET | `/v1/docker/apps/{appname}/dependence` | `app_dependence` |
| GET | `/v1/docker/images` | `image_list` |
| GET | `/v1/docker/volumes` | `volume_list` |
| GET | `/v1/docker/compose` | `compose_list` |
| GET | `/v1/docker/proxies` | `proxy_list` |
| POST | `/v1/docker/proxies` | `proxy_create` |
| DELETE | `/v1/docker/proxies/{id}` | `proxy_delete` |

响应形状沿用旧接口：`{success, code, msg, ...extra}`（下文示例省略 `success` 字段）。

### 3.1 登录 / 登出

#### 登录

```
POST index.php?_r=/v1/docker/session
```

| 参数 | 说明 |
|------|------|
| `username` | Docker 账号 |
| `password` | 密码 |
| `MNBT_CSRF_TOKEN` | CSRF Token |

**响应**：

```json
{"code": 200, "msg": "登录成功"}
```

#### 登出

```
DELETE index.php?_r=/v1/docker/session
```

### 3.2 我的容器

```
GET index.php?_r=/v1/docker/container
```

**无需额外参数**（自动读取当前用户信息）。

**响应**：

```json
{
  "code": 200,
  "msg": "ok",
  "container": {
    "service_name": "mnbt_test",
    "appname": "frps",
    "apptitle": "FRP 服务端",
    "appdesc": "专注于内网穿透的高性能反向代理应用",
    "status": "running",
    "port": ["29369", "26219", "36043", "41074"],
    "server_ip": "150.158.137.178",
    "host_ip": "0.0.0.0",
    "container_id": "b0a0d1bb7d53...",
    "m_version": "latest",
    "s_version": "",
    "version": "latest",
    "home": "https://github.com/snowdreamtech/frp",
    "appinfo": [
      {"fieldKey": "frps_web_port", "fieldTitle": "frp服务器web端口", "fieldValue": "29369"},
      {"fieldKey": "frps_server_port", "fieldTitle": "frp服务器端口", "fieldValue": "26219"}
    ]
  },
  "me": {
    "id": 1,
    "username": "test",
    "container_status": "running",
    "container_id": "b0a0d1bb7d53...",
    "service_name": "mnbt_test",
    "app_name": "frps",
    "container_spec": "{...}",
    "qk": "active",
    "datae": "0000-00-00"
  },
  "node": {
    "btip": "150.158.137.178",
    "ptl": "true"
  }
}
```

**`container` 字段说明**（来自宝塔 `get_installed_apps` 接口）：

| 字段 | 说明 |
|------|------|
| `service_name` | 服务名（容器的唯一标识，创建时传入） |
| `appname` | 应用英文名 |
| `apptitle` | 应用中文名 |
| `appdesc` | 应用简介 |
| `status` | 容器状态（`running` / `stopped` / `creating`） |
| `port` | 端口数组（宿主机端口，如 `["29369","26219"]`） |
| `server_ip` | 节点外网 IP |
| `host_ip` | 容器绑定的 host IP |
| `container_id` | Docker 容器 ID（64 位 hex） |
| `m_version` | 主版本号 |
| `s_version` | 子版本号 |
| `version` | 完整版本号 |
| `home` | 应用主页链接 |
| `appinfo` | 应用参数数组，每项含 `fieldKey`/`fieldTitle`/`fieldValue` |

**`container_status` 枚举**：

| 值 | 含义 |
|-----|------|
| `none` | 未创建容器 |
| `creating` | 创建中（前端每 8 秒轮询此接口） |
| `running` | 运行中 |
| `stopped` | 已停止 |

### 3.3 容器启停

```
POST index.php?_r=/v1/docker/container/start
POST index.php?_r=/v1/docker/container/stop
POST index.php?_r=/v1/docker/container/restart
```

**无需参数**（自动操作当前用户的容器）。

**响应**：

```json
{"code": 200, "msg": "操作完成", "raw": {...}}
```

### 3.4 应用商店

#### 应用列表

```
GET index.php?_r=/v1/docker/apps
```

返回宝塔应用市场全部应用（约 291 个），每项含 `appname`/`apptitle`/`apptype`/`appversion`/`depend`/`env`/`field`。

#### 应用详情

```
GET index.php?_r=/v1/docker/apps/{appname}
```

| 参数 | 说明 |
|------|------|
| `appname` | 应用英文名（路径参数） |

#### 依赖查询

```
GET index.php?_r=/v1/docker/apps/{appname}/dependence
```

| 参数 | 说明 |
|------|------|
| `appname` | 应用英文名（路径参数） |

### 3.5 创建应用（开通容器）

```
POST index.php?_r=/v1/docker/apps
```

**单容器限制**：已有容器的用户调用此接口会返回错误。

**请求体**：

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `app_name` | string | 是 | 应用英文名（如 `frps`、`wordpress`） |
| `m_version` | string | 是 | 主版本号（如 `latest`、`8`） |
| `s_version` | string | 否 | 子版本号（如 `0`、`7.2`），无子版本时留空 |
| `cpus` | int | 否 | CPU 核数限制（0=不限制，受套餐上限约束） |
| `memory_limit` | int | 否 | 内存限制 MB（0=不限制，受套餐上限约束） |
| `allow_access` | string | 否 | 是否允许外部访问（`"1"` 或 `"0"`） |
| 其他 | string | 否 | 应用专属参数（如 `frps_web_port`、`frps_password` 等），由前端表单动态生成 |

**`service_name` 自动生成**：`mnbt_` + 用户名净化（去除非字母数字 → 小写 → 截取前 20 位）。

**成功响应**：

```json
{
  "code": 200,
  "msg": "应用创建请求已提交，请耐心等待 1-5 分钟初始化",
  "service_name": "mnbt_test"
}
```

创建后系统自动设置 `container_status='creating'`，前端每 8 秒轮询 `GET /v1/docker/container` 检查状态。

### 3.6 镜像 / 存储卷 / Compose

```
GET index.php?_r=/v1/docker/images     → 镜像列表
GET index.php?_r=/v1/docker/volumes    → 存储卷列表
GET index.php?_r=/v1/docker/compose    → Compose 模板 + 项目列表
```

**无需额外参数。**

---

## 4. 后台管理接口

需管理员登录，入口 `admin/ajax.php`，指令前缀 `docker_`：

| `gn` | 说明 |
|------|------|
| `docker_user_list` | 用户列表（bootstrap-table） |
| `docker_user_add` / `docker_user_edit` / `docker_user_del` | 用户增改删 |
| `docker_user_reset` | 重置密码 |
| `docker_user_pause` / `docker_user_resume` | 暂停/恢复 |
| `docker_plan_list` / `docker_plan_add` / `docker_plan_edit` / `docker_plan_del` | 套餐管理 |
| `docker_node_config` | 节点 Docker 配置（get_config） |
| `docker_node_containers` | 节点容器列表 |
| `docker_options` | 节点/套餐下拉数据 |

---

## 5. 容器生命周期

```
用户开通 Docker 账户（外部 API 或管理后台）
    │
    │ qk=active, container_status=none
    ▼
用户登录控制台 → 应用商店选择应用 → 创建容器
    │
    │ 调用 bt_docker::app_create()
    │ container_status=creating
    ▼
宝塔异步安装（1-5 分钟）
    │
    │ 前端每 8 秒轮询 my_container → installed_apps()
    ▼
status=running → container_status=running（同步到 MN_docker_user）
    │
    ├─ 用户操作：停止 → stopped / 启动 → running / 重启
    │
    └─ 到期处理（Cron 每天执行）：
        │
        ├─ active 且到期 → qk=expired, expired_at=到期时间
        │
        ├─ expired 满 7 天 → 删除节点容器 → qk=pruned, prune_due=当天
        │
        └─ pruned 满 7 天 → 物理删除用户行
```

### 到期软删定时任务

```bash
# 建议每 30 分钟执行
// HMAC 签名（±300 秒有效）
php -r '$t=time();echo file_get_contents("http://your-domain/docker_cron.php?t=".$t."&sign=".hash_hmac("sha256","docker_cron|".$t,"YOUR_API_KEY"));'
```

三阶段软删：`active→expired`（到期）→ `pruned`（满 7 天删容器）→ 物理删除（再满 7 天）。

---

## 相关文档

- [Docker 控制台与内部实现](./docker-console.md) —— 宝塔 Docker API 封装、认证机制、数据库表结构
- 产品设计：[../prd/docker.md](../prd/docker.md)
- 测试：[../prd/docker-test.md](../prd/docker-test.md)
- 主题：[../development/theme/index.md](../development/theme/index.md)
- 宝塔 Docker API 文档：https://docs.bt.cn/api/docker/
