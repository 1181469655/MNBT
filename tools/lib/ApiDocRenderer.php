<?php
/**
 * API 文档渲染器（R17/P2-5）
 *
 * 由 tools/gen-api-docs.php 调用：校验/归一化路由元数据、渲染 routes.md、解析路由覆盖。
 */

declare(strict_types=1);

final class ApiDocRenderer
{
	public const RESPONSE_TYPES = ['json', 'html', 'text', 'stream', 'file'];

	/**
	 * 归一化并校验路由元数据，按 scope、path、method 字母序排序。
	 *
	 * @param array<int, array<string,mixed>> $entries Router::routes(null) 原始条目
	 * @return array{routes: array<int, array<string,mixed>>, counts: array<string,int>, errors: array<int,string>}
	 */
	public static function normalize(array $entries): array
	{
		$errors = [];
		$routes = [];
		foreach ($entries as $idx => $entry) {
			$method = strtoupper(trim((string)($entry['method'] ?? '')));
			$path = (string)($entry['path'] ?? '');
			$label = ($method === '' ? '#' . $idx : $method) . ' ' . ($path === '' ? '(空路径)' : $path);
			if ($method === '') {
				$errors[] = '路由 #' . $idx . ' 缺少 method';
			}
			if ($path === '' || $path[0] !== '/') {
				$errors[] = $label . ' path 非法';
			}
			$scope = $entry['scope'] ?? null;
			$scopeStr = ($scope === null || $scope === '') ? 'none' : (string)$scope;

			$summary = $entry['summary'] ?? '';
			if (!is_string($summary) || trim($summary) === '') {
				$errors[] = $label . ' 缺少非空 summary';
				$summary = '';
			}

			$response = strtolower(trim((string)($entry['response'] ?? '')));
			if (!in_array($response, self::RESPONSE_TYPES, true)) {
				$errors[] = $label . ' response 非合法类型：' . $response;
			}

			$tags = [];
			$rawTags = $entry['tags'] ?? null;
			if (!is_array($rawTags) || $rawTags === []) {
				$errors[] = $label . ' 缺少非空 tags';
			} else {
				foreach ($rawTags as $tag) {
					if (!is_string($tag) || trim($tag) === '') {
						$errors[] = $label . ' tags 含非法元素';
						continue;
					}
					$tags[] = trim($tag);
				}
			}

			$codes = [];
			$rawCodes = $entry['errors'] ?? null;
			if (!is_array($rawCodes)) {
				$errors[] = $label . ' errors 必须为数组';
			} else {
				foreach ($rawCodes as $code) {
					if (!is_int($code)) {
						$errors[] = $label . ' errors 含非整数码值：' . (string)$code;
						continue;
					}
					$codes[] = $code;
				}
			}

			$idempotent = $entry['idempotent'] ?? null;
			if (!is_bool($idempotent)) {
				$errors[] = $label . ' idempotent 必须为布尔值';
				$idempotent = false;
			}

			$auth = $entry['auth'] ?? null;
			if (is_string($auth)) {
				$authStr = trim($auth);
				if ($authStr === '') {
					$authStr = 'none';
				}
			} else {
				$authStr = $auth === null ? 'none' : 'callable';
			}

			$routes[] = [
				'method' => $method,
				'path' => $path,
				'scope' => $scopeStr,
				'auth' => $authStr,
				'summary' => trim($summary),
				'response' => $response,
				'tags' => $tags,
				'errors' => $codes,
				'idempotent' => (bool)$idempotent,
			];
		}

		usort($routes, static function (array $a, array $b): int {
			$cmp = strcmp($a['scope'], $b['scope']);
			if ($cmp !== 0) {
				return $cmp;
			}
			$cmp = strcmp($a['path'], $b['path']);
			if ($cmp !== 0) {
				return $cmp;
			}
			return strcmp($a['method'], $b['method']);
		});

		$counts = [];
		foreach ($routes as $route) {
			$counts[$route['scope']] = ($counts[$route['scope']] ?? 0) + 1;
		}
		ksort($counts, SORT_STRING);

		return ['routes' => $routes, 'counts' => $counts, 'errors' => $errors];
	}

