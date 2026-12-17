---
title: 魔方财务 × 虚拟主机对接
description: 将梦奈宝塔虚拟主机作为标准服务器产品接入魔方财务（idcsmart）的完整指南
---

# 魔方财务 × 虚拟主机对接

将梦奈宝塔虚拟主机作为标准服务器产品接入魔方财务（idcsmart），实现"产品 → 自动开通 → 前台管理 → 到期续费/删除"的完整闭环。

> 仓库保留两套魔方财务对接模块，分别对应新老系统，功能与对接契约一致，按宿主机选择其一部署：
> - 新版（ZJMF-CBAP / idcsmart_common 插件体系）：`integrations/ZJMF_CBAP/module/mnbthost/`
> - 旧版（idcsmart server module）：`integrations/zjmf_finance/mnbthost/`
>
> 详见 PRD：[虚拟主机×魔方财务对接 PRD](../prd/hosting-idcsmart.md)

---

## 架构

```
魔方财务（idcsmart）
  前台用户 ──下单/续费/删除──▶ 产品生命周期
      │
      ▼
/modules/servers/mnbthost/mnbthost.php
  (server module：CreateAccount/Renew/...)
      │ HTTPS POST（mn_bh/mn_key/mn_keye 鉴权）
      ▼
MNBT 外部 API：api/api.php (gn=cfif/kt/zt/jc/tz/xf/czmm/zjmode)
      │
      ▼
MN_bt（节点）/ MN_zj（主机/站点）
```

**核心模型**：虚拟主机 = 宝塔站点。`CreateAccount` 调 `kt` **立即建站**（含 FTP、数据库），配额（网站空间/数据库空间/流量）随产品配置选项落库。

> MNBT `api/api.php` 固定保留 1.81 的 8 个动作，1.83/1.84 新增的 `start/stop/ztcx` 与 Docker 外部 API 已下线；新的对接能力统一走 `/v1/open/*`。

---

## 服务器接口设置

| 魔方服务器字段 | MNBT 对应 | 说明 |
|---------------|----------|------|
| 服务器 IP/域名 | MNBT 域名 | 站点地址 |
| 端口 | 80/443 | |
| **用户名** | `MN_bt.btdh` | ⚠️ 宝塔开通代号，**不是自增 id** |
| **密码** | `md5(ktmy . qmk)` | 调用密钥，必填（节点 ktmy/qmk 添加时自动生成） |
| **Access Hash** | 系统 API 密钥 | `$conf['api']` |
| SSL | 按站点 HTTPS | |

### 获取调用密钥

MNBT 后台「宝塔列表」→ 找到节点 → **ktmy 列**点击图标，显示 `md5(ktmy.qmk)`。

---

## 产品配置（ConfigOptions）

| key | 类型 | 默认 | 说明 |
|-----|------|------|------|
| `webdx` | text | 500 | 网站空间（MB） |
| `sqldx` | text | 100 | 数据库空间（MB） |
| `sizemax` | text | 0 | 流量上限（0=不限） |
| `ymbds` | text | 1 | 域名绑定上限 |
| `console_url` | text | 空 | 用户控制台地址 |

---

## 模块方法映射

| 魔方操作 | MNBT gn | 说明 |
|----------|---------|------|
| 开通 | `kt` | 开通即建站（FTP+数据库+站点），username=魔方 domain |
| 暂停 | `zt` | 停站点+FTP，qk=false |
| 恢复 | `jc` | qk=true，恢复站点+FTP |
| 删除 | `tz` | 删站点+删 `MN_zj` 行 |
| 续费 | `xf` | 更新到期时间（setdate=nextduedate；未来日期自动解停） |
| 升降级 | `zjmode` | 更新空间/数据库/流量配额（三项全量覆盖） |
| 改密 | `czmm` | 重置 FTP+控制面板密码 |
| 测试连接 | `cfif` | 验证域名与密钥连通性 |

---

## 前台功能

- **主机信息** 选项卡：控制台地址/账号/密码（一键复制）
- **打开主机控制台** 按钮：跳转用户控制台

> MNBT 1.81 契约不提供状态查询/站点启停动作；模块不展示主机状态/配额用量，也不提供开机/关机按钮，暂停与解除暂停统一通过 `zt`/`jc` 完成。

---

## 接入 `/v1/open/hosts/*`（推荐新对接）

既有 `mnbthost` 子模块仍走冻结的 1.81 `api/api.php`（A1）；新对接或子模块 v2 应改用开放 API `/v1/open/hosts/*`（H1–H11）：

1. 后台进入「系统管理 → API 密钥」（`/settings/api`，对应 `/v1/admin/open-keys`），点击「创建密钥」并选择 `channel=host`，`node_ref` 选择或填写目标节点 `MN_bt.btdh`（与服务器配置中的用户名一致）；响应中的 `secret` 只显示一次，请立即保存
2. 每次请求携带 `X-MNBT-Key`、`X-MNBT-Timestamp`（Unix 秒）与 `X-MNBT-Signature`（`HMAC-SHA256(secret, "METHOD\nPATH\nTIMESTAMP\nRAW_BODY")`，十六进制小写）；节点由密钥绑定决定，不再传递 `mn_bh`/`mn_key`/`mn_keye`/`mn_vs`
3. 动作映射：连接验证 `POST /v1/open/hosts/verify`、开通 `POST /v1/open/hosts`、状态/配额 `GET /v1/open/hosts/{username}`、暂停/恢复 `suspend`/`unsuspend`、续费 `renew`、删除 `DELETE`、配额 `PUT .../quota`（可选字段缺省不覆盖）、改密 `POST .../password`、站点启停 `start`/`stop`
4. 写操作统一携带稳定 `X-Request-Id`（重试复用）以获得幂等回放；相同请求 ID 不同参数返回 `3100`
5. 密钥可随时在后台启停或轮换（`rotate`），旧 secret 立即失效；请按密钥轮换周期同步更新对接端配置

签名示例与测试环境变量见 [契约基线说明](../../tests/contract/README.md)。

---

## 注意事项

- 用户名使用魔方 `domain`（随机主机名），与 MNBT 现有用户不冲突
- 虚拟主机开通为**同步建站**，无 `creating/waiting` 中间态（与 Docker 不同）
- 配额单位为 MB（月流量口径以 MNBT 源码为准）
- 建站目录按宝塔节点单独设置（「节点与宝塔 → 宝塔列表」编辑节点），留空回退系统默认目录
- 部署说明见各模块自带文档：`integrations/ZJMF_CBAP/module/mnbthost/使用说明.md`、`integrations/zjmf_finance/mnbthost/README.md`
