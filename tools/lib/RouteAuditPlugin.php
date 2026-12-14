<?php
/**
 * 插件路由基线审计实现（R14/P2-3）：校验 A9 冻结的插件登记计数、路径签名与白名单
 *
 * 由 tools/audit-routes.php 调用；不直接执行。
 */

declare(strict_types=1);

final class RouteAuditPlugin
{
	/** 插件路由基线期望计数（A9 冻结） */
	public const EXPECT_ROUTE = 110;
	public const EXPECT_AJAX = 71;
	/** 插件路由基线规范签名哈希（路径/方法/参数任意变化即视为 A9 漂移） */
	public const EXPECT_HASH = '40aaa99dca028bdb1fb69bdfb80f94d79d92cc372ec2fc268251fcb2f46f0c44';
	/** 既有插件路由前缀白名单（A9 冻结范围，新插件接口不得使用 /v1，统一走 /v1/ext） */
	private const LEGACY_PREFIXES = ['pay', 'balance', 'docker-shop', 'domain', 'shop', 'app', 'site', 'realname', 'account', 'reserve'];

	/**
	 * 执行插件基线审计，返回统计与错误列表。
	 *
	 * @return array{plugin: array<string,mixed>, errors: array<int, array{check: string, message: string}>}
	 */
	public static function audit(string $root): array
	{
		$errors = [];
		$info = [
			'register_route' => 0,
			'register_ajax' => 0,
			'counts_ok' => false,
			'hash_ok' => false,
			'allowlist_ok' => false,
			'by_plugin' => [],
		];
		$baseline = $root . '/tests/contract/plugin-routes-baseline.json';
		$raw = is_file($baseline) ? file_get_contents($baseline) : false;
		$data = $raw === false ? null : json_decode($raw, true);
		if (!is_array($data)) {
			$errors[] = ['check' => 'plugin-baseline', 'message' => '无法读取或解析 tests/contract/plugin-routes-baseline.json'];
			return ['plugin' => $info, 'errors' => $errors];
		}

		$routes = isset($data['register_route']) && is_array($data['register_route']) ? array_values($data['register_route']) : [];
		$ajax = isset($data['register_ajax']) && is_array($data['register_ajax']) ? array_values($data['register_ajax']) : [];
		$declaredRoute = (int)($data['count']['register_route'] ?? -1);
		$declaredAjax = (int)($data['count']['register_ajax'] ?? -1);
		$info['register_route'] = count($routes);
		$info['register_ajax'] = count($ajax);
		$info['counts_ok'] = count($routes) === self::EXPECT_ROUTE
			&& count($ajax) === self::EXPECT_AJAX
			&& $declaredRoute === self::EXPECT_ROUTE
			&& $declaredAjax === self::EXPECT_AJAX;
		if (!$info['counts_ok']) {
			$errors[] = ['check' => 'plugin-baseline', 'message' => sprintf(
				'插件基线计数异常：声明 %d/%d，实际 %d/%d，期望 %d/%d',
				$declaredRoute,
				$declaredAjax,
				count($routes),
				count($ajax),
				self::EXPECT_ROUTE,
				self::EXPECT_AJAX
			)];
		}

		$routeLines = [];
		$ajaxLines = [];
		$scalar = static fn(mixed $v): string => self::scalar($v);
		$allowlistOk = true;
		foreach ($routes as $r) {
			$slug = (string)($r['plugin'] ?? '?');
			$info['by_plugin'][$slug]['register_route'] = ($info['by_plugin'][$slug]['register_route'] ?? 0) + 1;
			$path = (string)($r['path'] ?? '');
			$literal = !empty($r['path_literal']);
			if (str_starts_with($path, '/v1')) {
				$allowlistOk = false;
				$errors[] = ['check' => 'plugin-baseline', 'message' => $slug . ' 插件路由使用内核 /v1 前缀：' . $path];
			} elseif ($literal && str_starts_with($path, '/')) {
				$prefix = explode('/', ltrim($path, '/'))[0] ?? '';
				if (!in_array($prefix, self::LEGACY_PREFIXES, true)) {
					$allowlistOk = false;
					$errors[] = ['check' => 'plugin-baseline', 'message' => $slug . ' 插件路由前缀不在 A9 白名单：' . $path];
				}
			}
			$routeLines[] = implode('|', array_map($scalar, [
				$r['plugin'] ?? '',
				$r['file'] ?? '',
				$r['line'] ?? 0,
				$r['method'] ?? '',
				$r['path'] ?? '',
				$literal ? '1' : '0',
				$r['callback'] ?? '',
				$r['priority'] ?? null,
				$r['auth'] ?? null,
				!empty($r['csrf_exempt']) ? '1' : '0',
				implode(',', array_map($scalar, (array)($r['args'] ?? []))),
			]));
		}
		foreach ($ajax as $r) {
			$slug = (string)($r['plugin'] ?? '?');
			$info['by_plugin'][$slug]['register_ajax'] = ($info['by_plugin'][$slug]['register_ajax'] ?? 0) + 1;
			$ajaxLines[] = implode('|', array_map($scalar, [
				$r['plugin'] ?? '',
				$r['file'] ?? '',
				$r['line'] ?? 0,
				$r['side'] ?? '',
				$r['gn'] ?? '',
				!empty($r['gn_literal']) ? '1' : '0',
				$r['callback'] ?? '',
				$r['auth'] ?? null,
				implode(',', array_map($scalar, (array)($r['args'] ?? []))),
			]));
		}

		$hash = hash('sha256', implode("\n", $routeLines) . "\n" . implode("\n", $ajaxLines));
		$info['hash_ok'] = hash_equals(self::EXPECT_HASH, $hash);
		if (!$info['hash_ok']) {
			$errors[] = ['check' => 'plugin-baseline', 'message' => '插件路由基线路径/签名变化（A9 冻结），实际哈希：' . $hash];
		}
		$info['allowlist_ok'] = $allowlistOk;
		ksort($info['by_plugin'], SORT_STRING);
		foreach ($info['by_plugin'] as $slug => $stats) {
			$info['by_plugin'][$slug] = [
				'register_route' => (int)($stats['register_route'] ?? 0),
				'register_ajax' => (int)($stats['register_ajax'] ?? 0),
			];
		}
		return ['plugin' => $info, 'errors' => $errors];
	}

	/**
	 * 标量转规范签名字符串（与基线生成口径一致）。
	 */
	private static function scalar(mixed $value): string
	{
		if ($value === null) {
			return '';
		}
		if (is_bool($value)) {
			return $value ? '1' : '0';
		}
		return (string)$value;
	}
}
