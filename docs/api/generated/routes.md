---
title: API 路由参考（自动生成）
description: 由核心路由表元数据生成的完整路由清单，按 scope 分组
---

# API 路由参考

> 本文件由 `php tools/gen-api-docs.php` 根据 `Router::routes(null)` 自动生成，请勿手工修改。
> 共 256 条核心路由（按 scope 字母序分组，组内按 path、method 字母序）；统一包络、错误码与冻结边界见 [总览](./overview.md)。

## Scope 分布

| Scope | 路由数 |
| --- | --- |
| `admin` | 127 |
| `docker` | 18 |
| `open` | 25 |
| `public` | 3 |
| `user` | 83 |

## `admin`（127 条）

| Method | Path | Summary | Auth | Response | Tags | Errors | Idempotent |
| --- | --- | --- | --- | --- | --- | --- | --- |
| POST | `/v1/admin/ajax` | 管理端插件 AJAX 分发 | admin | json | admin, plugins | 1000, 1100 | 是 |
| GET | `/v1/admin/bt-nodes` | 宝塔节点列表 | admin | json | admin, bt-nodes | 1000 | 否 |
| POST | `/v1/admin/bt-nodes` | 添加宝塔节点 | admin | json | admin, bt-nodes | 1000, 1100, 2000, 3100, 5000 | 是 |
| POST | `/v1/admin/bt-nodes/check` | 宝塔连接检测（支持未保存表单） | admin | json | admin, bt-nodes | 1000, 1100, 3000, 4000, 5100 | 是 |
| GET | `/v1/admin/bt-nodes/php-versions` | 节点已装 PHP 版本与默认版本 | admin | json | admin, bt-nodes | 1000, 2000, 3000, 5100 | 否 |
| POST | `/v1/admin/bt-nodes/php-versions` | 设置节点默认 PHP 版本 | admin | json | admin, bt-nodes | 1000, 1100, 2000, 5000 | 是 |
| POST | `/v1/admin/bt-nodes/php-versions/auto-detect` | 自动检测节点默认 PHP 版本 | admin | json | admin, bt-nodes | 1000, 1100, 2000, 5100 | 是 |
| POST | `/v1/admin/bt-nodes/php-versions/probe` | 检测宝塔已安装 PHP 版本（支持未保存表单） | admin | json | admin, bt-nodes | 1000, 1100, 3000, 4000, 5100 | 是 |
| DELETE | `/v1/admin/bt-nodes/{id}` | 删除宝塔节点 | admin | json | admin, bt-nodes | 1000, 1100, 5000 | 是 |
| GET | `/v1/admin/bt-nodes/{id}` | 宝塔节点详情 | admin | json | admin, bt-nodes | 1000 | 否 |
| PUT | `/v1/admin/bt-nodes/{id}` | 修改宝塔节点 | admin | json | admin, bt-nodes | 1000, 1100, 5000 | 是 |
| GET | `/v1/admin/bt-nodes/{id}/status` | 宝塔节点连通性自检 | admin | json | admin, bt-nodes | 1000, 3000, 4000, 5100 | 否 |
| GET | `/v1/admin/dashboard/ads` | 远端公告列表 | admin | json | admin, dashboard | 1000 | 否 |
| GET | `/v1/admin/dashboard/system-info` | 系统运行信息 | admin | json | admin, dashboard | 1000 | 否 |
| GET | `/v1/admin/docker/nodes` | Docker 节点列表 | admin | json | admin, docker | 1000 | 否 |
| POST | `/v1/admin/docker/nodes` | 添加 Docker 节点 | admin | json | admin, docker | 1000, 1100, 2000, 5000 | 是 |
| DELETE | `/v1/admin/docker/nodes/{id}` | 删除 Docker 节点 | admin | json | admin, docker | 1000, 1100, 4000, 5000 | 是 |
| PUT | `/v1/admin/docker/nodes/{id}` | 编辑 Docker 节点 | admin | json | admin, docker | 1000, 1100, 2000, 3000, 5000 | 是 |
| GET | `/v1/admin/docker/nodes/{id}/config` | 节点 Docker 配置与安装检测 | admin | json | admin, docker | 1000, 3000, 5000 | 否 |
| GET | `/v1/admin/docker/nodes/{id}/containers` | 节点容器列表 | admin | json | admin, docker | 1000, 3000 | 否 |
| GET | `/v1/admin/docker/options` | Docker 下拉数据（节点/套餐） | admin | json | admin, docker | 1000 | 否 |
| GET | `/v1/admin/docker/plans` | Docker 套餐列表 | admin | json | admin, docker | 1000 | 否 |
| POST | `/v1/admin/docker/plans` | 添加 Docker 套餐 | admin | json | admin, docker | 1000, 1100, 2000, 5000 | 是 |
| DELETE | `/v1/admin/docker/plans/{id}` | 删除 Docker 套餐 | admin | json | admin, docker | 1000, 1100, 4000, 5000 | 是 |
| PUT | `/v1/admin/docker/plans/{id}` | 编辑 Docker 套餐 | admin | json | admin, docker | 1000, 1100, 2000, 5000 | 是 |
| GET | `/v1/admin/docker/users` | Docker 用户列表 | admin | json | admin, docker | 1000 | 否 |
| POST | `/v1/admin/docker/users` | 添加 Docker 用户 | admin | json | admin, docker | 1000, 1100, 2000, 3000, 3100, 5000 | 是 |
| DELETE | `/v1/admin/docker/users/{id}` | 删除 Docker 用户 | admin | json | admin, docker | 1000, 1100, 3000, 5000 | 是 |
| PUT | `/v1/admin/docker/users/{id}` | 编辑 Docker 用户 | admin | json | admin, docker | 1000, 1100, 2000, 5000 | 是 |
| POST | `/v1/admin/docker/users/{id}/password` | 重置 Docker 用户密码 | admin | json | admin, docker | 1000, 1100, 2000, 5000 | 是 |
| POST | `/v1/admin/docker/users/{id}/pause` | 暂停 Docker 用户 | admin | json | admin, docker | 1000, 1100, 5000 | 是 |
| POST | `/v1/admin/docker/users/{id}/resume` | 恢复 Docker 用户 | admin | json | admin, docker | 1000, 1100, 5000 | 是 |
| GET | `/v1/admin/domain/dns-records` | DNS 记录列表（全局） | admin | json | admin, domain | 1000 | 否 |
| DELETE | `/v1/admin/domain/dns-records/{id}` | 删除 DNS 记录 | admin | json | admin, domain | 1000, 1100, 2000, 4000, 5000 | 是 |
| GET | `/v1/admin/domain/options` | 域名商品下拉数据（宝塔节点/服务商） | admin | json | admin, domain | 1000 | 否 |
| GET | `/v1/admin/domain/products` | 域名商品列表 | admin | json | admin, domain | 1000 | 否 |
| POST | `/v1/admin/domain/products` | 添加域名商品 | admin | json | admin, domain | 1000, 1100, 2000, 4000, 5000 | 是 |
| DELETE | `/v1/admin/domain/products/{id}` | 删除域名商品 | admin | json | admin, domain | 1000, 1100, 2000, 3000, 5000 | 是 |
| PUT | `/v1/admin/domain/products/{id}` | 编辑域名商品 | admin | json | admin, domain | 1000, 1100, 2000, 3000, 4000, 5000 | 是 |
| GET | `/v1/admin/domain/providers` | DNS 服务商列表 | admin | json | admin, domain | 1000 | 否 |
| POST | `/v1/admin/domain/providers` | 添加 DNS 服务商 | admin | json | admin, domain | 1000, 1100, 2000, 5000 | 是 |
| DELETE | `/v1/admin/domain/providers/{id}` | 删除 DNS 服务商 | admin | json | admin, domain | 1000, 1100, 2000, 3000, 4000, 5000 | 是 |
| PUT | `/v1/admin/domain/providers/{id}` | 编辑 DNS 服务商 | admin | json | admin, domain | 1000, 1100, 2000, 3000, 5000 | 是 |
| POST | `/v1/admin/domain/providers/{id}/test` | 测试 DNS 服务商连接 | admin | json | admin, domain | 1000, 1100, 2000, 3000, 4000 | 是 |
| GET | `/v1/admin/files/download/addon` | 下载魔方对接插件包 | admin | file | admin, files | 1000 | 否 |
| GET | `/v1/admin/files/download/export` | 下载文件导出包 | admin | file | admin, files | 1000 | 否 |
| GET | `/v1/admin/files/download/program` | 下载一键部署程序包 | admin | file | admin, files | 1000 | 否 |
| GET | `/v1/admin/host-security/action-logs` | 处置审计日志 | admin | json | admin, host-security | 1000 | 否 |
| POST | `/v1/admin/host-security/action-logs/{id}/rollback` | 回滚处置 | admin | json | admin, host-security | 1000, 1100, 4000 | 是 |
| DELETE | `/v1/admin/host-security/checks` | 清理旧检查记录 | admin | json | admin, host-security | 1000, 1100 | 是 |
| GET | `/v1/admin/host-security/checks` | 检查记录 | admin | json | admin, host-security | 1000 | 否 |
| POST | `/v1/admin/host-security/checks` | 下发域名违禁词检查 | admin | json | admin, host-security | 1000, 1100, 2000, 4000 | 是 |
| GET | `/v1/admin/host-security/domains` | 可检查域名列表 | admin | json | admin, host-security | 1000 | 否 |
| GET | `/v1/admin/host-security/matches` | 命中明细 | admin | json | admin, host-security | 1000 | 否 |
| POST | `/v1/admin/host-security/matches/{id}/review` | 复核命中记录 | admin | json | admin, host-security | 1000, 1100, 2000 | 是 |
| GET | `/v1/admin/host-security/policies` | 分级处置策略 | admin | json | admin, host-security | 1000 | 否 |
| PUT | `/v1/admin/host-security/policies/{level}` | 保存分级处置策略 | admin | json | admin, host-security | 1000, 1100, 2000, 5000 | 是 |
| GET | `/v1/admin/host-security/stats` | 主机安全总览 | admin | json | admin, host-security | 1000 | 否 |
| GET | `/v1/admin/host-security/whitelist` | 白名单列表 | admin | json | admin, host-security | 1000 | 否 |
| POST | `/v1/admin/host-security/whitelist` | 添加白名单 | admin | json | admin, host-security | 1000, 1100, 2000, 3100 | 是 |
| DELETE | `/v1/admin/host-security/whitelist/{id}` | 删除白名单 | admin | json | admin, host-security | 1000, 1100, 5000 | 是 |
| GET | `/v1/admin/host-security/words` | 词库列表 | admin | json | admin, host-security | 1000 | 否 |
| POST | `/v1/admin/host-security/words` | 添加自定义词 | admin | json | admin, host-security | 1000, 1100, 2000, 3100 | 是 |
| POST | `/v1/admin/host-security/words/import` | 导入开源词库快照 | admin | json | admin, host-security | 1000, 1100, 2000 | 是 |
| GET | `/v1/admin/host-security/words/stats` | 词库统计与来源 | admin | json | admin, host-security | 1000 | 否 |
| DELETE | `/v1/admin/host-security/words/{id}` | 删除词条 | admin | json | admin, host-security | 1000, 1100, 5000 | 是 |
| PUT | `/v1/admin/host-security/words/{id}` | 修改词条等级/状态 | admin | json | admin, host-security | 1000, 1100, 2000, 5000 | 是 |
| DELETE | `/v1/admin/hosts` | 批量删除主机 | admin | json | admin, hosts | 1000, 1100 | 是 |
| GET | `/v1/admin/hosts` | 主机列表 | admin | json | admin, hosts | 1000, 2000 | 否 |
| POST | `/v1/admin/hosts` | 开通主机 | admin | json | admin, hosts | 1000, 1100, 2000, 3000, 3100, 4000, 5000, 5100 | 是 |
| DELETE | `/v1/admin/hosts/{id}` | 删除主机 | admin | json | admin, hosts | 1000, 1100, 3000, 5000, 5100 | 是 |
| PUT | `/v1/admin/hosts/{id}` | 修改主机 | admin | json | admin, hosts | 1000, 1100, 3000, 4000, 5000, 5100 | 是 |
| DELETE | `/v1/admin/logs` | 批量删除操作日志 | admin | json | admin, logs | 1000, 1100 | 是 |
| GET | `/v1/admin/logs` | 操作日志列表 | admin | json | admin, logs | 1000, 2000 | 否 |
| DELETE | `/v1/admin/logs/all` | 清空操作日志 | admin | json | admin, logs | 1000, 1100, 4000 | 是 |
| DELETE | `/v1/admin/logs/{id}` | 删除单条操作日志 | admin | json | admin, logs | 1000, 1100, 4000 | 是 |
| GET | `/v1/admin/nodes` | 节点列表 | admin | json | admin, nodes | 1000 | 否 |
| POST | `/v1/admin/nodes` | 新增节点 | admin | json | admin, nodes | 1000, 1100, 2000, 3000, 3100 | 是 |
| GET | `/v1/admin/nodes/log-level` | 读取节点日志级别 | admin | json | admin, nodes | 1000, 5100 | 否 |
| PUT | `/v1/admin/nodes/log-level` | 设置节点日志级别 | admin | json | admin, nodes | 1000, 1100, 2000, 5100 | 是 |
| GET | `/v1/admin/nodes/log-stats` | 节点日志统计 | admin | json | admin, nodes | 1000, 5100 | 否 |
| DELETE | `/v1/admin/nodes/logs` | 清空节点日志文件 | admin | json | admin, nodes | 1000, 1100, 5100 | 是 |
| GET | `/v1/admin/nodes/logs` | 节点日志文件列表 | admin | json | admin, nodes | 1000, 5100 | 否 |
| GET | `/v1/admin/nodes/logs/content` | 节点日志内容 | admin | json | admin, nodes | 1000, 5100 | 否 |
| POST | `/v1/admin/nodes/site-stats/reset` | 重置节点站点统计 | admin | json | admin, nodes | 1000, 1100, 2000, 5100 | 是 |
| GET | `/v1/admin/nodes/stats` | 节点与任务总览 | admin | json | admin, nodes | 1000 | 否 |
| GET | `/v1/admin/nodes/tasks` | 节点任务列表 | admin | json | admin, nodes | 1000 | 否 |
| DELETE | `/v1/admin/nodes/{id}` | 删除节点 | admin | json | admin, nodes | 1000, 1100, 3000, 5000 | 是 |
| GET | `/v1/admin/nodes/{id}/config` | 节点通信配置 | admin | json | admin, nodes | 1000, 3000 | 否 |
| POST | `/v1/admin/nodes/{id}/ping` | 下发 Ping 任务 | admin | json | admin, nodes | 1000, 1100, 3000, 4000 | 是 |
| POST | `/v1/admin/nodes/{id}/status` | 启用或停用节点 | admin | json | admin, nodes | 1000, 1100, 3000, 4000 | 是 |
| GET | `/v1/admin/open-keys` | 开放密钥列表 | admin | json | admin, open-keys | 1000, 1100, 5000 | 否 |
| POST | `/v1/admin/open-keys` | 创建开放密钥 | admin | json | admin, open-keys | 1000, 1100, 2000, 3000, 5000 | 是 |
| DELETE | `/v1/admin/open-keys/{id}` | 删除开放密钥 | admin | json | admin, open-keys | 1000, 1100, 2000, 3000, 5000 | 是 |
| PUT | `/v1/admin/open-keys/{id}` | 编辑开放密钥 | admin | json | admin, open-keys | 1000, 1100, 2000, 3000, 5000 | 是 |
| POST | `/v1/admin/open-keys/{id}/rotate` | 轮换开放密钥 | admin | json | admin, open-keys | 1000, 1100, 2000, 3000, 5000 | 是 |
| DELETE | `/v1/admin/orders` | 批量删除订单 | admin | json | admin, orders | 1000, 1100 | 是 |
| GET | `/v1/admin/orders` | 订单列表 | admin | json | admin, orders | 1000 | 否 |
| DELETE | `/v1/admin/orders/{id}` | 删除订单 | admin | json | admin, orders | 1000, 1100, 2000, 5000 | 是 |
| GET | `/v1/admin/plugins` | 插件列表 | admin | json | admin, plugins | 1000 | 否 |
| DELETE | `/v1/admin/plugins/{slug}` | 卸载插件 | admin | json | admin, plugins | 1000, 1100, 4000 | 是 |
| POST | `/v1/admin/plugins/{slug}/enable` | 启用或禁用插件 | admin | json | admin, plugins | 1000, 1100, 4000 | 是 |
| POST | `/v1/admin/plugins/{slug}/install` | 安装插件 | admin | json | admin, plugins | 1000, 1100, 4000 | 是 |
| DELETE | `/v1/admin/programs` | 批量删除程序 | admin | json | admin, programs | 1000, 1100 | 是 |
| GET | `/v1/admin/programs` | 程序列表 | admin | json | admin, programs | 1000 | 否 |
| POST | `/v1/admin/programs` | 新增程序（源码包与截图） | admin | json | admin, programs | 1000, 1100, 2000, 5000 | 是 |
| POST | `/v1/admin/programs/export` | 打包导出选中程序 | admin | json | admin, programs | 1000, 1100, 3000 | 是 |
| POST | `/v1/admin/programs/import` | 分片上传并导入程序包 | admin | json | admin, programs | 1000, 1100, 2000, 2100, 5000 | 是 |
| DELETE | `/v1/admin/programs/{id}` | 删除程序及其程序包目录 | admin | json | admin, programs | 1000, 1100, 5000 | 是 |
| PUT | `/v1/admin/programs/{id}` | 修改程序 | admin | json | admin, programs | 1000, 1100, 2000, 3000, 4000, 5000 | 是 |
| POST | `/v1/admin/repair` | 执行系统修复 | admin | json | admin, ops | 1000, 1100 | 是 |
| DELETE | `/v1/admin/session` | 管理员注销 | none | json | admin, auth | 1100 | 是 |
| POST | `/v1/admin/session` | 管理员登录 | none | json | admin, auth | 1100, 2000, 4000 | 是 |
| POST | `/v1/admin/settings/admin-account` | 修改管理账号 | admin | json | admin, settings | 1000, 1100, 2000, 4000, 5000 | 是 |
| POST | `/v1/admin/settings/api` | 保存 API 设置 | admin | json | admin, settings | 1000, 1100, 5000 | 是 |
| POST | `/v1/admin/settings/mail` | 保存邮箱设置 | admin | json | admin, settings | 1000, 1100, 5000 | 是 |
| POST | `/v1/admin/settings/monitor` | 保存监控设置 | admin | json | admin, settings | 1000, 1100, 5000 | 是 |
| POST | `/v1/admin/settings/panel` | 保存控制面板设置 | admin | json | admin, settings | 1000, 1100, 2000, 5000 | 是 |
| GET | `/v1/admin/settings/panel-tls` | 读取出站 TLS 开关 | admin | json | admin, settings | 1000 | 否 |
| POST | `/v1/admin/settings/payment-methods` | 保存付款方式 | admin | json | admin, settings | 1000, 1100, 2000, 4000 | 是 |
| POST | `/v1/admin/settings/site` | 保存网站设置 | admin | json | admin, settings | 1000, 1100, 5000 | 是 |
| POST | `/v1/admin/settings/theme` | 切换主题 | admin | json | admin, settings | 1000, 1100, 2000, 4000 | 是 |
| GET | `/v1/admin/update/check` | 检查最新版本 | admin | json | admin, updater | 1000 | 否 |
| POST | `/v1/admin/update/config` | 保存更新设置 | admin | json | admin, updater | 1000, 1100, 2000, 4000 | 是 |
| GET | `/v1/admin/update/progress` | 读取更新进度 | admin | json | admin, updater | 1000 | 否 |
| POST | `/v1/admin/update/run` | 执行在线更新 | admin | json | admin, updater | 1000, 1100, 3100, 4000, 5000, 5100 | 是 |
| GET | `/v1/admin/update/summary` | 仪表盘版本摘要 | admin | json | admin, updater | 1000 | 否 |

