---
title: MNBT 虚拟主机 × 魔方财务（idcsmart）对接 PRD
description: 魔方财务 server module 对接 MNBT 宝塔虚拟主机产品的产品需求文档（已实现）
---

# MNBT 虚拟主机 × 魔方财务（idcsmart）server module 对接插件 PRD

> 版本：v2.0（对齐 MNBT 1.81 固定外部契约）
> 状态：已实现
> 关联文档：[虚拟主机 × 魔方财务对接指南](../integration/idcsmart-hosting.md)、[外部 API](../api/external.md)、[V1 接口完善开发计划](./v1-api-completion-plan.md)

---

## 1. 背景与目标

### 1.1 背景

MNBT 的核心产品线是**宝塔虚拟主机分销**：通过 `api/api.php` 外部 API 完成开通（`kt`）、暂停（`zt`）、恢复（`jc`）、删除（`tz`）、续费（`xf`）、重置密码（`czmm`）、修改配额（`zjmode`）与连接测试（`cfif`），数据落库 `MN_bt`（节点）/ `MN_zj`（主机/站点）。

本 PRD 将虚拟主机作为标准服务器产品接入魔方财务（idcsmart），实现「下单 → 自动开通建站 → 前台管理 → 到期续费/暂停/删除」的完整闭环。

> 兼容性边界：MNBT 1.81 外部契约固定为 `api/api.php` 的 8 个动作，不再保留 1.83/1.84 新增的 `start/stop/ztcx` 与 Docker 外部 API。新的开放能力统一走 `/v1/open/*`。

### 1.2 两套魔方对接模块

仓库保留两份 `mnbthost` 模块，对应魔方新老两套系统，功能与 1.81 契约一致，按宿主机选择其一部署：

| 魔方系统 | 源码目录 | 部署目标 |
|---|---|---|
| 新版（ZJMF-CBAP / idcsmart_common 插件体系） | `integrations/ZJMF_CBAP/module/mnbthost/` | `public/plugins/server/idcsmart_common/module/mnbthost/` |
| 旧版（idcsmart server module） | `integrations/zjmf_finance/mnbthost/` | `/modules/servers/mnbthost/` |

### 1.3 与 Docker 对接的差异

| 维度 | Docker 容器 | 虚拟主机（本 PRD） |
|------|-------------|--------------------|
| 业务模型 | 容器（单容器/应用商店） | 宝塔站点（FTP + MySQL + 配额） |
| 开通语义 | 异步 `creating/waiting` | **同步建站**（`kt` 立即创建站点/FTP/数据库） |
| 配额管理 | cpus/mem | 空间/数据库/流量三级配额（`hxa`/`hxb`/`llmax`） |
| 状态能力 | Docker 控制台与 `/v1` 管理 | 1.81 契约无状态/启停动作，不展示状态与用量 |
| 对外 API | `/v1/open/docker/*`（旧 `api/docker.php` 已移除） | `api/api.php`（固定 1.81 的 8 个动作） |
| 节点标识 | `MN_docker_node.id` | **`MN_bt.btdh`**（宝塔开通代号） |

---

## 2. 总体架构

```
魔方财务（idcsmart 新/旧版）
  前台用户 ──下单/续费/删除──▶ 产品生命周期
      │
      ▼
mnbthost 模块（CreateAccount/Renew/Suspend/...）
      │ HTTPS POST（mn_bh/mn_key/mn_keye 鉴权）
      ▼
MNBT 外部 API：api/api.php?gn=cfif/kt/zt/jc/tz/xf/czmm/zjmode
      │
      ▼
HostProvisionService → MN_bt（节点）/ MN_zj（主机/站点）/ 宝塔 API
```

**核心模型**：虚拟主机 = 宝塔站点。`CreateAccount` 调 `kt` **立即建站**（含 FTP、数据库），配额随产品配置选项落库；业务实现集中在 `src/Modules/Host/Open/HostProvisionService.php`。

---

## 3. 魔方侧：模块设计

### 3.1 商品配置项

| key | 类型 | 默认 | 单位 | 说明 |
|-----|------|------|------|------|
| `webdx` | text | 500 | MB | 网站空间 |
| `sqldx` | text | 100 | MB | 数据库空间 |
| `sizemax` | text | 0 | GB（0=不限） | 月流量上限，下发 `sizemax` / `ll` |
| `ymbds` | text | 1 | 个 | 域名绑定上限 |
| `console_url` | text | 空 | — | 用户控制台地址，留空按服务器地址拼接 `/user/login.php` |

> 新版模块会读取配置项单位并自动换算为 MNBT 口径（空间 MB、流量 GB）。

### 3.2 服务器字段映射

| 魔方服务器字段 | 用途 | MNBT 侧 |
|---|---|---|
| `server_ip` / `server_host` | API 主机 | MNBT 站点域名 |
| `port` | API 端口 | 80/443 |
| `secure` | HTTPS | 按站点是否 HTTPS |
| `server_username` | 节点编号 | **`MN_bt.btdh`**（宝塔开通代号，非自增 id） |
| `server_password` | 调用密钥 | `md5(ktmy . qmk)`（后台「系统管理 → 旧版API」→「节点调用密钥」选择节点后查看） |
| `accesshash` | 系统 API 密钥 | `$conf['api']` |

API 地址 = `{scheme}://{host}[:port]/api/api.php`，由模块自动拼装。

### 3.3 方法映射

