---
title: 用户控制面板接口
description: user/ajax.php 用户控制面板 AJAX 接口（站点配置、文件管理、域名、SSL、数据库、监控等）
---

::: warning 存量文档（旧协议 · A 类冻结兼容）
本文档描述重构前的旧接口协议与存量实现，仅作历史与外部契约参考，不再作为新增接口依据。当前内部 `/v1` 接口以统一包络与自动生成的 [API 路由参考](./generated/routes.md)（[生成说明与统一包络](./generated/overview.md)）为准；A1 `api/api.php`、A2 `/app/v1`、A9 插件既有路由仍按旧契约冻结兼容。
:::

# 用户控制面板接口（user/ajax.php）

**入口**：`POST /user/ajax.php`  
**鉴权**：除 `gn=login` 外，全部需要用户登录（`user_token` Cookie）。  
**路由文件**：user/ajax.php → user/api/*.php

> 插件 AJAX（`gn=p_xxx`）会优先由 `mnbt_plugin_dispatch_ajax('user', $egn)` 分发，详见 [插件对接 API](./plugin.md)。

## 3.1 登录与初始化

### `gn=login` —— 用户登录

| 项 | 值 |
|----|----|
| 文件 | user/api/login.php |
| 鉴权 | 公开 |
| 参数 | `user`、`pass`、`code`（验证码，可选） |
| 返回 | `{"code":"登陆成功"}`，并写入 `user_token` Cookie（7天有效期） |
| 退出 | 同 `gn=login` 传 `logout=1` |

---

## 3.2 站点配置（site）

文件：user/api/site.php

| `gn` | 功能 | 必需参数 | 返回 |
|------|------|----------|------|
| `phpxg` | 切换 PHP 版本 | `php`（版本号） | `code` |
| `sqldr` | 导入 SQL 文件到主机数据库 | `path`、`filename` | `code` |
| `xgmrwd` | 修改默认文档 | `mrwd`（逗号分隔） | `code` |
| `hqjt` | 获取伪静态规则 | 无 | `code`/规则列表 |
| `setwjt` | 设置伪静态规则 | `wjt`（模板名） | `code` |
| `tjmmfw` | 添加密码访问目录 | `ml`、`user`、`pass` | `code` |
| `scmmfw` | 删除密码访问目录 | `ml` | `code` |
| `xgpass` | 修改 FTP/面板密码 | `pass` | `code` |
| `setyxml` | 设置运行目录 | `yxml` | `code` |
| `setgzip` / `gzip` | 设置 Gzip 配置 | Gzip 相关参数 | `code` |
| `sxsyxx` | 刷新所有用量信息 | 无 | 用量 JSON |

---

## 3.3 文件管理（file）

实现：`src/Modules/User/Http/File*Controller.php`（路由 `/v1/user/files*`）

> V1.86 重构：动作名与参数对齐宝塔官方 `/files` 接口（[docs.bt.cn/api/files](https://docs.bt.cn/api/files/)）。
> 路径一律为**站点相对路径**（以 `/` 开头，站点根目录为 `/`），服务端统一规范化并拒绝 `..` 穿越。
> 响应统一为 `{success, qk, code, msg, data...}`（`qk=1` 成功 / `qk=4` 失败，数据字段随响应平铺返回）。

| `gn` | 功能 | 对应宝塔 action | 主要参数 |
|------|------|-----------------|----------|
| `file_list` | 目录列表（分页/排序） | `GetDir` | `path`、`page`、`limit`、`sort`（name/size/mtime）、`sortOrder` |
| `file_read` | 读取文件内容 | `GetFileBody` | `path`（含文件名） |
| `file_save` | 保存文件内容 | `SaveFileBody` | `path`、`content`（原样不转义） |
| `file_create` | 新建文件/文件夹 | `CreateFile` / `CreateDir` | `path`、`name`、`type`（file/dir） |
| `file_delete` | 删除单个文件/目录 | `DeleteFile` / `DeleteDir` | `path`、`name`、`type`（file/dir） |
| `file_delete_batch` | 批量删除 | `SetBatchData`（type=4） | `path`、`names`（数组） |
| `file_rename` | 重命名 | `MvFile`（rename） | `path`、`oldname`、`newname` |
| `file_copy` | 复制/剪切并粘贴 | `CopyFile` + `SetBatchData` | `ypath`、`xpath`、`names`、`type`（copy/cut） |
| `file_compress` | 压缩 | `Zip` | `path`、`names`、`type`（zip/tar.gz/rar/7z）、`dest` |
| `file_unzip` | 解压 | `UnZip` | `path`、`name`、`dest`、`password`、`coding`（UTF-8/GBK） |
| `file_size` | 文件/目录大小 | `get_path_size` | `path` |
| `file_upload_prepare` | 断点续传偏移查询 | `upload_file_exists` | `path`、`name`、`size` |
| `file_upload` | 分片上传 | `upload` | `path`、`name`、`start`、`size`、`file`（分片数据） |
| `file_download` | 生成外链下载地址（计入当月流量） | `create_download_url` | `path`、`name` |
| `file_access` | 查询文件权限 | `GetFileAccess` | `path` |
| `file_access_set` | 修改文件权限 | `SetFileAccess` | `path`、`access`（八进制，如 644/755） |

> **回收站已下线（安全原因）**：宝塔 `Get_Recycle_bin` 等接口返回的是**节点全局**回收站（含其他站点删除的文件），无法按站点隔离，且"清空/开关"作用于整个节点。用户端 `recycle_*` 动作与 `bt_api` 对应方法已删除；用户删除的文件仍进入节点回收站，需要恢复时由站点管理员在宝塔面板操作。

**安全限制：**

- 路径必须以 `/` 开头；服务端规范化后拒绝 `..`、反斜杠与空字节，所有操作被限制在用户站点目录内
- 文件名不能包含 `/`、`\`、空字节或控制字符
- 禁止创建/修改/删除/重命名/上传 `.user.ini`
- 删除或重命名运行目录、域名绑定子目录会被拦截（bt_api 内置保护）
- 上传受网页空间配额（`MN_zj.hxa`）约束；文件下载计入当月流量（`MN_zj.llmax`）
- 所有写操作均写入 `MN_log` 操作日志

---

## 3.4 域名管理（domain）

文件：user/api/domain.php

> 域名绑定与 DNS 记录已收归核心模块 `MNBT\Modules\Domain`（`/v1/user/domains*`、`/v1/user/dns/records`），本文件仅保留查询接口。

| `gn` | 功能 | 必需参数 | 返回 |
|------|------|----------|------|
| `hqzmlls` | 获取子目录域名列表 | 无 | `["domain1","domain2"]` 或 `false` |
| `listurl` | 获取域名绑定列表 | 无 | `{"domains":[{"name":"..."}]}` |

---

## 3.5 SSL 证书（ssl）

文件：user/api/ssl.php

| `gn` | 功能 | 必需参数 | 返回 |
|------|------|----------|------|
| `sqssl` | 申请/续签 Let's Encrypt | `list`（域名数组）、`type`（`false`=申请 / `true`=续签） | `{"qk":1\|4,"code":"..."}` |
| `setssl` | 设置自定义证书 | `key`、`pem` | `{"qk":1\|4,"code":"..."}` |
| `getssl` | 获取证书配置 | 无 | `{"key","csr","httpToHttps","status","cert_data","type"}` |
| `clossl` | 关闭 SSL | 无 | `{"qk":1\|4,"code":"..."}` |
| `httpsqz` | 强制 HTTPS 开关 | `qk`（`true`/`false`） | `{"qk":1\|4,"code":"..."}` |

---

## 3.6 数据库管理（database）

文件：user/api/database.php

| `gn` | 功能 | 必需参数 | 返回 |
|------|------|----------|------|
| `databaseadd` | 创建数据库 | `name`、`pass` | `code` |
| `databasedel` | 删除数据库 | `name` | `code` |
| `databasedownload` | 下载备份 | `name` | 文件流 |
| `databaserestore` | 恢复备份 | `name` | `code` |
| `databaseaq1` | 设置数据库权限 | `name`、`aq`（权限） | `code` |
| `Delalldatabase` | 删除所有数据库 | 无 | `code` |

---

## 3.7 缓存配置（cache）

文件：user/api/cache.php

| `gn` | 功能 | 必需参数 | 返回 |
|------|------|----------|------|
| `cache_add` | 添加缓存规则 | `suffix`、`time_out`、`unit` | `code` |
| `cache_edit` | 修改缓存规则 | `id`、`suffix`、`time_out`、`unit` | `code` |
| `cache_del` | 删除缓存规则 | `id` | `code` |
| `cache_list` | 缓存规则列表 | 无 | 规则数组 |

**`unit` 枚举：** `second`、`minute`、`hour`、`day`

---

## 3.8 一键部署（deploy）

文件：user/api/deploy.php

| `gn` | 功能 | 必需参数 | 返回 |
|------|------|----------|------|
| `yjbs` | 执行部署 | `id`、`datas`（表单数据） | `code` |
| `yjbsform` | 获取部署表单 | `id` | `code`、表单配置 |

---

## 3.9 监控与通知（monitor / notice）

文件：user/api/monitor.php

| `gn` | 功能 | 必需参数 | 返回 |
|------|------|----------|------|
| `monitor_save` | 新建/修改监控任务 | `id`（0=新建）、`name`、`task_type`、`url`、`resource_type`、`resource_threshold`、`method`、`interval_seconds`、`timeout_seconds`、`status_rule`、`status_value`、`content_rule`、`content_value`、`fail_threshold`、`notify_email`、`enabled` | `code` |
| `monitor_del` | 删除监控任务 | `id` | `code` |
| `monitor_toggle` | 启用/禁用任务 | `id`、`enabled` | `code` |
| `notice_read` | 标记通知已读 | `id`（0=全部） | `code` |

**`task_type` 枚举：** `url`、`resource`  
**`resource_type` 枚举：** `web`、`sql`、`traffic`  
**`status_rule` 枚举：** `eq`、`ne`、`lt`、`gt`、`ge`、`le`  
**`content_rule` 枚举：** `none`、`contains`、`not_contains`  
**`method` 枚举：** `GET`、`POST`、`HEAD`  
**限制：** 每用户最多 5 个任务；URL 监控默认 60s，资源监控固定 180s；URL 禁止指向内网（SSRF 防护）。

---

## 3.10 站点统计（site_stats）

文件：user/api/site_stats.php

统一入口 `gn=site_stats`，通过 `type` 参数区分：

| `type` | 功能 | 返回 |
|--------|------|------|
| `overview` | 概览统计 | PV/UV/请求数等 |
| `trend` | 流量趋势 | 时间序列数据 |
| `ip_rank` | IP 排行 | IP 列表 |
| `uri_rank` | URI 排行 | URI 列表 |
| `errors` | 错误统计 | 状态码分布 |
| `spider` | 蜘蛛访问 | 蜘蛛列表 |
| `client` | 客户端统计 | 客户端分布 |
| `method` | 请求方法统计 | 方法分布 |
| `recent` | 最近访问 | 访问列表 |

---

## 3.11 其他（other）

文件：user/api/other.php

| `gn` | 功能 | 必需参数 | 返回 |
|------|------|----------|------|
| `fdlkg` | 防盗链开关 | `qk` | `code` |
| `getfdl` | 获取防盗链配置 | 无 | 配置 JSON |
| `mailbd` | 绑定邮箱 | `mail` | `code` |
| `fzjh` | 反向代理 | `qk`、`url` | `code` |
| `indexconf` | 索引配置 | `qk` | `code` |

---

## 3.12 SPA 列表接口（panel）

文件：user/api/panel.php

| `gn` | 功能 | 必需参数 | 返回 |
|------|------|----------|------|
| `monitor_list` | 监控任务列表 | 无 | `{"qk":1,"code":"获取成功","msg":{"tasks":[],"task_count":0,"max":5}}` |
| `monitor_log_list` | 监控检测日志 | `id`、`page`、`page_size` | `{"qk":1,"msg":{"logs":[],"total":0,"page":1,"page_size":20,"total_pages":1,"task_id":0}}` |
| `notice_list` | 通知日志列表 | `type`、`level`、`read`、`keyword`、`page`、`page_size` | `{"qk":1,"msg":{"logs":[],"total":0,"page":1,"page_size":15,"total_pages":1}}` |
| `backup_list` | 数据库备份列表 | 无 | `{"qk":1,"msg":{"list":[],"count":0,"db_id":"","user":""}}` |
| `deploy_list` | 一键部署程序列表 | 无 | `{"qk":1,"msg":{"list":[],"web":[],"sql":[]}}` |
| `pass_list` | 密码访问目录列表 | 无 | `{"qk":1,"msg":{"list":[]}}` |
| `set_init` | 设置页初始化数据 | `section` | `{"qk":1,"msg":{"section":"...","..."}}` |

**`section` 枚举：** `php`、`mrwd`、`yxml`、`wjt`、`gzip`、`cache`、`xgpass`、`mysqlcz`、`url`、`pass`

**`notice_list` 过滤参数：**

- `type`：通知类型（如 `expire`、`traffic`、`monitor`）
- `level`：级别（如 `info`、`warning`、`critical`）
- `read`：`true` / `false`
- `keyword`：标题/内容模糊搜索

**`page_size` 允许值：** `monitor_log_list` → 10/15/20/25/50/100；`notice_list` → 10/15/25/50/100。

---

**相关文档：**

- [API 通用约定](./overview.md)
- [后台管理接口](./admin.md)
- [插件对接 API](./plugin.md)
