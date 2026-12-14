<?php
/**
 * 路由清单与契约基线生成器（R17/P2-0）
 *
 * 用法（需 PHP >= 8.2）：
 *   php tools/route-inventory.php           输出统计摘要（核心路由按 scope 计数 + 插件注册计数）
 *   php tools/route-inventory.php --write   写入基线文件：
 *     tests/contract/routes-core-baseline.json
 *     tests/contract/plugin-routes-baseline.json
 *
 * 说明：
 *   - 核心路由来自 Router::routes(null)（唯一事实来源），导出时去掉 handler 闭包。
 *   - 插件路由来自静态扫描 app_plugins/**\/*.php 中的 mnbt_register_route()/mnbt_register_ajax()，
 *     不启动插件引擎（不依赖数据库与运行环境）。
 *   - qmzl_domain 等拼接路径保留表达式原文（path_literal=false）。
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
	exit("仅限 CLI 运行\n");
}

$root = dirname(__DIR__);
if (!defined('IN_CRONLITE')) {
	define('IN_CRONLITE', true);
}

require_once $root . '/mail/vendor/autoload.php';
require_once $root . '/src/Http/routes.php';
require_once $root . '/src/Modules/routes.php';
require_once __DIR__ . '/lib/RouteInventoryTokens.php';
require_once __DIR__ . '/lib/RouteInventoryScanner.php';

/**
 * 核心路由清单（去掉 handler 等运行时对象，只保留可序列化元数据）。
 *
 * @return array<int, array<string, mixed>>
 */
function mnbt_contract_core_routes(): array
{
	$out = [];
	foreach (\MNBT\Http\Router::routes(null) as $entry) {
		$auth = $entry['auth'] ?? null;
		if ($auth !== null && !is_string($auth)) {
			$auth = 'callable';
		}
		$item = [
			'method' => (string)($entry['method'] ?? ''),
			'path' => (string)($entry['path'] ?? ''),
			'priority' => (int)($entry['priority'] ?? 10),
			'channel' => (string)($entry['channel'] ?? 'core'),
			'scope' => isset($entry['scope']) ? (string)$entry['scope'] : null,
			'plugin' => (string)($entry['plugin'] ?? ''),
			'auth' => $auth,
			'csrf_exempt' => (bool)($entry['csrf_exempt'] ?? false),
			'params' => array_values(array_map('strval', (array)($entry['params'] ?? []))),
		];
		// 后续阶段扩展的元数据字段若存在则原样保留
		foreach (['summary', 'response', 'tags', 'errors', 'idempotent'] as $field) {
			if (array_key_exists($field, $entry)) {
				$item[$field] = $entry[$field];
			}
		}
		$out[] = $item;
	}
	return $out;
}

/**
 * 按 scope 统计核心路由数量（无 scope 归入 none），键按字母序。
 *
 * @param array<int, array<string, mixed>> $routes
 * @return array<string, int>
 */
function mnbt_contract_scope_counts(array $routes): array
{
	$counts = [];
	foreach ($routes as $route) {
		$scope = $route['scope'] ?? null;
		$key = ($scope === null || $scope === '') ? 'none' : (string)$scope;
		$counts[$key] = ($counts[$key] ?? 0) + 1;
	}
	ksort($counts, SORT_STRING);
	return $counts;
}

/**
 * @param array<string, mixed> $data
 */
function mnbt_contract_write_json(string $path, array $data): void
{
	$dir = dirname($path);
	if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
		fwrite(STDERR, "无法创建目录：{$dir}\n");
		exit(1);
	}
	$json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	if ($json === false) {
		fwrite(STDERR, 'JSON 编码失败：' . json_last_error_msg() . "\n");
		exit(1);
	}
	if (file_put_contents($path, $json . "\n") === false) {
		fwrite(STDERR, "写入失败：{$path}\n");
		exit(1);
	}
}

// ---- 执行 ----
$write = in_array('--write', array_slice($argv, 1), true);

$coreRoutes = mnbt_contract_core_routes();
$scopeCounts = mnbt_contract_scope_counts($coreRoutes);

$pluginRoutes = [];
$pluginAjax = [];
foreach (mnbt_contract_plugin_files($root) as $rel) {
	$scanned = mnbt_contract_scan_file($root, $rel);
	foreach ($scanned['route'] as $row) {
		$pluginRoutes[] = $row;
	}
	foreach ($scanned['ajax'] as $row) {
		$pluginAjax[] = $row;
	}
}

$coreBaseline = [
	'generated_by' => 'tools/route-inventory.php',
	'version' => 1,
	'count' => count($coreRoutes),
	'counts_by_scope' => $scopeCounts,
	'routes' => $coreRoutes,
];

$pluginBaseline = [
	'generated_by' => 'tools/route-inventory.php',
	'count' => [
		'register_route' => count($pluginRoutes),
		'register_ajax' => count($pluginAjax),
	],
	'register_route' => $pluginRoutes,
	'register_ajax' => $pluginAjax,
];

if ($write) {
	$corePath = $root . '/tests/contract/routes-core-baseline.json';
	$pluginPath = $root . '/tests/contract/plugin-routes-baseline.json';
	mnbt_contract_write_json($corePath, $coreBaseline);
	mnbt_contract_write_json($pluginPath, $pluginBaseline);
	fwrite(STDOUT, "已写入 {$corePath}\n");
	fwrite(STDOUT, "已写入 {$pluginPath}\n");
}

fwrite(STDOUT, '核心路由：' . count($coreRoutes) . " 条\n");
foreach ($scopeCounts as $scope => $num) {
	fwrite(STDOUT, sprintf("  %-8s %d\n", $scope, $num));
}
fwrite(STDOUT, sprintf(
	"插件路由：register_route=%d register_ajax=%d\n",
	count($pluginRoutes),
	count($pluginAjax)
));