| 魔方方法 | MNBT gn | 关键入参 | 说明 |
|----------|---------|----------|------|
| `TestLink` | `cfif` | username=`test` | 验证域名连通性与两组密钥 |
| `CreateAccount` | `kt` | username、password、`webdx`/`sqldx`/`sizemax`/`ymbds`、`dqtime`=nextduedate（永久传 `0`） | **开通即建站**（FTP+数据库+站点） |
| `SuspendAccount` | `zt` | username | 停站点+FTP，`qk=false` |
| `UnsuspendAccount` | `jc` | username | `qk=true`，恢复站点+FTP |
| `TerminateAccount` | `tz` | username | 删站点 + 删 `MN_zj` 行 |
| `Renew` | `xf` | username、`setdate`=nextduedate | 更新到期时间，未来日期自动解除暂停 |
| `ChangePackage` | `zjmode` | username、`websize`/`sqlsize`/`ll` | 三项配额全量覆盖 |
| `CrackPassword` | `czmm` | username、`$new_pass` | 重置 FTP+控制面板密码 |

**约定**：
- `POST {api_url}?gn=<动作>`，表单携带 `mn_bh`（btdh）、`mn_key`、`mn_keye`、`mn_vs=15`、`username`。
- 成功判定：MNBT 返回 `code==200` 且 `success==true`。
- 用户名使用魔方 `domain`；不足 6 位或含特殊字符时模块按规则兜底（如 `mnbt + 产品ID`）。密码为空时随机生成。
- 配额单位：`websize`/`sqlsize` 为 MB，`ll` 为 GB，以 MNBT 源码口径为准。

### 3.4 前台能力

- **主机信息** 面板：FTP 账号、密码（默认掩码，支持显示切换与一键复制）、控制台地址（复制 + 跳转）。
- **打开主机控制台** 按钮：返回控制台 URL 跳转。
- 未开通（无主机关联）时面板与按钮自动隐藏，自定义 `console` 方法也会拒绝执行。
- MNBT 1.81 契约不提供状态查询/配额用量/站点启停，模块不展示主机状态与用量，也不提供开机/关机按钮；启停统一由暂停（`zt`）/解除暂停（`jc`）承载。

---

## 4. MNBT 侧：1.81 外部 API 契约

`api/api.php` 固定保留 1.81 的 8 个动作，响应沿用 `{success,code:100|200|300,msg}`，不引入 `/v1` 的 `{data,meta}` 包络或数值 `ErrorCode`：

| gn | 动作 | 魔方对应 |
|----|------|----------|
| `cfif` | 连接验证 | TestLink |
| `kt` | 开通主机（建站+FTP+数据库） | CreateAccount |
| `zt` | 暂停（停站点+FTP） | SuspendAccount |
| `jc` | 恢复 | UnsuspendAccount |
| `xf` | 续费（`setdate`） | Renew |
| `tz` | 删除（删站点+删行） | TerminateAccount |
| `czmm` | 重置密码 | CrackPassword |
| `zjmode` | 修改配额（`websize`/`sqlsize`/`ll`） | ChangePackage |

> 1.83/1.84 的 `start`/`stop`/`ztcx`、`api_compat` 开关与 Docker 外部 API 均已移除；`api/api.php` 仅做配置/版本/密钥校验、`gn` 映射与响应输出，业务行为由 `HostProvisionService` 统一承载。

---

## 5. 安全设计

| 项 | 方案 |
|----|------|
| 鉴权 | 系统密钥（`mn_key`）+ 节点调用密钥 md5（`mn_keye`）+ 节点校验（`MN_bt.btdh`） |
| 密钥存储 | 魔方侧 `server_password`（调用密钥）、`accesshash`（系统密钥），不回显不落日志 |
| 日志 | 生命周期日志仅记录用户名与动作，不记录密码/密钥；调用密钥加密存储 |
| 越权 | `username` 定位 `MN_zj` 主机记录，无异常跨用户访问路径 |
| 传输 | HTTPS 建议项；模块允许自签证书并固定 TLS 1.2 重试 |
| 错误提示 | 网络类错误脱敏返回固定中文文案，MNBT 业务提示原样透传并替换敏感值 |

---

## 6. 安装部署与配置

### 6.1 安装模块

按 §1.2 选择与魔方系统对应的源码目录复制到部署路径，清魔方缓存后后台「产品 → 服务器」确认模块出现「梦奈宝塔虚拟主机」。

### 6.2 服务器接口设置

| 字段 | 值 |
|------|-----|
| 服务器 IP/域名 | MNBT 站点域名 |
| 端口 | 80/443 |
| 用户名 | `MN_bt.btdh`（宝塔开通代号，⚠️ 非自增 id） |
| 密码 | 调用密钥 `md5(ktmy . qmk)`（必填，后台「系统管理 → 旧版API」→「节点调用密钥」选择节点后获取） |
| Access Hash | 系统 API 密钥（`$conf['api']`） |
| SSL | 按站点是否 HTTPS 勾选 |

### 6.3 产品关联模块

后台「产品 → 添加产品」→ 类型「服务器产品」→ 模块「梦奈宝塔虚拟主机」→ 配置产品配额（网站空间/数据库空间/流量/域名数/控制台地址）。

### 6.4 联调验证流程

1. 前台下单 → 支付 → 开通 → MNBT 侧出现站点（含 FTP/数据库），前台出现主机信息面板。
2. 后台执行 暂停/恢复/续费/删除/改密/升降级 → MN_zj 状态、到期时间与配额正确变化。
3. 前台重置密码后新密码可登录 FTP 与面板，面板显示同步更新。
4. 重复执行开通/删除无副作用（幂等）。

---

> 附录（实现验收、决策、风险与部署速览）见 [hosting-idcsmart-appendix.md](./hosting-idcsmart-appendix.md)。