## `docker`（18 条）

| Method | Path | Summary | Auth | Response | Tags | Errors | Idempotent |
| --- | --- | --- | --- | --- | --- | --- | --- |
| GET | `/v1/docker/apps` | 应用商店列表 | docker | json | docker, console | 1000, 3000 | 否 |
| POST | `/v1/docker/apps` | 创建应用（开通容器） | docker | json | docker, console | 1000, 1100, 2000, 3000, 3100, 4000, 5100 | 是 |
| GET | `/v1/docker/apps/{appname}` | 单个应用详情 | docker | json | docker, console | 1000, 2000, 3000 | 否 |
| GET | `/v1/docker/apps/{appname}/dependence` | 应用依赖列表 | docker | json | docker, console | 1000, 3000 | 否 |
| GET | `/v1/docker/compose` | Compose 模板与项目 | docker | json | docker, console | 1000, 3000 | 否 |
| DELETE | `/v1/docker/container` | 删除我的容器（卸载应用） | docker | json | docker, console | 1000, 1100, 3000, 4000, 5100 | 是 |
| GET | `/v1/docker/container` | 我的容器信息（容器/用户/套餐/节点） | docker | json | docker, console | 1000, 3000, 5100 | 否 |
| GET | `/v1/docker/container/ports` | 我的容器端口列表 | docker | json | docker, console | 1000, 3000 | 否 |
| POST | `/v1/docker/container/restart` | 重启我的容器 | docker | json | docker, console | 1000, 1100, 3000, 4000, 5100 | 是 |
| POST | `/v1/docker/container/start` | 启动我的容器 | docker | json | docker, console | 1000, 1100, 3000, 4000, 5100 | 是 |
| POST | `/v1/docker/container/stop` | 停止我的容器 | docker | json | docker, console | 1000, 1100, 3000, 4000, 5100 | 是 |
| GET | `/v1/docker/images` | 镜像列表 | docker | json | docker, console | 1000, 3000 | 否 |
| GET | `/v1/docker/proxies` | 反向代理列表 | docker | json | docker, console | 1000, 5100 | 否 |
| POST | `/v1/docker/proxies` | 创建反向代理 | docker | json | docker, console | 1000, 1100, 2000, 4000, 5100 | 是 |
| DELETE | `/v1/docker/proxies/{id}` | 删除反向代理 | docker | json | docker, console | 1000, 1100, 2000, 5100 | 是 |
| DELETE | `/v1/docker/session` | Docker 控制台登出 | docker | json | docker, auth | 1000, 1100 | 是 |
| POST | `/v1/docker/session` | Docker 控制台登录 | none | json | docker, auth | 1000, 1100, 2000 | 是 |
| GET | `/v1/docker/volumes` | 存储卷列表 | docker | json | docker, console | 1000, 3000 | 否 |