	/**
	 * 渲染 routes.md：按 scope 分组的全部核心路由表格。
	 *
	 * @param array<int, array<string,mixed>> $routes
	 * @param array<string,int> $counts
	 */
	public static function renderRoutes(array $routes, array $counts): string
	{
		$lines = [
			'---',
			'title: API 路由参考（自动生成）',
			'description: 由核心路由表元数据生成的完整路由清单，按 scope 分组',
			'---',
			'',
			'# API 路由参考',
			'',
			'> 本文件由 `php tools/gen-api-docs.php` 根据 `Router::routes(null)` 自动生成，请勿手工修改。',
			sprintf('> 共 %d 条核心路由（按 scope 字母序分组，组内按 path、method 字母序）；统一包络、错误码与冻结边界见 [总览](./overview.md)。', count($routes)),
			'',
			'## Scope 分布',
			'',
			'| Scope | 路由数 |',
			'| --- | --- |',
		];
		foreach ($counts as $scope => $num) {
			$lines[] = '| `' . $scope . '` | ' . $num . ' |';
		}
		$byScope = [];
		foreach ($routes as $route) {
			$byScope[$route['scope']][] = $route;
		}
		foreach ($byScope as $scope => $list) {
			$lines[] = '';
			$lines[] = sprintf('## `%s`（%d 条）', $scope, count($list));
			$lines[] = '';
			$lines[] = '| Method | Path | Summary | Auth | Response | Tags | Errors | Idempotent |';
			$lines[] = '| --- | --- | --- | --- | --- | --- | --- | --- |';
			foreach ($list as $route) {
				$lines[] = self::renderRow($route);
			}
		}
		return implode("\n", $lines) . "\n";
	}

	/**
	 * 校验 docs/api/generated 下的生成文档与当前路由表一致且 100% 覆盖。
	 * 与 tools/gen-api-docs.php --check 共用同一判定算法，供结构门禁复用。
	 *
	 * @param array<int, array<string,mixed>> $routes
	 * @param array<string,int> $counts
	 * @return array<int,string> 问题列表（空数组表示通过）
	 */
	public static function checkDocs(string $outDir, array $routes, array $counts): array
	{
		$expectedKeys = [];
		foreach ($routes as $route) {
			$expectedKeys[] = $route['method'] . ' ' . $route['path'];
		}
		$problems = [];
		$routesFile = $outDir . '/routes.md';
		if (!is_file($routesFile)) {
			$problems[] = '缺少生成文档：docs/api/generated/routes.md';
		} else {
			$documentedKeys = self::parseRouteKeys((string)file_get_contents($routesFile));
			$missing = array_values(array_diff($expectedKeys, $documentedKeys));
			$extra = array_values(array_diff(array_unique($documentedKeys), $expectedKeys));
			if ($missing !== []) {
				$problems[] = '文档缺少 ' . count($missing) . ' 条路由：' . implode(', ', array_slice($missing, 0, 20)) . (count($missing) > 20 ? ' …' : '');
			}
			if ($extra !== []) {
				$problems[] = '文档包含 ' . count($extra) . ' 条多余/过期路由：' . implode(', ', array_slice($extra, 0, 20)) . (count($extra) > 20 ? ' …' : '');
			}
		}
		$files = [
			'overview.md' => ApiDocOverview::render($routes, $counts),
			'routes.md' => self::renderRoutes($routes, $counts),
		];
		foreach ($files as $name => $content) {
			$target = $outDir . '/' . $name;
			if (!is_file($target)) {
				if ($name !== 'routes.md') {
					$problems[] = '缺少生成文档：docs/api/generated/' . $name;
				}
				continue;
			}
			// 统一 LF 后比对，避免 Windows autocrlf 检出为 CRLF 时误报
			$onDisk = str_replace("\r\n", "\n", (string)file_get_contents($target));
			if ($onDisk !== str_replace("\r\n", "\n", $content)) {
				$problems[] = 'docs/api/generated/' . $name . ' 与当前路由表不一致（请运行 php tools/gen-api-docs.php 重新生成）';
			}
		}
		return $problems;
	}

	/**
	 * @param array<string,mixed> $route
	 */
	private static function renderRow(array $route): string
	{
		$summary = str_replace(['|', "\r", "\n"], ['\\|', ' ', ' '], (string)$route['summary']);
		$tags = $route['tags'] === [] ? '-' : implode(', ', $route['tags']);
		$errors = $route['errors'] === [] ? '-' : implode(', ', array_map('strval', $route['errors']));
		return '| ' . $route['method']
			. ' | `' . $route['path'] . '`'
			. ' | ' . $summary
			. ' | ' . $route['auth']
			. ' | ' . $route['response']
			. ' | ' . $tags
			. ' | ' . $errors
			. ' | ' . ($route['idempotent'] ? '是' : '否') . ' |';
	}

	/**
	 * 从 routes.md 解析已记录路由键（"METHOD /path"），供 --check 核对覆盖与多余项。
	 *
	 * @return array<int,string>
	 */
	public static function parseRouteKeys(string $markdown): array
	{
		$lines = preg_split('/\R/', $markdown);
		if ($lines === false) {
			return [];
		}
		$keys = [];
		foreach ($lines as $line) {
			if (preg_match('/^\|\s*([A-Z*]+)\s*\|\s*`([^`]+)`\s*\|/', $line, $m)) {
				$keys[] = $m[1] . ' ' . $m[2];
			}
		}
		return $keys;
	}

	/**
	 * @param array<string,int> $counts
	 */
	public static function formatScopeCounts(array $counts): string
	{
		$parts = [];
		foreach ($counts as $scope => $num) {
			$parts[] = $scope . '=' . $num;
		}
		return implode(' / ', $parts);
	}
}
