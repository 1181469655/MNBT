<?php
/**
 * API 文档总览页渲染（R17/P2-5）
 *
 * 由 tools/gen-api-docs.php 调用；说明统一包络、错误码命名空间、非 JSON 通道与冻结边界。
 */

declare(strict_types=1);

final class ApiDocOverview
{
	/**
	 * @param array<int, array<string,mixed>> $routes 已归一化并按 scope/path/method 排序
	 * @param array<string,int> $counts
	 */
	public static function render(array $routes, array $counts): string
	{
		$lines = [
			'---',
			'title: API 路由参考总览（自动生成）',
			'description: MNBT 核心路由统一响应包络、错误码命名空间、非 JSON 通道与冻结边界说明',
			'---',
			'',
			'# API 路由参考总览',
			'',
			'> 本文件由 `php tools/gen-api-docs.php` 根据 `Router::routes(null)` 路由元数据自动生成，请勿手工修改。',
			'> 修改 `src/Http/routes.php` 或 `src/Modules/*/routes.php` 中的路由元数据后重新生成；`php tools/gen-api-docs.php --check` 用于校验文档与路由表一致且 100% 覆盖。',
			'',
			'## 覆盖统计',
			'',
			sprintf('共 %d 条核心路由，按 scope 分布（按 scope 字母序）：', count($routes)),
			'',
			'| Scope | 路由数 |',
			'| --- | --- |',
		];
		foreach ($counts as $scope => $num) {
			$lines[] = '| `' . $scope . '` | ' . $num . ' |';
		}
		$lines[] = '';
		$lines[] = '完整路由清单见 [API 路由参考（routes.md）](./routes.md)。';
		$lines[] = '';
		$lines[] = '## 统一响应包络（PRD §4.6.3）';
		$lines[] = '';
		$lines[] = '新通道（内部 `/v1`、`/v1/open`、`/v1/public`）只使用一种 JSON 包络，`Content-Type` 固定为 `application/json; charset=UTF-8`，错误同样输出 JSON：';
		$lines[] = '';
		$lines[] = '```json';
		$lines[] = '{';
		$lines[] = '  "success": true,';
		$lines[] = '  "code": 0,';
		$lines[] = '  "msg": "ok",';
		$lines[] = '  "data": null,';
		$lines[] = '  "meta": {';
		$lines[] = '    "request_id": "…",';
		$lines[] = '    "ts": 0';
		$lines[] = '  }';
		$lines[] = '}';
		$lines[] = '```';
		$lines[] = '';
		$lines[] = '- `success`：仅当 `code = 0` 时为 `true`';
		$lines[] = '- `code`：数值错误码，命名空间见下表（定义在 `src/Http/ErrorCode.php`）';
		$lines[] = '- `msg`：可读消息，未指定时取 `ErrorCode::defaultMessage($code)`';
		$lines[] = '- `data`：无内容时为 `null`；字段级校验错误放在 `data.errors`';
		$lines[] = '- `meta`：`request_id` 与 `ts`，用于日志串联';
		$lines[] = '';
		$lines[] = '## 错误码命名空间（PRD §4.6.4）';
		$lines[] = '';
		$lines[] = '| 区段 | 含义 | HTTP 状态 |';
		$lines[] = '| --- | --- | --- |';
		$lines[] = '| `0` | 成功 | 200 |';
		$lines[] = '| `1000-1999` | 未认证 / 无权限（`1000` 401、`1100` 403） | 401 / 403 |';
		$lines[] = '| `2000-2999` | 参数校验失败（`2000` 400、`2100` 422） | 400 / 422 |';
		$lines[] = '| `3000-3999` | 资源不存在 / 冲突（`3000` 404、`3100` 409） | 404 / 409 |';
		$lines[] = '| `4000-4999` | 业务规则拒绝 | 409 |';
		$lines[] = '| `5000-5999` | 服务端或依赖异常（`5000` 500、`5100` 502） | 500 / 502 |';
		$lines[] = '| `9000-9999` | 插件自定义（须在插件文档登记） | 400 |';
		$lines[] = '';
		$lines[] = '> 写操作幂等键（`idempotent = 是`，仅 `response=json` 的写方法生效）：支持请求头 `X-Request-Id` 或参数 `request_id`；非法键 `2000`，同键不同参数冲突 `3100`，详见 `tests/contract/README.md`。';
		$lines[] = '';
		$lines[] = '## 响应类型与非 JSON 通道';
		$lines[] = '';
		$lines[] = '`response` 取值与 `Router::dispatch()` 行为：';
		$lines[] = '';
		$lines[] = '| response | 说明 |';
		$lines[] = '| --- | --- |';
		$lines[] = '| `json`（默认） | 统一 JSON 包络；数组自动 `Response::ok()`，未捕获异常输出 `5000` |';
		$lines[] = '| `html` | 不套 JSON 包络，`Content-Type: text/html; charset=UTF-8`，内容原样输出 |';
		$lines[] = '| `text` | 不套 JSON 包络，`Content-Type: text/plain; charset=UTF-8`，内容原样输出 |';
		$lines[] = '| `stream` | 由 handler 自行输出响应头与流内容 |';
		$lines[] = '| `file` | 由 handler 自行输出下载头与文件内容 |';
		$lines[] = '';
		$nonJson = array_values(array_filter($routes, static function (array $route): bool {
			return $route['response'] !== 'json';
		}));
		$lines[] = sprintf('当前非 JSON 核心路由（共 %d 条）：', count($nonJson));
		$lines[] = '';
		$lines[] = '| Method | Path | Response | Summary |';
		$lines[] = '| --- | --- | --- | --- |';
		foreach ($nonJson as $route) {
			$summary = str_replace(['|', "\r", "\n"], ['\\|', ' ', ' '], (string)$route['summary']);
			$lines[] = '| ' . $route['method'] . ' | `' . $route['path'] . '` | ' . $route['response'] . ' | ' . $summary . ' |';
		}
		$lines[] = '';
		$lines[] = '## 旧文档与 A 类冻结边界';
		$lines[] = '';
		$lines[] = '`docs/api/` 下的 `admin.md`、`user.md`、`external.md`、`plugin.md`、`functions.md`、`database.md`、`overview.md`、`docker.md`、`docker-console.md`、`docker-mofang.md` 为重构前存量协议文档，顶部已加冻结标注，仅作历史与外部契约参考，不再作为新增接口依据。';
		$lines[] = '';
		$lines[] = '- **A1 `api/api.php`**：外部对接（魔方模块）旧协议冻结兼容，错误文案、`code` 取值（`100/200/300`）、参数名与 `mn_vs` 不改。';
		$lines[] = '- **A2 `/app/v1`**：移动端旧契约冻结兼容，只加字段，`meta` 只扩不缩。';
		$lines[] = '- **A9 插件既有路由**：`mnbt_register_route` 110 条 / `mnbt_register_ajax` 71 条保持冻结，仍由插件引擎按原语义执行，不在本核心路由清单内。';
		$lines[] = '- **Q9 插件公开 API**：新插件公开接口统一由内核托管于 `/v1/ext/{plugin}/{resource}`（scope=`ext`），`ext` scope 的内核支持随后续任务落地，当前核心路由表尚无 `ext` 路由。';
		$lines[] = '- **内部 `/v1` 通道**：按 P2-2 统一为上述包络，不再保留旧 `?gn=` 响应形状；验证码 `/v1/public/captcha` 保持第三方组件协议原形状（`response=json` 表示沿用 Router 字符串输出语义，不套统一包络）。';
		$lines[] = '';
		$lines[] = '## 生成与校验';
		$lines[] = '';
		$lines[] = '```bash';
		$lines[] = '# 生成 docs/api/generated/overview.md 与 docs/api/generated/routes.md';
		$lines[] = 'php tools/gen-api-docs.php';
		$lines[] = '';
		$lines[] = '# 只检查不写文件：核对文档与路由表一致且 100% 覆盖（缺路由/多路由/内容漂移均非 0 退出）';
		$lines[] = 'php tools/gen-api-docs.php --check';
		$lines[] = '';
		$lines[] = '# 输出到标准输出（不写文件）';
		$lines[] = 'php tools/gen-api-docs.php --stdout';
		$lines[] = '```';
		$lines[] = '';
		$lines[] = '- 输入来源：定义 `IN_CRONLITE` 后加载 `mail/vendor/autoload.php`、`src/Http/routes.php`、`src/Modules/routes.php`，读取 `\\MNBT\\Http\\Router::routes(null)`。';
		$lines[] = '- 元数据校验：`summary` 非空、`response` 属于 `json|html|text|stream|file`、`tags` 非空字符串数组、`errors` 整数数组、`idempotent` 布尔；不满足直接报错并非 0 退出。';
		$lines[] = '- 排序：按 `scope` → `path` → `method` 字母序；输出不含时间戳等易变字段，重复生成无 diff。';
		$lines[] = '- 路由参考：[API 路由参考（routes.md）](./routes.md)';
		return implode("\n", $lines) . "\n";
	}
}
