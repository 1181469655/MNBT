---
title: API 路由参考总览（自动生成）
description: MNBT 核心路由统一响应包络、错误码命名空间、非 JSON 通道与冻结边界说明
---

# API 路由参考总览

> 本文件由 `php tools/gen-api-docs.php` 根据 `Router::routes(null)` 路由元数据自动生成，请勿手工修改。
> 修改 `src/Http/routes.php` 或 `src/Modules/*/routes.php` 中的路由元数据后重新生成；`php tools/gen-api-docs.php --check` 用于校验文档与路由表一致且 100% 覆盖。

## 覆盖统计

共 235 条核心路由，按 scope 分布（按 scope 字母序）：

| Scope | 路由数 |
| --- | --- |
| `admin` | 106 |
| `docker` | 18 |
| `open` | 25 |
| `public` | 3 |
| `user` | 83 |

完整路由清单见 [API 路由参考（routes.md）](./routes.md)。

## 统一响应包络（PRD §4.6.3）

新通道（内部 `/v1`、`/v1/open`、`/v1/public`）只使用一种 JSON 包络，`Content-Type` 固定为 `application/json; charset=UTF-8`，错误同样输出 JSON：

```json
{
  "success": true,
  "code": 0,
  "msg": "ok",
  "data": null,
  "meta": {
    "request_id": "…",
    "ts": 0
  }
}
```

- `success`：仅当 `code = 0` 时为 `true`
- `code`：数值错误码，命名空间见下表（定义在 `src/Http/ErrorCode.php`）
- `msg`：可读消息，未指定时取 `ErrorCode::defaultMessage($code)`
- `data`：无内容时为 `null`；字段级校验错误放在 `data.errors`
- `meta`：`request_id` 与 `ts`，用于日志串联

## 错误码命名空间（PRD §4.6.4）

| 区段 | 含义 | HTTP 状态 |
| --- | --- | --- |
| `0` | 成功 | 200 |
| `1000-1999` | 未认证 / 无权限（`1000` 401、`1100` 403） | 401 / 403 |
| `2000-2999` | 参数校验失败（`2000` 400、`2100` 422） | 400 / 422 |
| `3000-3999` | 资源不存在 / 冲突（`3000` 404、`3100` 409） | 404 / 409 |
| `4000-4999` | 业务规则拒绝 | 409 |
| `5000-5999` | 服务端或依赖异常（`5000` 500、`5100` 502） | 500 / 502 |
| `9000-9999` | 插件自定义（须在插件文档登记） | 400 |

> 写操作幂等键（`idempotent = 是`，仅 `response=json` 的写方法生效）：支持请求头 `X-Request-Id` 或参数 `request_id`；非法键 `2000`，同键不同参数冲突 `3100`，详见 `tests/contract/README.md`。

## 响应类型与非 JSON 通道

`response` 取值与 `Router::dispatch()` 行为：

| response | 说明 |
| --- | --- |
| `json`（默认） | 统一 JSON 包络；数组自动 `Response::ok()`，未捕获异常输出 `5000` |
| `html` | 不套 JSON 包络，`Content-Type: text/html; charset=UTF-8`，内容原样输出 |
| `text` | 不套 JSON 包络，`Content-Type: text/plain; charset=UTF-8`，内容原样输出 |
| `stream` | 由 handler 自行输出响应头与流内容 |
| `file` | 由 handler 自行输出下载头与文件内容 |

当前非 JSON 核心路由（共 9 条）：

| Method | Path | Response | Summary |
| --- | --- | --- | --- |
| GET | `/v1/admin/files/download/addon` | file | 下载魔方对接插件包 |
| GET | `/v1/admin/files/download/export` | file | 下载文件导出包 |
| GET | `/v1/admin/files/download/program` | file | 下载一键部署程序包 |
| GET | `/v1/public/program-images/{dir}/{file}` | file | 读取程序截图（公开只读） |
| POST | `/v1/user/pay` | html | 发起订单支付（HTML 输出） |
| GET | `/v1/user/site/rewrite` | text | 读取伪静态规则（纯文本） |
| GET | `/v1/user/sso/login` | html | 用户端一键登录（浏览器表单入口） |
| POST | `/v1/user/sso/login` | html | 用户端一键登录（浏览器表单入口） |
| GET | `/v1/user/sso/logout` | html | 用户端一键注销（跳转） |

## 旧文档与 A 类冻结边界

`docs/api/` 下的 `admin.md`、`user.md`、`external.md`、`plugin.md`、`functions.md`、`database.md`、`overview.md`、`docker.md`、`docker-console.md`、`docker-mofang.md` 为重构前存量协议文档，顶部已加冻结标注，仅作历史与外部契约参考，不再作为新增接口依据。

- **A1 `api/api.php`**：外部对接（魔方模块）旧协议冻结兼容，错误文案、`code` 取值（`100/200/300`）、参数名与 `mn_vs` 不改。
- **A2 `/app/v1`**：移动端旧契约冻结兼容，只加字段，`meta` 只扩不缩。
- **A9 插件既有路由**：`mnbt_register_route` 110 条 / `mnbt_register_ajax` 71 条保持冻结，仍由插件引擎按原语义执行，不在本核心路由清单内。
- **Q9 插件公开 API**：新插件公开接口统一由内核托管于 `/v1/ext/{plugin}/{resource}`（scope=`ext`），`ext` scope 的内核支持随后续任务落地，当前核心路由表尚无 `ext` 路由。
- **内部 `/v1` 通道**：按 P2-2 统一为上述包络，不再保留旧 `?gn=` 响应形状；验证码 `/v1/public/captcha` 保持第三方组件协议原形状（`response=json` 表示沿用 Router 字符串输出语义，不套统一包络）。

## 生成与校验

```bash
# 生成 docs/api/generated/overview.md 与 docs/api/generated/routes.md
php tools/gen-api-docs.php

# 只检查不写文件：核对文档与路由表一致且 100% 覆盖（缺路由/多路由/内容漂移均非 0 退出）
php tools/gen-api-docs.php --check

# 输出到标准输出（不写文件）
php tools/gen-api-docs.php --stdout
```

- 输入来源：定义 `IN_CRONLITE` 后加载 `mail/vendor/autoload.php`、`src/Http/routes.php`、`src/Modules/routes.php`，读取 `\MNBT\Http\Router::routes(null)`。
- 元数据校验：`summary` 非空、`response` 属于 `json|html|text|stream|file`、`tags` 非空字符串数组、`errors` 整数数组、`idempotent` 布尔；不满足直接报错并非 0 退出。
- 排序：按 `scope` → `path` → `method` 字母序；输出不含时间戳等易变字段，重复生成无 diff。
- 路由参考：[API 路由参考（routes.md）](./routes.md)