## `open`（25 条）

| Method | Path | Summary | Auth | Response | Tags | Errors | Idempotent |
| --- | --- | --- | --- | --- | --- | --- | --- |
| POST | `/v1/open/docker/accounts` | 开通 Docker 账户 | open | json | open, docker | 1000, 1100, 2000, 3000, 3100, 5000 | 是 |
| POST | `/v1/open/docker/accounts/verify` | Docker 连接验证 | open | json | open, docker | 1000, 1100, 2000 | 是 |
| DELETE | `/v1/open/docker/accounts/{username}` | 删除 Docker 账户 | open | json | open, docker | 1000, 1100, 2000, 3000, 5000, 5100 | 是 |
| GET | `/v1/open/docker/accounts/{username}` | 查询 Docker 账户与容器状态 | open | json | open, docker | 1000, 1100, 2000, 3000, 5100 | 否 |
| POST | `/v1/open/docker/accounts/{username}/container/restart` | 重启 Docker 账户容器 | open | json | open, docker | 1000, 1100, 2000, 3000, 4000, 5000, 5100 | 是 |
| POST | `/v1/open/docker/accounts/{username}/container/start` | 启动 Docker 账户容器 | open | json | open, docker | 1000, 1100, 2000, 3000, 4000, 5000, 5100 | 是 |
| POST | `/v1/open/docker/accounts/{username}/container/stop` | 停止 Docker 账户容器 | open | json | open, docker | 1000, 1100, 2000, 3000, 4000, 5000, 5100 | 是 |
| POST | `/v1/open/docker/accounts/{username}/password` | 重置 Docker 账户密码 | open | json | open, docker | 1000, 1100, 2000, 3000, 5000 | 是 |
| PUT | `/v1/open/docker/accounts/{username}/plan` | 变更 Docker 账户套餐 | open | json | open, docker | 1000, 1100, 2000, 3000, 5000 | 是 |
| POST | `/v1/open/docker/accounts/{username}/renew` | 续费 Docker 账户 | open | json | open, docker | 1000, 1100, 2000, 3000, 5000 | 是 |
| POST | `/v1/open/docker/accounts/{username}/suspend` | 暂停 Docker 账户 | open | json | open, docker | 1000, 1100, 2000, 3000, 5000, 5100 | 是 |
| POST | `/v1/open/docker/accounts/{username}/unsuspend` | 恢复 Docker 账户 | open | json | open, docker | 1000, 1100, 2000, 3000, 4000, 5000, 5100 | 是 |
| GET | `/v1/open/docker/accounts/{username}/usage` | 查询 Docker 账户磁盘用量 | open | json | open, docker | 1000, 1100, 2000, 3000, 5100 | 否 |
| POST | `/v1/open/hosts` | 开通主机 | open | json | open, hosts | 1000, 1100, 2000, 3100, 5000, 5100 | 是 |
| POST | `/v1/open/hosts/verify` | 主机连接验证 | open | json | open, hosts | 1000, 1100, 2000 | 是 |
| DELETE | `/v1/open/hosts/{username}` | 删除主机 | open | json | open, hosts | 1000, 1100, 2000, 3000, 5000, 5100 | 是 |
| GET | `/v1/open/hosts/{username}` | 查询主机状态与配额 | open | json | open, hosts | 1000, 1100, 2000, 3000 | 否 |
| POST | `/v1/open/hosts/{username}/password` | 重置主机密码 | open | json | open, hosts | 1000, 1100, 2000, 3000, 5000 | 是 |
| PUT | `/v1/open/hosts/{username}/quota` | 修改主机配额 | open | json | open, hosts | 1000, 1100, 2000, 3000, 5000 | 是 |
| POST | `/v1/open/hosts/{username}/renew` | 续费主机 | open | json | open, hosts | 1000, 1100, 2000, 3000, 5000 | 是 |
| POST | `/v1/open/hosts/{username}/start` | 启动主机站点 | open | json | open, hosts | 1000, 1100, 2000, 3000, 5000, 5100 | 是 |
| POST | `/v1/open/hosts/{username}/stop` | 停止主机站点 | open | json | open, hosts | 1000, 1100, 2000, 3000, 5000, 5100 | 是 |
| POST | `/v1/open/hosts/{username}/suspend` | 暂停主机 | open | json | open, hosts | 1000, 1100, 2000, 3000, 5000, 5100 | 是 |
| POST | `/v1/open/hosts/{username}/unsuspend` | 恢复主机 | open | json | open, hosts | 1000, 1100, 2000, 3000, 5000, 5100 | 是 |
| GET | `/v1/open/ping` | 开放 API 连通性探测 | open | json | open | 1000, 1100 | 否 |

