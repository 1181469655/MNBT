---
title: MNBT 虚拟主机 × 魔方财务（idcsmart）对接 PRD — 附录
description: 虚拟主机×魔方财务 PRD 的附录：验收清单、决策点、风险与开放问题，及部署配置速览
---

# MNBT 虚拟主机 × 魔方财务（idcsmart）对接 PRD — 附录

> 本文为 [虚拟主机×魔方财务 PRD](./hosting-idcsmart.md) 的附录部分，含验收清单、决策点、风险与部署配置速览。

---

## 7. 验收清单

- [ ] 模块出现在服务器接口模块下拉列表（显示名：梦奈宝塔虚拟主机）
- [ ] 服务器接口保存成功，「测试连接」（`cfif`）返回连接成功
- [ ] 商品关联模块后 5 个配置项正常展示并可保存
- [ ] 下单支付后执行「开通」，MNBT 侧出现站点/FTP/数据库，前台出现主机信息面板
- [ ] 暂停（`zt`）后站点与 FTP 停止；解除暂停（`jc`）后恢复
- [ ] 续费（`xf`）后 MNBT 侧到期时间更新
- [ ] 升降级（`zjmode`）后 MNBT 侧配额更新
- [ ] 重置密码（`czmm`）后新密码可登录 FTP 与面板，前台显示同步更新
- [ ] 删除（`tz`）后 MNBT 侧主机记录消失，前台面板自动隐藏
- [ ] 重复执行开通/删除无副作用（幂等）

---

## 8. 决策点

| # | 决策 | 结论 |
|---|------|------|
| D1 | 模块命名 | `mnbthost`，显示名「梦奈宝塔虚拟主机」；新老魔方各一份模块目录，二选一部署 |
| D2 | 用户名来源 | 魔方 `domain`（随机主机名）；长度不足或过滤后过短时兜底 `mnbt + 产品ID` |
| D3 | 节点标识 | `MN_bt.btdh`（开通代号），非自增 id |
| D4 | 配额单位 | 以 MNBT 源码为准：空间 MB、月流量 GB；新版模块按配置项单位自动换算 |
| D5 | 站点启停 | 仅通过 `zt`/`jc` 控制 `qk` 与站点/FTP 启停；1.81 契约不新增 `start`/`stop` |
| D6 | 状态与用量 | 1.81 契约不提供 `ztcx`/`sy`，模块不展示状态与配额用量 |
| D7 | 外部 API 兼容 | `api/api.php` 固定 1.81 的 8 个动作与 `{success,code,msg}` 形状，业务统一由 `HostProvisionService` 承载；新版能力走 `/v1/open/*` |

---

## 9. 风险与开放问题

| # | 风险/问题 | 影响 | 应对 |
|---|-----------|------|------|
| R1 | `MN_bt.btdh` 与 `MN_docker_node.id` 混淆 | 配错节点导致鉴权失败 | 文档与错误提示中显式标注 |
| R2 | 魔方 `domain` 过短或含特殊字符 | 开通失败 | 模块自动过滤并兜底 `mnbt + 产品ID`，满足账号 ≥6 位 |
| R3 | `zjmode` 三项配额全量覆盖语义 | 升降级时未变更项被重置 | ChangePackage 始终全量下发网站空间/数据库空间/月流量三项 |
| R4 | 自签 SSL 证书导致握手失败 | 测试连接/生命周期请求失败 | 模块允许自签证书并做 TLS 1.2 重试与 HTTP 探测提示 |
| Q1 | 商品配置项单位与 MNBT 口径不一致 | 配额下发偏差 | 新版模块读取配置项单位自动换算为 MB/GB |

---

## 10. 部署配置速览

> 完整部署说明见模块自带文档：
> - 新版魔方：`integrations/ZJMF_CBAP/module/mnbthost/使用说明.md`
> - 旧版魔方：`integrations/zjmf_finance/mnbthost/README.md`

### 前置条件

- **魔方财务**：已安装并正常运行（按版本选择对应模块）
- **MNBT**：`api/api.php` 固定提供 1.81 的 `cfif/kt/zt/jc/tz/xf/czmm/zjmode` 8 个动作（部署时确保服务器文件为最新版）
- MNBT 后台已配置宝塔节点（`MN_bt`，含 `btdh` 开通代号），并开启系统 API

### 安装模块

- 新版魔方：将 `integrations/ZJMF_CBAP/module/mnbthost/` 部署至 `public/plugins/server/idcsmart_common/module/mnbthost/`
- 旧版魔方：将 `integrations/zjmf_finance/mnbthost/` 复制到 `/modules/servers/mnbthost/`

清魔方缓存后确认模块出现「梦奈宝塔虚拟主机」。

### 服务器接口设置

| 字段 | 值 |
|------|-----|
| 服务器 IP/域名 | MNBT 站点域名 |
| 端口 | 80/443 |
| **用户名** | `MN_bt.btdh`（宝塔开通代号，⚠️ 不是自增 id！） |
| **密码** | **调用密钥** `md5(ktmy . qmk)`（⚠️ 必填） |
| **Access Hash** | 系统 API 密钥（`$conf['api']`） |
| SSL | 按站点是否 HTTPS 勾选 |

> 调用密钥获取：MNBT 后台「系统管理 → 旧版API」→「节点调用密钥」→ 选择对应节点后显示并复制 `md5(ktmy.qmk)`。

### 产品配额

| 配置项 | 说明 |
|--------|------|
| 网站空间 | MB（开通 `webdx`） |
| 数据库空间 | MB（开通 `sqldx`） |
| 月流量 | GB，0=不限（开通 `sizemax`） |
| 域名绑定数 | 个（开通 `ymbds`） |
| 控制台地址 | 用户控制台 URL，留空自动拼接 `/user/login.php` |