## `public`（3 条）

| Method | Path | Summary | Auth | Response | Tags | Errors | Idempotent |
| --- | --- | --- | --- | --- | --- | --- | --- |
| GET | `/v1/public/captcha` | 行为验证码（第三方组件协议，保持原形状） | none | json | public, captcha | - | 否 |
| POST | `/v1/public/captcha` | 行为验证码（第三方组件协议，保持原形状） | none | json | public, captcha | - | 否 |
| GET | `/v1/public/program-images/{dir}/{file}` | 读取程序截图（公开只读） | none | file | public, programs | 3000 | 是 |

## `user`（83 条）

| Method | Path | Summary | Auth | Response | Tags | Errors | Idempotent |
| --- | --- | --- | --- | --- | --- | --- | --- |
| POST | `/v1/user/ajax` | 用户端插件 AJAX 分发 | user | json | user, plugins | 1000, 1100 | 是 |
| GET | `/v1/user/apps` | 可部署程序列表 | user | json | user, apps | 1000 | 否 |
| POST | `/v1/user/apps/deploy` | 执行一键部署 | user | json | user, apps | 1000, 1100, 2000, 5100 | 是 |
| GET | `/v1/user/apps/deploy/form` | 部署前校验并返回安装表单配置 | user | json | user, apps | 1000 | 否 |
| GET | `/v1/user/dns/records` | 我的 DNS 记录 | user | json | user, dns | 1000 | 否 |
| POST | `/v1/user/dns/records` | 新增 DNS 记录 | user | json | user, dns | 1000, 1100, 2000, 4000, 5000 | 是 |
| DELETE | `/v1/user/dns/records/{id}` | 删除 DNS 记录 | user | json | user, dns | 1000, 1100, 2000, 4000, 5000 | 是 |
| DELETE | `/v1/user/domains` | 删除域名绑定 | user | json | user, domains | 1000, 1100, 2000, 4000, 5000 | 是 |
| GET | `/v1/user/domains` | 已绑定域名列表 | user | json | user, domains | 1000 | 否 |
| POST | `/v1/user/domains` | 添加域名绑定 | user | json | user, domains | 1000, 1100, 2000, 4000, 5000 | 是 |
| GET | `/v1/user/domains/available` | 本节点可用的免费基础域名 | user | json | user, domains | 1000 | 否 |
| GET | `/v1/user/domains/bindings` | 已绑定域名与子目录下拉 | user | json | user, domains | 1000 | 否 |
| POST | `/v1/user/domains/rename` | 修改域名前缀 | user | json | user, domains | 1000, 1100, 2000, 3000, 4000, 5000 | 是 |
| GET | `/v1/user/domains/resolve` | 子目录域名解析列表 | user | json | user, domains | 1000 | 否 |
| DELETE | `/v1/user/files` | 删除单个文件或目录 | user | json | user, files | 1000, 1100, 2000, 5100 | 是 |
| GET | `/v1/user/files` | 目录浏览 | user | json | user, files | 1000, 2000 | 否 |
| POST | `/v1/user/files` | 新建文件或目录 | user | json | user, files | 1000, 1100, 2000, 5100 | 是 |
| GET | `/v1/user/files/access` | 读取文件权限 | user | json | user, files | 1000, 2000, 5100 | 否 |
| PUT | `/v1/user/files/access` | 设置文件权限 | user | json | user, files | 1000, 1100, 2000, 5100 | 是 |
| POST | `/v1/user/files/archive` | 压缩选中文件 | user | json | user, files | 1000, 1100, 2000, 5100 | 是 |
| DELETE | `/v1/user/files/batch` | 批量删除文件 | user | json | user, files | 1000, 1100, 2000, 5100 | 是 |
| GET | `/v1/user/files/content` | 读取文件内容 | user | json | user, files | 1000, 3000, 5100 | 否 |
| PUT | `/v1/user/files/content` | 保存文件内容 | user | json | user, files | 1000, 1100, 3000, 5100 | 是 |
| POST | `/v1/user/files/copy` | 复制或剪切文件 | user | json | user, files | 1000, 1100, 2000, 5100 | 是 |
| GET | `/v1/user/files/download` | 生成文件下载链接 | user | json | user, files | 1000, 2000, 3000, 5100 | 否 |
| POST | `/v1/user/files/extract` | 解压压缩包 | user | json | user, files | 1000, 1100, 2000, 5100 | 是 |
| PUT | `/v1/user/files/name` | 重命名文件或目录 | user | json | user, files | 1000, 1100, 2000, 5100 | 是 |
| GET | `/v1/user/files/size` | 统计文件或目录大小 | user | json | user, files | 1000, 2000 | 否 |
| POST | `/v1/user/files/upload` | 上传文件分片 | user | json | user, files | 1000, 1100, 2000, 4000, 5100 | 是 |
| POST | `/v1/user/files/upload/prepare` | 查询分片上传已接收字节数 | user | json | user, files | 1000, 1100, 2000 | 是 |
| GET | `/v1/user/monitor/logs` | 监控日志列表 | user | json | user, monitor | 1000 | 否 |
| GET | `/v1/user/monitor/tasks` | 监控任务列表 | user | json | user, monitor | 1000 | 否 |
| POST | `/v1/user/monitor/tasks` | 新增或修改监控任务 | user | json | user, monitor | 1000, 1100, 2000, 3000, 4000, 5000 | 是 |
| DELETE | `/v1/user/monitor/tasks/{id}` | 删除监控任务 | user | json | user, monitor | 1000, 1100, 2000, 5000 | 是 |
| POST | `/v1/user/monitor/tasks/{id}/toggle` | 切换监控任务开关 | user | json | user, monitor | 1000, 1100, 2000, 5000 | 是 |
| GET | `/v1/user/notices` | 通知列表 | user | json | user, notices | 1000 | 否 |
| POST | `/v1/user/notices/read` | 标记通知已读 | user | json | user, notices | 1000, 1100, 5000 | 是 |
| GET | `/v1/user/overview` | 首页概况（空间/PHP/FTP/SQL） | user | json | user, site | 1000 | 否 |
| GET | `/v1/user/panel/init` | 面板初始化数据 | user | json | user, panel | 1000 | 否 |
| POST | `/v1/user/pay` | 发起订单支付（HTML 输出） | user | html | user, pay | 1000, 1100 | 是 |
| PUT | `/v1/user/profile/mail` | 绑定通知邮箱 | user | json | user, profile | 1000, 1100, 5000 | 是 |
| PUT | `/v1/user/profile/passwords` | 修改 FTP 与数据库密码 | user | json | user, profile | 1000, 1100, 2000, 5000 | 是 |
| DELETE | `/v1/user/session` | 用户注销 | none | json | user, auth | 1100 | 是 |
| POST | `/v1/user/session` | 用户登录（含验证码与失败限流） | none | json | user, auth | 1000, 1100, 2000 | 是 |
| POST | `/v1/user/site/access-log` | 生成或刷新站点访问日志 | user | json | user, site | 1000, 1100 | 是 |
| GET | `/v1/user/site/anti-leech` | 防盗链配置回显 | user | json | user, site | 1000 | 否 |
| PUT | `/v1/user/site/anti-leech` | 保存防盗链配置 | user | json | user, site | 1000, 1100 | 是 |
| DELETE | `/v1/user/site/cache` | 删除静态缓存规则 | user | json | user, site | 1000, 1100, 2000, 5100 | 是 |
| PUT | `/v1/user/site/cache` | 新增或修改静态缓存规则 | user | json | user, site | 1000, 1100, 2000, 5100 | 是 |
| GET | `/v1/user/site/crontabs` | 计划任务列表 | user | json | user, crontabs | 1000 | 否 |
| POST | `/v1/user/site/crontabs` | 新建计划任务 | user | json | user, crontabs | 1000, 1100, 2000, 4000, 5000, 5100 | 是 |
| DELETE | `/v1/user/site/crontabs/{id}` | 删除计划任务 | user | json | user, crontabs | 1000, 1100, 3000, 5100 | 是 |
| PUT | `/v1/user/site/crontabs/{id}` | 编辑计划任务 | user | json | user, crontabs | 1000, 1100, 2000, 3000, 5100 | 是 |
| GET | `/v1/user/site/crontabs/{id}/logs` | 计划任务执行日志 | user | json | user, crontabs | 1000, 3000, 5100 | 否 |
| POST | `/v1/user/site/crontabs/{id}/run` | 立即执行计划任务 | user | json | user, crontabs | 1000, 1100, 3000, 5100 | 是 |
| POST | `/v1/user/site/crontabs/{id}/toggle` | 启用或暂停计划任务 | user | json | user, crontabs | 1000, 1100, 3000, 5100 | 是 |
| PUT | `/v1/user/site/database/access` | 设置数据库访问权限 | user | json | user, database | 1000, 1100, 5100 | 是 |
| GET | `/v1/user/site/database/backups` | 数据库备份列表 | user | json | user, database | 1000 | 否 |
| POST | `/v1/user/site/database/backups` | 创建数据库备份 | user | json | user, database | 1000, 1100, 4000, 5100 | 是 |
| GET | `/v1/user/site/database/backups/download` | 生成数据库备份下载链接 | user | json | user, database | 1000, 2000, 3000, 5000, 5100 | 否 |
| POST | `/v1/user/site/database/backups/restore` | 还原数据库备份 | user | json | user, database | 1000, 1100, 5100 | 是 |
| DELETE | `/v1/user/site/database/backups/{id}` | 删除数据库备份并回退已用次数 | user | json | user, database | 1000, 1100, 5100 | 是 |
| DELETE | `/v1/user/site/database/tables` | 清空数据库所有表 | user | json | user, database | 1000, 1100, 5000 | 是 |
| PUT | `/v1/user/site/default-doc` | 修改默认文档 | user | json | user, site | 1000, 1100 | 是 |
| PUT | `/v1/user/site/force-https` | 开启或关闭强制 HTTPS | user | json | user, ssl | 1000, 1100, 5100 | 是 |
| PUT | `/v1/user/site/gzip` | 开启或关闭 Gzip 压缩 | user | json | user, site | 1000, 1100, 5100 | 是 |
| POST | `/v1/user/site/import-sql` | 导入站点目录下的 SQL 文件 | user | json | user, site | 1000, 1100, 2000, 3000, 4000, 5100 | 是 |
| GET | `/v1/user/site/password-dirs` | 密码访问目录列表 | user | json | user, site | 1000 | 否 |
| DELETE | `/v1/user/site/password-protection` | 删除密码访问目录 | user | json | user, site | 1000, 1100 | 是 |
| POST | `/v1/user/site/password-protection` | 添加密码访问目录 | user | json | user, site | 1000, 1100, 2000 | 是 |
| PUT | `/v1/user/site/php` | 切换站点 PHP 版本 | user | json | user, site | 1000, 1100, 5100 | 是 |
| POST | `/v1/user/site/refresh-usage` | 刷新站点空间与流量用量 | user | json | user, site | 1000, 1100 | 是 |
| GET | `/v1/user/site/rewrite` | 读取伪静态规则（纯文本） | user | text | user, site | 1000 | 否 |
| PUT | `/v1/user/site/rewrite` | 写入伪静态规则 | user | json | user, site | 1000, 1100 | 是 |
| PUT | `/v1/user/site/run-path` | 设置站点运行目录 | user | json | user, site | 1000, 1100, 2000 | 是 |
| DELETE | `/v1/user/site/ssl` | 关闭 SSL | user | json | user, ssl | 1000, 1100, 5100 | 是 |
| GET | `/v1/user/site/ssl` | 证书配置回显 | user | json | user, ssl | 1000 | 否 |
| PUT | `/v1/user/site/ssl` | 手动上传证书与私钥 | user | json | user, ssl | 1000, 1100, 2000, 5100 | 是 |
| POST | `/v1/user/site/ssl/apply` | 申请或续签 Let's Encrypt 证书 | user | json | user, ssl | 1000, 1100, 2000, 4000, 5100 | 是 |
| GET | `/v1/user/site/stats` | 站点访问统计 | user | json | user, site | 1000, 2000, 4000, 5100 | 否 |
| GET | `/v1/user/sso/login` | 用户端一键登录（浏览器表单入口） | none | html | user, auth | 2000, 4000 | 否 |
| POST | `/v1/user/sso/login` | 用户端一键登录（浏览器表单入口） | none | html | user, auth | 2000, 4000 | 是 |
| GET | `/v1/user/sso/logout` | 用户端一键注销（跳转） | none | html | user, auth | - | 否 |
